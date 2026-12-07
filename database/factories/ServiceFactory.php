<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state. Valores em centavos (P-04).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_category_id' => ServiceCategory::factory(),
            'name' => 'Serviço '.$this->faker->unique()->numerify('####'),
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'cost_value' => $this->faker->numberBetween(1_000, 100_000),
            'sell_value' => $this->faker->numberBetween(10_000, 500_000),
            'fees' => $this->faker->numberBetween(0, 50_000),
            'description' => $this->faker->sentence(),
            'status' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => false]);
    }
}
