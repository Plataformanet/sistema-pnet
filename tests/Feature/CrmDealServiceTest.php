<?php

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmHistorySourceEnum;
use App\Enums\CrmTransitionRefusalEnum;
use App\Enums\RolesEnum;
use App\Exceptions\CrmDealTransitionException;
use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\CrmDealItem;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Product;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->service = app(CrmDealService::class);
});

afterEach(function () {
    // Os casos criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Usuário do tenant com as permissões diretas informadas.
 *
 * @param  array<int, string>  $permissions
 * @param  array<string, mixed>  $attributes
 */
function crmDealServiceUser(Tenant $tenant, array $permissions = ['crm.deals.edit'], array $attributes = []): User
{
    return $tenant->run(function () use ($permissions, $attributes) {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create($attributes);
        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    });
}

/**
 * Ativa módulos para o tenant, no banco central (o tenant compartilhado não
 * tem linhas em `tenant_modules`).
 *
 * @param  array<int, string>  $slugs
 */
function crmDealServiceActivateModules(Tenant $tenant, array $slugs): void
{
    $central = DB::connection(config('tenancy.database.central_connection'));

    foreach ($slugs as $slug) {
        $central->table('tenant_modules')->insert([
            'tenant_id' => $tenant->getTenantKey(),
            'module_id' => $central->table('modules')->where('slug', $slug)->value('id'),
            'is_active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/**
 * Dados mínimos de criação, no funil padrão. Roda dentro do contexto do tenant.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function crmDealServicePayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Assessoria – Maria',
        'contact_id' => Contact::factory()->create()->id,
        'crm_pipeline_id' => CrmPipeline::where('code', 'default')->value('id'),
        'priority' => 'medium',
    ], $overrides);
}

/**
 * Erros de validação lançados pela chamada (vazio se não lançar).
 *
 * @return array<string, array<int, string>>
 */
function crmDealServiceErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/**
 * Código da recusa de estado lançada pela chamada (nulo se não lançar).
 */
function crmDealServiceRefusal(callable $callback): ?CrmTransitionRefusalEnum
{
    try {
        $callback();
    } catch (CrmDealTransitionException $e) {
        return $e->refusal;
    }

    return null;
}

function crmDealServiceStage(string $name): CrmStage
{
    return CrmStage::where('crm_pipeline_id', CrmPipeline::where('code', 'default')->value('id'))->where('name', $name)->firstOrFail();
}

test('J1: cria a oportunidade na primeira etapa ativa, com a cópia do item, o total e o histórico', function () {
    crmDealServiceActivateModules($this->tenant, ['services']);
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $catalogService = Service::factory()->create(['name' => 'Assessoria documental', 'sell_value' => 80000]);

        $deal = $this->service->store(crmDealServicePayload([
            'items' => [
                ['item_type' => 'service', 'service_id' => $catalogService->id, 'quantity' => 1, 'discount' => 10000],
            ],
        ]), $seller, $this->tenant);

        $deal->refresh();
        $item = $deal->items()->sole();
        $history = $deal->histories()->sole();

        expect($deal->status)->toBe(CrmDealStatusEnum::OPEN)
            ->and($deal->crm_stage_id)->toBe(crmDealServiceStage('Prospecção')->id)
            ->and($deal->user_id)->toBe($seller->id)
            ->and($deal->total_value)->toBe(70000)
            ->and($item->name)->toBe('Assessoria documental')
            ->and($item->unit_price)->toBe(80000)
            ->and($item->total_price)->toBe(70000)
            ->and($history->event)->toBe(CrmDealHistoryEventEnum::CREATED)
            ->and($history->source)->toBe(CrmHistorySourceEnum::USER)
            ->and($history->user_id)->toBe($seller->id)
            ->and($history->to_value)->toBe('Prospecção');
    });
});

test('o bruto da linha arredonda meio para cima, sem float', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = $this->service->store(crmDealServicePayload([
            'items' => [
                ['item_type' => 'custom', 'name' => 'Linha A', 'quantity' => 1.5, 'unit_price' => 333],
                ['item_type' => 'custom', 'name' => 'Linha B', 'quantity' => 0.29, 'unit_price' => 50],
            ],
        ]), $seller, $this->tenant);

        expect($deal->items()->orderBy('id')->pluck('total_price')->all())->toBe([500, 15])
            ->and($deal->fresh()->total_value)->toBe(515);
    });
});

