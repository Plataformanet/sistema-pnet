<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * specs/001-servicos-unificados (J5): o orçamento de Documentações passa a usar o
 * catálogo do módulo Serviços, então Documentações exige Serviços.
 *
 * Remove do catálogo central `documents.billable_services.*`, acrescenta o ID de
 * `services` ao `requires_modules` de `documents` e corrige os planos e os
 * tenants que já têm Documentações. Idempotente: só insere ou altera o que falta.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{name: string, display_name: string}>
     */
    private array $removedPermissions = [
        ['name' => 'documents.billable_services.view', 'display_name' => 'Serviços Cobráveis (Visualizar)'],
        ['name' => 'documents.billable_services.edit', 'display_name' => 'Serviços Cobráveis (Editar)'],
        ['name' => 'documents.billable_services.create', 'display_name' => 'Serviços Cobráveis (Criar)'],
        ['name' => 'documents.billable_services.delete', 'display_name' => 'Serviços Cobráveis (Excluir)'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('permissions')->whereIn('name', array_column($this->removedPermissions, 'name'))->delete();

        $documentsId = DB::table('modules')->where('slug', 'documents')->value('id');
        $servicesId = DB::table('modules')->where('slug', 'services')->value('id');

        if ($documentsId === null || $servicesId === null) {
            return;
        }

        $now = now();

        $this->addRequirement((int) $documentsId, (int) $servicesId, $now);
        $this->syncPlans((int) $documentsId, (int) $servicesId, $now);
        $this->syncTenants((int) $documentsId, (int) $servicesId, $now);
    }

    /**
     * Reverse the migrations.
     *
     * Não desfaz as mudanças em `plan_modules` e `tenant_modules`: não há como
     * separá-las do que já existia, e removê-las tiraria Serviços de quem já tinha.
     */
    public function down(): void
    {
        $documentsId = DB::table('modules')->where('slug', 'documents')->value('id');
        $servicesId = DB::table('modules')->where('slug', 'services')->value('id');

        if ($documentsId === null) {
            return;
        }

        $now = now();

        if ($servicesId !== null) {
            $requires = array_values(array_filter(
                $this->requiredModules((int) $documentsId),
                fn (int $id) => $id !== (int) $servicesId,
            ));

            DB::table('modules')->where('id', $documentsId)->update([
                'requires_modules' => $requires === [] ? null : json_encode($requires),
                'updated_at' => $now,
            ]);
        }

        $existing = DB::table('permissions')
            ->whereIn('name', array_column($this->removedPermissions, 'name'))
            ->pluck('name')
            ->all();

        $rows = collect($this->removedPermissions)
            ->reject(fn (array $permission) => in_array($permission['name'], $existing, true))
            ->map(fn (array $permission) => [
                'module_id' => $documentsId,
                'name' => $permission['name'],
                'display_name' => $permission['display_name'],
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        if ($rows !== []) {
            DB::table('permissions')->insert($rows);
        }
    }

    /**
     * @return array<int, int>
     */
    private function requiredModules(int $documentsId): array
    {
        $raw = DB::table('modules')->where('id', $documentsId)->value('requires_modules');
        $decoded = $raw === null ? [] : json_decode($raw, true);

        return array_map('intval', is_array($decoded) ? $decoded : []);
    }

    private function addRequirement(int $documentsId, int $servicesId, Carbon $now): void
    {
        $requires = $this->requiredModules($documentsId);

        if (in_array($servicesId, $requires, true)) {
            return;
        }

        $requires[] = $servicesId;

        DB::table('modules')->where('id', $documentsId)->update([
            'requires_modules' => json_encode($requires),
            'updated_at' => $now,
        ]);
    }

    /**
     * Plano com Documentações incluído passa a incluir Serviços; plano com
     * Documentações como add-on passa a ter Serviços como add-on sem custo.
     */
    private function syncPlans(int $documentsId, int $servicesId, Carbon $now): void
    {
        $documentsRows = DB::table('plan_modules')->where('module_id', $documentsId)->get(['plan_id', 'is_included']);

        foreach ($documentsRows as $documentsRow) {
            $documentsIncluded = (bool) $documentsRow->is_included;
            $servicesRow = DB::table('plan_modules')
                ->where('plan_id', $documentsRow->plan_id)
                ->where('module_id', $servicesId)
                ->first(['id', 'is_included', 'deleted_at']);

            if ($servicesRow === null) {
                DB::table('plan_modules')->insert([
                    'plan_id' => $documentsRow->plan_id,
                    'module_id' => $servicesId,
                    'is_included' => $documentsIncluded,
                    'additional_price' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

            if ($servicesRow->deleted_at !== null) {
                DB::table('plan_modules')->where('id', $servicesRow->id)->update([
                    'deleted_at' => null,
                    'is_included' => $documentsIncluded,
                    'additional_price' => 0,
                    'updated_at' => $now,
                ]);

                continue;
            }

            if ($documentsIncluded && ! $servicesRow->is_included) {
                DB::table('plan_modules')->where('id', $servicesRow->id)->update([
                    'is_included' => true,
                    'additional_price' => 0,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Tenant com Documentações ativo e sem Serviços ativo ganha Serviços: insere
     * a linha ou reativa a de maior `id`. "Ativo" segue `Tenant::activeModules()`,
     * que não filtra o soft delete do pivô.
     */
    private function syncTenants(int $documentsId, int $servicesId, Carbon $now): void
    {
        $active = fn (Builder $query) => $query
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now));

        $tenantIds = DB::table('tenant_modules')
            ->where('module_id', $documentsId)
            ->where($active)
            ->distinct()
            ->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $servicesRows = DB::table('tenant_modules')->where('tenant_id', $tenantId)->where('module_id', $servicesId);

            if ((clone $servicesRows)->where($active)->exists()) {
                continue;
            }

            $latestId = (clone $servicesRows)->max('id');

            if ($latestId === null) {
                DB::table('tenant_modules')->insert([
                    'tenant_id' => $tenantId,
                    'module_id' => $servicesId,
                    'is_active' => true,
                    'activated_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

            DB::table('tenant_modules')->where('id', $latestId)->update([
                'is_active' => true,
                'expires_at' => null,
                'deleted_at' => null,
                'updated_at' => $now,
            ]);
        }
    }
};
