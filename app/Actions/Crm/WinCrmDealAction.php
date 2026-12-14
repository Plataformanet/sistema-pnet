<?php

namespace App\Actions\Crm;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\CrmDeal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealHistoryService;
use Illuminate\Support\Facades\DB;

/**
 * Marca a oportunidade como ganha (decisão 7). É o gancho da
 * `proposta-no-funil` (P10): funciona também dentro do `run` e da transação
 * de quem chama (o `DB::transaction` aninhado vira um savepoint).
 */
class WinCrmDealAction
{
    public function __construct(protected CrmDealHistoryService $historyService) {}

    /**
     * @throws CrmDealTransitionException com `locked` ou `already_closed`.
     */
    public function handle(int $dealId, User $actor, Tenant $tenant): CrmDeal
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $actor) {
            $deal = CrmDeal::whereKey($dealId)->lockForUpdate()->firstOrFail();

            if ($deal->isLocked()) {
                throw CrmDealTransitionException::locked($deal);
            }

            if (! $deal->isOpen()) {
                throw new CrmDealTransitionException(CrmTransitionRefusalEnum::ALREADY_CLOSED);
            }

            $wonAt = now();

            $deal->update([
                'status' => CrmDealStatusEnum::WON,
                'won_at' => $wonAt,
            ]);

            $this->historyService->record($deal, CrmDealHistoryEventEnum::WON, $actor, to: $wonAt->copy()->utc()->toIso8601ZuluString());

            return $deal;
        }));
    }
}
