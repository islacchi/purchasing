<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The share of a receipt that a receiving user delegated to one project item.
 *
 * Quantities are kept in the same unit as the receipt: base pieces for
 * piece-tracked lines, plain units otherwise.
 */
class PurchaseOrderReceiptAllocation extends Model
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
        'purchase_order_receipt_id',
        'project_item_id',
        'qty',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    /**
     * The receipt this delegation belongs to.
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderReceipt::class, 'purchase_order_receipt_id');
    }

    /**
     * The project item that received the stock.
     */
    public function projectItem(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class);
    }
}
