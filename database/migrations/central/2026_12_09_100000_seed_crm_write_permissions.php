<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * specs/002-crm-funil-vendas (P6): acrescenta ao módulo CRM as permissões de
 * escrita, de visibilidade e de gestão do funil. Com `crm.deals.view` e
 * `crm.pipelines.view`, que já existem, o módulo passa a ter 15 `crm.*`.
 *
 * Idempotente por `name`: só insere o que falta. Sem o módulo `crm`, não faz nada.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{name: string, display_name: string}>
     */
    private array $permissions = [
        ['name' => 'crm.deals.create', 'display_name' => 'Oportunidades (Criar)'],
        ['name' => 'crm.deals.edit', 'display_name' => 'Oportunidades (Editar)'],
        ['name' => 'crm.deals.delete', 'display_name' => 'Oportunidades (Excluir)'],
        ['name' => 'crm.all_deals.view', 'display_name' => 'Oportunidades de todos (Visualizar)'],
        ['name' => 'crm.all_deals.edit', 'display_name' => 'Oportunidades de todos (Editar)'],
        ['name' => 'crm.deal_owners.edit', 'display_name' => 'Dono da oportunidade (Editar)'],
        ['name' => 'crm.pipelines.create', 'display_name' => 'Funis (Criar)'],
        ['name' => 'crm.pipelines.edit', 'display_name' => 'Funis (Editar)'],
        ['name' => 'crm.pipelines.delete', 'display_name' => 'Funis (Excluir)'],
        ['name' => 'crm.loss_reasons.view', 'display_name' => 'Motivos de perda (Visualizar)'],
        ['name' => 'crm.loss_reasons.create', 'display_name' => 'Motivos de perda (Criar)'],
        ['name' => 'crm.loss_reasons.edit', 'display_name' => 'Motivos de perda (Editar)'],
        ['name' => 'crm.loss_reasons.delete', 'display_name' => 'Motivos de perda (Excluir)'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $moduleId = DB::table('modules')->where('slug', 'crm')->value('id');

        if ($moduleId === null) {
            return;
        }

        $now = now();

        $existing = DB::table('permissions')
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->pluck('name')
            ->all();

        $rows = collect($this->permissions)
            ->reject(fn (array $permission) => in_array($permission['name'], $existing, true))
            ->map(fn (array $permission) => [
                'module_id' => $moduleId,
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
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_column($this->permissions, 'name'))->delete();
    }
};
