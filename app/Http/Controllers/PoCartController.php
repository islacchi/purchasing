<?php

namespace App\Http\Controllers;

use App\Models\PoCartItem;
use App\Models\PurchaseOrderItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Support\PackagingAdjuster;
use App\Support\PurchaseOrderCreator;
use App\Support\PurchaseOrderWorkbook;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Per-user staging cart of awarded quotation lines: what we intend to buy,
 * reviewed in one place before the purchase orders are drafted.
 *
 * Lines are stored against the quotation item itself (not a price snapshot),
 * so checkout always sees the current quotation file and re-validates
 * quantities and availability before creating anything.
 */
class PoCartController extends Controller
{
    /**
     * The cart review page, grouped by supplier.
     */
    public function index(Request $request)
    {
        $cartItems = $request->user()->poCartItems()
            ->with([
                'quotationItem.quotation.supplier',
                'quotationItem.quotation',
                'quotationItem.preplistItem.item',
                'quotationItem.preplistItem.sources.projectItem',
            ])
            ->get();

        $preplistItemIds = $cartItems
            ->pluck('quotationItem.preplist_item_id')
            ->unique()
            ->values()
            ->all();

        // Every quote for these items, normalised to the smallest unit: raw
        // prices live in different units (our box, their box, plain unit),
        // so the "vs best" badge can only compare them in pieces.
        $itemBoxByPreplistItem = $cartItems
            ->mapWithKeys(fn (PoCartItem $cartItem) => [
                (int) $cartItem->quotationItem?->preplist_item_id => $cartItem->quotationItem?->preplistItem?->boxSize(),
            ]);

        $priceStats = QuotationItem::query()
            ->whereIn('preplist_item_id', $preplistItemIds ?: [0])
            ->whereNotNull('unit_price')
            ->get(['preplist_item_id', 'unit_price', 'supplier_box_size'])
            ->groupBy('preplist_item_id')
            ->map(function ($quotes, $preplistItemId) use ($itemBoxByPreplistItem) {
                $itemBox = $itemBoxByPreplistItem[$preplistItemId] ?? null;

                $effective = $quotes->map(function (QuotationItem $quote) use ($itemBox) {
                    $pack = $quote->supplier_box_size ?? $itemBox;

                    return $pack && $pack > 0
                        ? (float) $quote->unit_price / (int) $pack
                        : (float) $quote->unit_price;
                });

                return ['quotes' => $quotes->count(), 'best' => (float) $effective->min()];
            });

        $lines = [];
        $grandTotal = 0.0;

        foreach ($cartItems as $cartItem) {
            $qi = $cartItem->quotationItem;
            $preplistItem = $qi->preplistItem;
            $item = $preplistItem?->item;
            $mixed = $preplistItem?->hasMixedBoxSizes() ?? false;
            $requestedPieces = $preplistItem?->remainingPieces() ?? 0;
            $remaining = $preplistItem?->displayQuantity() ?? 0;
            $price = (float) ($qi->unit_price ?? 0);
            $itemBox = $preplistItem?->boxSize();
            $supplierBox = $qi->supplier_box_size !== null && (int) $qi->supplier_box_size > 0
                ? (int) $qi->supplier_box_size
                : null;
            $effectivePrice = $qi->effectiveUnitPrice();

            // The cart holds whole supplier boxes whenever the supplier
            // quoted one, so the line total is exactly what the PO will cost.
            $lineTotal = $price * $cartItem->qty;
            $grandTotal += $lineTotal;

            $stats = $priceStats->get($preplistItem?->id);
            $best = (float) ($stats['best'] ?? 0.0);
            $quoteCount = (int) ($stats['quotes'] ?? 0);
            $premium = $best > 0.0 && $quoteCount > 1 && $effectivePrice !== null && $effectivePrice > $best
                ? (($effectivePrice - $best) / $best) * 100
                : null;

            $packageSuggestion = $supplierBox !== null && ($mixed || $itemBox === null)
                ? PackagingAdjuster::forPieces($requestedPieces, $supplierBox)
                : PackagingAdjuster::suggestion($itemBox, $supplierBox, (int) $remaining);

            $lines[] = [
                'cartItem' => $cartItem,
                'quotation' => $qi->quotation,
                'supplier' => $qi->quotation->supplier,
                'item' => $item,
                'name' => $item?->name ?? 'Item removed',
                'unit' => $preplistItem?->displayUnit() ?? ($item?->unit ?? ''),
                'qty' => $cartItem->qty,
                'requested' => $remaining,
                'requested_pieces' => $requestedPieces,
                'mixed_box_sizes' => $mixed,
                'box_sizes' => $preplistItem?->boxSizes() ?? [],
                'unit_price' => $price,
                'effective_price' => $effectivePrice,
                'line_total' => $lineTotal,
                'min_remaining_months' => (int) $qi->min_remaining_months,
                'premium' => $premium,
                'itemBox' => $itemBox,
                'supplierBox' => $supplierBox,
                'packageSuggestion' => $packageSuggestion,
                'allowedMax' => $this->defaultCartQuantity($qi),
            ];
        }

        $grouped = collect($lines)
            ->groupBy(fn (array $line) => $line['supplier']->id)
            ->map(fn ($items) => [
                'supplier' => $items->first()['supplier'],
                'items' => $items,
                'subtotal' => $items->sum('line_total'),
            ])
            ->values()
            ->all();

        return view('Cart.index', [
            'grouped' => $grouped,
            'grandTotal' => $grandTotal,
            'meta' => [
                'count' => $cartItems->count(),
                'quotations' => collect($lines)->pluck('quotation')->unique('id')->count(),
            ],
        ]);
    }

