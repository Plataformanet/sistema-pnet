<?php

use App\Actions\Crm\LoseCrmDealAction;
use App\Actions\Crm\WinCrmDealAction;
use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealItemTypeEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmHistorySourceEnum;
use App\Models\Contact;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\CrmDealHistory;
use App\Models\CrmDealItem;
use App\Models\CrmLossReason;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealQueryService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->query = app(CrmDealQueryService::class);
});

afterEach(function () {
    // Os casos criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Chaves do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, sem `items`
 * nem `activities` (P3).
 *
 * @return array<int, string>
 */
function crmQueryTsDealKeys(): array
{
    return [
        'id', 'title', 'contact_id', 'contact_name', 'contact_phone', 'user_id', 'user_name',
        'crm_pipeline_id', 'crm_stage_id', 'total_value', 'status', 'priority',
        'expected_close_date', 'created_at',
    ];
}

/**
 * Chaves que o contrato acrescenta a cada oportunidade do quadro e da lista.
 *
 * @return array<int, string>
 */
function crmQueryBoardExtraKeys(): array
{
    return ['priority_label', 'user_is_active', 'is_locked', 'locked_reason', 'items_count', 'activities_count'];
}

/**
 * Usuário do tenant com as permissões diretas informadas.
 *
 * @param  array<int, string>  $permissions
 */
function crmQueryUser(Tenant $tenant, array $permissions = []): User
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

function crmQueryDefaultPipeline(): CrmPipeline
{
    return CrmPipeline::where('code', 'default')->firstOrFail();
}

/**
 * Funil novo e ativo, com uma etapa ativa.
 */
function crmQueryPipelineWithStage(): CrmPipeline
{
    $pipeline = CrmPipeline::factory()->create();
    CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id]);

    return $pipeline;
}

function crmQuerySystemReason(): CrmLossReason
{
    return CrmLossReason::where('code', 'proposal_canceled')->firstOrFail();
}

test('as chaves de cada oportunidade do quadro e da lista cobrem o tipo TS e os campos novos', function () {
    $user = crmQueryUser($this->tenant);

    $this->tenant->run(fn () => CrmDeal::factory()->create(['user_id' => $user->id]));

    $boardDeal = $this->query->board($user, null, $this->tenant)['deals'][0];
    $listDeal = $this->query->list($user, [], $this->tenant)['deals']->items()[0];

    expect(array_keys($boardDeal))->toContain(...crmQueryTsDealKeys(), ...crmQueryBoardExtraKeys())
        ->and($boardDeal)->not->toHaveKeys(['items', 'activities'])
        ->and(array_keys($listDeal))->toContain(
            ...crmQueryTsDealKeys(),
            ...crmQueryBoardExtraKeys(),
            ...['stage_name', 'pipeline_name', 'won_at', 'lost_at', 'loss_reason_name'],
        )
        ->and($listDeal)->not->toHaveKeys(['items', 'activities']);
});

test('o detail traz itens, atividades e histórico com as chaves do contrato', function () {
    $user = crmQueryUser($this->tenant);

    $dealId = $this->tenant->run(function () use ($user) {
        $deal = CrmDeal::factory()->create(['user_id' => $user->id]);
        CrmDealItem::factory()->create(['crm_deal_id' => $deal->id, 'item_type' => CrmDealItemTypeEnum::CUSTOM, 'quantity' => '2.50']);
        CrmActivity::factory()->create(['crm_deal_id' => $deal->id, 'user_id' => $user->id]);
        CrmDealHistory::create([
            'crm_deal_id' => $deal->id,
            'event' => CrmDealHistoryEventEnum::CREATED,
            'source' => CrmHistorySourceEnum::USER,
            'user_id' => $user->id,
            'to_value' => 'Prospecção',
        ]);

        return $deal->id;
    });

    $detail = $this->query->detail($user, $dealId, $this->tenant);

    // TS: `item_id` vira `product_id` e `service_id`.
    $tsItemKeys = ['id', 'item_type', 'name', 'unit_price', 'quantity', 'discount', 'total_price'];
    // TS + `type_label`, `due_date`, `completed_at` e `user_id`.
    $tsActivityKeys = ['id', 'type', 'description', 'user_name', 'created_at'];

    expect(array_keys($detail['items'][0]))->toEqualCanonicalizing([...$tsItemKeys, 'product_id', 'service_id'])
        ->and($detail['items'][0]['quantity'])->toBe(2.5)
        ->and(array_keys($detail['activities'][0]))->toEqualCanonicalizing([...$tsActivityKeys, 'type_label', 'due_date', 'completed_at', 'user_id'])
        ->and(array_keys($detail['histories'][0]))->toEqualCanonicalizing([
            'event', 'source', 'user_name', 'from_value', 'to_value', 'loss_reason_name', 'created_at',
        ])
        ->and($detail['histories'][0]['user_name'])->toBe($user->name);
});

