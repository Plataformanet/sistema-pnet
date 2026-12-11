<?php

namespace Database\Factories;

use App\Models\CrmPipeline;
use App\Models\CrmStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmStage>
 */
class CrmStageFactory extends Factory
{
    /**
     * Define the model's default state. A ordem é a próxima do funil.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'crm_pipeline_id' => CrmPipeline::factory(),
            'name' => 'Etapa '.$this->faker->unique()->numerify('####'),
            'order' => fn (array $attributes) => (int) CrmStage::where('crm_pipeline_id', $attributes['crm_pipeline_id'])->max('order') + 1,
            'probability' => 50,
            'color' => '#64748b',
            'is_active' => true,
        ];
    }
}
