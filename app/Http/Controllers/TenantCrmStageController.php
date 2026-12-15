<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\ReorderCrmStagesRequest;
use App\Http\Requests\StoreCrmStageRequest;
use App\Http\Requests\UpdateCrmStageRequest;
use App\Services\CrmPipelineService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmStageController extends Controller
{
    public function __construct(protected CrmPipelineService $crmPipelineService) {}

    public function store(StoreCrmStageRequest $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->storeStage($id, $request->validated(), tenant());

            return redirect()->back()->with('success', 'Etapa criada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao criar etapa no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao criar a etapa!');
        }
    }

    public function reorder(ReorderCrmStagesRequest $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->reorderStages($id, array_map('intval', $request->validated('stage_ids')), tenant());

            return redirect()->back()->with('success', 'Ordem das etapas atualizada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao reordenar etapas no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar a ordem das etapas!');
        }
    }

    public function update(UpdateCrmStageRequest $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->updateStage($id, $request->validated(), tenant());

            return redirect()->back()->with('success', 'Etapa atualizada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar etapa no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar a etapa!');
        }
    }

    public function toggleActive(Request $request, int $id): RedirectResponse
    {
        try {
            $stage = $this->crmPipelineService->toggleStageActive($id, tenant());

            return redirect()->back()->with('success', $stage->is_active ? 'Etapa ativada com sucesso!' : 'Etapa desativada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao ativar ou desativar etapa no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao ativar ou desativar a etapa!');
        }
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->deleteStage($id, tenant());

            return redirect()->back()->with('success', 'Etapa excluída com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao excluir etapa no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao excluir a etapa!');
        }
    }

    /**
     * Contexto do log de falha inesperada (P-08): sem payload, sem mensagem e
     * sem o objeto da exceção.
     *
     * @return array<string, mixed>
     */
    private function failureContext(?int $id, \Throwable $th): array
    {
        return array_filter([
            'tenant' => tenant()->getTenantKey(),
            'id' => $id,
            'exception' => $th::class,
            'sqlstate' => $th instanceof QueryException ? $th->getCode() : null,
        ], fn ($value) => $value !== null);
    }
}