test('o desconto maior que o bruto é recusado no storeItem, no store e no updateItem com os valores finais', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);

        expect(crmDealServiceErrors(fn () => $this->service->storeItem($deal->id, [
            'item_type' => 'custom', 'name' => 'Linha', 'quantity' => 1, 'unit_price' => 1000, 'discount' => 1001,
        ], $seller, $this->tenant)))->toHaveKey('discount');

        expect(crmDealServiceErrors(fn () => $this->service->store(crmDealServicePayload([
            'items' => [['item_type' => 'custom', 'name' => 'Linha', 'quantity' => 1, 'unit_price' => 1000, 'discount' => 1001]],
        ]), $seller, $this->tenant)))->toHaveKey('items.0.discount');

        $item = $this->service->storeItem($deal->id, [
            'item_type' => 'custom', 'name' => 'Linha', 'quantity' => 2, 'unit_price' => 1000, 'discount' => 1500,
        ], $seller, $this->tenant);

        expect(crmDealServiceErrors(fn () => $this->service->updateItem($deal->id, $item->id, ['quantity' => 1], $seller, $this->tenant)))
            ->toHaveKey('discount');

        expect($item->fresh()->quantity)->toBe('2.00');
    });
});

test('o updateItem muda só os campos enviados; o nome é ignorado no item de catálogo e recusado vazio no item livre', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $custom = CrmDealItem::factory()->custom()->create(['crm_deal_id' => $deal->id, 'name' => 'Livre', 'unit_price' => 1000, 'quantity' => '1.00', 'discount' => 0]);
        $catalog = CrmDealItem::factory()->service()->create(['crm_deal_id' => $deal->id, 'unit_price' => 2000, 'quantity' => '1.00', 'discount' => 0]);
        $catalogName = $catalog->name;

        $this->service->updateItem($deal->id, $custom->id, ['discount' => 100], $seller, $this->tenant);
        $this->service->updateItem($deal->id, $catalog->id, ['name' => 'Outro nome', 'quantity' => 2], $seller, $this->tenant);

        $custom->refresh();
        $catalog->refresh();

        expect($custom->name)->toBe('Livre')
            ->and($custom->unit_price)->toBe(1000)
            ->and($custom->quantity)->toBe('1.00')
            ->and($custom->total_price)->toBe(900)
            ->and($catalog->name)->toBe($catalogName)
            ->and($catalog->quantity)->toBe('2.00')
            ->and($catalog->total_price)->toBe(4000);

        expect(crmDealServiceErrors(fn () => $this->service->updateItem($deal->id, $custom->id, ['name' => '  '], $seller, $this->tenant)))
            ->toHaveKey('name');
    });
});

test('mover para etapa de outro funil ou inativa é recusado em crm_stage_id', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $otherPipelineStage = CrmStage::factory()->create();
        $inactiveStage = CrmStage::factory()->create(['crm_pipeline_id' => $deal->crm_pipeline_id, 'is_active' => false]);

        foreach ([$otherPipelineStage, $inactiveStage] as $stage) {
            expect(crmDealServiceErrors(fn () => $this->service->moveToStage($deal->id, $stage->id, $seller, $this->tenant)))
                ->toHaveKey('crm_stage_id');
        }

        expect($deal->fresh()->crm_stage_id)->toBe($deal->crm_stage_id);
    });
});

