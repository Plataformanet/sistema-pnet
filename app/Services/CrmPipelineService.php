<?php

namespace App\Services;

use App\Enums\CrmDealStatusEnum;
use App\Exceptions\CrmCatalogRefusalException;
use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Funis e etapas do CRM (P11, P12). Um funil ou uma etapa em uso é
 * desativado, não excluído; o funil padrão não pode ser excluído nem
 * desativado, e todo funil mantém ao menos uma etapa ativa. As contagens de
 * uso incluem as oportunidades excluídas, porque as FKs `restrict` também
 * valem para elas.
 */
class CrmPipelineService
{
    private const DEFAULT_PIPELINE_REFUSAL = 'O funil padrão não pode ser excluído nem desativado.';

    private const LAST_ACTIVE_STAGE_REFUSAL = 'O funil precisa ter ao menos uma etapa ativa.';

    private const EMPTY_STAGES_REFUSAL = 'Informe ao menos uma etapa.';

    /**
     * Cria o funil com as etapas informadas (ao menos uma), em ordem de 1 a N.
     *
     * @param  array{name: string, stages: array<int, array{name: string, color: string, probability: int}>}  $data
     *
     * @throws ValidationException em `stages` quando não vem nenhuma etapa.
     */
    public function store(array $data, Tenant $tenant): CrmPipeline
    {
        return $tenant->run(fn () => DB::transaction(function () use ($data) {
            if (($data['stages'] ?? []) === []) {
                throw ValidationException::withMessages(['stages' => self::EMPTY_STAGES_REFUSAL]);
            }

            $pipeline = CrmPipeline::create([
                'name' => $data['name'],
                'is_default' => false,
                'is_active' => true,
            ]);

            foreach (array_values($data['stages']) as $index => $stage) {
                $pipeline->stages()->create([
                    'name' => $stage['name'],
                    'color' => $stage['color'],
                    'probability' => $stage['probability'],
                    'order' => $index + 1,
                    'is_active' => true,
                ]);
            }

            return $pipeline->load('stages');
        }));
    }

