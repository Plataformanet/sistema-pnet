<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O service confere que a lista traz todas as etapas do funil da rota.
 */
class ReorderCrmStagesRequest extends FormRequest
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
            'stage_ids' => ['required', 'array'],
            'stage_ids.*' => ['integer', 'distinct', Rule::exists('crm_stages', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage_ids.required' => 'Informe a ordem das etapas.',
            'stage_ids.array' => 'A ordem das etapas é inválida.',
            'stage_ids.*.integer' => 'Etapa inválida.',
            'stage_ids.*.distinct' => 'Uma etapa aparece mais de uma vez.',
            'stage_ids.*.exists' => 'A etapa informada não existe.',
        ];
    }
}
