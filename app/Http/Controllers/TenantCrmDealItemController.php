<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\StoreCrmDealItemRequest;
use App\Http\Requests\UpdateCrmDealItemRequest;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmDealItemController extends Controller
{
    public function __construct(protected CrmDealService $crmDealService) {}

    public function store(StoreCrmDealItemRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->storeItem($id, $request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Item adicionado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao adicionar item da oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao adicionar o item!');
        }
    }

    public function update(UpdateCrmDealItemRequest $request, int $id, int $itemId): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->updateItem($id, $itemId, $request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Item atualizado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar item da oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar o item!');
        }
    }

    public function destroy(Request $request, int $id, int $itemId): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->deleteItem($id, $itemId, $request->user(), tenant());

            return redirect()->back()->with('success', 'Item removido com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao remover item da oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao remover o item!');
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
