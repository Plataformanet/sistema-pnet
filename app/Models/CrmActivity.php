<?php

namespace App\Models;

use App\Enums\CrmActivityTypeEnum;
use Database\Factories\CrmActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Atividade registrada numa oportunidade do CRM.
 */
class CrmActivity extends Model
{
    /** @use HasFactory<CrmActivityFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'crm_deal_id',
        'user_id',
        'type',
        'description',
        'due_date',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CrmActivityTypeEnum::class,
            'due_date' => 'datetime',
            'completed_at' => 'datetime',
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