test('trocar de funil leva à primeira etapa ativa; funil inativo é recusado; o mesmo funil não faz nada', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $fromPipelineName = $deal->pipeline->name;
        $fromStageName = $deal->stage->name;

        $pipeline = CrmPipeline::factory()->create(['name' => 'Funil B']);
        CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id, 'is_active' => false]);
        $firstActive = CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id, 'name' => 'Primeira ativa']);
        CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id]);
        $inactivePipeline = CrmPipeline::factory()->create(['is_active' => false]);
        CrmStage::factory()->create(['crm_pipeline_id' => $inactivePipeline->id]);

        $this->service->changePipeline($deal->id, $deal->crm_pipeline_id, $seller, $this->tenant);
        expect($deal->histories()->count())->toBe(0);

        expect(crmDealServiceErrors(fn () => $this->service->changePipeline($deal->id, $inactivePipeline->id, $seller, $this->tenant)))
            ->toHaveKey('crm_pipeline_id');

        $this->service->changePipeline($deal->id, $pipeline->id, $seller, $this->tenant);

        $deal->refresh();
        $histories = $deal->histories()->orderBy('id')->get();

        expect($deal->crm_pipeline_id)->toBe($pipeline->id)
            ->and($deal->crm_stage_id)->toBe($firstActive->id)
            ->and($histories->pluck('event')->all())->toBe([CrmDealHistoryEventEnum::PIPELINE_CHANGED, CrmDealHistoryEventEnum::STAGE_CHANGED])
            ->and([$histories[0]->from_value, $histories[0]->to_value])->toBe([$fromPipelineName, 'Funil B'])
            ->and([$histories[1]->from_value, $histories[1]->to_value])->toBe([$fromStageName, 'Primeira ativa']);
    });
});

test('mover para a mesma etapa e transferir para o dono atual não fazem nada; a mesma etapa numa ganha recusa not_open', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $won = CrmDeal::factory()->won()->create(['user_id' => $seller->id]);

        $this->service->moveToStage($deal->id, $deal->crm_stage_id, $seller, $this->tenant);
        $this->service->transfer($deal->id, $seller->id, $seller, $this->tenant);

        expect($deal->histories()->count())->toBe(0)
            ->and(crmDealServiceRefusal(fn () => $this->service->moveToStage($won->id, $won->crm_stage_id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::NOT_OPEN);
    });
});

test('editar, mover ou mexer nos itens de uma ganha recusa not_open, e de uma travada recusa locked', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $won = CrmDeal::factory()->won()->create(['user_id' => $seller->id]);
        $locked = CrmDeal::factory()->locked()->create(['user_id' => $seller->id]);
        $nextStage = crmDealServiceStage('Negociação');
        $newItem = ['item_type' => 'custom', 'name' => 'Linha', 'quantity' => 1, 'unit_price' => 1000];

        foreach ([[$won, CrmTransitionRefusalEnum::NOT_OPEN], [$locked, CrmTransitionRefusalEnum::LOCKED]] as [$deal, $refusal]) {
            $item = CrmDealItem::factory()->create(['crm_deal_id' => $deal->id]);

            $calls = [
                fn () => $this->service->update($deal->id, ['title' => 'Novo'], $seller, $this->tenant),
                fn () => $this->service->moveToStage($deal->id, $nextStage->id, $seller, $this->tenant),
                fn () => $this->service->storeItem($deal->id, $newItem, $seller, $this->tenant),
                fn () => $this->service->updateItem($deal->id, $item->id, ['discount' => 1], $seller, $this->tenant),
                fn () => $this->service->deleteItem($deal->id, $item->id, $seller, $this->tenant),
            ];

            foreach ($calls as $call) {
                expect(crmDealServiceRefusal($call))->toBe($refusal);
            }
        }

        expect(CrmTransitionRefusalEnum::LOCKED->message(['motivo' => 'Proposta em andamento']))
            ->toBe('Esta oportunidade está travada: Proposta em andamento.');
    });
});

test('updateItem e deleteItem recalculam o total_value', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $first = $this->service->storeItem($deal->id, ['item_type' => 'custom', 'name' => 'A', 'quantity' => 1, 'unit_price' => 1000], $seller, $this->tenant);
        $second = $this->service->storeItem($deal->id, ['item_type' => 'custom', 'name' => 'B', 'quantity' => 1, 'unit_price' => 500], $seller, $this->tenant);

        expect($deal->fresh()->total_value)->toBe(1500);

        $this->service->updateItem($deal->id, $first->id, ['quantity' => 3], $seller, $this->tenant);
        expect($deal->fresh()->total_value)->toBe(3500);

        $this->service->deleteItem($deal->id, $second->id, $seller, $this->tenant);
        expect($deal->fresh()->total_value)->toBe(3000);
    });
});

