<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\StoreCrmPipelineRequest;
use App\Http\Requests\UpdateCrmPipelineRequest;
use App\Services\CrmPipelineService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmPipelineController extends Controller
{
    public function __construct(protected CrmPipelineService $crmPipelineService) {}

    public function store(StoreCrmPipelineRequest $request): RedirectResponse
    {
        try {
            $this->crmPipelineService->store($request->validated(), tenant());

            return redirect()->back()->with('success', 'Funil criado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao criar funil no CRM', $this->failureContext(null, $th));

            return redirect()->back()->with('error', 'Erro ao criar o funil!');
        }
    }

    public function update(UpdateCrmPipelineRequest $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->update($id, $request->validated(), tenant());

            return redirect()->back()->with('success', 'Funil atualizado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar funil no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar o funil!');
        }
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->delete($id, tenant());

            return redirect()->back()->with('success', 'Funil excluído com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao excluir funil no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao excluir o funil!');
        }
    }

    public function setDefault(Request $request, int $id): RedirectResponse
    {
        try {
            $this->crmPipelineService->setDefault($id, tenant());

            return redirect()->back()->with('success', 'Funil padrão alterado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao definir o funil padrão no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao alterar o funil padrão!');
        }
    }

    public function toggleActive(Request $request, int $id): RedirectResponse
    {
        try {
            $pipeline = $this->crmPipelineService->togglePipelineActive($id, tenant());

            return redirect()->back()->with('success', $pipeline->is_active ? 'Funil ativado com sucesso!' : 'Funil desativado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao ativar ou desativar funil no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao ativar ou desativar o funil!');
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
