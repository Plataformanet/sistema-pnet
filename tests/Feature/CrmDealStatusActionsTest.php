<?php

use App\Actions\Crm\LoseCrmDealAction;
use App\Actions\Crm\ReopenCrmDealAction;
use App\Actions\Crm\WinCrmDealAction;
use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmHistorySourceEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Proposal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmActivityService;
use App\Services\CrmDealService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->win = app(WinCrmDealAction::class);
    $this->lose = app(LoseCrmDealAction::class);
    $this->reopen = app(ReopenCrmDealAction::class);
    $this->deals = app(CrmDealService::class);
});

afterEach(function () {
    // Os casos criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Usuário do tenant com as permissões diretas informadas.
 *
 * @param  array<int, string>  $permissions
 */
function crmStatusUser(Tenant $tenant, array $permissions = ['crm.deals.edit']): User
{
    return $tenant->run(function () use ($permissions) {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    });
}

/**
 * Código da recusa de estado lançada pela chamada (nulo se não lançar).
 */
function crmStatusRefusal(callable $callback): ?CrmTransitionRefusalEnum
{
    try {
        $callback();
    } catch (CrmDealTransitionException $e) {
        return $e->refusal;
    }

    return null;
}

function crmStatusDefaultStage(string $name): CrmStage
{
    return CrmStage::where('crm_pipeline_id', CrmPipeline::where('code', 'default')->value('id'))->where('name', $name)->firstOrFail();
}

function crmStatusReason(string $code): CrmLossReason
{
    return CrmLossReason::where('code', $code)->firstOrFail();
}

function crmStatusIso(?DateTimeInterface $date): string
{
    return Carbon::instance($date)->utc()->toIso8601ZuluString();
}

test('J2: mover de etapa, ganhar, recusar edição e reabrir', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $negotiation = crmStatusDefaultStage('Negociação');

        $this->deals->moveToStage($deal->id, $negotiation->id, $seller, $this->tenant);
        $this->win->handle($deal->id, $seller, $this->tenant);

        $deal->refresh();
        $wonAt = crmStatusIso($deal->won_at);
        $histories = $deal->histories()->orderBy('id')->get();

        expect($deal->status)->toBe(CrmDealStatusEnum::WON)
            ->and($deal->won_at)->not->toBeNull()
            ->and($deal->crm_stage_id)->toBe($negotiation->id)
            ->and($histories->pluck('event')->all())->toBe([CrmDealHistoryEventEnum::STAGE_CHANGED, CrmDealHistoryEventEnum::WON])
            ->and([$histories[0]->from_value, $histories[0]->to_value])->toBe(['Prospecção', 'Negociação'])
            ->and($histories[1]->to_value)->toBe($wonAt)
            ->and($histories[1]->to_value)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/');

        expect(crmStatusRefusal(fn () => $this->deals->storeItem($deal->id, ['item_type' => 'custom', 'name' => 'A', 'quantity' => 1, 'unit_price' => 100], $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::NOT_OPEN)
            ->and(crmStatusRefusal(fn () => $this->deals->moveToStage($deal->id, crmStatusDefaultStage('Prospecção')->id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::NOT_OPEN);

        $this->reopen->handle($deal->id, $seller, $this->tenant);

        $deal->refresh();
        $reopened = $deal->histories()->orderByDesc('id')->first();

        expect($deal->status)->toBe(CrmDealStatusEnum::OPEN)
            ->and($deal->won_at)->toBeNull()
            ->and($deal->crm_stage_id)->toBe($negotiation->id)
            ->and($reopened->event)->toBe(CrmDealHistoryEventEnum::REOPENED)
            ->and($reopened->from_value)->toBe('won|'.$wonAt)
            ->and($reopened->to_value)->toBe('open');
    });
});

test('J3: perder com motivo e nota e reabrir; sem motivo ou com motivo de sistema, a Action recusa', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $stageId = $deal->crm_stage_id;

        expect(crmStatusRefusal(fn () => $this->lose->handle($deal->id, null, null, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::REASON_REQUIRED)
            ->and(crmStatusRefusal(fn () => $this->lose->handle($deal->id, crmStatusReason('proposal_canceled')->id, null, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::SYSTEM_REASON)
            ->and($deal->histories()->count())->toBe(0);

        $price = crmStatusReason('price');
        $this->lose->handle($deal->id, $price->id, 'Cliente achou caro', $seller, $this->tenant);

        $deal->refresh();
        $lost = $deal->histories()->sole();

        expect($deal->status)->toBe(CrmDealStatusEnum::LOST)
            ->and($deal->lost_at)->not->toBeNull()
            ->and($deal->crm_loss_reason_id)->toBe($price->id)
            ->and($deal->lost_note)->toBe('Cliente achou caro')
            ->and($lost->event)->toBe(CrmDealHistoryEventEnum::LOST)
            ->and($lost->loss_reason_code)->toBe('price')
            ->and($lost->loss_reason_name)->toBe('Preço')
            ->and($lost->to_value)->toBe(crmStatusIso($deal->lost_at));

        $this->reopen->handle($deal->id, $seller, $this->tenant);

        $deal->refresh();

        expect($deal->status)->toBe(CrmDealStatusEnum::OPEN)
            ->and($deal->crm_stage_id)->toBe($stageId)
            ->and($deal->crm_loss_reason_id)->toBeNull()
            ->and($deal->lost_note)->toBeNull()
            ->and($deal->lost_at)->toBeNull();
    });
});

test('J4: travada recusa edição, movimento, exclusão e reabertura; aceita atividade, transferência e perda pelo sistema', function () {
    $seller = crmStatusUser($this->tenant);
    $manager = crmStatusUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.edit', 'crm.deal_owners.edit']);
    $otherSeller = crmStatusUser($this->tenant);
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($seller, $manager, $otherSeller, $proposal) {
        $deal = CrmDeal::factory()->won()->create(['user_id' => $seller->id]);

        DB::transaction(fn () => $this->deals->lock(
            CrmDeal::whereKey($deal->id)->lockForUpdate()->firstOrFail(), 'Gerenciada pela proposta nº 00012', $proposal,
        ));

        $refusals = [
            fn () => $this->deals->update($deal->id, ['title' => 'Novo'], $seller, $this->tenant),
            fn () => $this->deals->moveToStage($deal->id, crmStatusDefaultStage('Negociação')->id, $seller, $this->tenant),
            fn () => $this->deals->delete($deal->id, $seller, $this->tenant),
            fn () => $this->reopen->handle($deal->id, $seller, $this->tenant),
        ];

        foreach ($refusals as $call) {
            expect(crmStatusRefusal($call))->toBe(CrmTransitionRefusalEnum::LOCKED);
        }

        try {
            $this->reopen->handle($deal->id, $seller, $this->tenant);
            $this->fail('A reabertura deveria ser recusada.');
        } catch (CrmDealTransitionException $e) {
            expect($e->getMessage())->toBe('Esta oportunidade está travada: Gerenciada pela proposta nº 00012.');
        }

        app(CrmActivityService::class)->store($deal->id, ['type' => 'call', 'description' => 'Ligação de retorno'], $seller, $this->tenant);
        $this->deals->transfer($deal->id, $otherSeller->id, $manager, $this->tenant);

        expect($deal->activities()->count())->toBe(1)
            ->and($deal->fresh()->user_id)->toBe($otherSeller->id);

        $this->lose->handleBySystem($deal->id, 'proposal_canceled', $proposal, $this->tenant);

        $deal->refresh();
        $lost = $deal->histories()->where('event', CrmDealHistoryEventEnum::LOST)->sole();

        expect($deal->status)->toBe(CrmDealStatusEnum::LOST)
            ->and($deal->isLocked())->toBeTrue()
            ->and($lost->source)->toBe(CrmHistorySourceEnum::SYSTEM)
            ->and($lost->user_id)->toBeNull()
            ->and($lost->trigger_type)->toBe((new Proposal)->getMorphClass())
            ->and($lost->trigger_id)->toBe($proposal->id);

        try {
            $this->reopen->handle($deal->id, $seller, $this->tenant);
            $this->fail('A reabertura deveria ser recusada.');
        } catch (CrmDealTransitionException $e) {
            expect($e->refusal)->toBe(CrmTransitionRefusalEnum::NOT_REOPENABLE)
                ->and($e->getMessage())->toBe('Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade.');
        }
    });
});

test('a segunda chamada de Ganho recusa already_closed e grava um só won', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);

        $this->win->handle($deal->id, $seller, $this->tenant);

        expect(crmStatusRefusal(fn () => $this->win->handle($deal->id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::ALREADY_CLOSED)
            ->and($deal->histories()->where('event', CrmDealHistoryEventEnum::WON)->count())->toBe(1);
    });
});

test('perder sem motivo, com motivo de sistema ou com motivo desativado é recusado pela Action', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $inactive = CrmLossReason::factory()->create(['is_active' => false]);

        expect(crmStatusRefusal(fn () => $this->lose->handle($deal->id, null, null, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::REASON_REQUIRED)
            ->and(crmStatusRefusal(fn () => $this->lose->handle($deal->id, crmStatusReason('proposal_deleted')->id, null, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::SYSTEM_REASON)
            ->and(crmStatusRefusal(fn () => $this->lose->handle($deal->id, $inactive->id, null, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::INACTIVE_REASON)
            ->and($deal->fresh()->status)->toBe(CrmDealStatusEnum::OPEN);
    });
});

test('handleBySystem numa ganha travada perde, mantém a trava, grava source system e zera o won_at', function () {
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($proposal) {
        $deal = CrmDeal::factory()->won()->locked()->create();

        $this->lose->handleBySystem($deal->id, 'proposal_canceled', $proposal, $this->tenant);

        $deal->refresh();
        $lost = $deal->histories()->sole();

        // O `won_this_month` das métricas (Fase 4) soma só `status = won` com
        // `won_at` no mês: a oportunidade sai dele por ficar perdida e sem won_at.
        expect($deal->status)->toBe(CrmDealStatusEnum::LOST)
            ->and($deal->won_at)->toBeNull()
            ->and($deal->lost_at)->not->toBeNull()
            ->and($deal->isLocked())->toBeTrue()
            ->and(CrmDeal::whereKey($deal->id)->where('status', CrmDealStatusEnum::WON)->whereNotNull('won_at')->exists())->toBeFalse()
            ->and($lost->source)->toBe(CrmHistorySourceEnum::SYSTEM)
            ->and($lost->user_id)->toBeNull()
            ->and($lost->loss_reason_code)->toBe('proposal_canceled')
            ->and($lost->trigger_type)->toBe((new Proposal)->getMorphClass())
            ->and($lost->trigger_id)->toBe($proposal->id);
    });
});

test('handleBySystem com código inexistente ou que não é de sistema lança InvalidArgumentException', function () {
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($proposal) {
        $deal = CrmDeal::factory()->won()->create();

        expect(fn () => $this->lose->handleBySystem($deal->id, 'inexistente', $proposal, $this->tenant))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => $this->lose->handleBySystem($deal->id, 'price', $proposal, $this->tenant))
            ->toThrow(InvalidArgumentException::class);

        expect($deal->fresh()->status)->toBe(CrmDealStatusEnum::WON);
    });
});

test('handleBySystem chamado de novo com proposal_deleted não muda nada e não lança exceção', function () {
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($proposal) {
        $deal = CrmDeal::factory()->won()->locked()->create();

        $this->lose->handleBySystem($deal->id, 'proposal_canceled', $proposal, $this->tenant);
        $before = $deal->fresh()->toArray();

        $this->lose->handleBySystem($deal->id, 'proposal_deleted', $proposal, $this->tenant);

        expect($deal->fresh()->toArray())->toBe($before)
            ->and($deal->histories()->count())->toBe(1)
            ->and($deal->fresh()->lossReason->code)->toBe('proposal_canceled');
    });
});

