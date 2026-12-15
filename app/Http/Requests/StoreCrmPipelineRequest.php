<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O funil nasce com as etapas, na ordem enviada.
 */
class StoreCrmPipelineRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100', Rule::unique('crm_pipelines', 'name')->ignore($this->ignoreId())],
            'stages' => ['required', 'array', 'min:1'],
            ...StoreCrmStageRequest::stageRules('stages.*.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do funil.',
            'name.max' => 'O nome do funil deve ter no máximo 100 caracteres.',
            'name.unique' => 'Já existe um funil com este nome.',
            'stages.required' => 'Informe ao menos uma etapa.',
            'stages.array' => 'Informe ao menos uma etapa.',
            'stages.min' => 'Informe ao menos uma etapa.',
            ...StoreCrmStageRequest::stageMessages('stages.*.'),
        ];
    }

    protected function ignoreId(): ?int
    {
        return null;
    }
}
