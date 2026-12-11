<?php

namespace App\Models;

use App\Enums\CrmDealPriorityEnum;
use App\Enums\CrmDealStatusEnum;
use Database\Factories\CrmDealFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Oportunidade do CRM (decisões 2, 3 e 6). Valores em centavos (P-04).
 */
class CrmDeal extends Model
{
    /** @use HasFactory<CrmDealFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'contact_id',
        'crm_pipeline_id',
        'crm_stage_id',
        'title',
        'priority',
        'expected_close_date',
        'total_value',
        'status',
        'won_at',
        'lost_at',
        'crm_loss_reason_id',
        'lost_note',
        'locked_at',
        'locked_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'priority' => CrmDealPriorityEnum::class,
            'status' => CrmDealStatusEnum::class,
            'expected_close_date' => 'date',
            'total_value' => 'integer',
            'won_at' => 'datetime',
            'lost_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * @return BelongsTo<CrmPipeline, $this>
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(CrmPipeline::class, 'crm_pipeline_id');
    }

    /**
     * @return BelongsTo<CrmStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class, 'crm_stage_id');
    }

    /**
     * @return BelongsTo<CrmLossReason, $this>
     */
    public function lossReason(): BelongsTo
    {
        return $this->belongsTo(CrmLossReason::class, 'crm_loss_reason_id');
    }

    /**
     * @return HasMany<CrmDealItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CrmDealItem::class, 'crm_deal_id');
    }

    /**
     * @return HasMany<CrmActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'crm_deal_id');
    }

    /**
     * @return HasMany<CrmDealHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(CrmDealHistory::class, 'crm_deal_id');
    }

    /**
     * Restringe às oportunidades que o usuário pode ver (decisão 12): sem
     * `crm.all_deals.view` nem `crm.all_deals.edit`, só as de que ele é dono.
     * `checkPermissionTo()` devolve `false` quando a permissão não existe no
     * tenant.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (static::seesAllDeals($user)) {
            return $query;
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * Mesma regra do {@see scopeVisibleTo()}, conferida em memória, sem
     * consulta à oportunidade e sem cache. Usada pela policy.
     */
    public function isVisibleTo(User $user): bool
    {
        return static::seesAllDeals($user) || $this->user_id === $user->id;
    }

    public function isOpen(): bool
    {
        return $this->status === CrmDealStatusEnum::OPEN;
    }

    /**
     * A trava é o estado gravado em `locked_at` (decisão 6).
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * Na 002 nenhuma oportunidade tem orçamento. A `proposta-no-funil` passa a
     * consultar o orçamento vinculado.
     */
    public function hasQuote(): bool
    {
        return false;
    }

    /**
     * Na 002, só uma oportunidade travada não pode ser excluída. A
     * `proposta-no-funil` passa a consultar também o orçamento e a proposta.
     */
    public function isDeletable(): bool
    {
        return ! $this->isLocked();
    }

    /**
     * Quem altera todas as oportunidades também vê todas.
     */
    private static function seesAllDeals(User $user): bool
    {
        return $user->checkPermissionTo('crm.all_deals.view') || $user->checkPermissionTo('crm.all_deals.edit');
    }
}
