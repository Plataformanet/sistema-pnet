<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\TransferCrmDealRequest;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantTransferCrmDealController extends Controller
{
    public function __construct(protected CrmDealService $crmDealService) {}

    /**
     * Troca o dono. Basta ver a oportunidade; a permissão
     * `crm.deal_owners.edit` vem da rota.
     */
    public function __invoke(TransferCrmDealRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('view', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmDealService->transfer($id, (int) $request->validated('user_id'), $request->user(), tenant());

            return redirect()->back()->with('success', 'Dono da oportunidade alterado com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao transferir oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao alterar o dono da oportunidade!');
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
