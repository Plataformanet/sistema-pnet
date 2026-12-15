<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A etapa de outro funil ou inativa é recusada no service, no mesmo campo.
 */
class MoveCrmDealStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'crm_stage_id' => ['required', 'integer', Rule::exists('crm_stages', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'crm_stage_id.required' => 'Selecione a etapa.',
            'crm_stage_id.integer' => 'A etapa selecionada não existe.',
            'crm_stage_id.exists' => 'A etapa selecionada não existe.',
        ];
    }
}
