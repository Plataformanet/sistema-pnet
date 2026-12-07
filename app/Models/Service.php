<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'service_category_id',
        'name',
        'sku',
        'cost_value',
        'sell_value',
        'fees',
        'duration',
        'description',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_value' => 'integer',
            'sell_value' => 'integer',
            'fees' => 'integer',
            'duration' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function serviceCategory()
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    /**
     * Serviços que podem ser escolhidos num orçamento: ativos e não excluídos
     * (o soft delete já tira os excluídos da consulta).
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('name');
    }

    /**
     * Mesma regra do {@see scopeAvailable()} para uma instância já carregada,
     * inclusive com `withTrashed()`.
     */
    public function isAvailable(): bool
    {
        return $this->status && ! $this->trashed();
    }
}
