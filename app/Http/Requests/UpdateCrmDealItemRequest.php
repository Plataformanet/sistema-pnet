<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alteração parcial do item: só os campos enviados mudam. Não muda o tipo
 * nem o produto ou o serviço.
 */
class UpdateCrmDealItemRequest extends FormRequest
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
            'quantity' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
            'unit_price' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.StoreCrmDealItemRequest::MAX_MONEY],
            'discount' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.StoreCrmDealItemRequest::MAX_MONEY],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.required' => 'Informe a quantidade.',
            'unit_price.required' => 'Informe o preço unitário.',
            'discount.required' => 'Informe o desconto.',
            'name.required' => 'Informe o nome do item.',
        ] + StoreCrmDealItemRequest::itemMessages('');
    }
}
