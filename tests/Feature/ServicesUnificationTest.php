<?php

use App\Enums\RolesEnum;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\TenantService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->central = config('tenancy.database.central_connection');
    $this->documentsId = (int) DB::connection($this->central)->table('modules')->where('slug', 'documents')->value('id');
    $this->servicesId = (int) DB::connection($this->central)->table('modules')->where('slug', 'services')->value('id');
});

/**
 * @var array<int, string>
 */
const UNIFICATION_BILLABLE_PERMISSIONS = [
    'documents.billable_services.view',
    'documents.billable_services.edit',
    'documents.billable_services.create',
    'documents.billable_services.delete',
];

/**
 * Roda a migration central fora do contexto do tenant.
 */
function runDocumentsRequireServicesMigration(): void
{
    tenancy()->central(fn () => (require database_path('migrations/central/2026_12_04_100000_make_documents_require_services.php'))->up());
}

/**
 * Cria um plano novo no banco central e devolve o ID.
 */
function createUnificationPlan(): int
{
    $slug = 'plano-'.Str::lower(Str::random(10));

    return DB::connection(config('tenancy.database.central_connection'))->table('plans')->insertGetId([
        'name' => 'Plano '.$slug,
        'slug' => $slug,
        'price' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function unificationInsertPlanModule(int $planId, int $moduleId, array $attributes = []): void
{
    DB::connection(config('tenancy.database.central_connection'))->table('plan_modules')->insert(array_merge([
        'plan_id' => $planId,
        'module_id' => $moduleId,
        'is_included' => true,
        'additional_price' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function unificationInsertTenantModule(string $tenantId, int $moduleId, array $attributes = []): int
{
    return DB::connection(config('tenancy.database.central_connection'))->table('tenant_modules')->insertGetId(array_merge([
        'tenant_id' => $tenantId,
        'module_id' => $moduleId,
        'is_active' => true,
        'activated_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));
}

/**
 * @return array<int, array<string, mixed>>
 */
function unificationTenantModuleRows(string $tenantId, int $moduleId): array
{
    return DB::connection(config('tenancy.database.central_connection'))->table('tenant_modules')
        ->where('tenant_id', $tenantId)
        ->where('module_id', $moduleId)
        ->orderBy('id')
        ->get()
        ->map(fn (object $row) => (array) $row)
        ->all();
}

describe('migration central', function () {
    test('o catálogo central não tem documents.billable_services.*', function () {
        DB::connection($this->central)->table('permissions')->insert([
            'module_id' => $this->documentsId,
            'name' => 'documents.billable_services.view',
            'display_name' => 'Serviços Cobráveis (Visualizar)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        runDocumentsRequireServicesMigration();

        expect(DB::connection($this->central)->table('permissions')->whereIn('name', UNIFICATION_BILLABLE_PERMISSIONS)->exists())->toBeFalse();
    });

    test('documents exige services e mantém as dependências que já existiam', function () {
        $registrationsId = (int) DB::connection($this->central)->table('modules')->where('slug', 'registrations')->value('id');

        DB::connection($this->central)->table('modules')->where('id', $this->documentsId)->update([
            'requires_modules' => json_encode([$registrationsId]),
        ]);

        runDocumentsRequireServicesMigration();

        $requires = json_decode(DB::connection($this->central)->table('modules')->where('id', $this->documentsId)->value('requires_modules'), true);

        expect($requires)->toBe([$registrationsId, $this->servicesId]);
    });

    test('rodar duas vezes não duplica linhas nem IDs em requires_modules', function () {
        $planId = createUnificationPlan();
        unificationInsertPlanModule($planId, $this->documentsId);
        $tenant = makeTenant(['plan_id' => $planId]);
        unificationInsertTenantModule($tenant->id, $this->documentsId);

        runDocumentsRequireServicesMigration();
        runDocumentsRequireServicesMigration();

        $requires = json_decode(DB::connection($this->central)->table('modules')->where('id', $this->documentsId)->value('requires_modules'), true);

        expect(array_count_values($requires)[$this->servicesId])->toBe(1)
            ->and(DB::connection($this->central)->table('plan_modules')->where('plan_id', $planId)->where('module_id', $this->servicesId)->count())->toBe(1)
            ->and(unificationTenantModuleRows($tenant->id, $this->servicesId))->toHaveCount(1);
    });

    test('corrige o módulo Serviços no plano que tem Documentações', function (bool $documentsIncluded, ?array $servicesRow, bool $expectedIncluded) {
        $planId = createUnificationPlan();
        unificationInsertPlanModule($planId, $this->documentsId, ['is_included' => $documentsIncluded]);

        if ($servicesRow !== null) {
            unificationInsertPlanModule($planId, $this->servicesId, $servicesRow);
        }

        runDocumentsRequireServicesMigration();

        $rows = DB::connection($this->central)->table('plan_modules')->where('plan_id', $planId)->where('module_id', $this->servicesId)->get();

        expect($rows)->toHaveCount(1)
            ->and((bool) $rows->first()->is_included)->toBe($expectedIncluded)
            ->and((int) $rows->first()->additional_price)->toBe(0)
            ->and($rows->first()->deleted_at)->toBeNull();

        $plan = Plan::on($this->central)->findOrFail($planId);
        $resolve = fn (Plan $plan) => $this->resolveActivatableModules($plan);

        expect(fn () => $resolve->call(app(TenantService::class), $plan))->not->toThrow(Exception::class);
    })->with([
        'Documentações incluído e sem services (insere incluído)' => [true, null, true],
        'Documentações incluído e services excluído (restaura incluído)' => [true, ['is_included' => false, 'additional_price' => 1_500, 'deleted_at' => Carbon::now()], true],
        'Documentações incluído e services como add-on (promove)' => [true, ['is_included' => false, 'additional_price' => 1_500], true],
        'Documentações como add-on e sem services (insere como add-on)' => [false, null, false],
    ]);

    test('dá o módulo Serviços ao tenant que tem Documentações ativo', function (bool $documentsDeleted, array $servicesRows, string $expected) {
        $tenant = makeTenant(['plan_id' => createUnificationPlan()]);
        unificationInsertTenantModule($tenant->id, $this->documentsId, ['deleted_at' => $documentsDeleted ? now() : null]);

        foreach ($servicesRows as $servicesRow) {
            unificationInsertTenantModule($tenant->id, $this->servicesId, $servicesRow);
        }

        $before = unificationTenantModuleRows($tenant->id, $this->servicesId);

        runDocumentsRequireServicesMigration();

        $after = unificationTenantModuleRows($tenant->id, $this->servicesId);

        if ($expected === 'unchanged') {
            expect($after)->toBe($before);

            return;
        }

        if ($expected === 'insert') {
            expect($after)->toHaveCount(1)
                ->and((bool) $after[0]['is_active'])->toBeTrue()
                ->and($after[0]['expires_at'])->toBeNull()
                ->and($after[0]['deleted_at'])->toBeNull();
        }

        if ($expected === 'reactivate-latest') {
            $latest = array_pop($after);
            array_pop($before);

            expect((bool) $latest['is_active'])->toBeTrue()
                ->and($latest['expires_at'])->toBeNull()
                ->and($latest['deleted_at'])->toBeNull()
                ->and($after)->toBe($before);
        }

        expect(Tenant::on($this->central)->findOrFail($tenant->id)->activeModules()->where('modules.id', $this->servicesId)->exists())->toBeTrue();
    })->with([
        'sem linha de services (insere ativa)' => [false, [], 'insert'],
        'com services inativo (reativa)' => [false, [['is_active' => false]], 'reactivate-latest'],
        'com services vencido (reativa)' => [false, [['expires_at' => Carbon::now()->subDay()]], 'reactivate-latest'],
        'com services excluído e inativo (reativa)' => [false, [['is_active' => false, 'deleted_at' => Carbon::now()]], 'reactivate-latest'],
        'com services ativo e validade futura (não muda)' => [false, [['expires_at' => Carbon::now()->addMonth()]], 'unchanged'],
        'com duas linhas de services inativas (reativa só a de maior id)' => [false, [['is_active' => false], ['is_active' => false]], 'reactivate-latest'],
        'com documents em soft delete e ativo (ganha Serviços)' => [true, [], 'insert'],
    ]);
});

describe('migration de tenant', function () {
    beforeEach(function () {
        $this->tenant = sharedTenant();

        $this->tenant->run(function () {
            Permission::where('name', 'like', 'services.%')->delete();

            $analyst = Role::findByName(RolesEnum::ANALYST->label());

            foreach (UNIFICATION_BILLABLE_PERMISSIONS as $name) {
                $analyst->givePermissionTo(Permission::create(['name' => $name, 'display_name' => $name]));
            }

            $this->billablePermissionIds = Permission::whereIn('name', UNIFICATION_BILLABLE_PERMISSIONS)->pluck('id')->all();

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        unificationInsertTenantModule($this->tenant->getTenantKey(), $this->documentsId);
        unificationInsertTenantModule($this->tenant->getTenantKey(), $this->servicesId);

        $this->tenant->run(function () {
            (require database_path('migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php'))->up();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    });

    test('leva as permissões services.* ao Administrador', function () {
        $servicesPermissions = DB::connection($this->central)->table('permissions')
            ->where('module_id', $this->servicesId)
            ->pluck('name')
            ->all();

        $this->tenant->run(function () use ($servicesPermissions) {
            $admin = Role::findByName(RolesEnum::ADMIN->label());

            expect($servicesPermissions)->not->toBeEmpty();

            foreach ($servicesPermissions as $name) {
                expect($admin->hasPermissionTo($name))->toBeTrue();
            }
        });
    });

    test('apaga documents.billable_services.* e as ligações delas com os cargos', function () {
        $this->tenant->run(function () {
            expect($this->billablePermissionIds)->toHaveCount(4)
                ->and(Permission::whereIn('name', UNIFICATION_BILLABLE_PERMISSIONS)->exists())->toBeFalse()
                ->and(DB::table('role_has_permissions')->whereIn('permission_id', $this->billablePermissionIds)->exists())->toBeFalse();
        });
    });

    test('o Analista não tem services.services.create', function () {
        $this->tenant->run(function () {
            expect(Role::findByName(RolesEnum::ANALYST->label())->hasPermissionTo('services.services.create'))->toBeFalse();
        });
    });
});

test('o tenant não tem mais as tabelas de serviços cobráveis nem o recibo por serviço', function () {
    $tenant = sharedTenant();

    $tenant->run(function () {
        expect(Schema::hasTable('billable_services'))->toBeFalse()
            ->and(Schema::hasTable('quote_billable_service'))->toBeFalse()
            ->and(Schema::hasTable('proposal_billable_service'))->toBeFalse()
            ->and(Schema::hasColumn('proposal_cost_items', 'generates_receipt'))->toBeFalse()
            ->and(Schema::hasTable('quote_service'))->toBeTrue();
    });
});
