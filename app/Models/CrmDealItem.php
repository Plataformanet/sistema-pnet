<?php

namespace App\Models;

use App\Enums\CrmDealItemTypeEnum;
use Database\Factories\CrmDealItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item da oportunidade, com a cópia do nome e do preço da época (P15).
 * Valores em centavos (P-04).
 */
class CrmDealItem extends Model
{
    /** @use HasFactory<CrmDealItemFactory> */
    use HasFactory;

    protected $fillable = [
        'crm_deal_id',
        'item_type',
        'product_id',
        'service_id',
        'name',
        'unit_price',
        'quantity',
        'discount',
        'total_price',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => CrmDealItemTypeEnum::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'discount' => 'integer',
            'total_price' => 'integer',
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }
}
