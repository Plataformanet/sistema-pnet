<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\StoreCrmLossReasonRequest;
use App\Http\Requests\UpdateCrmLossReasonRequest;
use App\Services\CrmLossReasonService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmLossReasonController extends Controller
{
    public function __construct(protected CrmLossReasonService $crmLossReasonService) {}

    public function store(StoreCrmLossReasonRequest $request): RedirectResponse
    {
        try {
            $this->crmLossReasonService->store($request->validated(), tenant());

            return redirect()->back()->with('success', 'Motivo criado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao criar motivo de perda no CRM', $this->failureContext(null, $th));

            return redirect()->back()->with('error', 'Erro ao criar o motivo!');
        }
    }

    public function update(UpdateCrmLossReasonRequest $request, int $id): RedirectResponse
    {
        try {
            $this->crmLossReasonService->update($id, $request->validated(), tenant());

            return redirect()->back()->with('success', 'Motivo atualizado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar motivo de perda no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar o motivo!');
        }
    }

    public function toggleActive(Request $request, int $id): RedirectResponse
    {
        try {
            $lossReason = $this->crmLossReasonService->toggleActive($id, tenant());

            return redirect()->back()->with('success', $lossReason->is_active ? 'Motivo ativado com sucesso!' : 'Motivo desativado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao ativar ou desativar motivo de perda no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao ativar ou desativar o motivo!');
        }
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        try {
            $this->crmLossReasonService->delete($id, tenant());

            return redirect()->back()->with('success', 'Motivo excluído com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao excluir motivo de perda no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao excluir o motivo!');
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
