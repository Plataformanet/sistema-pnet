<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * As regras do store, mais `completed`: verdadeiro conclui a atividade e
 * falso desfaz a conclusão.
 */
class UpdateCrmActivityRequest extends StoreCrmActivityRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'completed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'completed.boolean' => 'O campo concluída é inválido.',
        ];
    }
}
