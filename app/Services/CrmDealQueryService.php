<?php

namespace App\Services;

use App\Enums\CrmDealStatusEnum;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\CrmDealHistory;
use App\Models\CrmDealItem;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Leituras do CRM no formato do contrato com a 003 (R1, P2, P3). Só lê: sem
 * transação. Toda leitura aplica o `visibleTo` (decisão 12), inclusive as
 * métricas. Não chama a policy: quem autoriza é o controller. Valores em
 * centavos (P-04).
 */
class CrmDealQueryService
{
    /** Itens por página da lista (§10.2). */
    private const PER_PAGE = 25;

    /** Fuso em que o mês e os 90 dias das métricas são calculados. */
    private const METRICS_TIMEZONE = 'America/Sao_Paulo';

    /** Janela da taxa de conversão, em dias. */
    private const CONVERSION_WINDOW_DAYS = 90;

    /**
     * Quadro: as abertas de um funil ativo (o padrão, sem `$pipelineId`).
     *
     * @return array{pipelines: array<int, array<string, mixed>>, stages: array<int, array<string, mixed>>, metrics: array<string, int|float|null>, deals: array<int, array<string, mixed>>}
     *
     * @throws ModelNotFoundException quando o funil não existe ou está desativado.
     */
    public function board(User $user, ?int $pipelineId, Tenant $tenant): array
    {
        return $tenant->run(function () use ($user, $pipelineId) {
            $pipeline = $pipelineId === null
                ? $this->defaultPipeline()
                : CrmPipeline::active()->findOrFail($pipelineId);

            $deals = $this->dealsQuery($user)
                ->where('crm_pipeline_id', $pipeline->id)
                ->where('status', CrmDealStatusEnum::OPEN)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (CrmDeal $deal) => $this->boardDeal($deal))
                ->all();

            return [
                'pipelines' => $this->activePipelines(),
                'stages' => $this->activeStages($pipeline->id),
                'metrics' => $this->computeMetrics($user, $pipeline->id),
                'deals' => $deals,
            ];
        });
    }

    /**
     * Lista paginada, com os filtros `status` (padrão `open`), `pipeline_id`,
     * `user_id`, `crm_loss_reason_id` e `q` (título ou nome do contato). O
     * filtro de funil aceita um funil desativado, para mostrar as fechadas
     * dele; nesse caso, e sem `pipeline_id`, `stages` e `metrics` vêm do funil
     * padrão.
     *
     * @param  array<string, mixed>  $filters
     * @return array{pipelines: array<int, array<string, mixed>>, stages: array<int, array<string, mixed>>, metrics: array<string, int|float|null>, deals: LengthAwarePaginator}
     *
     * @throws ModelNotFoundException quando o funil do filtro não existe.
     */
    public function list(User $user, array $filters, Tenant $tenant): array
    {
        return $tenant->run(function () use ($user, $filters) {
            $filteredPipeline = isset($filters['pipeline_id'])
                ? CrmPipeline::findOrFail((int) $filters['pipeline_id'])
                : null;

            $pipeline = $filteredPipeline?->is_active ? $filteredPipeline : $this->defaultPipeline();

            $deals = $this->dealsQuery($user)
                ->with(['stage:id,name', 'pipeline:id,name', 'lossReason:id,name'])
                ->where('status', $filters['status'] ?? CrmDealStatusEnum::OPEN->value)
                ->when($filteredPipeline, fn (Builder $query) => $query->where('crm_pipeline_id', $filteredPipeline->id))
                ->when(isset($filters['user_id']), fn (Builder $query) => $query->where('user_id', (int) $filters['user_id']))
                ->when(isset($filters['crm_loss_reason_id']), fn (Builder $query) => $query->where('crm_loss_reason_id', (int) $filters['crm_loss_reason_id']))
                ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters) {
                    $term = '%'.addcslashes((string) $filters['q'], '%_\\').'%';

                    $query->where(fn (Builder $query) => $query
                        ->where('title', 'like', $term)
                        ->orWhereHas('contact', fn (Builder $query) => $query->where('name_corporatereason', 'like', $term)));
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(fn (CrmDeal $deal) => $this->listDeal($deal));

            return [
                'pipelines' => $this->activePipelines(),
                'stages' => $this->activeStages($pipeline->id),
                'metrics' => $this->computeMetrics($user, $pipeline->id),
                'deals' => $deals,
            ];
        });
    }

    /**
     * Oportunidade com os campos da lista, os itens, as atividades e o
     * histórico.
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException quando a oportunidade não existe, foi excluída ou está fora da visibilidade.
     */
    public function detail(User $user, int $dealId, Tenant $tenant): array
    {
        return $tenant->run(function () use ($user, $dealId) {
            $deal = $this->dealsQuery($user)
                ->with([
                    'stage:id,name',
                    'pipeline:id,name',
                    'lossReason:id,name',
                    'items' => fn (HasMany $query) => $query->orderBy('id'),
                    'activities' => fn (HasMany $query) => $query->orderByDesc('created_at')->orderByDesc('id'),
                    'activities.author' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'name']),
                    'histories' => fn (HasMany $query) => $query->orderBy('created_at')->orderBy('id'),
                    'histories.user' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'name']),
                ])
                ->whereKey($dealId)
                ->firstOrFail();

            return [
                ...$this->listDeal($deal),
                'items' => $deal->items->map(fn (CrmDealItem $item) => [
                    'id' => $item->id,
                    'item_type' => $item->item_type->value,
                    'product_id' => $item->product_id,
                    'service_id' => $item->service_id,
                    'name' => $item->name,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount,
                    'total_price' => $item->total_price,
                ])->all(),
                'activities' => $deal->activities->map(fn (CrmActivity $activity) => [
                    'id' => $activity->id,
                    'type' => $activity->type->value,
                    'type_label' => $activity->type->label(),
                    'description' => $activity->description,
                    'due_date' => $activity->due_date?->toIso8601ZuluString(),
                    'completed_at' => $activity->completed_at?->toIso8601ZuluString(),
                    'user_id' => $activity->user_id,
                    'user_name' => $activity->author?->name,
                    'created_at' => $activity->created_at?->toIso8601ZuluString(),
                ])->all(),
                'histories' => $deal->histories->map(fn (CrmDealHistory $history) => [
                    'event' => $history->event->value,
                    'source' => $history->source->value,
                    'user_name' => $history->user?->name,
                    'from_value' => $history->from_value,
                    'to_value' => $history->to_value,
                    'loss_reason_name' => $history->loss_reason_name,
                    'created_at' => $history->created_at?->toIso8601ZuluString(),
                ])->all(),
            ];
        });
    }

    /**
     * Métricas de um funil ativo, com a visibilidade aplicada.
     *
     * @return array{total_open_value: int, won_this_month: int, active_deals_count: int, conversion_rate: float|null, closed_deals_count: int}
     *
     * @throws ModelNotFoundException quando o funil não existe ou está desativado.
     */
    public function metrics(User $user, int $pipelineId, Tenant $tenant): array
    {
        return $tenant->run(function () use ($user, $pipelineId) {
            $pipeline = CrmPipeline::active()->findOrFail($pipelineId);

            return $this->computeMetrics($user, $pipeline->id);
        });
    }

    /**
     * Os cinco campos de "Métricas". O mês e os 90 dias são calculados em
     * `America/Sao_Paulo` e convertidos para UTC na consulta. As perdas com
     * motivo de sistema ficam fora da conversão (P19); as excluídas ficam fora
     * de tudo.
     *
     * @return array{total_open_value: int, won_this_month: int, active_deals_count: int, conversion_rate: float|null, closed_deals_count: int}
     */
    private function computeMetrics(User $user, int $pipelineId): array
    {
        $now = CarbonImmutable::now(self::METRICS_TIMEZONE);
        $monthStart = $now->startOfMonth()->utc();
        $monthEnd = $now->endOfMonth()->utc();
        $conversionStart = $now->subDays(self::CONVERSION_WINDOW_DAYS)->startOfDay()->utc();

        $base = fn (): Builder => CrmDeal::visibleTo($user)->where('crm_pipeline_id', $pipelineId);

        $open = $base()
            ->where('status', CrmDealStatusEnum::OPEN)
            ->selectRaw('COUNT(*) AS deals_count, COALESCE(SUM(total_value), 0) AS total_value')
            ->toBase()
            ->first();

        $wonThisMonth = (int) $base()
            ->where('status', CrmDealStatusEnum::WON)
            ->whereBetween('won_at', [$monthStart, $monthEnd])
            ->sum('total_value');

        $closed = $base()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('status', CrmDealStatusEnum::WON)
                    ->where('won_at', '>=', $conversionStart))
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', CrmDealStatusEnum::LOST)
                    ->where('lost_at', '>=', $conversionStart)
                    ->whereHas('lossReason', fn (Builder $query) => $query->where('is_system', false))))
            ->selectRaw('COUNT(*) AS closed_count, COALESCE(SUM(status = ?), 0) AS won_count', [CrmDealStatusEnum::WON->value])
            ->toBase()
            ->first();

        $closedCount = (int) $closed->closed_count;

        return [
            'total_open_value' => (int) $open->total_value,
            'won_this_month' => $wonThisMonth,
            'active_deals_count' => (int) $open->deals_count,
            'conversion_rate' => $closedCount === 0 ? null : round((int) $closed->won_count / $closedCount * 100, 1),
            'closed_deals_count' => $closedCount,
        ];
    }

    /**
     * Oportunidades visíveis, com o contato, o dono (inclusive excluído) e as
     * contagens de itens e de atividades.
     *
     * @return Builder<CrmDeal>
     */
    private function dealsQuery(User $user): Builder
    {
        return CrmDeal::visibleTo($user)
            ->with([
                'contact:id,name_corporatereason,phone',
                'owner' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'name', 'status', 'deleted_at']),
            ])
            ->withCount(['items', 'activities']);
    }

    /**
     * Funil padrão. Sempre há um: o padrão não pode ser excluído nem
     * desativado (P11).
     */
    private function defaultPipeline(): CrmPipeline
    {
        return CrmPipeline::where('is_default', true)->firstOrFail();
    }

    /**
     * Funis ativos, o padrão primeiro.
     *
     * @return array<int, array{id: int, name: string, is_default: bool}>
     */
    private function activePipelines(): array
    {
        return CrmPipeline::active()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default'])
            ->map(fn (CrmPipeline $pipeline) => [
                'id' => $pipeline->id,
                'name' => $pipeline->name,
                'is_default' => $pipeline->is_default,
            ])
            ->all();
    }

    /**
     * Etapas ativas do funil, por `order`.
     *
     * @return array<int, array{id: int, crm_pipeline_id: int, name: string, order: int, probability: int, color: string}>
     */
    private function activeStages(int $pipelineId): array
    {
        return CrmStage::where('crm_pipeline_id', $pipelineId)
            ->active()
            ->orderBy('order')
            ->get(['id', 'crm_pipeline_id', 'name', 'order', 'probability', 'color'])
            ->map(fn (CrmStage $stage) => [
                'id' => $stage->id,
                'crm_pipeline_id' => $stage->crm_pipeline_id,
                'name' => $stage->name,
                'order' => $stage->order,
                'probability' => $stage->probability,
                'color' => $stage->color,
            ])
            ->all();
    }

    /**
     * Campos do quadro: os do mock, sem itens nem atividades (P3), mais os
     * campos novos do contrato.
     *
     * @return array<string, mixed>
     */
    private function boardDeal(CrmDeal $deal): array
    {
        $owner = $deal->owner;

        return [
            'id' => $deal->id,
            'title' => $deal->title,
            'contact_id' => $deal->contact_id,
            'contact_name' => $deal->contact?->name_corporatereason,
            'contact_phone' => $deal->contact?->phone,
            'user_id' => $deal->user_id,
            'user_name' => $owner?->name,
            'user_is_active' => $owner !== null && ! $owner->trashed() && (bool) $owner->status,
            'crm_pipeline_id' => $deal->crm_pipeline_id,
            'crm_stage_id' => $deal->crm_stage_id,
            'total_value' => $deal->total_value,
            'status' => $deal->status->value,
            'priority' => $deal->priority->value,
            'priority_label' => $deal->priority->label(),
            'expected_close_date' => $deal->expected_close_date?->format('Y-m-d'),
            'is_locked' => $deal->isLocked(),
            'locked_reason' => $deal->locked_reason,
            'items_count' => $deal->items_count,
            'activities_count' => $deal->activities_count,
            'created_at' => $deal->created_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * Campos da lista: os do quadro mais etapa, funil, datas de fechamento e
     * motivo. A etapa e o funil são lidos sem o filtro de `is_active` (J8).
     *
     * @return array<string, mixed>
     */
    private function listDeal(CrmDeal $deal): array
    {
        return [
            ...$this->boardDeal($deal),
            'stage_name' => $deal->stage?->name,
            'pipeline_name' => $deal->pipeline?->name,
            'won_at' => $deal->won_at?->toIso8601ZuluString(),
            'lost_at' => $deal->lost_at?->toIso8601ZuluString(),
            'loss_reason_name' => $deal->lossReason?->name,
        ];
    }
}
