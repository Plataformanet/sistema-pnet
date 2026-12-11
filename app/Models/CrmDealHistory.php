<?php

namespace App\Models;

use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmHistorySourceEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada do histórico da oportunidade (P21). Não muda depois de gravada e só
 * nasce pelo `CrmDealHistoryService` (e pelo seeder de desenvolvimento), por
 * isso não tem factory.
 */
class CrmDealHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'crm_deal_id',
        'event',
        'source',
        'user_id',
        'from_value',
        'to_value',
        'loss_reason_code',
        'loss_reason_name',
        'trigger_type',
        'trigger_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => CrmDealHistoryEventEnum::class,
            'source' => CrmHistorySourceEnum::class,
            'trigger_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CrmDeal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(CrmDeal::class, 'crm_deal_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
