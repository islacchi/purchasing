<?php

namespace App\Models;

use App\Support\BoxQuantity;
use App\Support\PurchaseReceipts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectItem extends Model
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
        'project_id',
        'item_id',
        'brand',
        'item_no',
        'box_size',
        'box_size_overridden',
        'quantity',
        'in_stock',
        'unit_cost',
        'awarded_unit_price',
        'fulfillment_status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'in_stock' => 'integer',
            'box_size' => 'integer',
            'box_size_overridden' => 'boolean',
            'unit_cost' => 'decimal:2',
            'awarded_unit_price' => 'decimal:2',
        ];
    }

    /**
     * The box-size requirement for this project line.
     *
     * A project save snapshots the submitted box size (including a blank
     * value) and marks it as overridden. Rows created outside the project
     * form, and legacy rows, fall back to the catalog item's pack.
     */
    public function boxSize(): ?int
    {
        $boxSize = $this->box_size_overridden
            ? $this->box_size
            : ($this->box_size ?? $this->item?->box_size);

        return $boxSize !== null && (int) $boxSize > 0 ? (int) $boxSize : null;
    }

    /**
     * Whether the item is packaged to a box quantity.
     */
    public function hasBoxRequirement(): bool
    {
        return $this->boxSize() !== null;
    }

    /**
     * The awarded requirement in base pieces. Items with a box size are
     * entered in boxes (100 boxes of 20 = 2,000 pieces); unpackaged items keep
     * their plain unit quantity.
     */
    public function requiredPieces(): int
    {
        return BoxQuantity::toPieces((int) $this->quantity, $this->boxSize());
    }

    /**
     * On-hand stock in base pieces. Receipts from any pack size are stored in
     * pieces so partial boxes are never lost to rounding.
     */
    public function inStockPieces(): int
    {
        return (int) $this->in_stock;
    }

    /**
     * Base pieces still to procure after deducting stock on hand.
     */
    public function remainingPieces(): int
    {
        return $this->remainingPiecesWithPack($this->boxSize());
    }

    /**
     * Remaining pieces when this line is interpreted through a pack chosen by
     * its prep list. A blank project pack inherits the prep list's standard.
     */
    public function remainingPiecesWithPack(?int $boxSize): int
    {
        return max(0, BoxQuantity::toPieces((int) $this->quantity, $boxSize) - $this->inStockPieces());
    }

    /**
     * Quantity still to procure, expressed in the requirement unit (boxes for
     * boxed items). A partly covered box rounds up because a full box is the
     * smallest thing that can be bought.
     */
    public function remainingQuantity(): int
    {
        return $this->remainingQuantityWithPack($this->boxSize());
    }

    /**
     * Remaining quantity expressed in the given pack's unit.
     */
    public function remainingQuantityWithPack(?int $boxSize): int
    {
        return BoxQuantity::toBoxes($this->remainingPiecesWithPack($boxSize), $boxSize);
    }

    /**
     * Whether on-hand stock alone fully covers the awarded quantity.
     */
    public function isFulfilledByStock(): bool
    {
        return $this->requiredPieces() > 0 && $this->inStockPieces() >= $this->requiredPieces();
    }

    /**
     * Quantity-driven fulfillment state: pending until some stock arrives,
     * partial while in-stock is short of the awarded quantity, fulfilled once
     * covered. A stored "waived" flag still wins.
     */
    public function quantityStatus(): string
    {
        if ($this->fulfillment_status === 'waived') {
            return 'waived';
        }

        if ($this->isFulfilledByStock()) {
            return 'fulfilled';
        }

        return $this->inStockPieces() > 0 ? 'partial' : 'pending';
    }

    /**
     * Whether only part of the awarded quantity has arrived.
     */
    public function isPartiallyFulfilled(): bool
    {
        return ! $this->isFulfilled() && $this->inStockPieces() > 0;
    }

    /**
     * Base pieces already covered by stock (capped at the requirement).
     */
    public function coveredQuantity(): int
    {
        if ($this->fulfillment_status === 'fulfilled') {
            return $this->requiredPieces();
        }

        return min($this->requiredPieces(), $this->inStockPieces());
    }

    /**
     * SQL form of isFulfilledByStock(): on-hand base pieces cover the
     * required pieces (quantity is counted in the requirement's box).
     *
     * $alias is how the project_items table is referenced by the surrounding
     * query. Shared by the delivery bell and the project list filter so their
     * definition of "fulfilled" cannot drift from the model's.
     */
    public static function stockCoversRequirementSql(string $alias = 'project_items'): string
    {
        $pack = 'COALESCE(CASE WHEN '.$alias.'.box_size_overridden = 1 THEN '.$alias.'.box_size'
            .' ELSE COALESCE('.$alias.'.box_size, (SELECT box_size FROM items WHERE items.id = '.$alias.'.item_id)) END, 1)';

        return $alias.'.quantity > 0 AND '.$alias.'.in_stock >= '.$alias.'.quantity * '.$pack;
    }

    /**
     * Whether the line counts as fulfilled (received via PO, or covered by stock).
     */
    public function isFulfilled(): bool
    {
        return $this->quantityStatus() === 'fulfilled';
    }

    /**
     * The project this item belongs to.
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The catalog item referenced by this project item.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * The stock allocations feeding this project item from purchase orders.
     */
    public function poAllocations(): HasMany
    {
        return $this->hasMany(PurchaseOrderItemAllocation::class);
    }

    /**
     * Pieces received beyond a boxed line's ordered quantity (a local
     * purchase may overage to a whole box). The stock bump keeps the
     * counted share at the requirement, so the surplus is only reported:
     * each project item shows the proportional share of each line's overage
     * attributed to it by its allocations.
     */
    public function purchaseOveragePieces(): int
    {
        $total = 0;

        $this->loadMissing('poAllocations.purchaseOrderItem.allocations', 'poAllocations.purchaseOrderItem.receipts');

        foreach ($this->poAllocations as $allocation) {
            $poItem = $allocation->purchaseOrderItem;

            if (! $poItem) {
                continue;
            }

            $overage = max(0, $poItem->receivedQty() - $poItem->orderedPieces());

            if ($overage < 1) {
                continue;
            }

            $allocations = $poItem->allocations->values();
            $denominator = (int) $allocations->sum('qty') ?: (int) $poItem->orderedPieces() ?: 1;
            $shares = PurchaseReceipts::split($allocations, $denominator, $overage);
            $index = $allocations->search(fn ($alloc) => $alloc->id === $allocation->id);

            $total += (int) ($shares[$index] ?? 0);
        }

        return $total;
    }
}
