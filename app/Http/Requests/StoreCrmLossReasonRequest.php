<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrmLossReasonRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100', Rule::unique('crm_loss_reasons', 'name')->ignore($this->ignoreId())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do motivo.',
            'name.max' => 'O nome do motivo deve ter no máximo 100 caracteres.',
            'name.unique' => 'Já existe um motivo com este nome.',
        ];
    }

    protected function ignoreId(): ?int
    {
        return null;
    }
}
