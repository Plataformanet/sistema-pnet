<?php

use App\Services\TenantPermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * specs/001-servicos-unificados (J5): leva ao tenant as permissões `services.*`
 * quando ele ganhou o módulo Serviços e remove `documents.billable_services.*`,
 * tiradas do catálogo. As ligações em `role_has_permissions` saem pela FK em
 * cascata. Idempotente.
 *
 * Depende da migration central `make_documents_require_services`, pela ordem do
 * deploy (`migrate` antes de `tenants:migrate`).
 */
return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private array $removedPermissions = [
        'documents.billable_services.view',
        'documents.billable_services.edit',
        'documents.billable_services.create',
        'documents.billable_services.delete',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        DB::table('permissions')->whereIn('name', $this->removedPermissions)->delete();

        $tenantPermissionService = app(TenantPermissionService::class);
        $tenantPermissionService->apply($tenantPermissionService->forTenant(tenant()));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     *
     * As permissões `documents.billable_services.*` voltam pelo
     * `tenants:sync-permissions` depois de reverter a migration central.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
