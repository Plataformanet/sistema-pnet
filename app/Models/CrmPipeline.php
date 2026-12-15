<?php

namespace App\Models;

use Database\Factories\CrmPipelineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Funil do CRM (decisão 2). Sem soft delete: um funil usado é desativado (P11).
 */
class CrmPipeline extends Model
{
    /** @use HasFactory<CrmPipelineFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'is_default',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CrmStage, $this>
     */
    public function stages(): HasMany
    {
        return $this->hasMany(CrmStage::class, 'crm_pipeline_id')->orderBy('order');
    }

    /**
     * @return HasMany<CrmDeal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(CrmDeal::class, 'crm_pipeline_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
