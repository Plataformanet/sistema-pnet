<?php

namespace App\Http\Controllers;

use App\Actions\Crm\LoseCrmDealAction;
use App\Actions\Crm\ReopenCrmDealAction;
use App\Actions\Crm\WinCrmDealAction;
use App\Exceptions\CrmCatalogRefusalException;
use App\Exceptions\CrmDealTransitionException;
use App\Http\Requests\LoseCrmDealRequest;
use App\Services\CrmDealService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantCrmDealStatusController extends Controller
{
    public function __construct(
        protected CrmDealService $crmDealService,
        protected WinCrmDealAction $winCrmDealAction,
        protected LoseCrmDealAction $loseCrmDealAction,
        protected ReopenCrmDealAction $reopenCrmDealAction,
    ) {}

    public function win(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->winCrmDealAction->handle($id, $request->user(), tenant());

            return redirect()->back()->with('success', 'Oportunidade marcada como ganha!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao marcar oportunidade como ganha no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao marcar a oportunidade como ganha!');
        }
    }

    public function lose(LoseCrmDealRequest $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->loseCrmDealAction->handle(
                $id,
                (int) $request->validated('crm_loss_reason_id'),
                $request->validated('lost_note'),
                $request->user(),
                tenant(),
            );

            return redirect()->back()->with('success', 'Oportunidade marcada como perdida!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao marcar oportunidade como perdida no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao marcar a oportunidade como perdida!');
        }
    }

    public function reopen(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('update', $this->crmDealService->findById($id, tenant()));

        try {
            $this->reopenCrmDealAction->handle($id, $request->user(), tenant());

            return redirect()->back()->with('success', 'Oportunidade reaberta!');
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (CrmDealTransitionException|CrmCatalogRefusalException $th) {
            return redirect()->back()->with('warning', $th->getMessage());
        } catch (\Throwable $th) {
            Log::error('Erro ao reabrir oportunidade no CRM', $this->failureContext($id, $th));

            return redirect()->back()->with('error', 'Erro ao reabrir a oportunidade!');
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
