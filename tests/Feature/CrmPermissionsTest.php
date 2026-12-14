<?php

use App\Enums\RolesEnum;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->central = config('tenancy.database.central_connection');
});

/**
 * Roda a migration de tenant que sincroniza as permissões do CRM no tenant atual.
 */
function runCrmTenantMigration(): void
{
    $migration = require database_path('migrations/tenant/2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php');
    $migration->up();

    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/**
 * As 15 permissões `crm.*` do catálogo, em ordem alfabética.
 *
 * @return array<int, string>
 */
function crmAllPermissionNames(): array
{
    return [
        'crm.all_deals.edit',
        'crm.all_deals.view',
        'crm.deal_owners.edit',
        'crm.deals.create',
        'crm.deals.delete',
        'crm.deals.edit',
        'crm.deals.view',
        'crm.loss_reasons.create',
        'crm.loss_reasons.delete',
        'crm.loss_reasons.edit',
        'crm.loss_reasons.view',
        'crm.pipelines.create',
        'crm.pipelines.delete',
        'crm.pipelines.edit',
        'crm.pipelines.view',
    ];
}

/**
 * Roda a migration de tenant que leva as permissões de escrita do CRM e os
 * padrões dos cargos ao tenant atual.
 */
function runCrmWriteTenantMigration(): void
{
    $migration = require database_path('migrations/tenant/2026_12_09_100008_sync_crm_write_permissions.php');
    $migration->up();

    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/**
 * Apaga as `crm.*` do tenant atual (e, pela FK, as ligações com os cargos).
 */
function clearTenantCrmPermissions(): void
{
    Permission::where('name', 'like', 'crm.%')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/**
 * Ativa o módulo CRM para o tenant, no banco central.
 */
function activateCrmModuleForTenant(string $centralConnection, string $tenantId): void
{
    DB::connection($centralConnection)->table('tenant_modules')->insert([
        'tenant_id' => $tenantId,
        'module_id' => Module::on($centralConnection)->where('slug', 'crm')->value('id'),
        'is_active' => true,
        'activated_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Nomes das `crm.*` de um cargo do tenant atual, em ordem alfabética.
 *
 * @return array<int, string>
 */
function crmPermissionNamesOfRole(RolesEnum $role): array
{
    return Role::findByName($role->label(), 'web')
        ->permissions()
        ->where('name', 'like', 'crm.%')
        ->pluck('name')
        ->sort()
        ->values()
        ->all();
}

test('o catálogo central tem o módulo CRM core com as permissões de menu', function () {
    $module = Module::on($this->central)->where('slug', 'crm')->first();

    expect($module)->not->toBeNull()
        ->and($module->is_core)->toBeTrue()
        ->and($module->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(crmAllPermissionNames());
});

test('o módulo CRM está em todo plano que tem módulos core', function () {
    $crmId = Module::on($this->central)->where('slug', 'crm')->value('id');
    $plansWithCore = DB::connection($this->central)->table('plan_modules')->where('module_id', '!=', $crmId)->distinct()->pluck('plan_id');

    expect($plansWithCore)->not->toBeEmpty()
        ->and(DB::connection($this->central)->table('plan_modules')->where('module_id', $crmId)->pluck('plan_id')->sort()->values()->all())
        ->toBe($plansWithCore->sort()->values()->all());
});

test('o catálogo central não tem mais documents.contracts.*', function () {
    expect(DB::connection($this->central)->table('permissions')->where('name', 'like', 'documents.contracts.%')->exists())->toBeFalse();
});

test('o tenant provisionado com o plano completo recebe as permissões do CRM e nenhuma de contratos', function () {
    $this->tenant->run(function () {
        expect(Permission::where('name', 'like', 'crm.%')->pluck('name')->sort()->values()->all())
            ->toBe(crmAllPermissionNames())
            ->and(Permission::where('name', 'like', 'documents.contracts.%')->exists())->toBeFalse();
    });
});

test('a migration do tenant atribui as permissões do CRM ao Administrador quando o plano tem o módulo (V-12)', function () {
    $crmId = Module::on($this->central)->where('slug', 'crm')->value('id');

    $this->tenant->run(function () {
        Permission::where('name', 'like', 'crm.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    DB::connection($this->central)->table('tenant_modules')->insert([
        'tenant_id' => $this->tenant->getTenantKey(),
        'module_id' => $crmId,
        'is_active' => true,
        'activated_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->tenant->run(function () {
        runCrmTenantMigration();

        $admin = Role::findByName(RolesEnum::ADMIN->label());
        $analyst = Role::findByName(RolesEnum::ANALYST->label());

        expect($admin->hasPermissionTo('crm.deals.view'))->toBeTrue()
            ->and($admin->hasPermissionTo('crm.pipelines.view'))->toBeTrue()
            ->and($analyst->hasPermissionTo('crm.deals.view'))->toBeFalse();
    });
});

test('a migration do tenant não cria permissões do CRM quando o plano não tem o módulo', function () {
    $this->tenant->run(function () {
        Permission::where('name', 'like', 'crm.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        runCrmTenantMigration();

        expect(Permission::where('name', 'like', 'crm.%')->exists())->toBeFalse();
    });
});

test('as rotas do CRM exigem crm.deals.view', function (string $routeName) {
    expect(Route::getRoutes()->getByName($routeName)->gatherMiddleware())
        ->toContain('permission:crm.deals.view');
})->with(['tenant.crm.kanban', 'tenant.crm.list']);

test('sem a permissão o usuário não passa pelo middleware do CRM', function () {
    $user = userWithRole($this->tenant, RolesEnum::FINANCIAL);

    $this->tenant->run(function () use ($user) {
        expect($user->can('crm.deals.view'))->toBeFalse();
    });
});

test('com a permissão o usuário passa pelo middleware do CRM', function () {
    $user = userWithRole($this->tenant, RolesEnum::MANAGER, ['crm.deals.view']);

    $this->tenant->run(function () use ($user) {
        expect($user->can('crm.deals.view'))->toBeTrue();
    });
});

test('a migration central das permissões de escrita do CRM é idempotente e completa o que falta', function () {
    tenancy()->central(function () {
        DB::table('permissions')->where('name', 'crm.loss_reasons.delete')->delete();

        (require database_path('migrations/central/2026_12_09_100000_seed_crm_write_permissions.php'))->up();
    });

    $names = DB::connection($this->central)->table('permissions')->where('name', 'like', 'crm.%')->pluck('name');

    expect($names->sort()->values()->all())->toBe(crmAllPermissionNames())
        ->and($names->count())->toBe($names->unique()->count());
});

test('a migration de tenant dá as 15 ao Administrador e ao Gestor e o padrão ao Vendedor e ao Analista', function () {
    $this->tenant->run(fn () => clearTenantCrmPermissions());
    activateCrmModuleForTenant($this->central, $this->tenant->getTenantKey());

    $this->tenant->run(function () {
        runCrmWriteTenantMigration();

        expect(crmPermissionNamesOfRole(RolesEnum::ADMIN))->toBe(crmAllPermissionNames())
            ->and(crmPermissionNamesOfRole(RolesEnum::MANAGER))->toBe(crmAllPermissionNames())
            ->and(crmPermissionNamesOfRole(RolesEnum::SELLER))->toBe(crmOperationalPermissionNames())
            ->and(crmPermissionNamesOfRole(RolesEnum::ANALYST))->toBe(crmOperationalPermissionNames());
    });
});

test('a migration de tenant não mexe no cargo que já tem alguma permissão do CRM', function () {
    $this->tenant->run(function () {
        clearTenantCrmPermissions();

        Role::findByName(RolesEnum::SELLER->label(), 'web')
            ->givePermissionTo(Permission::findOrCreate('crm.deals.view', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });
    activateCrmModuleForTenant($this->central, $this->tenant->getTenantKey());

    $this->tenant->run(function () {
        runCrmWriteTenantMigration();

        expect(crmPermissionNamesOfRole(RolesEnum::SELLER))->toBe(['crm.deals.view']);
    });
});

test('a migration de tenant não cria permissões do CRM quando o plano não tem o módulo', function () {
    $this->tenant->run(function () {
        clearTenantCrmPermissions();

        runCrmWriteTenantMigration();

        expect(Permission::where('name', 'like', 'crm.%')->exists())->toBeFalse();
    });
});

test('rodar a migration de tenant duas vezes não duplica permissões nem ligações', function () {
    $this->tenant->run(fn () => clearTenantCrmPermissions());
    activateCrmModuleForTenant($this->central, $this->tenant->getTenantKey());

    $this->tenant->run(function () {
        runCrmWriteTenantMigration();
        $links = DB::table('role_has_permissions')->count();

        runCrmWriteTenantMigration();

        expect(Permission::where('name', 'like', 'crm.%')->count())->toBe(15)
            ->and(DB::table('role_has_permissions')->count())->toBe($links);
    });
});
