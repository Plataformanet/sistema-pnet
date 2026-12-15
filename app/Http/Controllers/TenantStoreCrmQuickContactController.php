<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCrmQuickContactRequest;
use App\Services\ContactService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TenantStoreCrmQuickContactController extends Controller
{
    public function __construct(protected ContactService $contactService) {}

    /**
     * Cadastro rápido de contato (P13): 201 quando cria, 200 quando devolve o
     * contato ativo que já tem o documento.
     */
    public function __invoke(StoreCrmQuickContactRequest $request): JsonResponse
    {
        try {
            ['contact' => $contact, 'created' => $created] = $this->contactService->storeQuick($request->validated(), tenant());

            return response()->json([
                'contact' => [
                    'id' => $contact->id,
                    'name' => $contact->name_corporatereason,
                    'type' => $contact->type,
                ],
            ], $created ? 201 : 200);
        } catch (ValidationException|ModelNotFoundException $th) {
            throw $th;
        } catch (\Throwable $th) {
            Log::error('Erro ao cadastrar contato rápido no CRM', array_filter([
                'tenant' => tenant()->getTenantKey(),
                'exception' => $th::class,
                'sqlstate' => $th instanceof QueryException ? $th->getCode() : null,
            ], fn ($value) => $value !== null));

            return response()->json(['message' => 'Erro ao cadastrar o contato.'], 500);
        }
    }
}
