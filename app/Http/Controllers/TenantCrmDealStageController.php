<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\ChangeCrmDealPipelineRequest;
use App\Http\Requests\MoveCrmDealStageRequest;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmDealStageController extends Controller
{
    public function __construct(protected CrmDealService $crmDealService) {}

    public function stage(MoveCrmDealStageRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->moveToStage($id, (int) $request->validated('crm_stage_id'), $request->user(), tenant());

            return redirect()->back()->with('success', 'Etapa alterada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao mover oportunidade de etapa no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao alterar a etapa!');
        }
    }

    public function pipeline(ChangeCrmDealPipelineRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->changePipeline($id, (int) $request->validated('crm_pipeline_id'), $request->user(), tenant());

            return redirect()->back()->with('success', 'Funil alterado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao trocar o funil da oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao alterar o funil!');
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
