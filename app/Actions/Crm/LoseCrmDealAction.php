<?php

namespace App\Actions\Crm;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealHistoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Marca a oportunidade como perdida (decisão 7): pelo usuário, com um motivo
 * ativo e não de sistema, ou pelo sistema, com um motivo de sistema, a partir
 * da `proposta-no-funil` (R4, P10).
 */
class LoseCrmDealAction
{
    public function __construct(protected CrmDealHistoryService $historyService) {}

    /**
     * Perda pelo usuário. O request já exige um motivo ativo e não de sistema;
     * as três checagens se repetem aqui como guarda para quem chama fora da
     * rota.
     *
     * @throws CrmDealTransitionException com `locked`, `already_closed`, `reason_required`, `system_reason` ou `inactive_reason`.
     */
    public function handle(int $dealId, ?int $lossReasonId, ?string $note, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $lossReasonId, $note, $actor) {
            $deal = CrmDeal::whereKey($dealId)->lockForUpdate()->firstOrFail();

            if ($deal->isLocked()) {
                throw CrmDealTransitionException::locked($deal);
            }

            if (! $deal->isOpen()) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::ALREADY_CLOSED);
            }

            $reason = $lossReasonId === null ? null : CrmLossReason::find($lossReasonId);

            if ($reason === null) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::REASON_REQUIRED);
            }

            if ($reason->is_system) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::SYSTEM_REASON);
            }

            if (! $reason->is_active) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::INACTIVE_REASON);
            }

            return $this->markLost($deal, $reason, $note, $actor, null);
        }));
    }

    /**
     * Perda pelo sistema, para a `proposta-no-funil`. Não confere a trava, que
     * fica mantida. Numa oportunidade ganha, perde e zera o `won_at` (o valor
     * anterior fica no evento `won` do histórico). Numa já perdida com motivo
     * de sistema, devolve a oportunidade sem mudar nada e sem lançar exceção,
     * para não desfazer a transação de quem chama.
     *
     * @throws InvalidArgumentException quando o código não existe no tenant ou não é de sistema (erro de quem chama).
     * @throws CrmDealTransitionException com `not_won` (aberta) ou `already_closed` (perdida pelo usuário).
     */
    public function handleBySystem(int $dealId, string $systemCode, Model $trigger, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $systemCode, $trigger) {
            $reason = CrmLossReason::where('code', $systemCode)->first();

            if ($reason === null || ! $reason->is_system) {
                throw new InvalidArgumentException("O código [{$systemCode}] não é um motivo de perda de sistema.");
            }

            $deal = CrmDeal::whereKey($dealId)->lockForUpdate()->firstOrFail();

            if ($deal->status === CrmDealStatusEnum::OPEN) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::NOT_WON);
            }

            if ($deal->status === CrmDealStatusEnum::LOST) {
                if ($deal->lossReason?->is_system) {
                    return $deal;
                }

                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::ALREADY_CLOSED);
            }

            return $this->markLost($deal, $reason, null, null, $trigger);
        }));
    }

    private function markLost(CrmDeal $deal, CrmLossReason $reason, ?string $note, ?User $actor, ?Model $trigger): CrmDeal
    {
        $lostAt = now();

        $deal->update([
            'status' => CrmDealStatusEnum::LOST,
            'won_at' => null,
            'lost_at' => $lostAt,
            'crm_loss_reason_id' => $reason->id,
            'lost_note' => $note,
        ]);

        $this->historyService->record(
            $deal,
            CrmDealHistoryEventEnum::LOST,
            $actor,
            to: $lostAt->copy()->utc()->toIso8601ZuluString(),
            reason: $reason,
            trigger: $trigger,
        );

        return $deal;
    }
}
