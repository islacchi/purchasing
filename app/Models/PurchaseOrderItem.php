<?php

namespace App\Models;

use App\Support\BoxQuantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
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
        'purchase_order_id',
        'quotation_item_id',
        'preplist_item_id',
        'item_id',
        'brand',
        'qty',
        'box_size',
        'cancelled_qty',
        'unit_price',
        'min_remaining_months',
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
            'box_size' => 'integer',
            'cancelled_qty' => 'integer',
            'unit_price' => 'decimal:2',
            'min_remaining_months' => 'integer',
        ];
    }

    /**
     * The purchase order this line belongs to.
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * The quotation line this purchase order line was generated from.
     */
    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class);
    }

    /**
     * The demand line this order line satisfies (direct link for local purchases).
     */
    public function preplistItem(): BelongsTo
    {
        return $this->belongsTo(PreplistItem::class);
    }

    /**
     * The catalog item.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * The allocations of this line against the prep list's project items.
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PurchaseOrderItemAllocation::class);
    }

    /**
     * The recorded receipts against this line.
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceipt::class);
    }

    /**
     * The extended line amount.
     */
    public function extendedTotal(): float
    {
        return $this->qty * (float) $this->unit_price;
    }

    /**
     * The quoted price recorded on the source project(s) for this line.
     *
     * This is the project's awarded/quoted price, not the supplier's live
     * quotation price. When several projects share the line, the average of
     * their quoted prices is returned (a single-project line returns that
     * project's price unchanged).
     */
    public function projectQuotedPrice(): ?float
    {
        return $this->projectSourceAverage('awarded_unit_price');
    }

    /**
     * The distinct unit costs recorded on the source project lines of this PO
     * line, one value per project (duplicates collapsed), in project order.
     *
     * @return array<int, float>
     */
    public function projectUnitCosts(): array
    {
        return collect($this->preplistItem?->sources ?? [])
            ->groupBy(fn ($source) => $source->projectItem?->project_id)
            ->map(fn ($group) => $group->first()->projectItem?->unit_cost)
            ->filter(fn ($value) => $value !== null)
            ->map(fn ($value) => (float) $value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Average one project-line money column across the distinct source
     * projects of this PO line (one value per project, blank ones skipped).
     */
    private function projectSourceAverage(string $column): ?float
    {
        $values = collect($this->preplistItem?->sources ?? [])
            ->groupBy(fn ($source) => $source->projectItem?->project_id)
            ->map(fn ($group) => $group->first()->projectItem?->{$column})
            ->filter(fn ($value) => $value !== null)
            ->map(fn ($value) => (float) $value)
            ->values();

        return $values->isEmpty() ? null : (float) $values->avg();
    }

    /**
     * Whether this line is tracked in base pieces. Local purchases of boxed
     * items store the requirement box size on the line so any pack bought can
     * be reconciled exactly: 10 boxes of 40 = 400 pieces, not 10 boxes.
     */
    public function trackedInPieces(): bool
    {
        return $this->box_size !== null && (int) $this->box_size > 0;
    }

    /**
     * Whether this line's quantities (qty, receipts, cancellations and
     * allocations) are counted in base pieces. A line is piece-based when it
     * snapshots a pack, or when its sources mix packs (no single pack exists
     * to count in, so pieces are the only exact unit). Every other line
     * counts in its display unit.
     */
    public function countsInPieces(): bool
    {
        return $this->trackedInPieces() || ($this->preplistItem?->hasMixedBoxSizes() ?? false);
    }

    /**
     * The full ordered quantity in base pieces (or plain units).
     */
    public function orderedPieces(): int
    {
        return BoxQuantity::toPieces((int) $this->qty, $this->trackedInPieces() ? (int) $this->box_size : null);
    }

    /**
     * Units recorded as received/bought so far. For piece-tracked lines this
     * is the exact number of base pieces; otherwise it is the plain units.
     */
    public function receivedQty(): int
    {
        return (int) $this->receipts->sum('received_qty');
    }

    /**
     * Quantity cancelled on this line. Stored in the same unit as receipts:
     * base pieces for piece-tracked lines, plain line units otherwise.
     */
    public function cancelledQty(): int
    {
        return (int) ($this->cancelled_qty ?? 0);
    }

    /**
     * Whether part of this line's outstanding quantity was cancelled.
     */
    public function hasCancellation(): bool
    {
        return $this->cancelledQty() > 0;
    }

    /**
     * Base pieces still outstanding on this line. Cancelling only the
     * unreceived remainder brings this to zero without changing the ordered
     * quantity or the stock already delivered to the projects.
     */
    public function remainingPieces(): int
    {
        return max(0, $this->orderedPieces() - $this->receivedQty() - $this->cancelledQty());
    }

    /**
     * The projects' full requirement behind this line, in base pieces: the
     * sum of the required quantities of the project lines it was allocated to.
     */
    public function requirementPieces(): int
    {
        return (int) $this->allocations->sum(
            fn ($allocation) => (int) ($allocation->projectItem?->requiredPieces() ?? 0)
        );
    }

    /**
     * Base pieces still missing to cover the projects' requirement. Positive
     * means the delivery is genuinely short (partial); zero means every
     * project is covered.
     */
    public function uncoveredPieces(): int
    {
        return max(0, $this->requirementPieces() - $this->receivedQty());
    }

    /**
     * Outstanding quantity beyond the projects' requirement: the whole-box
     * overage that no project still needs.
     */
    public function extraOutstandingPieces(): int
    {
        return max(0, $this->remainingPieces() - $this->uncoveredPieces());
    }

    /**
     * Units still outstanding on this line, in the requirement unit (boxes for
     * boxed lines). A partly covered box rounds up — you cannot buy half a box.
     */
    public function remainingQty(): int
    {
        return $this->trackedInPieces()
            ? BoxQuantity::toBoxes($this->remainingPieces(), (int) $this->box_size)
            : $this->remainingPieces();
    }

    /**
     * Whether part of (but not all) the ordered quantity has been received.
     */
    public function isPartiallyReceived(): bool
    {
        return $this->receiptState() === 'partial';
    }

    /**
     * Quantity-driven receiving state: pending, partial, cancelled or
     * completed. A partly received line whose remainder was cancelled counts
     * as cancelled — it will never be fully received.
     */
    public function receiptState(): string
    {
        $received = $this->receivedQty();
        $ordered = $this->orderedPieces();
        $cancelled = $this->cancelledQty();

        return match (true) {
            $ordered > 0 && $received >= $ordered => 'completed',
            $cancelled > 0 && $received + $cancelled >= $ordered => 'cancelled',
            $received > 0 => 'partial',
            $cancelled > 0 => 'cancelled',
            default => 'pending',
        };
    }

    /**
     * Whether the full ordered quantity has been received.
     */
    public function isReceived(): bool
    {
        return $this->receivedQty() >= $this->orderedPieces();
    }
}
