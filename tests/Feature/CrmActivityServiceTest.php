<?php

use App\Enums\CrmActivityTypeEnum;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\User;
use App\Services\CrmActivityService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->service = app(CrmActivityService::class);
});

test('store vale em oportunidade aberta, ganha, perdida e travada, com o ator como autor', function () {
    $this->tenant->run(function () {
        $author = User::factory()->create();

        $deals = [
            CrmDeal::factory()->create(),
            CrmDeal::factory()->won()->create(),
            CrmDeal::factory()->lost()->create(),
            CrmDeal::factory()->won()->locked()->create(),
        ];

        foreach ($deals as $deal) {
            $activity = $this->service->store($deal->id, [
                'type' => 'call',
                'description' => 'Retornar a ligação',
                'due_date' => '2026-12-20 10:00:00',
            ], $author, $this->tenant);

            expect($activity->crm_deal_id)->toBe($deal->id)
                ->and($activity->user_id)->toBe($author->id)
                ->and($activity->type)->toBe(CrmActivityTypeEnum::CALL)
                ->and($activity->due_date->toDateTimeString())->toBe('2026-12-20 10:00:00');
        }
    });
});

test('update com completed = true grava completed_at, e com false o limpa', function () {
    $this->tenant->run(function () {
        $author = User::factory()->create();
        $activity = CrmActivity::factory()->create(['user_id' => $author->id]);

        $this->service->update($activity->id, ['description' => 'Reunião feita', 'completed' => true], $author, $this->tenant);

        $activity->refresh();

        expect($activity->completed_at)->not->toBeNull()
            ->and($activity->description)->toBe('Reunião feita');

        $this->service->update($activity->id, ['completed' => false], $author, $this->tenant);

        expect($activity->fresh()->completed_at)->toBeNull();
    });
});

test('delete faz soft delete', function () {
    $this->tenant->run(function () {
        $author = User::factory()->create();
        $activity = CrmActivity::factory()->create(['user_id' => $author->id]);

        $this->service->delete($activity->id, $author, $this->tenant);

        expect(CrmActivity::find($activity->id))->toBeNull()
            ->and(CrmActivity::withTrashed()->find($activity->id)->trashed())->toBeTrue();
    });
});

test('findById carrega a oportunidade e não acha a atividade de uma oportunidade excluída', function () {
    $this->tenant->run(function () {
        $activity = CrmActivity::factory()->create();

        expect($this->service->findById($activity->id, $this->tenant)->relationLoaded('deal'))->toBeTrue();

        $activity->deal->delete();

        expect(fn () => $this->service->findById($activity->id, $this->tenant))->toThrow(ModelNotFoundException::class);
    });
});