    /**
     * The quantity a cart line starts at and may not exceed, in the unit the
     * purchase order records: whole supplier boxes whenever the supplier
     * quoted a pack, base pieces for mixed-pack lines without one, otherwise
     * the requirement's display units.
     */
    private function defaultCartQuantity(QuotationItem $quotationItem): int
    {
        $preplistItem = $quotationItem->preplistItem;

        if ($preplistItem === null) {
            return 0;
        }

        $supplierBox = (int) ($quotationItem->supplier_box_size ?? 0);

        if ($supplierBox > 0) {
            return (int) ceil($preplistItem->remainingPieces() / $supplierBox);
        }

        return $preplistItem->hasMixedBoxSizes()
            ? $preplistItem->remainingPieces()
            : $preplistItem->displayQuantity();
    }

    /**
     * Add one quoted line, or all awarded lines of a quotation, to the cart.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'quotation_item_id' => ['nullable', 'integer'],
            'quotation_id' => ['nullable', 'integer'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        if (empty($validated['quotation_item_id']) && empty($validated['quotation_id'])) {
            throw ValidationException::withMessages(['cart' => 'Tell us which line to add to the cart.']);
        }

        if (! empty($validated['quotation_id'])) {
            return $this->addQuotation($request, (int) $validated['quotation_id']);
        }

        $quotationItem = QuotationItem::query()
            ->with(['preplistItem.item', 'quotation.supplier'])
            ->findOrFail((int) $validated['quotation_item_id']);

        if ($error = $this->notCartableReason($quotationItem)) {
            return back()->withErrors(['cart' => $error]);
        }

        $ceiling = $this->defaultCartQuantity($quotationItem);
        $qty = (int) ($validated['qty'] ?? $ceiling);

        if ($qty > $ceiling) {
            $unit = $quotationItem->supplier_box_size
                ? 'box'.($ceiling === 1 ? '' : 'es').' of '.$quotationItem->supplier_box_size
                : ($quotationItem->preplistItem?->displayUnit() ?? 'units');

            return back()->withErrors(['cart' => 'Only '.$ceiling.' '.$unit.' remain for that line.']);
        }

        $preplistItemId = $quotationItem->preplistItem?->id;

        if ($preplistItemId !== null) {
            // One line per item: the chosen supplier replaces any other supplier
            // of the same line that was already in the cart.
            $request->user()->poCartItems()
                ->whereIn('quotation_item_id', function ($query) use ($preplistItemId) {
                    $query->select('qi.id')
                        ->from('quotation_items as qi')
                        ->where('qi.preplist_item_id', $preplistItemId);
                })
                ->delete();
        }

        PoCartItem::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'quotation_item_id' => $quotationItem->id],
            ['qty' => $qty],
        );

        return back()->with('status', 'Added "'.($quotationItem->preplistItem?->item?->name ?? 'item').'" to your cart.');
    }

    /**
     * Add the best-priced line (including single quotes) for every item the
     * board knows about: skips what is already on a PO, fully covered by
     * stock, or already in the cart.
     */
    public function bulkAddBestPrices(Request $request)
    {
        $validated = $request->validate([
            'preplist_id' => ['nullable', 'integer', 'exists:preplists,id'],
        ]);
        $preplistId = ! empty($validated['preplist_id']) ? (int) $validated['preplist_id'] : null;

        $quoted = QuotationItem::query()
            ->with(['preplistItem.item', 'preplistItem.sources.projectItem', 'quotation.supplier'])
            ->whereNotNull('unit_price')
            ->when($preplistId !== null, fn ($query) => $query->whereHas(
                'preplistItem',
                fn ($itemQuery) => $itemQuery->where('preplist_id', $preplistId)
            ))
            ->get()
            ->groupBy('preplist_item_id');

        $itemIds = $quoted->flatten()->pluck('id')->all();
        $orderedItemIds = PurchaseOrderItem::query()
            ->whereIn('quotation_item_id', $itemIds)
            ->pluck('quotation_item_id')
            ->all();
        // Preplist items whose line is already in the cart (any supplier) —
        // suggestion never overwrites the user's chosen line.
        $alreadyInCart = $request->user()->poCartItems()
            ->join('quotation_items as qi', 'qi.id', '=', 'po_cart_items.quotation_item_id')
            ->pluck('qi.preplist_item_id')
            ->unique()
            ->all();

        $added = 0;
        $already = 0;
        $suppliers = [];

        foreach ($quoted as $preplistItemId => $quotes) {
            $best = $quotes->sortBy(fn ($qi) => $qi->effectiveUnitPrice() ?? INF)->first();
            $preplistItem = $best->preplistItem;
            $remaining = $this->defaultCartQuantity($best);

            if ($remaining <= 0) {
                continue;
            }

            if (in_array($best->id, $orderedItemIds, true)) {
                continue;
            }

            if (in_array((int) $preplistItemId, $alreadyInCart, true)) {
                $already++;

                continue;
            }

            PoCartItem::query()->create([
                'user_id' => $request->user()->id,
                'quotation_item_id' => $best->id,
                'qty' => $remaining,
            ]);

            $added++;
            $name = $best->quotation->supplier?->name ?? 'Unknown supplier';
            $suppliers[$name] = ($suppliers[$name] ?? 0) + 1;
        }

        $redirect = $preplistId !== null
            ? redirect()->route('quotation.show-preplist', ['preplist' => $preplistId])
            : redirect()->route('po-cart');

        if ($added === 0) {
            $status = 'Nothing to add — the board either has no prices, or everything is covered by stock, on an order, or already in your cart.';
            if ($already > 0) {
                $status .= " ($already lines were already in your cart.)";
            }

            return $redirect->with('status', $status);
        }

        $top = collect($suppliers)
            ->sortDesc()
            ->take(4)
            ->map(fn ($count, $name) => $count.' '.$name)
            ->implode(' · ');

        $status = 'Added '.$added.' line'.($added === 1 ? '' : 's').' to your cart ('.$top.')';
        if (count($suppliers) > 4) {
            $status .= ' · +'.(count($suppliers) - 4).' more';
        }
        if ($already > 0) {
            $status .= ' · '.$already.' already in cart';
        }

        return $redirect->with('status', $status);
    }

