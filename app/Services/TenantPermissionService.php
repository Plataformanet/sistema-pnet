<?php

namespace App\Services;

use App\Enums\RolesEnum;
use App\Models\Module;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Leva ao banco do tenant os cargos e as permissões que o plano dele libera.
 *
 * A fonte é o catálogo central (`permissions`, por módulo): o tenant recebe só
 * as permissões dos módulos ativos dele. Como as rotas são protegidas apenas
 * pelo middleware `permission:`, é esse filtro que faz o plano valer no backend.
 */
class TenantPermissionService
{
    /**
     * Achata as permissões dos módulos num payload enxuto.
     *
     * Deduplica por `name`: dois módulos podem declarar a mesma permissão, e o
     * índice único do Spatie (`name` + `guard_name`) não aceita repetição.
     *
     * @param  Collection<int, Module>  $modules
     * @return array<int, array{name: string, display_name: string}>
     */
    public function forModules(Collection $modules): array
    {
        return $modules
            ->flatMap(fn (Module $module) => $module->permissions)
            ->map(fn ($permission): array => [
                'name' => $permission->name,
                'display_name' => $permission->display_name,
            ])
            ->unique('name')
            ->values()
            ->all();
    }

    /**
     * Permissões liberadas pelos módulos ativos do tenant. A consulta herda a
     * conexão central do Tenant, então funciona também dentro do contexto do
     * tenant (ex.: numa migration de tenant).
     *
     * @return array<int, array{name: string, display_name: string}>
     */
    public function forTenant(Tenant $tenant): array
    {
        return $this->forModules($tenant->activeModules()->with('permissions')->get());
    }

    /**
     * Grava cargos e permissões no banco do tenant ATUAL e concede todas as
     * permissões ao Administrador. Só adiciona: não remove permissões que já
     * existem no tenant. Deve rodar dentro do contexto do tenant.
     *
     * @param  array<int, array{name: string, display_name: string}>  $permissions
     */
    public function apply(array $permissions): void
    {
        $now = now();

        // Upsert, e não insert: o tenant pode já ter parte dos cargos e das
        // permissões (sync repetido, ou a migration add_proposal_roles, que cria
        // alguns cargos), e um insert simples violaria o índice único
        // name + guard_name.
        Role::upsert(
            collect(RolesEnum::all())
                ->map(fn (string $name): array => [
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all(),
            ['name', 'guard_name'],
            ['updated_at'],
        );

        if ($permissions !== []) {
            Permission::upsert(
                collect($permissions)
                    ->map(fn (array $permission): array => [
                        'name' => $permission['name'],
                        'display_name' => $permission['display_name'],
                        'guard_name' => 'web',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all(),
                ['name', 'guard_name'],
                ['display_name', 'updated_at'],
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::where('name', RolesEnum::ADMIN->label())
            ->firstOrFail()
            ->givePermissionTo(Permission::all());
    }

    /**
     * Concede as permissões padrão dos cargos operacionais, entre as que o
     * tenant tem. Roda só no provisionamento: depois disso quem decide é o
     * administrador, na tela de cargos. Por isso fica fora do apply(), que o
     * sync reexecuta. Deve rodar dentro do contexto do tenant, depois do apply().
     */
    public function applyRoleDefaults(): void
    {
        $existing = Permission::pluck('name');

        $defaults = [
            // O Analista tem acesso total ao grupo "Documentações".
            RolesEnum::ANALYST->label() => $existing
                ->filter(fn (string $name) => str_starts_with($name, 'documents.'))
                ->all(),
            RolesEnum::CLIENT->label() => ['documents.proposals.view'],
            RolesEnum::PROPERTY_SELLER->label() => ['documents.proposals.view'],
            RolesEnum::PARTNER->label() => [
                'documents.proposals.view',
                'documents.proposals.create',
                'documents.proposal_documents.view',
            ],
        ];

        foreach ($defaults as $roleName => $permissions) {
            Role::where('name', $roleName)
                ->firstOrFail()
                ->givePermissionTo($existing->intersect($permissions)->values()->all());
        }

        $this->applyCrmRoleDefaults();
    }

    /**
     * Concede os padrões do CRM aos cargos operacionais, entre as permissões que
     * o tenant tem (o plano limita). Só mexe no cargo que ainda não tem nenhuma
     * permissão `crm.*`, para não desfazer um ajuste do administrador. Roda no
     * provisionamento e na migration `sync_crm_write_permissions`, que leva os
     * padrões aos tenants que já existem (specs/002-crm-funil-vendas, afastamento
     * da §9).
     *
     * Exige o contexto do tenant já inicializado.
     */
    public function applyCrmRoleDefaults(): void
    {
        $existing = Permission::pluck('name');

        foreach ($this->crmRoleDefaults() as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->first();

            if ($role === null || $role->permissions()->where('name', 'like', 'crm.%')->exists()) {
                continue;
            }

            $role->givePermissionTo($existing->intersect($permissions)->values()->all());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Padrões do CRM por cargo (rótulo do cargo => permissões). O Administrador
     * fica de fora: recebe todas pelo apply().
     *
     * @return array<string, array<int, string>>
     */
    private function crmRoleDefaults(): array
    {
        $operational = [
            'crm.deals.view',
            'crm.deals.create',
            'crm.deals.edit',
            'crm.deals.delete',
            'crm.pipelines.view',
            'crm.loss_reasons.view',
        ];

        return [
            RolesEnum::MANAGER->label() => [
                ...$operational,
                'crm.all_deals.view',
                'crm.all_deals.edit',
                'crm.deal_owners.edit',
                'crm.pipelines.create',
                'crm.pipelines.edit',
                'crm.pipelines.delete',
                'crm.loss_reasons.create',
                'crm.loss_reasons.edit',
                'crm.loss_reasons.delete',
            ],
            RolesEnum::SELLER->label() => $operational,
            RolesEnum::ANALYST->label() => $operational,
        ];
    }

    /**
     * Sincroniza um tenant já provisionado com o plano dele: calcula as
     * permissões pelo catálogo central e as aplica no banco do tenant.
     */
    public function sync(Tenant $tenant): void
    {
        $permissions = $this->forTenant($tenant);

        $tenant->run(function () use ($permissions): void {
            DB::transaction(fn () => $this->apply($permissions));
        });
    }
}
