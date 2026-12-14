<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Não recebe etapa: a oportunidade vai para a primeira etapa ativa do funil
 * novo (P7). O funil inativo é recusado no service, no mesmo campo.
 */
class ChangeCrmDealPipelineRequest extends FormRequest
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
            'crm_pipeline_id' => ['required', 'integer', Rule::exists('crm_pipelines', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'crm_pipeline_id.required' => 'Selecione o funil.',
            'crm_pipeline_id.integer' => 'O funil selecionado não existe.',
            'crm_pipeline_id.exists' => 'O funil selecionado não existe.',
        ];
    }
}
