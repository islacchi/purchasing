<?php

namespace App\Support;

use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records a receipt against a PO line. Receipts accumulate: a line can be
 * received/bought over several trips until its ordered quantity is covered.
 * On-hand stock is bumped by the share of the received units that belongs to
 * each project allocation, and lines become fulfilled once fully covered.
 */
final class PurchaseReceipts
{
    /**
     * @param  int  $qty  How many base pieces arrived (or were bought) this
     *                    time for piece-tracked lines; plain units otherwise.
     * @param  bool  $allowOverage  When true, a bought quantity may exceed the
     *                              ordered quantity (box-driven purchases can cover
     *                              a full box beyond the outstanding need).
     * @param  array<int, int>|null  $delegations  Project item id => quantity
     *                                             assigned by the user. When omitted the
     *                                             receipt keeps the historical proportional
     *                                             split across the line's allocations.
     * @param  string|null  $brand  The brand actually received/bought, when known.
     */
    public static function finalize(PurchaseOrderItem $line, int $userId, int $qty, bool $allowOverage = false, ?array $delegations = null, ?string $brand = null): void
    {
        $remaining = $line->countsInPieces() ? $line->remainingPieces() : $line->remainingQty();

        if ($qty < 1) {
            throw new InvalidArgumentException('Receipt quantity must be at least 1 for this line.');
        }

        if (! $allowOverage && $qty > $remaining) {
            throw new InvalidArgumentException(
                'Receipt quantity must be between 1 and '.$remaining.' for this line.'
            );
        }

        $delegations = is_array($delegations) ? array_filter($delegations, fn ($value) => (int) $value > 0) : [];

        DB::transaction(function () use ($line, $userId, $qty, $delegations, $brand) {
            $receipt = PurchaseOrderReceipt::create([
                'purchase_order_item_id' => $line->id,
                'received_by' => $userId,
                'received_qty' => $qty,
                'brand' => $brand !== null && trim($brand) !== '' ? trim($brand) : null,
                'received_on' => today(),
            ]);

            if ($delegations !== []) {
                foreach ($delegations as $projectItemId => $delegatedQty) {
                    $receipt->allocations()->create([
                        'project_item_id' => (int) $projectItemId,
                        'qty' => (int) $delegatedQty,
                    ]);
                }

                self::applyDelegations($line, $delegations);

                return;
            }

            self::bumpStock($line, $qty);
        });
    }

