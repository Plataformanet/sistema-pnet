<?php

use App\Services\TenantPermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * specs/002-crm-funil-vendas (J6, R2): leva ao tenant as permissões `crm.*` de
 * escrita quando o plano dele tem o módulo CRM, dá todas ao Administrador e
 * concede os padrões do CRM aos cargos que ainda não têm nenhuma `crm.*`.
 * Idempotente.
 *
 * Depende da migration central `seed_crm_write_permissions`, pela ordem do
 * deploy (`migrate` antes de `tenants:migrate`).
 */
return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private array $permissions = [
        'crm.deals.create',
        'crm.deals.edit',
        'crm.deals.delete',
        'crm.all_deals.view',
        'crm.all_deals.edit',
        'crm.deal_owners.edit',
        'crm.pipelines.create',
        'crm.pipelines.edit',
        'crm.pipelines.delete',
        'crm.loss_reasons.view',
        'crm.loss_reasons.create',
        'crm.loss_reasons.edit',
        'crm.loss_reasons.delete',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $tenantPermissionService = app(TenantPermissionService::class);
        $tenantPermissionService->apply($tenantPermissionService->forTenant(tenant()));
        $tenantPermissionService->applyCrmRoleDefaults();
    }

    /**
     * Reverse the migrations.
     *
     * As ligações em `role_has_permissions` saem pela FK em cascata.
     */
    public function down(): void
    {
        DB::table('permissions')->whereIn('name', $this->permissions)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
