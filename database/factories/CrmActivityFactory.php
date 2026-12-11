<?php

namespace Database\Factories;

use App\Enums\CrmActivityTypeEnum;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmActivity>
 */
class CrmActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'crm_deal_id' => CrmDeal::factory(),
            'user_id' => User::factory(),
            'type' => $this->faker->randomElement(CrmActivityTypeEnum::cases()),
            'description' => $this->faker->sentence(),
            'due_date' => null,
            'completed_at' => null,
        ];
    }
}
