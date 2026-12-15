<?php

namespace App\Services;

use App\Exceptions\CrmCatalogRefusalException;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de motivos de perda do CRM (decisão 4, P22). Motivos de sistema
 * não podem ser alterados; um motivo em uso, inclusive por oportunidade
 * excluída, só é desativado.
 */
class CrmLossReasonService
{
    private const SYSTEM_REASON_REFUSAL = 'Motivos de sistema não podem ser alterados.';

    /**
     * @param  array{name: string}  $data
     */
    public function store(array $data, Tenant $tenant): CrmLossReason
    {
        return $tenant->run(fn () => DB::transaction(fn () => CrmLossReason::create([
            'name' => $data['name'],
            'is_system' => false,
            'is_active' => true,
        ])));
    }

    /**
     * @param  array{name: string}  $data
     *
     * @throws CrmCatalogRefusalException quando o motivo é de sistema.
     */
    public function update(int $id, array $data, Tenant $tenant): CrmLossReason
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id, $data) {
            $reason = $this->lockEditable($id);
            $reason->update(['name' => $data['name']]);

            return $reason;
        }));
    }

    /**
     * Liga e desliga o motivo. Um motivo desativado sai da escolha, mas
     * continua nas oportunidades que já o usam.
     *
     * @throws CrmCatalogRefusalException quando o motivo é de sistema.
     */
    public function toggleActive(int $id, Tenant $tenant): CrmLossReason
    {
        return $tenant->run(fn () => DB::transaction(function () use ($id) {
            $reason = $this->lockEditable($id);
            $reason->update(['is_active' => ! $reason->is_active]);

            return $reason;
        }));
    }

    /**
     * @throws CrmCatalogRefusalException quando o motivo é de sistema ou já foi usado.
     */
    public function delete(int $id, Tenant $tenant): void
    {
        $tenant->run(fn () => DB::transaction(function () use ($id) {
            $reason = $this->lockEditable($id);

            if (CrmDeal::withTrashed()->where('crm_loss_reason_id', $reason->id)->exists()) {
                throw new CrmCatalogRefusalException('Este motivo já foi usado: desative-o em vez de excluir.');
            }

            $reason->delete();
        }));
    }

    /**
     * Relê o motivo com bloqueio de linha e recusa os de sistema.
     *
     * @throws CrmCatalogRefusalException quando o motivo é de sistema.
     */
    private function lockEditable(int $id): CrmLossReason
    {
        $reason = CrmLossReason::lockForUpdate()->findOrFail($id);

        if ($reason->is_system) {
            throw new CrmCatalogRefusalException(self::SYSTEM_REASON_REFUSAL);
        }

        return $reason;
    }
}
