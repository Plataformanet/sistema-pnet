<?php

namespace App\Services;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmHistorySourceEnum;
use App\Models\CrmDeal;
use App\Models\CrmDealHistory;
use App\Models\CrmLossReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Histórico da oportunidade do CRM (P21). Os valores guardam o nome da época
 * (etapa, funil, dono, motivo), para o histórico continuar legível depois de
 * uma renomeação ou exclusão.
 */
class CrmDealHistoryService
{
    /**
     * Grava uma entrada do histórico. Sem `$actor`, a origem é o sistema. O
     * gatilho, quando houver, é gravado pelo `getMorphClass()` e pelo ID do
     * registro. Na troca de funil, quem chama grava `pipeline_changed` e depois
     * `stage_changed`.
     *
     * Exige contexto de tenant já inicializado e transação aberta por quem
     * chama (P-01).
     */
    public function record(
        CrmDeal $deal,
        CrmDealHistoryEventEnum $event,
        ?User $actor,
        ?string $from = null,
        ?string $to = null,
        ?CrmLossReason $reason = null,
        ?Model $trigger = null,
    ): CrmDealHistory {
        return $deal->histories()->create([
            'event' => $event,
            'source' => $actor === null ? CrmHistorySourceEnum::SYSTEM : CrmHistorySourceEnum::USER,
            'user_id' => $actor?->id,
            'from_value' => $from,
            'to_value' => $to,
            'loss_reason_code' => $reason?->code,
            'loss_reason_name' => $reason?->name,
            'trigger_type' => $trigger?->getMorphClass(),
            'trigger_id' => $trigger?->getKey(),
        ]);
    }
}