test('no histórico, user_name é nulo só quando a origem é o sistema', function () {
    $user = crmQueryUser($this->tenant);
    $proposal = createProposal($this->tenant);

    $dealId = $this->tenant->run(fn () => CrmDeal::factory()->create(['user_id' => $user->id])->id);

    app(WinCrmDealAction::class)->handle($dealId, $user, $this->tenant);
    app(LoseCrmDealAction::class)->handleBySystem($dealId, 'proposal_canceled', $proposal, $this->tenant);

    $histories = collect($this->query->detail($user, $dealId, $this->tenant)['histories']);

    expect($histories->pluck('event')->all())->toBe(['won', 'lost'])
        ->and($histories->firstWhere('source', 'user')['user_name'])->toBe($user->name)
        ->and($histories->firstWhere('source', 'system')['user_name'])->toBeNull()
        ->and($histories->firstWhere('source', 'system')['loss_reason_name'])->toBe('Proposta cancelada');
});

test('o quadro traz só as abertas do funil, da mais recente para a mais antiga, e só funis e etapas ativos', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    [$older, $newer, $inactivePipeline, $inactiveStage] = $this->tenant->run(function () {
        $default = crmQueryDefaultPipeline();
        $inactivePipeline = CrmPipeline::factory()->create(['is_active' => false]);
        $inactiveStage = CrmStage::factory()->create(['crm_pipeline_id' => $default->id, 'is_active' => false]);
        $other = crmQueryPipelineWithStage();

        $older = CrmDeal::factory()->create(['created_at' => now()->subDays(2)]);
        $newer = CrmDeal::factory()->create(['created_at' => now()->subDay()]);
        CrmDeal::factory()->won()->create();
        CrmDeal::factory()->lost()->create();
        CrmDeal::factory()->inPipeline($other)->create();

        return [$older, $newer, $inactivePipeline, $inactiveStage];
    });

    $board = $this->query->board($user, null, $this->tenant);

    $pipelineIds = array_column($board['pipelines'], 'id');
    $stageIds = array_column($board['stages'], 'id');

    expect(array_column($board['deals'], 'id'))->toBe([$newer->id, $older->id])
        ->and($board['pipelines'][0]['is_default'])->toBeTrue()
        ->and($pipelineIds)->not->toContain($inactivePipeline->id)
        ->and($stageIds)->not->toContain($inactiveStage->id)
        ->and(array_column($board['stages'], 'name'))->toBe(['Prospecção', 'Qualificação', 'Orçamento enviado', 'Negociação']);
});

test('sem pipeline_id, o quadro usa o funil padrão; com um funil ativo, usa ele', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    [$default, $other, $otherDeal] = $this->tenant->run(function () {
        $other = crmQueryPipelineWithStage();

        return [crmQueryDefaultPipeline(), $other, CrmDeal::factory()->inPipeline($other)->create()];
    });

    $defaultBoard = $this->query->board($user, null, $this->tenant);
    $otherBoard = $this->query->board($user, $other->id, $this->tenant);

    expect(array_unique(array_column($defaultBoard['stages'], 'crm_pipeline_id')))->toBe([$default->id])
        ->and(array_unique(array_column($otherBoard['stages'], 'crm_pipeline_id')))->toBe([$other->id])
        ->and(array_column($otherBoard['deals'], 'id'))->toBe([$otherDeal->id]);
});

test('o quadro e as métricas com um funil desativado ou inexistente lançam ModelNotFoundException', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    $inactiveId = $this->tenant->run(fn () => CrmPipeline::factory()->create(['is_active' => false])->id);
    $missingId = $inactiveId + 1000;

    foreach ([$inactiveId, $missingId] as $pipelineId) {
        expect(fn () => $this->query->board($user, $pipelineId, $this->tenant))->toThrow(ModelNotFoundException::class)
            ->and(fn () => $this->query->metrics($user, $pipelineId, $this->tenant))->toThrow(ModelNotFoundException::class);
    }
});