    /**
     * Remove a single line from the cart.
     */
    public function destroy(Request $request, PoCartItem $cartItem)
    {
        $this->authorizeLine($request, $cartItem);
        $cartItem->delete();

        return $this->redirectBack($request, 'Removed from your cart.');
    }

    /**
     * Empty the cart entirely.
     */
    public function clear(Request $request)
    {
        $request->user()->poCartItems()->delete();

        return $this->redirectBack($request, 'Your cart is empty.');
    }

    private function redirectBack(Request $request, string $message)
    {
        $referer = $request->headers->get('referer');

        if ($referer && str_contains($referer, $request->getHttpHost())) {
            return redirect()->to($referer)->with('status', $message);
        }

        return redirect()->route('po-cart')->with('status', $message);
    }

    /**
     * Re-validate every line, create the draft purchase orders (one per
     * awarded quotation), and clear the cart.
     */
    public function checkout(Request $request)
    {
        // The checkout form posts its quantities as one JSON payload
        // (`qty_json`) so PHP's max_input_vars can never truncate a long
        // cart; classic `qty[id]` POSTs still work.
        $qtyJson = $request->input('qty_json');
        if (is_string($qtyJson) && trim($qtyJson) !== '') {
            $decoded = json_decode($qtyJson, true);
            $qty = is_array($decoded) ? $decoded : [];
        } else {
            $qty = $request->input('qty', []);
        }

        $request->merge(['qty' => $qty]);

        $validated = $request->validate([
            'expected_delivery' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'deliver_to' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['integer', 'min:1', 'max:1000000'],
        ]);

        $submittedQty = $validated['qty'] ?? [];

        $cartItems = $request->user()->poCartItems()
            ->with([
                'quotationItem.quotation.supplier',
                'quotationItem.quotation',
                'quotationItem.preplistItem.sources.projectItem',
            ])
            ->get();

        if ($cartItems->isEmpty()) {
            return back()->withErrors(['cart' => 'Your cart is empty.']);
        }

        // Quantities live in the browser until checkout; find them here and
        // apply them to the in-memory cart lines before any further handling.
        foreach ($cartItems as $cartItem) {
            $submitted = $submittedQty[$cartItem->id] ?? $submittedQty[(string) $cartItem->id] ?? null;
            if ($submitted !== null) {
                $cartItem->qty = (int) $submitted;
            }
        }

        // All-or-nothing: a single bad line aborts everything, loudly.
        $invalid = [];
        foreach ($cartItems as $cartItem) {
            $qi = $cartItem->quotationItem;
            $preplistItem = $qi->preplistItem;
            $name = $preplistItem?->item?->name ?? 'Item '.$qi->preplist_item_id;
            $requested = $preplistItem?->remainingQuantity() ?? 0;

            if ($requested <= 0) {
                $invalid[] = $name.' (covered by on-hand stock)';

                continue;
            }
            if (! $qi->unit_price) {
                $invalid[] = $name.' (no unit price on the quotation)';

                continue;
            }
            if ($cartItem->qty < 1 || $cartItem->qty > $this->defaultCartQuantity($qi)) {
                $invalid[] = $name.' (qty '.$cartItem->qty.' exceeds what remains on the supplier packaging)';

                continue;
            }
            if (PurchaseOrderItem::query()->where('quotation_item_id', $qi->id)->exists()) {
                $invalid[] = $name.' (already on a purchase order)';
            }
        }

        // Grouped guard: a prep list item may only be ordered once (one
        // winning supplier). The cart holds each line in its own unit, so the
        // per-line ceiling above is the real unit check; this back-stop
        // catches drifted state with two lines for the same item.
        $remainingByPreplistItem = [];

        foreach ($cartItems as $cartItem) {
            $qi = $cartItem->quotationItem;

            if ($qi) {
                $remainingByPreplistItem[$qi->preplist_item_id] = $this->defaultCartQuantity($qi);
            }
        }

        foreach ($remainingByPreplistItem as $preplistItemId => $remaining) {
            $sum = $cartItems
                ->filter(fn ($ci) => (int) $ci->quotationItem?->preplist_item_id === (int) $preplistItemId)
                ->sum('qty');

            if ($sum > $remaining) {
                $invalid[] = 'Preplist item #'.$preplistItemId.' — lines together '.$sum.', remaining '.$remaining.'. A prep list item may only be ordered once (one winning supplier). Remove one of the duplicated quotation lines from the cart.';
            }
        }

        if ($invalid) {
            throw ValidationException::withMessages([
                'cart' => 'Cannot check out — '.implode('; ', $invalid).'. Remove those lines and try again.',
            ]);
        }

        $details = [
            'expected_delivery' => $validated['expected_delivery'] ?? null,
            'payment_terms' => $validated['payment_terms'] ?? null,
            'deliver_to' => $validated['deliver_to'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        $created = [];

        try {
            foreach ($cartItems->groupBy(fn ($ci) => $ci->quotationItem->quotation_id) as $quotationId => $group) {
                $lines = [];
                foreach ($group as $cartItem) {
                    // The cart already holds what will be bought: whole
                    // supplier boxes when the supplier quoted a pack, pieces
                    // or display units otherwise. Snapshot the supplier's
                    // pack on the PO line so receipts reconcile in pieces.
                    $preplistItem = $cartItem->quotationItem?->preplistItem;
                    $supplierBox = (int) ($cartItem->quotationItem?->supplier_box_size ?? 0);

                    $lines[] = [
                        'quotation_item' => $cartItem->quotationItem,
                        'preplist_item' => $preplistItem,
                        'qty' => $cartItem->qty,
                        'unit_price' => $cartItem->quotationItem->unit_price,
                        'min_remaining_months' => $cartItem->quotationItem->min_remaining_months,
                        'box_size' => $supplierBox > 0 ? $supplierBox : null,
                    ];
                }
                $created[] = PurchaseOrderCreator::createFor($request->user()->id, $lines, $details);
            }
        } catch (QueryException $exception) {
            if ($this->isDuplicateAwardedLineViolation($exception)) {
                throw ValidationException::withMessages([
                    'cart' => 'Another user already created a purchase order for one of these awarded lines. Refresh the page and check the purchase order list — nothing was created here.',
                ]);
            }

            throw $exception;
        }

        $request->user()->poCartItems()->delete();

        // Hand the user the generated workbook: clicking "Create draft POs"
        // downloads the Excel file right after the draft POs are created.
        $first = $created[0];
        $first->load(['items.item', 'items.allocations', 'items.preplistItem.sources.projectItem']);

        return response(PurchaseOrderWorkbook::build($first, $first->items), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$first->po_number.'.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Only the awarded (quoted) lines with remaining need ever enter the cart.
     */
    private function notCartableReason(QuotationItem $quotationItem): ?string
    {
        if (! $quotationItem->unit_price) {
            return 'Only items with a supplier unit price can be added to the cart.';
        }

        $remaining = $quotationItem->preplistItem?->remainingQuantity() ?? 0;

        if ($remaining <= 0) {
            return 'That line is fully covered by on-hand stock; there is nothing to order.';
        }

        if (PurchaseOrderItem::query()->where('quotation_item_id', $quotationItem->id)->exists()) {
            return 'That line is already on a purchase order.';
        }

        return null;
    }

    /**
     * Add every orderable line of an awarded quotation to the cart.
     */
    private function addQuotation(Request $request, int $quotationId)
    {
        $quotation = Quotation::query()
            ->with(['items.preplistItem.item', 'items.preplistItem.sources.projectItem', 'supplier'])
            ->findOrFail($quotationId);

        $added = 0;
        $skipped = 0;

        foreach ($quotation->items as $quotationItem) {
            if ($reason = $this->notCartableReason($quotationItem)) {
                $skipped++;

                continue;
            }

            $preplistItemId = $quotationItem->preplistItem?->id;

            if ($preplistItemId !== null) {
                // One line per item; this supplier's line wins over any other.
                $request->user()->poCartItems()
                    ->whereIn('quotation_item_id', function ($query) use ($preplistItemId) {
                        $query->select('qi.id')
                            ->from('quotation_items as qi')
                            ->where('qi.preplist_item_id', $preplistItemId);
                    })
                    ->delete();
            }

            PoCartItem::query()->updateOrCreate(
                ['user_id' => $request->user()->id, 'quotation_item_id' => $quotationItem->id],
                ['qty' => $this->defaultCartQuantity($quotationItem)],
            );
            $added++;
        }

        if ($added === 0) {
            return back()->withErrors(['cart' => 'Nothing from this quotation can be added — every line is covered by stock, an existing purchase order, or has no price.']);
        }

        return back()->with('status', 'Added '.$added.' line'.($added === 1 ? '' : 's').' from '.($quotation->supplier?->name ?? 'this supplier').' to your cart.'.($skipped ? ' ('.$skipped.' skipped)' : ''));
    }

    private function authorizeLine(Request $request, PoCartItem $cartItem): void
    {
        abort_unless($cartItem->user_id === $request->user()?->id, 403);
    }

    /**
     * Detect the unique-index violation for quotation_item_id specifically, so
     * a legitimate cart around a different constraint is allowed to bubble up.
     */
    private function isDuplicateAwardedLineViolation(QueryException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, '23000')
            && (str_contains($message, 'purchase_order_items_quotation_item_id_unique')
                || str_contains($message, "'purchase_order_items.quotation_item_id'"));
    }
}
