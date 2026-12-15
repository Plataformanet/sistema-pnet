<?php

namespace Database\Factories;

use App\Enums\CrmDealItemTypeEnum;
use App\Models\CrmDeal;
use App\Models\CrmDealItem;
use App\Models\Product;
use App\Models\Service;
use App\Support\MoneyHelper;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmDealItem>
 */
class CrmDealItemFactory extends Factory
{
    /**
     * Define the model's default state: item livre, com quantidade 1. Valores
     * em centavos (P-04). O `total_price` segue a regra do item, mas o
     * `total_value` da oportunidade não é recalculado aqui.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'crm_deal_id' => CrmDeal::factory(),
            'item_type' => CrmDealItemTypeEnum::CUSTOM,
            'product_id' => null,
            'service_id' => null,
            'name' => 'Item '.$this->faker->unique()->numerify('####'),
            'unit_price' => $this->faker->numberBetween(1_000, 500_000),
            'quantity' => '1.00',
            'discount' => 0,
            'total_price' => fn (array $attributes) => MoneyHelper::lineGross(number_format((float) $attributes['quantity'], 2, '.', ''), (int) $attributes['unit_price']) - (int) $attributes['discount'],
        ];
    }

    public function custom(): static
    {
        return $this->state(fn () => [
            'item_type' => CrmDealItemTypeEnum::CUSTOM,
            'product_id' => null,
            'service_id' => null,
        ]);
    }

    /**
     * Item de produto, com a cópia do nome e do preço de venda atuais.
     */
    public function product(?Product $product = null): static
    {
        return $this->state(fn () => [
            'item_type' => CrmDealItemTypeEnum::PRODUCT,
            'product_id' => $product?->id ?? Product::factory(),
            'service_id' => null,
            'name' => fn (array $attributes) => Product::withTrashed()->find($attributes['product_id'])->name,
            'unit_price' => fn (array $attributes) => Product::withTrashed()->find($attributes['product_id'])->sell_value,
        ]);
    }

    /**
     * Item de serviço, com a cópia do nome e do preço de venda atuais.
     */
    public function service(?Service $service = null): static
    {
        return $this->state(fn () => [
            'item_type' => CrmDealItemTypeEnum::SERVICE,
            'product_id' => null,
            'service_id' => $service?->id ?? Service::factory(),
            'name' => fn (array $attributes) => Service::withTrashed()->find($attributes['service_id'])->name,
            'unit_price' => fn (array $attributes) => Service::withTrashed()->find($attributes['service_id'])->sell_value,
        ]);
    }
}