test('a lista com um funil desativado traz as fechadas dele, com etapas e métricas do padrão', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    [$pipeline, $won, $lost] = $this->tenant->run(function () {
        $pipeline = crmQueryPipelineWithStage();
        $won = CrmDeal::factory()->inPipeline($pipeline)->won()->create();
        $lost = CrmDeal::factory()->inPipeline($pipeline)->lost()->create();
        CrmDeal::factory()->won()->create();
        $pipeline->update(['is_active' => false]);

        return [$pipeline, $won, $lost];
    });

    $defaultId = $this->tenant->run(fn () => crmQueryDefaultPipeline()->id);
    $defaultMetrics = $this->query->metrics($user, $defaultId, $this->tenant);

    $wonList = $this->query->list($user, ['pipeline_id' => $pipeline->id, 'status' => 'won'], $this->tenant);
    $lostList = $this->query->list($user, ['pipeline_id' => $pipeline->id, 'status' => 'lost'], $this->tenant);
    $openList = $this->query->list($user, ['pipeline_id' => $pipeline->id], $this->tenant);

    expect(collect($wonList['deals']->items())->pluck('id')->all())->toBe([$won->id])
        ->and(collect($lostList['deals']->items())->pluck('id')->all())->toBe([$lost->id])
        ->and(array_unique(array_column($wonList['stages'], 'crm_pipeline_id')))->toBe([$defaultId])
        ->and($wonList['metrics'])->toBe($defaultMetrics)
        ->and($wonList['deals']->items()[0]['pipeline_name'])->toBe($pipeline->name)
        ->and($openList['deals']->total())->toBe(0);
});

test('a lista com um funil inexistente lança ModelNotFoundException', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    expect(fn () => $this->query->list($user, ['pipeline_id' => 999999], $this->tenant))->toThrow(ModelNotFoundException::class);
});

test('a lista sem filtro traz etapas e métricas do padrão, as abertas de todos os funis e pagina 25 mantendo a query string', function () {
    $user = crmQueryUser($this->tenant);

    $defaultId = $this->tenant->run(function () use ($user) {
        $other = crmQueryPipelineWithStage();
        $contact = Contact::factory()->create();

        CrmDeal::factory()->count(25)->create(['user_id' => $user->id, 'contact_id' => $contact->id]);
        CrmDeal::factory()->inPipeline($other)->create(['user_id' => $user->id, 'contact_id' => $contact->id]);
        CrmDeal::factory()->won()->create(['user_id' => $user->id, 'contact_id' => $contact->id]);

        return crmQueryDefaultPipeline()->id;
    });

    app()->instance('request', Request::create('/?status=open&q=x'));

    $list = $this->query->list($user, [], $this->tenant);
    $deals = $list['deals'];

    expect($deals->total())->toBe(26)
        ->and($deals->count())->toBe(25)
        ->and($deals->perPage())->toBe(25)
        ->and(collect($deals->items())->pluck('status')->unique()->all())->toBe(['open'])
        ->and(array_unique(array_column($list['stages'], 'crm_pipeline_id')))->toBe([$defaultId])
        ->and($list['metrics']['active_deals_count'])->toBe(25)
        ->and($deals->url(2))->toContain('status=open', 'q=x', 'page=2');
});

test('a lista filtra por status, funil, dono, motivo e busca', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    $data = $this->tenant->run(function () {
        $other = crmQueryPipelineWithStage();
        $owner = User::factory()->create();
        $reason = CrmLossReason::factory()->create();
        $contact = Contact::factory()->create(['name_corporatereason' => 'Construtora Horizonte']);

        return [
            'open' => CrmDeal::factory()->create(['title' => 'Venda de telhas']),
            'other_pipeline' => CrmDeal::factory()->inPipeline($other)->create(),
            'owner' => CrmDeal::factory()->create(['user_id' => $owner->id]),
            'lost_reason' => CrmDeal::factory()->lost()->create(['crm_loss_reason_id' => $reason->id]),
            'lost_other' => CrmDeal::factory()->lost()->create(),
            'by_contact' => CrmDeal::factory()->create(['contact_id' => $contact->id]),
            'pipeline' => $other,
            'owner_user' => $owner,
            'reason' => $reason,
        ];
    });

    $ids = fn (array $filters): array => collect($this->query->list($user, $filters, $this->tenant)['deals']->items())->pluck('id')->sort()->values()->all();

    expect($ids(['status' => 'lost']))->toBe(collect([$data['lost_reason']->id, $data['lost_other']->id])->sort()->values()->all())
        ->and($ids(['pipeline_id' => $data['pipeline']->id]))->toBe([$data['other_pipeline']->id])
        ->and($ids(['user_id' => $data['owner_user']->id]))->toBe([$data['owner']->id])
        ->and($ids(['status' => 'lost', 'crm_loss_reason_id' => $data['reason']->id]))->toBe([$data['lost_reason']->id])
        ->and($ids(['q' => 'telhas']))->toBe([$data['open']->id])
        ->and($ids(['q' => 'Horizonte']))->toBe([$data['by_contact']->id])
        ->and($ids(['q' => '%%%']))->toBe([])
        ->and($ids(['q' => '___']))->toBe([]);
});

