<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_category_id',
        'name',
        'sku',
        'barcode',
        'cost_value',
        'sell_value',
        'manage_stock',
        'current_stock',
        'min_stock',
        'unit_of_measure',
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
            'manage_stock' => 'boolean',
            'current_stock' => 'integer',
            'min_stock' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function productCategory()
    {
        return $this->belongsTo(ProductCategory::class);
    }

    /**
     * Produtos que podem ser escolhidos num item de oportunidade: ativos e não
     * excluídos (o soft delete já tira os excluídos da consulta).
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', true);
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
