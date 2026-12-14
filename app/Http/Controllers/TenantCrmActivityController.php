<?php

namespace App\Http\Controllers;

use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\StoreCrmActivityRequest;
use App\Http\Requests\UpdateCrmActivityRequest;
use App\Services\CrmActivityService;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmActivityController extends Controller
{
    public function __construct(
        protected CrmDealService $crmDealService,
        protected CrmActivityService $crmActivityService,
    ) {}

    /**
     * Basta ver a oportunidade para registrar uma atividade.
     */
    public function store(StoreCrmActivityRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('view', $this->crmDealService->findById($id, tenant()));

        try {
            $this->crmActivityService->store($id, $request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Atividade registrada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao registrar atividade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao registrar a atividade!');
        }
    }

    public function update(UpdateCrmActivityRequest $request, int $id): RedirectResponse
    {
        $activity = $this->crmActivityService->findById($id, tenant());

        Gate::authorize('updateActivity', [$activity->deal, $activity]);

        try {
            $this->crmActivityService->update($id, $request->validated(), $request->user(), tenant());

            return redirect()->back()->with('success', 'Atividade atualizada com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao atualizar atividade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao atualizar a atividade!');
        }
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $activity = $this->crmActivityService->findById($id, tenant());

        Gate::authorize('deleteActivity', [$activity->deal, $activity]);

        try {
            $this->crmActivityService->delete($id, $request->user(), tenant());

            return redirect()->back()->with('success', 'Atividade excluída com sucesso!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao excluir atividade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao excluir a atividade!');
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
