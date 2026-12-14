<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Edição dos campos da oportunidade. Não recebe funil, etapa, dono nem itens:
 * cada um tem a sua rota.
 */
class UpdateCrmDealRequest extends StoreCrmDealRequest
{
    private const FIELDS = ['title', 'contact_id', 'priority', 'expected_close_date'];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), self::FIELDS);
    }
}
