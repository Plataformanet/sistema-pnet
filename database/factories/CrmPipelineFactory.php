<?php

namespace Database\Factories;

use App\Models\CrmPipeline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmPipeline>
 */
class CrmPipelineFactory extends Factory
{
    /**
     * Define the model's default state. Funil do usuário: sem `code`, não
     * padrão e ativo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Funil '.$this->faker->unique()->numerify('####'),
            'code' => null,
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
