<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * specs/002-crm-funil-vendas (P-05, P20): dados de referência do CRM, em todos
 * os tenants, com ou sem o módulo. Cria o "Funil padrão" com as quatro etapas
 * e os seis motivos de perda. Só usa query builder e é idempotente: o funil e
 * os motivos são achados pelo `code`.
 */
return new class extends Migration
{
    private const DEFAULT_PIPELINE_CODE = 'default';

    /**
     * @var array<int, array{name: string, order: int, probability: int, color: string}>
     */
    private array $stages = [
        ['name' => 'Prospecção', 'order' => 1, 'probability' => 10, 'color' => '#64748b'],
        ['name' => 'Qualificação', 'order' => 2, 'probability' => 30, 'color' => '#3b82f6'],
        ['name' => 'Orçamento enviado', 'order' => 3, 'probability' => 60, 'color' => '#8b5cf6'],
        ['name' => 'Negociação', 'order' => 4, 'probability' => 80, 'color' => '#f59e0b'],
    ];

    /**
     * @var array<int, array{code: string, name: string, is_system: bool}>
     */
    private array $lossReasons = [
        ['code' => 'price', 'name' => 'Preço', 'is_system' => false],
        ['code' => 'competitor', 'name' => 'Concorrente', 'is_system' => false],
        ['code' => 'deadline', 'name' => 'Prazo', 'is_system' => false],
        ['code' => 'withdrawal', 'name' => 'Desistência', 'is_system' => false],
        ['code' => 'proposal_canceled', 'name' => 'Proposta cancelada', 'is_system' => true],
        ['code' => 'proposal_deleted', 'name' => 'Proposta excluída', 'is_system' => true],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $this->seedDefaultPipeline();
            $this->seedLossReasons();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Apaga o funil `default` e as etapas dele só se nenhuma oportunidade
     * (inclusive excluída) apontar para eles, e só os motivos sem uso.
     */
    public function down(): void
    {
        DB::transaction(function () {
            $pipelineId = DB::table('crm_pipelines')->where('code', self::DEFAULT_PIPELINE_CODE)->value('id');

            if ($pipelineId !== null) {
                $stageIds = DB::table('crm_stages')->where('crm_pipeline_id', $pipelineId)->pluck('id');

                $isUsed = DB::table('crm_deals')
                    ->where('crm_pipeline_id', $pipelineId)
                    ->orWhereIn('crm_stage_id', $stageIds)
                    ->exists();

                if (! $isUsed) {
                    DB::table('crm_stages')->where('crm_pipeline_id', $pipelineId)->delete();
                    DB::table('crm_pipelines')->where('id', $pipelineId)->delete();
                }
            }

            DB::table('crm_loss_reasons')
                ->whereIn('code', array_column($this->lossReasons, 'code'))
                ->whereNotIn('id', DB::table('crm_deals')->whereNotNull('crm_loss_reason_id')->select('crm_loss_reason_id'))
                ->delete();
        });
    }

    /**
     * Cria o funil padrão com as etapas, se ainda não existir. Ele só nasce
     * como padrão se nenhum outro funil já for o padrão.
     */
    private function seedDefaultPipeline(): void
    {
        if (DB::table('crm_pipelines')->where('code', self::DEFAULT_PIPELINE_CODE)->exists()) {
            return;
        }

        $now = now();

        $pipelineId = DB::table('crm_pipelines')->insertGetId([
            'name' => 'Funil padrão',
            'code' => self::DEFAULT_PIPELINE_CODE,
            'is_default' => ! DB::table('crm_pipelines')->where('is_default', true)->exists(),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('crm_stages')->insert(array_map(fn (array $stage) => [
            ...$stage,
            'crm_pipeline_id' => $pipelineId,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->stages));
    }

    /**
     * Insere os motivos de perda que faltarem, pelo `code`.
     */
    private function seedLossReasons(): void
    {
        $existingCodes = DB::table('crm_loss_reasons')
            ->whereIn('code', array_column($this->lossReasons, 'code'))
            ->pluck('code')
            ->all();

        $now = now();

        $missing = array_values(array_filter(
            $this->lossReasons,
            fn (array $reason) => ! in_array($reason['code'], $existingCodes, true),
        ));

        if ($missing === []) {
            return;
        }

        DB::table('crm_loss_reasons')->insert(array_map(fn (array $reason) => [
            ...$reason,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $missing));
    }
};
