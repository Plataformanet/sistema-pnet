<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\StoreCrmDealRequest;
use App\Http\Requests\UpdateCrmDealRequest;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmDealController extends Controller
{
    public function __construct(protected CrmDealService $crmDealService) {}

    public function store(StoreCrmDealRequest $request): RedirectResponse
    {
        try {
            $this->crmDealService->store($request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Oportunidade criada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao criar oportunidade no CRM', $this->failureContext(null, $th));

            return redirect()->back()->with('error', 'Erro ao criar oportunidade!');
        }
    }

    public function update(UpdateCrmDealRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->update($id, $request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Oportunidade atualizada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar oportunidade!');
        }
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->delete($id, $request->user(), tenant());

            return redirect()->back()->with('success', 'Oportunidade excluída com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao excluir oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao excluir oportunidade!');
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