test('updateItem e deleteItem com item de outra oportunidade lançam ModelNotFoundException e não mexem no item', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $foreignItem = CrmDealItem::factory()->create(['discount' => 0]);
        $before = $foreignItem->fresh()->toArray();

        expect(fn () => $this->service->updateItem($deal->id, $foreignItem->id, ['discount' => 1], $seller, $this->tenant))
            ->toThrow(ModelNotFoundException::class);
        expect(fn () => $this->service->deleteItem($deal->id, $foreignItem->id, $seller, $this->tenant))
            ->toThrow(ModelNotFoundException::class);

        expect($foreignItem->fresh()->toArray())->toBe($before);
    });
});

test('produto indisponível é recusado no storeItem; itens existentes continuam editáveis sem o catálogo e sem o módulo', function () {
    crmDealServiceActivateModules($this->tenant, ['products']);
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $inactiveProduct = Product::factory()->inactive()->create();

        expect(crmDealServiceErrors(fn () => $this->service->storeItem($deal->id, [
            'item_type' => 'product', 'product_id' => $inactiveProduct->id, 'quantity' => 1,
        ], $seller, $this->tenant)))->toHaveKey('product_id');

        $unavailableItem = CrmDealItem::factory()->product()->create(['crm_deal_id' => $deal->id]);
        $unavailableItem->product->update(['status' => false]);

        $orphanItem = CrmDealItem::factory()->product()->create(['crm_deal_id' => $deal->id]);
        $orphanItem->product->forceDelete();

        // O módulo `services` não está ativo para o tenant.
        $serviceItem = CrmDealItem::factory()->service()->create(['crm_deal_id' => $deal->id]);

        foreach ([$unavailableItem, $orphanItem, $serviceItem] as $item) {
            $this->service->updateItem($deal->id, $item->id, ['quantity' => 2], $seller, $this->tenant);
            expect($item->fresh()->quantity)->toBe('2.00');
        }

        expect($orphanItem->fresh()->product_id)->toBeNull();

        foreach ([$unavailableItem, $orphanItem, $serviceItem] as $item) {
            $this->service->deleteItem($deal->id, $item->id, $seller, $this->tenant);
        }

        expect($deal->items()->count())->toBe(0)
            ->and($deal->fresh()->total_value)->toBe(0);
    });
});

test('item de serviço é recusado sem o módulo services', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $catalogService = Service::factory()->create();

        expect(crmDealServiceErrors(fn () => $this->service->storeItem($deal->id, [
            'item_type' => 'service', 'service_id' => $catalogService->id, 'quantity' => 1,
        ], $seller, $this->tenant)))->toHaveKey('item_type');

        expect($deal->items()->count())->toBe(0);
    });
});

test('criar com outro dono: aceito com crm.deal_owners.edit, ignorado sem ela, recusado para dono inativo', function () {
    $manager = crmDealServiceUser($this->tenant, ['crm.deals.edit', 'crm.deal_owners.edit']);
    $seller = crmDealServiceUser($this->tenant);
    $otherSeller = crmDealServiceUser($this->tenant);
    $inactiveSeller = crmDealServiceUser($this->tenant, attributes: ['status' => false]);

    $this->tenant->run(function () use ($manager, $seller, $otherSeller, $inactiveSeller) {
        $assigned = $this->service->store(crmDealServicePayload(['user_id' => $otherSeller->id]), $manager, $this->tenant);
        $ignored = $this->service->store(crmDealServicePayload(['user_id' => $otherSeller->id]), $seller, $this->tenant);

        expect($assigned->user_id)->toBe($otherSeller->id)
            ->and($ignored->user_id)->toBe($seller->id);

        expect(crmDealServiceErrors(fn () => $this->service->store(crmDealServicePayload(['user_id' => $inactiveSeller->id]), $manager, $this->tenant)))
            ->toHaveKey('user_id');
    });
});

