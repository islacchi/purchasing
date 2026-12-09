<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    /**
     * The model does not use created_at / updated_at columns.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'quotation_id',
        'preplist_item_id',
        'min_remaining_months',
        'unit_price',
        'supplier_box_size',
        'supplier_unit',
        'brand',
        'expiry',
        'available_qty',
        'quoted_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_remaining_months' => 'integer',
            'unit_price' => 'decimal:2',
            'supplier_box_size' => 'integer',
            'expiry' => 'immutable_date:Y-m-d',
            'available_qty' => 'integer',
            'quoted_at' => 'datetime',
        ];
    }

    /**
     * The quotation this line item belongs to.
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * The prep list item this quotation line prices.
     */
    public function preplistItem(): BelongsTo
    {
        return $this->belongsTo(PreplistItem::class);
    }

    /**
     * The quoted price normalised per smallest unit, so quotes for different
     * supplier packs compare fairly. Falls back to the raw price when no pack
     * size is known.
     */
    public function effectiveUnitPrice(): ?float
    {
        if ($this->unit_price === null) {
            return null;
        }

        $pack = $this->supplier_box_size ?? $this->preplistItem?->boxSize();

        return $pack && $pack > 0
            ? (float) $this->unit_price / (int) $pack
            : (float) $this->unit_price;
    }
}
