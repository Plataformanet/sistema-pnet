<?php

namespace App\Http\Controllers;

use App\Enums\CrmDealItemTypeEnum;
use App\Http\Requests\CrmCatalogItemLookupRequest;
use App\Http\Requests\CrmContactLookupRequest;
use App\Services\CrmLookupService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Buscas do CRM (P13), consumidas pelo autocomplete das telas.
 */
class TenantCrmLookupController extends Controller
{
    public function __construct(protected CrmLookupService $crmLookupService) {}

    public function contacts(CrmContactLookupRequest $request): JsonResponse
    {
        try {
            return response()->json(['contacts' => $this->crmLookupService->contacts($request->validated('q'), tenant())]);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            Log::error('Erro ao buscar contatos no CRM', $this->failureContext($th));

            return response()->json(['message' => 'Erro ao buscar contatos.'], 500);
        }
    }

    public function catalogItems(CrmCatalogItemLookupRequest $request): JsonResponse
    {
        try {
            return response()->json(['items' => $this->crmLookupService->catalogItems(
                CrmDealItemTypeEnum::from($request->validated('type')),
                $request->validated('q'),
                tenant(),
            )]);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            Log::error('Erro ao buscar itens de catálogo no CRM', $this->failureContext($th));

            return response()->json(['message' => 'Erro ao buscar itens.'], 500);
        }
    }

    public function owners(Request $request): JsonResponse
    {
        try {
            return response()->json(['owners' => $this->crmLookupService->owners(tenant())]);
        } catch (\Throwable $th) {
            Log::error('Erro ao buscar donos de oportunidade no CRM', $this->failureContext($th));

            return response()->json(['message' => 'Erro ao buscar usuários.'], 500);
        }
    }

    /**
     * Contexto do log de falha inesperada (P-08), sem `getMessage()` (V8).
     *
     * @return array<string, mixed>
     */
    private function failureContext(\Throwable $th): array
    {
        return array_filter([
            'tenant' => tenant()->getTenantKey(),
            'exception' => $th::class,
            'sqlstate' => $th instanceof QueryException ? $th->getCode() : null,
        ], fn ($value) => $value !== null);
    }
}
