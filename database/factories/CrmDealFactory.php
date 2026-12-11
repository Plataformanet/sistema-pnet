<?php

namespace Database\Factories;

use App\Enums\CrmDealPriorityEnum;
use App\Enums\CrmDealStatusEnum;
use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmDeal>
 */
class CrmDealFactory extends Factory
{
    /**
     * Define the model's default state: oportunidade aberta no funil `default`
     * (criado pela migration `seed_crm_defaults`), na primeira etapa ativa
     * dele. Valores em centavos (P-04).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'contact_id' => Contact::factory(),
            'crm_pipeline_id' => fn () => CrmPipeline::where('code', 'default')->value('id'),
            'crm_stage_id' => fn (array $attributes) => $this->firstActiveStageId($attributes['crm_pipeline_id']),
            'title' => 'Oportunidade '.$this->faker->unique()->numerify('####'),
            'priority' => CrmDealPriorityEnum::MEDIUM,
            'expected_close_date' => null,
            'total_value' => 0,
            'status' => CrmDealStatusEnum::OPEN,
        ];
    }

    /**
     * Oportunidade em outro funil, na primeira etapa ativa dele.
     */
    public function inPipeline(CrmPipeline $pipeline): static
    {
        return $this->state(fn () => ['crm_pipeline_id' => $pipeline->id]);
    }

    public function won(): static
    {
        return $this->state(fn () => [
            'status' => CrmDealStatusEnum::WON,
            'won_at' => now(),
        ]);
    }

    /**
     * Perdida com um motivo do usuário (não de sistema).
     */
    public function lost(): static
    {
        return $this->state(fn () => [
            'status' => CrmDealStatusEnum::LOST,
            'lost_at' => now(),
            'crm_loss_reason_id' => CrmLossReason::factory(),
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn () => [
            'locked_at' => now(),
            'locked_reason' => 'Proposta em andamento',
        ]);
    }

    private function firstActiveStageId(?int $pipelineId): ?int
    {
        return CrmStage::where('crm_pipeline_id', $pipelineId)->active()->orderBy('order')->value('id');
    }
}
