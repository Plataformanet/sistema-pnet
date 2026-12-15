<?php

namespace App\Models;

use Database\Factories\CrmLossReasonFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Motivo de perda da oportunidade (decisão 4, P22). Os motivos de sistema só
 * são usados pela integração com a proposta.
 */
class CrmLossReason extends Model
{
    /** @use HasFactory<CrmLossReasonFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'is_system',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Motivos que o usuário pode escolher: ativos e não de sistema.
     */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_system', false);
    }
}