test('handleBySystem numa aberta recusa not_won', function () {
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($proposal) {
        $deal = CrmDeal::factory()->create();

        expect(crmStatusRefusal(fn () => $this->lose->handleBySystem($deal->id, 'proposal_canceled', $proposal, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::NOT_WON);
    });
});

test('reabrir uma perdida pelo sistema e travada recusa not_reopenable', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->locked()->create([
            'user_id' => $seller->id,
            'status' => CrmDealStatusEnum::LOST,
            'lost_at' => now(),
            'crm_loss_reason_id' => crmStatusReason('proposal_canceled')->id,
        ]);

        expect(crmStatusRefusal(fn () => $this->reopen->handle($deal->id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::NOT_REOPENABLE);
    });
});

test('reabrir zera o won_at e guarda won|<ISO-8601> em from_value', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->won()->create(['user_id' => $seller->id, 'won_at' => '2026-12-09 14:30:00']);

        $this->reopen->handle($deal->id, $seller, $this->tenant);

        expect($deal->fresh()->won_at)->toBeNull()
            ->and($deal->histories()->sole()->from_value)->toBe('won|2026-12-09T14:30:00Z');
    });
});

test('reabrir com a etapa desativada leva à primeira ativa com stage_changed; com o funil desativado recusa inactive_pipeline', function () {
    $seller = crmStatusUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $negotiation = crmStatusDefaultStage('Negociação');
        $deal = CrmDeal::factory()->won()->create(['user_id' => $seller->id, 'crm_stage_id' => $negotiation->id]);
        $negotiation->update(['is_active' => false]);

        $this->reopen->handle($deal->id, $seller, $this->tenant);

        $deal->refresh();
        $histories = $deal->histories()->orderBy('id')->get();

        expect($deal->crm_stage_id)->toBe(crmStatusDefaultStage('Prospecção')->id)
            ->and($histories->pluck('event')->all())->toBe([CrmDealHistoryEventEnum::REOPENED, CrmDealHistoryEventEnum::STAGE_CHANGED])
            ->and([$histories[1]->from_value, $histories[1]->to_value])->toBe(['Negociação', 'Prospecção']);

        $pipeline = CrmPipeline::factory()->create();
        CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id]);
        $inPipeline = CrmDeal::factory()->inPipeline($pipeline)->won()->create(['user_id' => $seller->id]);
        $pipeline->update(['is_active' => false]);

        expect(crmStatusRefusal(fn () => $this->reopen->handle($inPipeline->id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::INACTIVE_PIPELINE);
    });
});

test('a Action funciona dentro do run e da transação de quem chama, e o rollback externo desfaz o Ganho', function () {
    $seller = crmStatusUser($this->tenant);

    $deal = $this->tenant->run(fn () => CrmDeal::factory()->create(['user_id' => $seller->id]));

    // A falha de quem chama desfaz a transação inteira, inclusive o Ganho.
    expect(fn () => $this->tenant->run(fn () => DB::transaction(function () use ($deal, $seller) {
        $this->win->handle($deal->id, $seller, $this->tenant);

        expect(CrmDeal::find($deal->id)->status)->toBe(CrmDealStatusEnum::WON);

        throw new RuntimeException('rollback externo');
    })))->toThrow(RuntimeException::class, 'rollback externo');

    $this->tenant->run(function () use ($deal) {
        expect($deal->fresh()->status)->toBe(CrmDealStatusEnum::OPEN)
            ->and($deal->histories()->count())->toBe(0);
    });
});
