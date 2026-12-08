<?php

namespace App\Models;

use App\Enums\CostItemTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Linha de custo da proposta, compartilhada com a calculadora: emolumentos,
 * taxas extras, serviços e ITBI vêm do cálculo; "Manual" é o lançamento feito
 * na aba Pagamentos e Taxas. `amount` em centavos.
 */
class ProposalCostItem extends Model
{
    protected $fillable = [
        'type',
        'description',
        'extra_fee_description',
        'service_description',
        'amount',
        'cost_type_id',
        'notary_id',
        'date',
        'notes',
        'bill_path',
        'proof_path',
    ];

    protected $hidden = [
        'bill_path',
        'proof_path',
    ];

    protected $appends = [
        'has_bill',
        'has_proof',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CostItemTypeEnum::class,
            'amount' => 'integer',
            'date' => 'date:Y-m-d',
        ];
    }

    public function getHasBillAttribute(): bool
    {
        return $this->bill_path !== null;
    }

    public function getHasProofAttribute(): bool
    {
        return $this->proof_path !== null;
    }

    /**
     * Linha que pode gerar recibo: só o lançamento manual cujo tipo de custo
     * gera recibo (assessoria/motoboy).
     */
    public function canGenerateReceipt(): bool
    {
        return $this->type === CostItemTypeEnum::MANUAL && (bool) $this->costType?->generatesReceipt();
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function costType(): BelongsTo
    {
        return $this->belongsTo(CostType::class)->withTrashed();
    }

    public function notary(): BelongsTo
    {
        return $this->belongsTo(Notary::class)->withTrashed();
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }
}
