<?php

use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\CrmDealItem;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
});

afterEach(function () {
    // Os casos de dono apagam ou criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Roda de novo a migration de dados de referência do CRM no tenant atual.
 */
function runCrmDefaultsMigration(): void
{
    $migration = require database_path('migrations/tenant/2026_12_09_100007_seed_crm_defaults.php');
    $migration->up();
}

/**
 * Cria no tenant atual um cargo com `crm.deals.edit`.
 */
function crmEditorRole(): Role
{
    Permission::findOrCreate('crm.deals.edit', 'web');

    $role = Role::create(['name' => 'Cargo CRM de teste', 'guard_name' => 'web']);
    $role->givePermissionTo('crm.deals.edit');

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

test('as sete tabelas do CRM existem, e funis e etapas têm is_active', function () {
    $this->tenant->run(function () {
        foreach (['crm_pipelines', 'crm_stages', 'crm_loss_reasons', 'crm_deals', 'crm_deal_items', 'crm_activities', 'crm_deal_histories'] as $table) {
            expect(Schema::hasTable($table))->toBeTrue();
        }

        expect(Schema::hasColumn('crm_pipelines', 'is_active'))->toBeTrue()
            ->and(Schema::hasColumn('crm_stages', 'is_active'))->toBeTrue();
    });
});

test('a FK da etapa na oportunidade é restrict: apagar uma etapa com oportunidade falha', function () {
    $this->tenant->run(function () {
        $deal = CrmDeal::factory()->create();

        expect(fn () => DB::table('crm_stages')->where('id', $deal->crm_stage_id)->delete())
            ->toThrow(QueryException::class);

        expect(CrmStage::whereKey($deal->crm_stage_id)->exists())->toBeTrue();
    });
});

test('o item de produto fica com product_id nulo quando o produto é excluído de vez', function () {
    $this->tenant->run(function () {
        $item = CrmDealItem::factory()->product()->create();
        $name = $item->name;
        $unitPrice = $item->unit_price;

        $item->product->forceDelete();

        $item->refresh();

        expect($item->product_id)->toBeNull()
            ->and($item->name)->toBe($name)
            ->and($item->unit_price)->toBe($unitPrice);
    });
});

test('rodar seed_crm_defaults de novo deixa 1 funil default, 4 etapas e 6 motivos', function () {
    $this->tenant->run(function () {
        runCrmDefaultsMigration();
        runCrmDefaultsMigration();

        $pipelines = CrmPipeline::where('code', 'default')->get();

        expect($pipelines)->toHaveCount(1)
            ->and($pipelines->first()->stages()->count())->toBe(4)
            ->and(DB::table('crm_loss_reasons')->whereNotNull('code')->count())->toBe(6)
            ->and(DB::table('crm_loss_reasons')->where('is_system', true)->pluck('code')->sort()->values()->all())
            ->toBe(['proposal_canceled', 'proposal_deleted']);
    });
});

test('com outro funil já padrão, o funil default nasce com is_default falso', function () {
    $this->tenant->run(function () {
        $defaultId = CrmPipeline::where('code', 'default')->value('id');
        CrmStage::where('crm_pipeline_id', $defaultId)->delete();
        CrmPipeline::whereKey($defaultId)->delete();

        $other = CrmPipeline::factory()->create(['is_default' => true]);

        runCrmDefaultsMigration();

        $recreated = CrmPipeline::where('code', 'default')->first();

        expect($recreated->is_default)->toBeFalse()
            ->and($recreated->stages()->count())->toBe(4)
            ->and($other->fresh()->is_default)->toBeTrue();
    });
});

test('um contato com oportunidade viva tem papel; depois do soft delete da oportunidade, não', function () {
    $this->tenant->run(function () {
        $contact = Contact::factory()->create();
        $deal = CrmDeal::factory()->create(['contact_id' => $contact->id]);

        expect($contact->hasRemainingRoles())->toBeTrue();

        $deal->delete();

        expect($contact->hasRemainingRoles())->toBeFalse();
    });
});

test('eligibleCrmOwners inclui quem tem crm.deals.edit pelo cargo ou direto, e só ativos e não excluídos', function () {
    $this->tenant->run(function () {
        $role = crmEditorRole();

        $byRole = User::factory()->create();
        $byRole->assignRole($role);

        $direct = User::factory()->create();
        $direct->givePermissionTo('crm.deals.edit');

        $inactive = User::factory()->create(['status' => false]);
        $inactive->assignRole($role);

        $deleted = User::factory()->create();
        $deleted->assignRole($role);
        $deleted->delete();

        $withoutPermission = User::factory()->create();

        $ids = User::eligibleCrmOwners()->pluck('id');

        expect($ids)->toContain($byRole->id, $direct->id)
            ->not->toContain($inactive->id)
            ->not->toContain($deleted->id)
            ->not->toContain($withoutPermission->id);
    });
});

test('eligibleCrmOwners devolve lista vazia, sem exceção, num tenant sem crm.deals.edit', function () {
    $this->tenant->run(function () {
        User::factory()->create();
        Permission::where('name', 'crm.deals.edit')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        expect(User::eligibleCrmOwners()->get())->toBeEmpty();
    });
});