    /**
     * The project items a receipt can be delegated to, together with how much
     * of each planned allocation is still unassigned.
     *
     * Quantities use the same unit as the receive form (base pieces for
     * piece-tracked lines, plain units otherwise).
     *
     * @return array<int, array{id: int, label: string, reference: ?string, allocated: int, delegated: int, remaining: int, limit: int, unit: string}>
     */
    public static function recipients(PurchaseOrderItem $line): array
    {
        $line->loadMissing('item', 'allocations.projectItem.item', 'allocations.projectItem.project', 'receipts.allocations');

        $delegated = self::delegatedByProjectItem($line);
        $tracked = $line->countsInPieces();
        $unit = $tracked ? 'pcs' : ($line->item?->unit ?? 'units');

        return $line->allocations
            ->sortBy('id')
            ->map(function ($allocation) use ($delegated, $tracked, $unit) {
                $allocated = (int) $allocation->qty;
                $already = (int) ($delegated[$allocation->project_item_id] ?? 0);
                $project = $allocation->projectItem?->project;
                $projectItem = $allocation->projectItem;

                // The most this project can still take before its own
                // requirement is covered. Piece-tracked lines count in base
                // pieces; plain lines count in the requirement unit (boxes
                // for boxed items), the same unit as the receive form.
                $limit = $projectItem === null
                    ? 0
                    : ($tracked ? $projectItem->remainingPieces() : $projectItem->remainingQuantity());

                return [
                    'id' => (int) $allocation->project_item_id,
                    'label' => $project?->title ?? 'Project removed',
                    'reference' => $project?->reference_no,
                    'allocated' => $allocated,
                    'delegated' => $already,
                    'remaining' => max(0, $allocated - $already),
                    'limit' => max(0, (int) $limit),
                    'unit' => $unit,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * How much of the line's received quantity has already gone to each
     * project item, in the receipt's unit.
     *
     * Explicit receipt delegations are summed directly. Receipts recorded
     * before delegation existed fall back to the proportional split that was
     * used to bump their stock.
     *
     * @return array<int, int>
     */
    public static function delegatedByProjectItem(PurchaseOrderItem $line): array
    {
        $line->loadMissing('allocations', 'receipts.allocations');

        $allocations = $line->allocations->values();
        $delegated = [];
        $legacyTotal = 0;

        foreach ($line->receipts as $receipt) {
            if ($receipt->allocations->isNotEmpty()) {
                foreach ($receipt->allocations as $allocation) {
                    $projectItemId = (int) $allocation->project_item_id;
                    $delegated[$projectItemId] = ($delegated[$projectItemId] ?? 0) + (int) $allocation->qty;
                }

                continue;
            }

            $legacyTotal += (int) $receipt->received_qty;
        }

        if ($legacyTotal > 0 && $allocations->isNotEmpty()) {
            $denominator = (int) $allocations->sum('qty') ?: (int) $line->orderedPieces() ?: 1;
            $shares = self::split($allocations, $denominator, $legacyTotal);

            foreach ($allocations as $index => $allocation) {
                $projectItemId = (int) $allocation->project_item_id;
                $delegated[$projectItemId] = ($delegated[$projectItemId] ?? 0) + (int) ($shares[$index] ?? 0);
            }
        }

        return $delegated;
    }

    /**
     * Bump on-hand stock for a receipt according to the project items the
     * receiving user explicitly chose.
     *
     * @param  array<int, int>  $delegations
     */
    public static function applyDelegations(PurchaseOrderItem $line, array $delegations): void
    {
        $line->loadMissing('allocations.projectItem.item');

        $allocations = $line->allocations->keyBy('project_item_id');
        $tracked = $line->countsInPieces();

        foreach ($delegations as $projectItemId => $qty) {
            $qty = (int) $qty;

            if ($qty < 1) {
                continue;
            }

            $projectItem = $allocations->get((int) $projectItemId)?->projectItem;

            if (! $projectItem) {
                continue;
            }

            $deltaPieces = $tracked
                ? $qty
                : BoxQuantity::toPieces($qty, $projectItem->boxSize());

            if ($deltaPieces < 1) {
                continue;
            }

            $newStock = $projectItem->inStockPieces() + $deltaPieces;

            $newStatus = match (true) {
                $projectItem->requiredPieces() > 0 && $newStock >= $projectItem->requiredPieces() => 'fulfilled',
                $newStock > 0 => 'partial',
                default => $projectItem->fulfillment_status,
            };

            $projectItem->update([
                'in_stock' => $newStock,
                'fulfillment_status' => $newStatus,
            ]);
        }
    }

    /**
     * Add this receipt's share of each allocation to the matching project
     * lines' on-hand stock, and mark those lines fulfilled once fully covered.
     *
     * Piece-tracked lines (local purchases of boxed items) already carry their
     * quantities in base pieces, so the stock bump is a straight split. Older
     * / quoted lines carry line units; for boxed project items one line unit
     * stands for one requirement box and is converted to pieces.
     */
    public static function bumpStock(PurchaseOrderItem $line, int $qty): void
    {
        $line->loadMissing('allocations.projectItem.item');

        $allocations = $line->allocations->values();

        if ($allocations->isEmpty() || $qty <= 0) {
            return;
        }

        $tracked = $line->countsInPieces();
        $ordered = $tracked ? $line->orderedPieces() : (int) $line->qty;

        if ($ordered <= 0) {
            return;
        }

        // The receipt is already stored by the time this runs, so the total
        // before it is the stored sum minus this receipt. Clamping that
        // (rather than the new total) keeps an overage receipt from
        // re-crediting pieces that earlier receipts already delivered.
        $receivedTotal = (int) $line->receipts()->sum('received_qty');
        $newTotal = min($ordered, $receivedTotal);
        $oldTotal = min($ordered, max(0, $receivedTotal - $qty));

        $denominator = (int) $allocations->sum('qty');
        $denominator = $denominator > 0 ? $denominator : $ordered;

        $before = self::split($allocations, $denominator, $oldTotal);
        $after = self::split($allocations, $denominator, $newTotal);

        foreach ($allocations as $index => $allocation) {
            $projectItem = $allocation->projectItem;
            $delta = ($after[$index] ?? 0) - ($before[$index] ?? 0);

            if (! $projectItem || $delta <= 0) {
                continue;
            }

            // Piece-based lines count in receipt units already; the others
            // are counted in whole requirement boxes and must be converted
            // for boxed items.
            $deltaPieces = $tracked
                ? $delta
                : BoxQuantity::toPieces($delta, $projectItem->boxSize());

            $newStock = $projectItem->inStockPieces() + $deltaPieces;

            $newStatus = match (true) {
                $projectItem->requiredPieces() > 0 && $newStock >= $projectItem->requiredPieces() => 'fulfilled',
                $newStock > 0 => 'partial',
                default => $projectItem->fulfillment_status,
            };

            $projectItem->update([
                'in_stock' => $newStock,
                'fulfillment_status' => $newStatus,
            ]);
        }
    }

    /**
     * Split a cumulative received total across the line's allocations,
     * proportionally to each allocation's share of the ordered quantity.
     * The last allocation absorbs the rounding remainder.
     *
     * Public so other read paths (e.g. reporting a boxed line's overage on
     * its project items) can share the exact same attribution rule.
     *
     * @return array<int, int>
     */
    public static function split($allocations, int $orderedQty, int $receivedTotal): array
    {
        $shares = [];
        $assigned = 0;
        $lastIndex = $allocations->count() - 1;

        foreach ($allocations as $index => $allocation) {
            $allocQty = (int) $allocation->qty;

            $share = $index === $lastIndex
                ? $receivedTotal - $assigned
                : (int) floor($receivedTotal * $allocQty / $orderedQty);

            $share = max(0, min($allocQty, $share));
            $shares[$index] = $share;
            $assigned += $share;
        }

        // The clamp above can strand a few units when the last allocation is
        // already full. Hand them to any allocation that still has room so
        // the split always adds up to what was actually received.
        $leftover = $receivedTotal - $assigned;

        foreach ($allocations as $index => $allocation) {
            if ($leftover <= 0) {
                break;
            }

            $room = (int) $allocation->qty - $shares[$index];
            $add = min($room, $leftover);
            $shares[$index] += $add;
            $leftover -= $add;
        }

        return $shares;
    }
}
