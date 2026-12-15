<?php

use App\Exceptions\CrmCatalogRefusalException;
use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Services\CrmPipelineService;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->service = app(CrmPipelineService::class);
});

/**
 * Funil do usuário com as etapas informadas (`true` = ativa).
 *
 * @param  array<int, bool>  $stages
 */
function crmPipelineWithStages(array $stages = [true], array $attributes = []): CrmPipeline
{
    $pipeline = CrmPipeline::factory()->create($attributes);

    foreach ($stages as $isActive) {
        CrmStage::factory()->create(['crm_pipeline_id' => $pipeline->id, 'is_active' => $isActive]);
    }

    return $pipeline;
}

/**
 * Mensagem da recusa de catálogo lançada pela chamada (nula se não lançar).
 */
function crmPipelineRefusal(callable $callback): ?string
{
    try {
        $callback();
    } catch (CrmCatalogRefusalException $e) {
        return $e->getMessage();
    }

    return null;
}

test('store cria o funil com as etapas em ordem de 1 a N, não padrão e ativo', function () {
    $this->tenant->run(function () {
        $pipeline = $this->service->store([
            'name' => 'Funil de locação',
            'stages' => [
                ['name' => 'Contato', 'color' => '#64748b', 'probability' => 10],
                ['name' => 'Visita', 'color' => '#3b82f6', 'probability' => 50],
            ],
        ], $this->tenant);

        expect($pipeline->is_default)->toBeFalse()
            ->and($pipeline->is_active)->toBeTrue()
            ->and($pipeline->stages()->pluck('order', 'name')->all())->toBe(['Contato' => 1, 'Visita' => 2]);
    });
});

test('store recusa um funil sem etapas, em stages, e não grava nada', function (array $data) {
    $this->tenant->run(function () use ($data) {
        $countBefore = CrmPipeline::count();

        try {
            $this->service->store($data, $this->tenant);
            $errors = null;
        } catch (ValidationException $e) {
            $errors = $e->errors();
        }

        expect($errors)->toBe(['stages' => ['Informe ao menos uma etapa.']])
            ->and(CrmPipeline::count())->toBe($countBefore);
    });
})->with([
    'stages vazio' => [['name' => 'Funil vazio', 'stages' => []]],
    'sem a chave stages' => [['name' => 'Funil vazio']],
]);

test('excluir funil recusa, nesta ordem, o padrão e o funil com oportunidade; sem uso, apaga o funil e as etapas', function () {
    $this->tenant->run(function () {
        $default = CrmPipeline::where('code', 'default')->firstOrFail();
        $used = crmPipelineWithStages();
        CrmDeal::factory()->inPipeline($used)->create();
        $free = crmPipelineWithStages([true, false]);

        expect(crmPipelineRefusal(fn () => $this->service->delete($default->id, $this->tenant)))
            ->toBe('O funil padrão não pode ser excluído nem desativado.')
            ->and(crmPipelineRefusal(fn () => $this->service->delete($used->id, $this->tenant)))
            ->toBe('Este funil tem oportunidades: desative-o em vez de excluir.');

        $this->service->delete($free->id, $this->tenant);

        expect(CrmPipeline::find($free->id))->toBeNull()
            ->and(CrmStage::where('crm_pipeline_id', $free->id)->count())->toBe(0)
            ->and(CrmPipeline::find($used->id))->not->toBeNull();
    });
});

test('excluir etapa recusa a etapa com oportunidade e a última ativa, inclusive num funil com etapas inativas', function () {
    $this->tenant->run(function () {
        $pipeline = crmPipelineWithStages([true, true]);
        [$usedStage, $freeStage] = $pipeline->stages()->get()->all();
        CrmDeal::factory()->inPipeline($pipeline)->create(['crm_stage_id' => $usedStage->id]);

        expect(crmPipelineRefusal(fn () => $this->service->deleteStage($usedStage->id, $this->tenant)))
            ->toBe('Esta etapa tem oportunidades: desative-a em vez de excluir.');

        $single = crmPipelineWithStages([false, true, false]);
        $onlyActive = $single->stages()->where('is_active', true)->sole();

        expect(crmPipelineRefusal(fn () => $this->service->deleteStage($onlyActive->id, $this->tenant)))
            ->toBe('O funil precisa ter ao menos uma etapa ativa.');

        $this->service->deleteStage($freeStage->id, $this->tenant);
        $this->service->deleteStage($single->stages()->where('is_active', false)->first()->id, $this->tenant);

        expect(CrmStage::find($freeStage->id))->toBeNull()
            ->and($single->stages()->count())->toBe(2);
    });
});

