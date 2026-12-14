<?php

use App\Exceptions\CrmCatalogRefusalException;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Services\CrmLossReasonService;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->service = app(CrmLossReasonService::class);
});

test('motivos de sistema não podem ser editados, desativados nem excluídos', function () {
    $this->tenant->run(function () {
        $system = CrmLossReason::where('code', 'proposal_canceled')->firstOrFail();

        $calls = [
            fn () => $this->service->update($system->id, ['name' => 'Outro nome'], $this->tenant),
            fn () => $this->service->toggleActive($system->id, $this->tenant),
            fn () => $this->service->delete($system->id, $this->tenant),
        ];

        foreach ($calls as $call) {
            expect($call)->toThrow(CrmCatalogRefusalException::class, 'Motivos de sistema não podem ser alterados.');
        }

        $system->refresh();

        expect($system->name)->toBe('Proposta cancelada')
            ->and($system->is_active)->toBeTrue();
    });
});

test('um motivo usado, inclusive por oportunidade excluída, só pode ser desativado', function () {
    $this->tenant->run(function () {
        $used = CrmLossReason::factory()->create();
        $usedByDeleted = CrmLossReason::factory()->create();
        $free = $this->service->store(['name' => 'Sem orçamento'], $this->tenant);

        CrmDeal::factory()->lost()->create(['crm_loss_reason_id' => $used->id]);
        CrmDeal::factory()->lost()->create(['crm_loss_reason_id' => $usedByDeleted->id])->delete();

        foreach ([$used, $usedByDeleted] as $reason) {
            expect(fn () => $this->service->delete($reason->id, $this->tenant))
                ->toThrow(CrmCatalogRefusalException::class, 'Este motivo já foi usado: desative-o em vez de excluir.');
            expect(CrmLossReason::find($reason->id))->not->toBeNull();
        }

        $this->service->delete($free->id, $this->tenant);

        expect(CrmLossReason::find($free->id))->toBeNull();
    });
});

test('toggleActive liga e desliga, e o motivo desativado sai do scopeSelectable', function () {
    $this->tenant->run(function () {
        $reason = $this->service->store(['name' => 'Sem retorno'], $this->tenant);

        expect(CrmLossReason::selectable()->whereKey($reason->id)->exists())->toBeTrue();

        expect($this->service->toggleActive($reason->id, $this->tenant)->is_active)->toBeFalse()
            ->and(CrmLossReason::selectable()->whereKey($reason->id)->exists())->toBeFalse();

        expect($this->service->toggleActive($reason->id, $this->tenant)->is_active)->toBeTrue()
            ->and(CrmLossReason::selectable()->whereKey($reason->id)->exists())->toBeTrue();
    });
});

test('update muda o nome de um motivo do usuário', function () {
    $this->tenant->run(function () {
        $reason = CrmLossReason::factory()->create();

        expect($this->service->update($reason->id, ['name' => 'Fora do perfil'], $this->tenant)->name)->toBe('Fora do perfil');
    });
});