test('uma fechada numa etapa desativada traz o stage_name na lista e no detail', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    $deal = $this->tenant->run(function () {
        $stage = CrmStage::factory()->create(['crm_pipeline_id' => crmQueryDefaultPipeline()->id, 'name' => 'Etapa antiga']);
        $deal = CrmDeal::factory()->won()->create(['crm_stage_id' => $stage->id]);
        $stage->update(['is_active' => false]);

        return $deal;
    });

    $listDeal = $this->query->list($user, ['status' => 'won'], $this->tenant)['deals']->items()[0];

    expect($listDeal['stage_name'])->toBe('Etapa antiga')
        ->and($this->query->detail($user, $deal->id, $this->tenant)['stage_name'])->toBe('Etapa antiga');
});

test('o dono excluído ou inativo aparece com user_name e user_is_active falso', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    [$deletedOwner, $inactiveOwner] = $this->tenant->run(function () {
        $deletedOwner = User::factory()->create(['name' => 'Dono Excluído']);
        $inactiveOwner = User::factory()->create(['name' => 'Dono Inativo', 'status' => false]);
        CrmDeal::factory()->create(['user_id' => $deletedOwner->id]);
        CrmDeal::factory()->create(['user_id' => $inactiveOwner->id]);
        CrmDeal::factory()->create(['user_id' => User::factory()->create()->id]);
        $deletedOwner->delete();

        return [$deletedOwner, $inactiveOwner];
    });

    $deals = collect($this->query->board($user, null, $this->tenant)['deals']);

    expect($deals->firstWhere('user_id', $deletedOwner->id))->toMatchArray(['user_name' => 'Dono Excluído', 'user_is_active' => false])
        ->and($deals->firstWhere('user_id', $inactiveOwner->id))->toMatchArray(['user_name' => 'Dono Inativo', 'user_is_active' => false])
        ->and($deals->whereNotIn('user_id', [$deletedOwner->id, $inactiveOwner->id])->first()['user_is_active'])->toBeTrue();
});

test('uma atividade e um evento de histórico de um usuário excluído trazem o user_name dele no detail', function () {
    $user = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    $dealId = $this->tenant->run(function () {
        $author = User::factory()->create(['name' => 'Autor Excluído']);
        $deal = CrmDeal::factory()->create();
        CrmActivity::factory()->create(['crm_deal_id' => $deal->id, 'user_id' => $author->id]);
        CrmDealHistory::create([
            'crm_deal_id' => $deal->id,
            'event' => CrmDealHistoryEventEnum::CREATED,
            'source' => CrmHistorySourceEnum::USER,
            'user_id' => $author->id,
        ]);
        $author->delete();

        return $deal->id;
    });

    $detail = $this->query->detail($user, $dealId, $this->tenant);

    expect($detail['activities'][0]['user_name'])->toBe('Autor Excluído')
        ->and($detail['histories'][0]['user_name'])->toBe('Autor Excluído');
});

test('o detail de uma oportunidade fora da visibilidade lança ModelNotFoundException', function () {
    $user = crmQueryUser($this->tenant);

    $dealId = $this->tenant->run(fn () => CrmDeal::factory()->create()->id);

    expect(fn () => $this->query->detail($user, $dealId, $this->tenant))->toThrow(ModelNotFoundException::class);
});

test('J5: as métricas, o quadro e a lista de quem não vê todas contam só as próprias', function () {
    $seller = crmQueryUser($this->tenant);
    $manager = crmQueryUser($this->tenant, ['crm.all_deals.view']);

    $defaultId = $this->tenant->run(function () use ($seller) {
        CrmDeal::factory()->create(['user_id' => $seller->id, 'total_value' => 100_000]);
        CrmDeal::factory()->create(['total_value' => 250_000]);

        return crmQueryDefaultPipeline()->id;
    });

    expect($this->query->metrics($seller, $defaultId, $this->tenant))->toMatchArray(['total_open_value' => 100_000, 'active_deals_count' => 1])
        ->and($this->query->metrics($manager, $defaultId, $this->tenant))->toMatchArray(['total_open_value' => 350_000, 'active_deals_count' => 2])
        ->and($this->query->board($seller, null, $this->tenant)['deals'])->toHaveCount(1)
        ->and($this->query->list($seller, [], $this->tenant)['deals']->total())->toBe(1);
});

