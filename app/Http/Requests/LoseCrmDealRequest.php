<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Perda pelo usuário: exige um motivo ativo e que não seja de sistema.
 */
class LoseCrmDealRequest extends FormRequest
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
            'crm_loss_reason_id' => [
                'required',
                'integer',
                Rule::exists('crm_loss_reasons', 'id')->where('is_system', false)->where('is_active', true),
            ],
            'lost_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'crm_loss_reason_id.required' => 'Informe o motivo da perda.',
            'crm_loss_reason_id.integer' => 'Este motivo não pode ser usado.',
            'crm_loss_reason_id.exists' => 'Este motivo não pode ser usado.',
            'lost_note.max' => 'A observação deve ter no máximo 500 caracteres.',
        ];
    }
}
