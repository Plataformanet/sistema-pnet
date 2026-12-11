<?php

namespace Database\Factories;

use App\Models\CrmLossReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmLossReason>
 */
class CrmLossReasonFactory extends Factory
{
    /**
     * Define the model's default state. Motivo do usuário: sem `code`, ativo
     * e não de sistema.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => null,
            'name' => 'Motivo '.$this->faker->unique()->numerify('####'),
            'is_system' => false,
            'is_active' => true,
        ];
    }
}
