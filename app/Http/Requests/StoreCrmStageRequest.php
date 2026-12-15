<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Etapa de um funil. O funil vem do `{id}` da rota, não do corpo. As regras
 * ficam em {@see stageRules()}, usadas também pelo `StoreCrmPipelineRequest`
 * com o prefixo `stages.*.`.
 */
class StoreCrmStageRequest extends FormRequest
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
        return self::stageRules('');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::stageMessages('');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function stageRules(string $prefix): array
    {
        return [
            $prefix.'name' => ['required', 'string', 'max:100'],
            $prefix.'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            $prefix.'probability' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function stageMessages(string $prefix): array
    {
        return [
            $prefix.'name.required' => 'Informe o nome da etapa.',
            $prefix.'name.string' => 'Informe um nome de etapa válido.',
            $prefix.'name.max' => 'O nome da etapa deve ter no máximo 100 caracteres.',
            $prefix.'color.required' => 'Informe a cor da etapa.',
            $prefix.'color.string' => 'A cor deve estar no formato #rrggbb.',
            $prefix.'color.regex' => 'A cor deve estar no formato #rrggbb.',
            $prefix.'probability.required' => 'Informe a probabilidade da etapa.',
            $prefix.'probability.integer' => 'A probabilidade deve ser um número inteiro.',
            $prefix.'probability.min' => 'A probabilidade deve ser de no mínimo 0.',
            $prefix.'probability.max' => 'A probabilidade deve ser de no máximo 100.',
        ];
    }
}