    /**
     * Muda só o nome do funil.
     *
     * @param  array{name: string}  $data
     */
    public function update(int $id, array $data, Tenant $tenant): CrmPipeline
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $data) {
            $pipeline = CrmPipeline::lockForUpdate()->findOrFail($id);
            $pipeline->update(['name' => $data['name']]);

            return $pipeline;
        }));
    }

    /**
     * Exclui um funil sem nenhuma oportunidade, inclusive excluída. As etapas
     * são apagadas antes do funil, porque a FK é `restrict`.
     *
     * @throws CrmCatalogRefusalException quando o funil é o padrão ou tem oportunidade.
     */
    public function delete(int $id, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($id) {
            $pipeline = CrmPipeline::lockForUpdate()->findOrFail($id);

            if ($pipeline->is_default) {
                throw new CrmCatalogRefusalException(self::DEFAULT_PIPELINE_REFUSAL);
            }

            if (CrmDeal::withTrashed()->where('crm_pipeline_id', $pipeline->id)->exists()) {
                throw new CrmCatalogRefusalException('Este funil tem oportunidades: desative-o em vez de excluir.');
            }

            CrmStage::where('crm_pipeline_id', $pipeline->id)->delete();
            $pipeline->delete();
        }));
    }

    /**
     * Marca o funil como padrão e desmarca os outros, com os funis bloqueados.
     *
     * @throws CrmCatalogRefusalException quando o funil está desativado.
     */
    public function setDefault(int $id, Tenant $tenant): CrmPipeline
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id) {
            CrmPipeline::lockForUpdate()->get(['id']);
            $pipeline = CrmPipeline::findOrFail($id);

            if (! $pipeline->is_active) {
                throw new CrmCatalogRefusalException('Um funil desativado não pode ser o padrão.');
            }

            CrmPipeline::where('is_default', true)->whereKeyNot($pipeline->id)->update(['is_default' => false]);
            $pipeline->update(['is_default' => true]);

            return $pipeline;
        }));
    }

    /**
     * Liga e desliga o funil.
     *
     * @throws CrmCatalogRefusalException ao desativar o padrão ou um funil com oportunidade aberta.
     */
    public function togglePipelineActive(int $id, Tenant $tenant): CrmPipeline
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id) {
            $pipeline = CrmPipeline::lockForUpdate()->findOrFail($id);

            if ($pipeline->is_active) {
                if ($pipeline->is_default) {
                    throw new CrmCatalogRefusalException(self::DEFAULT_PIPELINE_REFUSAL);
                }

                if (CrmDeal::where('crm_pipeline_id', $pipeline->id)->where('status', CrmDealStatusEnum::OPEN)->exists()) {
                    throw new CrmCatalogRefusalException('Este funil tem oportunidades em aberto: mova-as antes de desativá-lo.');
                }
            }

            $pipeline->update(['is_active' => ! $pipeline->is_active]);

            return $pipeline;
        }));
    }

    /**
     * Cria uma etapa no fim do funil (`order = max + 1`), com as etapas do
     * funil bloqueadas.
     *
     * @param  array{name: string, color: string, probability: int}  $data
     */
    public function storeStage(int $pipelineId, array $data, Tenant $tenant): CrmStage
    {
        return $tenant->run(fn () => DB::transaction(function () use ($pipelineId, $data) {
            $pipeline = CrmPipeline::findOrFail($pipelineId);
            $stages = $this->lockStages($pipeline->id);

            return $pipeline->stages()->create([
                'name' => $data['name'],
                'color' => $data['color'],
                'probability' => $data['probability'],
                'order' => (int) $stages->max('order') + 1,
                'is_active' => true,
            ]);
        }));
    }

    /**
     * Muda o nome, a probabilidade e a cor da etapa.
     *
     * @param  array{name?: string, color?: string, probability?: int}  $data
     */
    public function updateStage(int $id, array $data, Tenant $tenant): CrmStage
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $data) {
            $stage = CrmStage::lockForUpdate()->findOrFail($id);
            $stage->update(Arr::only($data, ['name', 'probability', 'color']));

            return $stage;
        }));
    }

    /**
     * Exclui uma etapa sem nenhuma oportunidade, inclusive excluída.
     *
     * @throws CrmCatalogRefusalException quando a etapa tem oportunidade ou é a última ativa do funil.
     */
    public function deleteStage(int $id, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($id) {
            $stage = CrmStage::findOrFail($id);
            $stages = $this->lockStages($stage->crm_pipeline_id);
            $stage = $stages->firstWhere('id', $stage->id);

            if (CrmDeal::withTrashed()->where('crm_stage_id', $stage->id)->exists()) {
                throw new CrmCatalogRefusalException('Esta etapa tem oportunidades: desative-a em vez de excluir.');
            }

            if ($this->isLastActiveStage($stage, $stages)) {
                throw new CrmCatalogRefusalException(self::LAST_ACTIVE_STAGE_REFUSAL);
            }

            $stage->delete();
        }));
    }

    /**
     * Liga e desliga a etapa.
     *
     * @throws CrmCatalogRefusalException ao desativar a última etapa ativa do funil ou uma etapa com oportunidade aberta.
     */
    public function toggleStageActive(int $id, Tenant $tenant): CrmStage
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id) {
            $stage = CrmStage::findOrFail($id);
            $stages = $this->lockStages($stage->crm_pipeline_id);
            $stage = $stages->firstWhere('id', $stage->id);

            if ($stage->is_active) {
                if ($this->isLastActiveStage($stage, $stages)) {
                    throw new CrmCatalogRefusalException(self::LAST_ACTIVE_STAGE_REFUSAL);
                }

                if (CrmDeal::where('crm_stage_id', $stage->id)->where('status', CrmDealStatusEnum::OPEN)->exists()) {
                    throw new CrmCatalogRefusalException('Esta etapa tem oportunidades em aberto: mova-as antes de desativá-la.');
                }
            }

            $stage->update(['is_active' => ! $stage->is_active]);

            return $stage;
        }));
    }

    /**
     * Regrava a ordem das etapas de 1 a N, na ordem de `$stageIds`, com as
     * etapas do funil bloqueadas. A lista precisa ter exatamente as etapas do
     * funil, sem repetir.
     *
     * @param  array<int, int>  $stageIds
     *
     * @throws ValidationException em `stage_ids` quando a lista difere das etapas do funil.
     */
    public function reorderStages(int $pipelineId, array $stageIds, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($pipelineId, $stageIds) {
            $pipeline = CrmPipeline::findOrFail($pipelineId);
            $currentIds = $this->lockStages($pipeline->id)->pluck('id')->sort()->values()->all();

            $requestedIds = array_map('intval', array_values($stageIds));
            $sortedRequestedIds = $requestedIds;
            sort($sortedRequestedIds);

            if ($sortedRequestedIds !== $currentIds) {
                throw ValidationException::withMessages([
                    'stage_ids' => 'Informe todas as etapas do funil, sem repetir.',
                ]);
            }

            foreach ($requestedIds as $index => $stageId) {
                CrmStage::whereKey($stageId)->update(['order' => $index + 1]);
            }
        }));
    }

    /**
     * Etapas do funil, bloqueadas até o fim da transação.
     *
     * @return Collection<int, CrmStage>
     */
    private function lockStages(int $pipelineId): Collection
    {
        return CrmStage::where('crm_pipeline_id', $pipelineId)->orderBy('order')->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, CrmStage>  $stages
     */
    private function isLastActiveStage(CrmStage $stage, Collection $stages): bool
    {
        return $stage->is_active && $stages->where('is_active', true)->count() === 1;
    }
}