test('uma ganha às 23h30 do último dia do mês em São Paulo conta no mês de São Paulo, não no mês UTC', function () {
    $user = crmQueryUser($this->tenant);

    // 2026-01-31 23:30 em São Paulo.
    $this->travelTo('2026-02-01 02:30:00');

    $defaultId = $this->tenant->run(function () use ($user) {
        CrmDeal::factory()->won()->create(['user_id' => $user->id, 'total_value' => 500_000]);

        return crmQueryDefaultPipeline()->id;
    });

    expect($this->query->metrics($user, $defaultId, $this->tenant)['won_this_month'])->toBe(500_000);

    // Fevereiro em São Paulo e em UTC: a ganha é de janeiro em São Paulo.
    $this->travelTo('2026-02-15 12:00:00');

    expect($this->query->metrics($user, $defaultId, $this->tenant)['won_this_month'])->toBe(0);
});

test('a conversão é um percentual com uma casa, sem as perdas de sistema, e nula sem fechamentos', function () {
    $user = crmQueryUser($this->tenant);

    $defaultId = $this->tenant->run(fn () => crmQueryDefaultPipeline()->id);

    expect($this->query->metrics($user, $defaultId, $this->tenant))->toMatchArray(['conversion_rate' => null, 'closed_deals_count' => 0]);

    $this->tenant->run(function () use ($user) {
        $contact = Contact::factory()->create();
        $reason = CrmLossReason::factory()->create();
        $attributes = ['user_id' => $user->id, 'contact_id' => $contact->id];

        CrmDeal::factory()->count(8)->won()->create($attributes);
        CrmDeal::factory()->count(15)->lost()->create([...$attributes, 'crm_loss_reason_id' => $reason->id]);
        CrmDeal::factory()->lost()->create([...$attributes, 'crm_loss_reason_id' => crmQuerySystemReason()->id]);
    });

    // 8 ÷ 23 = 34,78 %.
    expect($this->query->metrics($user, $defaultId, $this->tenant))->toMatchArray(['conversion_rate' => 34.8, 'closed_deals_count' => 23]);
});

test('um fechamento há 89 dias conta na conversão, e um há 91 dias não conta', function () {
    $user = crmQueryUser($this->tenant);

    $this->travelTo('2026-06-15 15:00:00');

    $defaultId = $this->tenant->run(function () use ($user) {
        CrmDeal::factory()->won()->create(['user_id' => $user->id, 'won_at' => now()->subDays(89)]);
        CrmDeal::factory()->lost()->create(['user_id' => $user->id, 'lost_at' => now()->subDays(91)]);

        return crmQueryDefaultPipeline()->id;
    });

    expect($this->query->metrics($user, $defaultId, $this->tenant))->toMatchArray(['conversion_rate' => 100.0, 'closed_deals_count' => 1]);
});

test('uma perdida excluída sai da conversão, e uma ganha excluída sai do won_this_month', function () {
    $user = crmQueryUser($this->tenant);

    $defaultId = $this->tenant->run(function () use ($user) {
        CrmDeal::factory()->won()->create(['user_id' => $user->id, 'total_value' => 100_000]);
        CrmDeal::factory()->won()->create(['user_id' => $user->id, 'total_value' => 300_000])->delete();
        CrmDeal::factory()->lost()->create(['user_id' => $user->id])->delete();

        return crmQueryDefaultPipeline()->id;
    });

    expect($this->query->metrics($user, $defaultId, $this->tenant))->toMatchArray([
        'won_this_month' => 100_000,
        'conversion_rate' => 100.0,
        'closed_deals_count' => 1,
    ]);
});

test('uma ganha que foi perdida pelo sistema não conta no won_this_month', function () {
    $user = crmQueryUser($this->tenant);
    $proposal = createProposal($this->tenant);

    [$dealId, $defaultId] = $this->tenant->run(fn () => [
        CrmDeal::factory()->create(['user_id' => $user->id, 'total_value' => 200_000])->id,
        crmQueryDefaultPipeline()->id,
    ]);

    app(WinCrmDealAction::class)->handle($dealId, $user, $this->tenant);

    expect($this->query->metrics($user, $defaultId, $this->tenant)['won_this_month'])->toBe(200_000);

    app(LoseCrmDealAction::class)->handleBySystem($dealId, 'proposal_canceled', $proposal, $this->tenant);

    expect($this->query->metrics($user, $defaultId, $this->tenant))->toMatchArray([
        'won_this_month' => 0,
        'conversion_rate' => null,
        'closed_deals_count' => 0,
    ])->and($this->tenant->run(fn () => CrmDeal::find($dealId)->status))->toBe(CrmDealStatusEnum::LOST);
});
