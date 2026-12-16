<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderReceipt extends Model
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
        'purchase_order_item_id',
        'received_by',
        'received_qty',
        'brand',
        'lot_no',
        'expiry_date',
        'received_on',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_qty' => 'integer',
            'expiry_date' => 'date',
            'received_on' => 'date',
        ];
    }

    /**
     * The purchase order line the goods were received against.
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * The explicit project-item delegations recorded with this receipt.
     *
     * Older receipts (and receipts recorded before delegation existed) have
     * no rows here; their stock was split proportionally.
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceiptAllocation::class);
    }

    /**
     * The user who recorded the receipt.
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
