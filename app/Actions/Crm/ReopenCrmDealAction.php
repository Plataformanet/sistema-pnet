<?php

namespace App\Actions\Crm;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealHistoryService;
use Illuminate\Support\Facades\DB;

/**
 * Reabre uma oportunidade ganha ou perdida (decisão 5). Uma oportunidade
 * perdida pelo sistema não pode ser reaberta (R4).
 */
class ReopenCrmDealAction
{
    public function __construct(protected CrmDealHistoryService $historyService) {}

    /**
     * Recusa na ordem `not_reopenable`, `locked`, `not_closed` e
     * `inactive_pipeline`. Guarda o status e a data anteriores no histórico e,
     * com a etapa desativada, leva a oportunidade à primeira etapa ativa do
     * funil (`stage_changed` depois de `reopened`).
     *
     * @throws CrmDealTransitionException
     */
    public function handle(int $dealId, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $actor) {
            $deal = CrmDeal::whereKey($dealId)->lockForUpdate()->firstOrFail();

            if ($deal->status === CrmDealStatusEnum::LOST && $deal->lossReason?->is_system) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::NOT_REOPENABLE);
            }

            if ($deal->isLocked()) {
                throw CrmDealTransitionException::locked($deal);
            }

            if ($deal->isOpen()) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::NOT_CLOSED);
            }

            // Bloqueio compartilhado: espera uma desativação em curso do funil ou da etapa.
            $pipeline = CrmPipeline::whereKey($deal->crm_pipeline_id)->sharedLock()->firstOrFail();

            if (! $pipeline->is_active) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::INACTIVE_PIPELINE);
            }

            $closedAt = $deal->status === CrmDealStatusEnum::WON ? $deal->won_at : $deal->lost_at;
            $fromValue = $deal->status->value.'|'.$closedAt?->copy()->utc()->toIso8601ZuluString();

            $deal->update([
                'status' => CrmDealStatusEnum::OPEN,
                'won_at' => null,
                'lost_at' => null,
                'crm_loss_reason_id' => null,
                'lost_note' => null,
            ]);

            $this->historyService->record($deal, CrmDealHistoryEventEnum::REOPENED, $actor, $fromValue, CrmDealStatusEnum::OPEN->value);

            $currentStage = CrmStage::whereKey($deal->crm_stage_id)->sharedLock()->firstOrFail();

            if (! $currentStage->is_active) {
                $firstActiveStage = CrmStage::where('crm_pipeline_id', $deal->crm_pipeline_id)->active()->orderBy('order')->sharedLock()->firstOrFail();

                $deal->update(['crm_stage_id' => $firstActiveStage->id]);
                $deal->setRelation('stage', $firstActiveStage);

                $this->historyService->record($deal, CrmDealHistoryEventEnum::STAGE_CHANGED, $actor, $currentStage->name, $firstActiveStage->name);
            }

            return $deal;
        }));
    }
}