test('uma oportunidade excluída também impede excluir o funil e a etapa, com CrmCatalogRefusalException', function () {
    $this->tenant->run(function () {
        $pipeline = crmPipelineWithStages([true, true]);
        $stage = $pipeline->stages()->first();
        $deal = CrmDeal::factory()->inPipeline($pipeline)->create(['crm_stage_id' => $stage->id]);
        $deal->delete();

        expect(fn () => $this->service->delete($pipeline->id, $this->tenant))->toThrow(CrmCatalogRefusalException::class)
            ->and(fn () => $this->service->deleteStage($stage->id, $this->tenant))->toThrow(CrmCatalogRefusalException::class);

        expect(CrmPipeline::find($pipeline->id))->not->toBeNull()
            ->and(CrmStage::find($stage->id))->not->toBeNull();
    });
});

test('togglePipelineActive recusa o padrão e o funil com oportunidade aberta, e liga e desliga os outros', function () {
    $this->tenant->run(function () {
        $default = CrmPipeline::where('code', 'default')->firstOrFail();
        $withOpen = crmPipelineWithStages();
        CrmDeal::factory()->inPipeline($withOpen)->create();
        $withWon = crmPipelineWithStages();
        CrmDeal::factory()->inPipeline($withWon)->won()->create();

        expect(crmPipelineRefusal(fn () => $this->service->togglePipelineActive($default->id, $this->tenant)))
            ->toBe('O funil padrão não pode ser excluído nem desativado.')
            ->and(crmPipelineRefusal(fn () => $this->service->togglePipelineActive($withOpen->id, $this->tenant)))
            ->toBe('Este funil tem oportunidades em aberto: mova-as antes de desativá-lo.');

        expect($this->service->togglePipelineActive($withWon->id, $this->tenant)->is_active)->toBeFalse()
            ->and($this->service->togglePipelineActive($withWon->id, $this->tenant)->is_active)->toBeTrue();
    });
});

test('toggleStageActive recusa a última etapa ativa e a etapa com oportunidade aberta', function () {
    $this->tenant->run(function () {
        $single = crmPipelineWithStages([true, false]);
        $onlyActive = $single->stages()->where('is_active', true)->sole();

        expect(crmPipelineRefusal(fn () => $this->service->toggleStageActive($onlyActive->id, $this->tenant)))
            ->toBe('O funil precisa ter ao menos uma etapa ativa.');

        $pipeline = crmPipelineWithStages([true, true]);
        [$withOpen, $other] = $pipeline->stages()->get()->all();
        CrmDeal::factory()->inPipeline($pipeline)->create(['crm_stage_id' => $withOpen->id]);

        expect(crmPipelineRefusal(fn () => $this->service->toggleStageActive($withOpen->id, $this->tenant)))
            ->toBe('Esta etapa tem oportunidades em aberto: mova-as antes de desativá-la.');

        expect($this->service->toggleStageActive($other->id, $this->tenant)->is_active)->toBeFalse()
            ->and($this->service->toggleStageActive($other->id, $this->tenant)->is_active)->toBeTrue();
    });
});

test('setDefault deixa um só padrão e recusa um funil inativo', function () {
    $this->tenant->run(function () {
        $pipeline = crmPipelineWithStages();
        $inactive = crmPipelineWithStages([true], ['is_active' => false]);

        $this->service->setDefault($pipeline->id, $this->tenant);

        expect(CrmPipeline::where('is_default', true)->pluck('id')->all())->toBe([$pipeline->id]);

        expect(crmPipelineRefusal(fn () => $this->service->setDefault($inactive->id, $this->tenant)))
            ->toBe('Um funil desativado não pode ser o padrão.')
            ->and(CrmPipeline::where('is_default', true)->pluck('id')->all())->toBe([$pipeline->id]);
    });
});

test('storeStage entra com order = max + 1', function () {
    $this->tenant->run(function () {
        $pipeline = crmPipelineWithStages([true, false, true]);

        $stage = $this->service->storeStage($pipeline->id, ['name' => 'Nova', 'color' => '#f59e0b', 'probability' => 70], $this->tenant);

        expect($stage->order)->toBe(4)
            ->and($stage->crm_pipeline_id)->toBe($pipeline->id)
            ->and($stage->is_active)->toBeTrue();
    });
});

test('reorderStages recusa lista incompleta ou repetida e, com a lista completa, regrava a ordem de 1 a N', function () {
    $this->tenant->run(function () {
        $pipeline = crmPipelineWithStages([true, true, false]);
        [$first, $second, $third] = $pipeline->stages()->pluck('id')->all();

        foreach ([[$first, $second], [$first, $second, $second], [$first, $second, $third, CrmStage::factory()->create()->id]] as $stageIds) {
            try {
                $this->service->reorderStages($pipeline->id, $stageIds, $this->tenant);
                $this->fail('A lista deveria ser recusada.');
            } catch (ValidationException $e) {
                expect($e->errors())->toHaveKey('stage_ids');
            }
        }

        $this->service->reorderStages($pipeline->id, [$third, $first, $second], $this->tenant);

        expect($pipeline->stages()->pluck('id')->all())->toBe([$third, $first, $second])
            ->and($pipeline->stages()->pluck('order')->all())->toBe([1, 2, 3]);
    });
});