test('transferir para quem não tem crm.deals.edit ou está inativo é recusado; para um Vendedor ativo é aceito, mesmo travada', function () {
    $manager = crmDealServiceUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.edit', 'crm.deal_owners.edit']);
    $owner = crmDealServiceUser($this->tenant);
    $withoutPermission = crmDealServiceUser($this->tenant, []);
    $inactive = crmDealServiceUser($this->tenant, attributes: ['status' => false]);
    $vendor = userWithRole($this->tenant, RolesEnum::SELLER, ['crm.deals.edit']);

    $this->tenant->run(function () use ($manager, $owner, $withoutPermission, $inactive, $vendor) {
        $deal = CrmDeal::factory()->locked()->create(['user_id' => $owner->id]);

        foreach ([$withoutPermission, $inactive] as $target) {
            expect(crmDealServiceErrors(fn () => $this->service->transfer($deal->id, $target->id, $manager, $this->tenant)))
                ->toHaveKey('user_id');
        }

        $this->service->transfer($deal->id, $vendor->id, $manager, $this->tenant);

        $history = $deal->histories()->sole();

        expect($deal->fresh()->user_id)->toBe($vendor->id)
            ->and($history->event)->toBe(CrmDealHistoryEventEnum::OWNER_CHANGED)
            ->and([$history->from_value, $history->to_value])->toBe([$owner->name, $vendor->name]);
    });
});

test('lock grava o histórico com o gatilho, e lock numa travada recusa locked', function () {
    $proposal = createProposal($this->tenant);

    $this->tenant->run(function () use ($proposal) {
        $deal = CrmDeal::factory()->won()->create();

        DB::transaction(function () use ($deal, $proposal) {
            $this->service->lock(CrmDeal::whereKey($deal->id)->lockForUpdate()->firstOrFail(), 'Gerenciada pela proposta nº 00012', $proposal);
        });

        $deal->refresh();
        $history = $deal->histories()->sole();

        expect($deal->isLocked())->toBeTrue()
            ->and($deal->locked_reason)->toBe('Gerenciada pela proposta nº 00012')
            ->and($history->event)->toBe(CrmDealHistoryEventEnum::LOCKED)
            ->and($history->source)->toBe(CrmHistorySourceEnum::SYSTEM)
            ->and($history->to_value)->toBe('Gerenciada pela proposta nº 00012')
            ->and($history->trigger_type)->toBe((new Proposal)->getMorphClass())
            ->and($history->trigger_id)->toBe($proposal->id);

        expect(crmDealServiceRefusal(fn () => DB::transaction(fn () => $this->service->lock(
            CrmDeal::whereKey($deal->id)->lockForUpdate()->firstOrFail(), 'Outra', $proposal,
        ))))->toBe(CrmTransitionRefusalEnum::LOCKED);
    });
});

test('excluir uma travada recusa locked; excluir uma aberta grava deleted e faz soft delete', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $locked = CrmDeal::factory()->locked()->create(['user_id' => $seller->id]);
        $open = CrmDeal::factory()->create(['user_id' => $seller->id]);

        expect(crmDealServiceRefusal(fn () => $this->service->delete($locked->id, $seller, $this->tenant)))
            ->toBe(CrmTransitionRefusalEnum::LOCKED);

        $this->service->delete($open->id, $seller, $this->tenant);

        expect(CrmDeal::find($open->id))->toBeNull()
            ->and(CrmDeal::withTrashed()->find($open->id)->trashed())->toBeTrue()
            ->and($open->histories()->sole()->event)->toBe(CrmDealHistoryEventEnum::DELETED)
            ->and(CrmDeal::find($locked->id))->not->toBeNull();
    });
});

test('excluir a única oportunidade de um contato sem papel mantém o contato', function () {
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $contact = Contact::factory()->create();
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id, 'contact_id' => $contact->id]);

        $this->service->delete($deal->id, $seller, $this->tenant);

        expect(Contact::find($contact->id))->not->toBeNull();
    });
});

test('um serviço com sell_value acima de 100.000.000 centavos, sem unit_price, é recusado em unit_price', function () {
    crmDealServiceActivateModules($this->tenant, ['services']);
    $seller = crmDealServiceUser($this->tenant);

    $this->tenant->run(function () use ($seller) {
        $deal = CrmDeal::factory()->create(['user_id' => $seller->id]);
        $expensive = Service::factory()->create(['sell_value' => 100_000_001]);

        expect(crmDealServiceErrors(fn () => $this->service->storeItem($deal->id, [
            'item_type' => 'service', 'service_id' => $expensive->id, 'quantity' => 1,
        ], $seller, $this->tenant)))->toHaveKey('unit_price');
    });
});
