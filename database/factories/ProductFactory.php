<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state. Valores em centavos (P-04).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_category_id' => ProductCategory::factory(),
            'name' => 'Produto '.$this->faker->unique()->numerify('####'),
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'barcode' => $this->faker->unique()->ean13(),
            'cost_value' => $this->faker->numberBetween(1_000, 100_000),
            'sell_value' => $this->faker->numberBetween(10_000, 500_000),
            'unit_of_measure' => 'un',
            'status' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => false]);
    }
}
