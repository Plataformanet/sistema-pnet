<?php

namespace App\Services;

use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Atividades das oportunidades do CRM (decisão 2). Valem em qualquer status
 * da oportunidade, com ou sem trava. Quem pode editar ou excluir é decidido
 * na `CrmDealPolicy` (`updateActivity`, `deleteActivity`), não aqui.
 */
class CrmActivityService
{
    /**
     * Atividade com a oportunidade, para o controller autorizar. A atividade
     * de uma oportunidade excluída não é encontrada (404).
     */
    public function findById(int $id, Tenant $tenant): CrmActivity
    {
        return $tenant->run(fn () => CrmActivity::with('deal')->whereHas('deal')->whereKey($id)->firstOrFail());
    }

    /**
     * @param  array{type: string, description: string, due_date?: string|null}  $data
     */
    public function store(int $dealId, array $data, User $actor, Tenant $tenant): CrmActivity
    {
        return $tenant->run(fn () => DB::transaction(function () use ($dealId, $data, $actor) {
            $deal = CrmDeal::whereKey($dealId)->firstOrFail();

            return $deal->activities()->create([
                'user_id' => $actor->id,
                'type' => $data['type'],
                'description' => $data['description'],
                'due_date' => $data['due_date'] ?? null,
            ]);
        }));
    }

    /**
     * Altera a atividade. `completed` verdadeiro grava `completed_at = now()`;
     * falso o limpa.
     *
     * @param  array{type?: string, description?: string, due_date?: string|null, completed?: bool}  $data
     */
    public function update(int $id, array $data, User $actor, Tenant $tenant): CrmActivity
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $data) {
            $activity = $this->lockActivity($id);

            $attributes = Arr::only($data, ['type', 'description', 'due_date']);

            if (array_key_exists('completed', $data)) {
                $attributes['completed_at'] = $data['completed'] ? now() : null;
            }

            $activity->update($attributes);

            return $activity;
        }));
    }

    /**
     * Soft delete da atividade.
     */
    public function delete(int $id, User $actor, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($id) {
            $this->lockActivity($id)->delete();
        }));
    }

    private function lockActivity(int $id): CrmActivity
    {
        return CrmActivity::whereHas('deal')->whereKey($id)->lockForUpdate()->firstOrFail();
    }
}
