<?php

namespace App\Http\Requests;

use App\Enums\CrmActivityTypeEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrmActivityRequest extends FormRequest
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
            'type' => ['required', Rule::enum(CrmActivityTypeEnum::class)],
            'description' => ['required', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Selecione o tipo da atividade.',
            'type.enum' => 'Tipo de atividade inválido.',
            'description.required' => 'Informe a descrição da atividade.',
            'description.string' => 'Informe uma descrição válida.',
            'description.max' => 'A descrição deve ter no máximo 5000 caracteres.',
            'due_date.date' => 'Informe uma data e hora válidas.',
        ];
    }
}
