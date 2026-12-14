<?php

namespace App\Http\Requests;

use App\Enums\CrmDealItemTypeEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CrmCatalogItemLookupRequest extends FormRequest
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
            'type' => ['required', Rule::in([CrmDealItemTypeEnum::PRODUCT->value, CrmDealItemTypeEnum::SERVICE->value])],
            'q' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Informe o tipo do item.',
            'type.in' => 'O tipo deve ser produto ou serviço.',
            'q.required' => 'Informe o termo da busca.',
            'q.string' => 'Informe um termo de busca válido.',
            'q.min' => 'Digite ao menos 3 caracteres.',
            'q.max' => 'O termo da busca deve ter no máximo 100 caracteres.',
        ];
    }
}
