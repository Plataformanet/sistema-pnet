<?php

namespace App\Http\Requests;

use App\Enums\CrmDealItemTypeEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Item de uma oportunidade. As regras ficam em {@see itemRules()}, usadas
 * também pelo `StoreCrmDealRequest` com o prefixo `items.*.`. Valores em
 * centavos (P-04). O desconto maior que o bruto da linha é conferido só no
 * service, com os valores finais.
 */
class StoreCrmDealItemRequest extends FormRequest
{
    public const MAX_MONEY = 100000000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::itemRules('');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::itemMessages('');
    }

    /**
     * Regras de um item, com o prefixo dos campos (`''` ou `items.*.`).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function itemRules(string $prefix): array
    {
        $type = $prefix.'item_type';

        return [
            $type => ['required', Rule::enum(CrmDealItemTypeEnum::class)],
            $prefix.'product_id' => [
                'required_if:'.$type.','.CrmDealItemTypeEnum::PRODUCT->value,
                'prohibited_unless:'.$type.','.CrmDealItemTypeEnum::PRODUCT->value,
                'nullable',
                'integer',
                Rule::exists('products', 'id'),
            ],
            $prefix.'service_id' => [
                'required_if:'.$type.','.CrmDealItemTypeEnum::SERVICE->value,
                'prohibited_unless:'.$type.','.CrmDealItemTypeEnum::SERVICE->value,
                'nullable',
                'integer',
                Rule::exists('services', 'id'),
            ],
            $prefix.'name' => ['required_if:'.$type.','.CrmDealItemTypeEnum::CUSTOM->value, 'nullable', 'string', 'max:150'],
            $prefix.'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
            $prefix.'unit_price' => ['required_if:'.$type.','.CrmDealItemTypeEnum::CUSTOM->value, 'nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            $prefix.'discount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
        ];
    }

    /**
     * Mensagens das regras de {@see itemRules()}, com o mesmo prefixo.
     *
     * @return array<string, string>
     */
    public static function itemMessages(string $prefix): array
    {
        return [
            $prefix.'item_type.required' => 'Informe o tipo do item.',
            $prefix.'item_type.enum' => 'Tipo de item inválido.',
            $prefix.'product_id.required_if' => 'Selecione o produto.',
            $prefix.'product_id.prohibited_unless' => 'O produto só pode ser informado em item de produto.',
            $prefix.'product_id.integer' => 'Produto inválido.',
            $prefix.'product_id.exists' => 'O produto selecionado não existe.',
            $prefix.'service_id.required_if' => 'Selecione o serviço.',
            $prefix.'service_id.prohibited_unless' => 'O serviço só pode ser informado em item de serviço.',
            $prefix.'service_id.integer' => 'Serviço inválido.',
            $prefix.'service_id.exists' => 'O serviço selecionado não existe.',
            $prefix.'name.required_if' => 'Informe o nome do item.',
            $prefix.'name.max' => 'O nome do item deve ter no máximo 150 caracteres.',
            $prefix.'quantity.required' => 'Informe a quantidade.',
            $prefix.'quantity.numeric' => 'A quantidade deve ser um número.',
            $prefix.'quantity.decimal' => 'A quantidade deve ter no máximo duas casas decimais.',
            $prefix.'quantity.min' => 'A quantidade deve ser de no mínimo 0,01.',
            $prefix.'quantity.max' => 'A quantidade deve ser de no máximo 99.999,99.',
            $prefix.'unit_price.required_if' => 'Informe o preço unitário.',
            $prefix.'unit_price.integer' => 'O preço unitário deve ser um valor em centavos.',
            $prefix.'unit_price.min' => 'O preço unitário não pode ser negativo.',
            $prefix.'unit_price.max' => 'O preço unitário excede o valor máximo.',
            $prefix.'discount.integer' => 'O desconto deve ser um valor em centavos.',
            $prefix.'discount.min' => 'O desconto não pode ser negativo.',
            $prefix.'discount.max' => 'O desconto excede o valor máximo.',
        ];
    }
}
