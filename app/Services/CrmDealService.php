<?php

namespace App\Services;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealItemTypeEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\CrmDeal;
use App\Models\CrmDealItem;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\MoneyHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Escritas na oportunidade do CRM e nos itens dela: as regras da matriz de
 * ações e de "Valor da oportunidade" (P14, P15, P18). Toda escrita relê a
 * oportunidade com bloqueio de linha e confere a trava e o status dentro da
 * transação. Valores em centavos (P-04).
 */
class CrmDealService
{
    /** Teto do preço unitário e do desconto de um item: R$ 1.000.000,00. */
    private const MAX_ITEM_CENTS = 100_000_000;

    public function __construct(protected CrmDealHistoryService $historyService) {}

    /**
     * Oportunidade não excluída, para o controller autorizar.
     */
    public function findById(int $id, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => CrmDeal::whereKey($id)->firstOrFail());
    }

    /**
     * Cria a oportunidade, com os itens opcionais, e grava `created`.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException em `user_id`, `crm_pipeline_id`, `crm_stage_id` ou `items.{i}.<campo>`.
     */
    public function store(array $data, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($data, $actor, $tenant) {
            $ownerId = $this->resolveOwnerId($data, $actor);

            $pipeline = $this->sharedLockPipeline((int) $data['crm_pipeline_id']);

            if (! $pipeline?->is_active) {
                throw ValidationException::withMessages(['crm_pipeline_id' => 'Este funil está desativado.']);
            }

            $stage = isset($data['crm_stage_id'])
                ? $this->activeStageOf($pipeline->id, (int) $data['crm_stage_id'])
                : $this->firstActiveStage($pipeline->id);

            $deal = CrmDeal::create([
                'user_id' => $ownerId,
                'contact_id' => $data['contact_id'],
                'crm_pipeline_id' => $pipeline->id,
                'crm_stage_id' => $stage->id,
                'title' => $data['title'],
                'priority' => $data['priority'],
                'expected_close_date' => $data['expected_close_date'] ?? null,
                'total_value' => 0,
                'status' => CrmDealStatusEnum::OPEN,
            ]);

            $items = $data['items'] ?? [];

            if ($items !== []) {
                $modules = $tenant->hasModule(['products', 'services']);

                foreach (array_values($items) as $index => $item) {
                    $this->createItem($deal, $item, $modules, "items.{$index}.");
                }
            }

            $this->recalculateTotal($deal);

            $this->historyService->record($deal, CrmDealHistoryEventEnum::CREATED, $actor, to: $stage->name);

            return $deal;
        }));
    }

    /**
     * Muda só o título, a prioridade, a data prevista e o contato, numa
     * oportunidade aberta e sem trava.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     */
    public function update(int $id, array $data, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $data) {
            $deal = $this->lockDeal($id);
            $this->ensureEditable($deal);

            $deal->update(Arr::only($data, ['title', 'priority', 'expected_close_date', 'contact_id']));

            return $deal;
        }));
    }

    /**
     * Soft delete da oportunidade, com `deleted` no histórico. O contato não
     * muda (Alternativa X).
     *
     * @throws CrmDealTransitionException com `locked` ou `not_deletable`.
     */
    public function delete(int $id, User $actor, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($id, $actor) {
            $deal = $this->lockDeal($id);

            if ($deal->isLocked()) {
                throw CrmDealTransitionException::locked($deal);
            }

            if (! $deal->isDeletable()) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::NOT_DELETABLE);
            }

            $this->historyService->record($deal, CrmDealHistoryEventEnum::DELETED, $actor);

            $deal->delete();
        }));
    }

    /**
     * Move a oportunidade para uma etapa ativa do mesmo funil. Mover para a
     * mesma etapa não faz nada.
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     * @throws ValidationException em `crm_stage_id`.
     */
    public function moveToStage(int $id, int $stageId, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $stageId, $actor) {
            $deal = $this->lockDeal($id);
            $this->ensureEditable($deal);

            if ((int) $deal->crm_stage_id === $stageId) {
                return $deal;
            }

            $stage = $this->activeStageOf($deal->crm_pipeline_id, $stageId);
            $fromStageName = $deal->stage->name;

            $deal->update(['crm_stage_id' => $stage->id]);
            $deal->setRelation('stage', $stage);

            $this->historyService->record($deal, CrmDealHistoryEventEnum::STAGE_CHANGED, $actor, $fromStageName, $stage->name);

            return $deal;
        }));
    }

    /**
     * Troca a oportunidade de funil, levando-a à primeira etapa ativa do funil
     * novo. Trocar para o mesmo funil não faz nada.
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     * @throws ValidationException em `crm_pipeline_id`.
     */
    public function changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $pipelineId, $actor) {
            $deal = $this->lockDeal($id);
            $this->ensureEditable($deal);

            if ((int) $deal->crm_pipeline_id === $pipelineId) {
                return $deal;
            }

            $pipeline = $this->sharedLockPipeline($pipelineId);

            if (! $pipeline?->is_active) {
                throw ValidationException::withMessages(['crm_pipeline_id' => 'Este funil está desativado.']);
            }

            $stage = $this->firstActiveStage($pipeline->id);
            $fromPipelineName = $deal->pipeline->name;
            $fromStageName = $deal->stage->name;

            $deal->update([
                'crm_pipeline_id' => $pipeline->id,
                'crm_stage_id' => $stage->id,
            ]);
            $deal->setRelation('pipeline', $pipeline)->setRelation('stage', $stage);

            $this->historyService->record($deal, CrmDealHistoryEventEnum::PIPELINE_CHANGED, $actor, $fromPipelineName, $pipeline->name);
            $this->historyService->record($deal, CrmDealHistoryEventEnum::STAGE_CHANGED, $actor, $fromStageName, $stage->name);

            return $deal;
        }));
    }

    /**
     * Transfere a oportunidade para outro dono válido, em qualquer status e
     * com ou sem trava. Transferir para o dono atual não faz nada.
     *
     * @throws ValidationException em `user_id`.
     */
    public function transfer(int $id, int $newOwnerId, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $newOwnerId, $actor) {
            $deal = $this->lockDeal($id);

            if ($deal->user_id === $newOwnerId) {
                return $deal;
            }

            $newOwner = User::eligibleCrmOwners()->whereKey($newOwnerId)->first();

            if ($newOwner === null) {
                throw $this->invalidOwner();
            }

            $fromOwnerName = User::withTrashed()->find($deal->user_id)?->name;

            $deal->update(['user_id' => $newOwner->id]);
            $deal->unsetRelation('owner');

            $this->historyService->record($deal, CrmDealHistoryEventEnum::OWNER_CHANGED, $actor, $fromOwnerName, $newOwner->name);

            return $deal;
        }));
    }

    /**
     * Inclui um item numa oportunidade aberta e sem trava.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     * @throws ValidationException no campo do item.
     */
    public function storeItem(int $dealId, array $data, User $actor, Tenant $tenant): CrmDealItem
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $data, $tenant) {
            $deal = $this->lockDeal($dealId);
            $this->ensureEditable($deal);

            $item = $this->createItem($deal, $data, $tenant->hasModule(['products', 'services']), '');

            $this->recalculateTotal($deal);

            return $item;
        }));
    }

    /**
     * Alteração parcial do item: só `quantity`, `unit_price`, `discount` e,
     * no item livre, `name`. Não confere o módulo nem recarrega o produto ou
     * o serviço: o item mantém a cópia de nome e de preço.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     * @throws ValidationException em `name` ou `discount`.
     */
    public function updateItem(int $dealId, int $itemId, array $data, User $actor, Tenant $tenant): CrmDealItem
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $itemId, $data) {
            $deal = $this->lockDeal($dealId);
            $this->ensureEditable($deal);

            $item = $deal->items()->whereKey($itemId)->firstOrFail();

            $quantity = $this->normalizeQuantity(isset($data['quantity']) ? (string) $data['quantity'] : $item->quantity);
            $unitPrice = isset($data['unit_price']) ? (int) $data['unit_price'] : $item->unit_price;
            $discount = isset($data['discount']) ? (int) $data['discount'] : $item->discount;

            $attributes = [];

            if ($item->item_type === CrmDealItemTypeEnum::CUSTOM && array_key_exists('name', $data)) {
                $name = trim((string) $data['name']);

                if ($name === '') {
                    throw ValidationException::withMessages(['name' => 'Informe o nome do item.']);
                }

                $attributes['name'] = $name;
            }

            $item->update($attributes + [
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'total_price' => $this->lineTotal($quantity, $unitPrice, $discount, 'discount'),
            ]);

            $this->recalculateTotal($deal);

            return $item;
        }));
    }

    /**
     * Remove um item de uma oportunidade aberta e sem trava.
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     */
    public function deleteItem(int $dealId, int $itemId, User $actor, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($dealId, $itemId) {
            $deal = $this->lockDeal($dealId);
            $this->ensureEditable($deal);

            $deal->items()->whereKey($itemId)->firstOrFail()->delete();

            $this->recalculateTotal($deal);
        }));
    }

    /**
     * Regrava o `total_value`: a soma, por item, do bruto da linha
     * ({@see MoneyHelper::lineGross()}) menos o desconto. É o único lugar que
     * grava o `total_value` (fora o seeder de desenvolvimento).
     *
     * Exige contexto de tenant já inicializado e transação aberta por quem
     * chama (P-01), com a oportunidade bloqueada.
     */
    public function recalculateTotal(CrmDeal $deal): void
    {
        $total = $deal->items()
            ->get(['quantity', 'unit_price', 'discount'])
            ->sum(fn (CrmDealItem $item) => MoneyHelper::lineGross($this->normalizeQuantity($item->quantity), $item->unit_price) - $item->discount);

        $deal->update(['total_value' => $total]);
    }

    /**
     * Trava a oportunidade e grava `locked`, com o gatilho. Não confere o
     * status: quem chama decide (o único chamador previsto é a
     * `proposta-no-funil`, numa oportunidade ganha). Não há `unlock`.
     *
     * Exige contexto de tenant já inicializado e transação aberta por quem
     * chama (P-01), e o `$deal` relido com `lockForUpdate`.
     *
     * @throws InvalidArgumentException quando `$reason` passa de 255 caracteres (erro de quem chama).
     * @throws CrmDealTransitionException com `locked` quando a oportunidade já está travada.
     */
    public function lock(CrmDeal $deal, string $reason, ?Model $trigger): void
    {
        if (mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('O motivo da trava passa de 255 caracteres.');
        }

        if ($deal->isLocked()) {
            throw CrmDealTransitionException::locked($deal);
        }

        $deal->update([
            'locked_at' => now(),
            'locked_reason' => $reason,
        ]);

        $this->historyService->record($deal, CrmDealHistoryEventEnum::LOCKED, null, to: $reason, trigger: $trigger);
    }

    /**
     * Relê a oportunidade com bloqueio de linha.
     */
    private function lockDeal(int $id): CrmDeal
    {
        return CrmDeal::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Trava e depois o status, na ordem de "Onde cada regra fica".
     *
     * @throws CrmDealTransitionException com `locked` ou `not_open`.
     */
    private function ensureEditable(CrmDeal $deal): void
    {
        if ($deal->isLocked()) {
            throw CrmDealTransitionException::locked($deal);
        }

        if (! $deal->isOpen()) {
            throw new CrmDealTransitionException(CrmTransitionRefusalEnum::NOT_OPEN);
        }
    }

    /**
     * O dono é o ator, salvo quando outro é informado por quem tem
     * `crm.deal_owners.edit`; nesse caso, ele precisa ser um dono válido.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException em `user_id`.
     */
    private function resolveOwnerId(array $data, User $actor): int
    {
        if (! isset($data['user_id']) || ! $actor->checkPermissionTo('crm.deal_owners.edit')) {
            return $actor->id;
        }

        $ownerId = (int) $data['user_id'];

        if (! User::eligibleCrmOwners()->whereKey($ownerId)->exists()) {
            throw $this->invalidOwner();
        }

        return $ownerId;
    }

    private function invalidOwner(): ValidationException
    {
        return ValidationException::withMessages([
            'user_id' => 'O dono escolhido precisa estar ativo e ter permissão para editar oportunidades.',
        ]);
    }

    /**
     * Etapa ativa do funil, lida com bloqueio compartilhado: espera uma
     * desativação em curso (`CrmPipelineService::toggleStageActive`).
     *
     * @throws ValidationException em `crm_stage_id` quando a etapa é de outro funil ou está inativa.
     */
    private function activeStageOf(int $pipelineId, int $stageId): CrmStage
    {
        $stage = CrmStage::where('crm_pipeline_id', $pipelineId)->active()->whereKey($stageId)->sharedLock()->first();

        if ($stage === null) {
            throw ValidationException::withMessages([
                'crm_stage_id' => 'A etapa não pertence ao funil da oportunidade ou está desativada.',
            ]);
        }

        return $stage;
    }

    /**
     * Primeira etapa ativa (menor `order`) do funil. Todo funil tem ao menos
     * uma (P11). O bloqueio compartilhado espera uma desativação em curso.
     */
    private function firstActiveStage(int $pipelineId): CrmStage
    {
        return CrmStage::where('crm_pipeline_id', $pipelineId)->active()->orderBy('order')->sharedLock()->firstOrFail();
    }

    /**
     * Funil lido com bloqueio compartilhado: espera uma desativação em curso
     * (`CrmPipelineService::togglePipelineActive`) e lê o valor já gravado.
     */
    private function sharedLockPipeline(int $pipelineId): ?CrmPipeline
    {
        return CrmPipeline::whereKey($pipelineId)->sharedLock()->first();
    }

    /**
     * Rotina única de criação de item, usada pelo `store` (prefixo
     * `items.{i}.`) e pelo `storeItem` (prefixo vazio).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $modules  mapa de `Tenant::hasModule(['products', 'services'])`
     *
     * @throws ValidationException no campo do item, com o prefixo.
     */
    private function createItem(CrmDeal $deal, array $data, array $modules, string $prefix): CrmDealItem
    {
        $type = CrmDealItemTypeEnum::from($data['item_type']);
        $productId = null;
        $serviceId = null;

        if ($type === CrmDealItemTypeEnum::CUSTOM) {
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '') {
                throw ValidationException::withMessages([$prefix.'name' => 'Informe o nome do item.']);
            }

            if (! isset($data['unit_price'])) {
                throw ValidationException::withMessages([$prefix.'unit_price' => 'Informe o preço do item.']);
            }

            $unitPrice = (int) $data['unit_price'];
        } else {
            $isProduct = $type === CrmDealItemTypeEnum::PRODUCT;

            if (! ($modules[$isProduct ? 'products' : 'services'] ?? false)) {
                throw ValidationException::withMessages([$prefix.'item_type' => 'Este tipo de item não está disponível no seu plano.']);
            }

            $field = $isProduct ? 'product_id' : 'service_id';
            $catalogItem = isset($data[$field])
                ? ($isProduct ? Product::withTrashed()->find($data[$field]) : Service::withTrashed()->find($data[$field]))
                : null;

            if ($catalogItem === null || ! $catalogItem->isAvailable()) {
                throw ValidationException::withMessages([$prefix.$field => 'Este produto ou serviço está inativo ou foi excluído.']);
            }

            $name = $catalogItem->name;

            if (isset($data['unit_price'])) {
                $unitPrice = (int) $data['unit_price'];
            } else {
                $unitPrice = (int) $catalogItem->sell_value;

                if ($unitPrice > self::MAX_ITEM_CENTS) {
                    throw ValidationException::withMessages([$prefix.'unit_price' => 'O preço deste item passa do limite de R$ 1.000.000,00.']);
                }
            }

            $productId = $isProduct ? $catalogItem->id : null;
            $serviceId = $isProduct ? null : $catalogItem->id;
        }

        $quantity = $this->normalizeQuantity((string) $data['quantity']);
        $discount = (int) ($data['discount'] ?? 0);

        return $deal->items()->create([
            'item_type' => $type,
            'product_id' => $productId,
            'service_id' => $serviceId,
            'name' => $name,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'discount' => $discount,
            'total_price' => $this->lineTotal($quantity, $unitPrice, $discount, $prefix.'discount'),
        ]);
    }

    /**
     * Total da linha: bruto menos desconto, que não pode passar do bruto.
     *
     * @throws ValidationException em `$discountKey`.
     */
    private function lineTotal(string $quantity, int $unitPrice, int $discount, string $discountKey): int
    {
        $gross = MoneyHelper::lineGross($quantity, $unitPrice);

        if ($discount > $gross) {
            throw ValidationException::withMessages([$discountKey => 'O desconto não pode ser maior que o valor do item.']);
        }

        return $gross - $discount;
    }

    /**
     * Quantidade como string com duas casas, exata para valores com até duas
     * casas (o request entrega número, e o cast `decimal:2` entrega string).
     */
    private function normalizeQuantity(string $quantity): string
    {
        return number_format((float) $quantity, 2, '.', '');
    }
}
