<?php

namespace App\Http\Controllers;

use App\Models\Preplist;
use App\Models\PreplistItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Pagination;
use App\Support\QuotationWorkbookParser;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class QuotationController extends Controller
{
    /**
     * Convert a unique-violation into a validation error for the user.
     */
    private function throwIfUniqueViolation(QueryException $exception): never
    {
        if (str_contains($exception->getMessage(), 'UNIQUE') || str_contains($exception->getMessage(), 'unique')) {
            throw ValidationException::withMessages([
                'document' => 'This quotation was already submitted in another request. Please refresh the page.',
            ]);
        }

        throw $exception;
    }

    /**
     * Show the quotation tracker using real database records.
     * Paginates one prep list group per page instead of every RFQ in one page.
     * Server-side search and filters compose with per_page; pagination links
     * preserve them via withQueryString().
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $supplier = trim((string) $request->query('supplier', ''));
        $createdBy = trim((string) $request->query('created_by', ''));
        $status = trim((string) $request->query('status', ''));
        $perPage = Pagination::perPage($request, 5);

        $statusAllowed = in_array($status, ['quoted', 'pending'], true) ? $status : '';

        $base = Quotation::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('rfq_number', 'like', '%'.$search.'%')
                        ->orWhereHas('preplist', function ($query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('reference_no', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('supplier', function ($query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($supplier !== '' && ctype_digit($supplier), function ($query) use ($supplier) {
                $query->where('supplier_id', (int) $supplier);
            })
            ->when($createdBy !== '' && ctype_digit($createdBy), function ($query) use ($createdBy) {
                $query->where('created_by', (int) $createdBy);
            })
            ->when($statusAllowed !== '', function ($query) use ($statusAllowed) {
                if ($statusAllowed === 'quoted') {
                    $query->whereHas('items', fn ($query) => $query->whereNotNull('unit_price'));
                } else {
                    $query->whereDoesntHave('items', fn ($query) => $query->whereNotNull('unit_price'));
                }
            });

        // A prep list group shows when at least one of its quotations matches;
        // inside the group only the matching quotations are rendered.
        $groups = (clone $base)
            ->select('preplist_id', DB::raw('MAX(id) as latest_id'))
            ->groupBy('preplist_id')
            ->orderByDesc('latest_id')
            ->paginate($perPage)
            ->withQueryString();

        $pageIds = collect($groups->items())->pluck('preplist_id')->map(fn ($id) => (int) $id);

        $quotations = $pageIds->isEmpty()
            ? collect()
            : (clone $base)
                // Only the ids of the prep-list items are needed for the
                // tracked count, and only priced quotation lines for the
                // quoted count - not the full rows.
                ->with([
                    'preplist:id,name,reference_no',
                    'preplist.items:id,preplist_id',
                    'supplier',
                    'items' => fn ($query) => $query->whereNotNull('unit_price'),
                ])
                ->whereIn('preplist_id', $pageIds)
                ->orderByDesc('id')
                ->get()
                ->map(function (Quotation $quotation) {
                    $total = count($quotation->trackedPreplistItemIds());
                    $quoted = $quotation->items->count();

                    return [
                        'id' => $quotation->id,
                        'preplist_id' => (int) $quotation->preplist_id,
                        'prep_list' => $quotation->preplist?->name ?? 'Prep list removed',
                        'ref' => $quotation->preplist?->reference_no ?? 'Prep list removed',
                        'supplier' => $quotation->supplier?->name ?? 'Supplier removed',
                        'rfq_number' => $quotation->rfq_number,
                        'quoted' => $quoted,
                        'total' => $total,
                        'status' => $quoted > 0 ? 'Quoted' : 'Awaiting quote',
                        'orphaned' => $quotation->preplist === null,
                    ];
                })->values();

        $preplistGroups = [];

        foreach ($quotations as $quotation) {
            $preplistGroups[$quotation['preplist_id']][] = $quotation;
        }

        // Quotation creation order matches the paginated prep list order.
        $orderedGroups = collect($pageIds)
            ->mapWithKeys(fn (int $id) => [$id => $preplistGroups[$id] ?? null])
            ->filter()
            ->map(function (array $groupQuotations, int $id) {
                return [
                    'preplist_id' => $id,
                    'name' => $groupQuotations[0]['prep_list'],
                    'ref' => $groupQuotations[0]['ref'],
                    'quotations' => $groupQuotations,
                ];
            })->values();

        $suppliers = Supplier::query()
            ->whereIn('id', Quotation::query()->select('supplier_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $developers = User::query()
            ->whereIn('id', Quotation::query()->select('created_by'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $activeFilters = collect([
            $supplier !== '' ? $supplier : null,
            $createdBy !== '' ? $createdBy : null,
            $statusAllowed !== '' ? $statusAllowed : null,
        ])->filter()->count();
        $filtersActive = $search !== '' || $activeFilters > 0;

        return view('Quotation.index', [
            'preplistGroups' => $orderedGroups,
            'groups' => $groups,
            'perPage' => $perPage,
            'search' => $search,
            'supplier' => $supplier,
            'createdBy' => $createdBy,
            'status' => $statusAllowed,
            'suppliers' => $suppliers,
            'developers' => $developers,
            'activeFilters' => $activeFilters,
            'filtersActive' => $filtersActive,
        ]);
    }

    /**
     * Per-project reference figures for one prep list item, normalised per
     * base piece: each project's remaining pieces plus its unit cost and
     * quoted price. A project with several source lines gets the
     * piece-weighted price for each figure.
     *
     * @return array<int, array{project_id: int, title: string, reference: ?string, brand: string, pieces: int, qty: int, unit_cost: ?float, quoted: ?float}>
     */
    private function projectReferences(PreplistItem $preplistItem): array
    {
        return $preplistItem->sources
            ->groupBy(fn ($source) => $source->projectItem?->project_id)
            ->map(function ($group) use ($preplistItem) {
                $first = $group->first()->projectItem;
                $pieces = (int) $group->sum(fn ($source) => $preplistItem->sourcePieces($source));

                $perPiece = function (string $column) use ($group, $preplistItem) {
                    $weighted = 0.0;
                    $weight = 0;

                    foreach ($group as $source) {
                        $projectItem = $source->projectItem;
                        $value = $projectItem?->{$column};

                        if ($value === null) {
                            continue;
                        }

                        $lineWeight = max(1, $preplistItem->sourcePieces($source));
                        $weighted += ((float) $value / ($projectItem->boxSize() ?: 1)) * $lineWeight;
                        $weight += $lineWeight;
                    }

                    return $weight > 0 ? $weighted / $weight : null;
                };

                $brands = $group
                    ->map(fn ($source) => trim((string) $source->projectItem?->brand))
                    ->filter()
                    ->unique()
                    ->values();

                $qty = $preplistItem->hasMixedBoxSizes()
                    ? $pieces
                    : (int) $group->sum(fn ($source) => $preplistItem->sourceDisplayQuantity($source));

                return [
                    'project_id' => (int) $first?->project_id,
                    'title' => $first?->project?->title ?? 'Project removed',
                    'reference' => $first?->project?->reference_no,
                    'brand' => $brands->implode(', '),
                    'pieces' => $pieces,
                    'qty' => $qty,
                    'unit_cost' => $perPiece('unit_cost'),
                    'quoted' => $perPiece('awarded_unit_price'),
                ];
            })
            ->filter(fn (array $project) => $project['project_id'] > 0)
            ->values()
            ->all();
    }

    /**
     * Requirement-weighted price across the per-project references: what the
     * remaining pieces actually cost the projects, instead of a flat average
     * that would ignore how the requirement is distributed.
     *
     * @param  array<int, array<string, mixed>>  $references
     */
    private function weightedProjectPrice(array $references, string $key): ?float
    {
        $weighted = 0.0;
        $weight = 0;

        foreach ($references as $reference) {
            $value = $reference[$key] ?? null;

            if ($value === null) {
                continue;
            }

            $lineWeight = max(1, (int) ($reference['pieces'] ?? 0));
            $weighted += (float) $value * $lineWeight;
            $weight += $lineWeight;
        }

        return $weight > 0 ? $weighted / $weight : null;
    }

    /**
     * Full preplist comparison page: every supplier's quote for every item
     * side by side, plus the suggested supplier per item. Reached by clicking
     * a prep list title in the tracker.
     */
    public function showPreplist(Request $request, Preplist $preplist)
    {
        $compare = (string) $request->query('compare', 'supplier');
        $compare = in_array($compare, ['supplier', 'unit_cost', 'quoted', 'general'], true) ? $compare : 'supplier';

        $preplist->load(['items.item', 'items.sources.projectItem.item', 'items.sources.projectItem.project']);

        $quotations = Quotation::query()
            ->with(['supplier', 'items.preplistItem'])
            ->where('preplist_id', $preplist->id)
            ->orderBy('id')
            ->get();

        // Every quotation in this group belongs to the loaded prep list.
        $quotations->each(function (Quotation $quotation) use ($preplist) {
            $quotation->setRelation('preplist', $preplist);
        });

        $preplistItems = $preplist->items
            ->sortBy(fn (PreplistItem $preplistItem) => mb_strtolower($preplistItem->item?->name ?? ''))
            ->values();

        // One lookup for every "already on a PO" mark on the page instead of
        // one exists() query per offer cell.
        $onPoQuotationItemIds = array_flip(
            PurchaseOrderItem::query()
                ->whereIn('quotation_item_id', function ($query) use ($preplist) {
                    $query->select('qi.id')
                        ->from('quotation_items as qi')
                        ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
                        ->where('q.preplist_id', $preplist->id);
                })
                ->pluck('quotation_item_id')
                ->all()
        );

        // Per-supplier column data, keyed by preplist item id so missing lines
        // can render as "-".
        $sections = $quotations
            ->map(function (Quotation $quotation) use ($preplistItems, $onPoQuotationItemIds) {
                $line = $quotation->items->keyBy('preplist_item_id');
                $trackedItemIds = $quotation->trackedPreplistItemIds();
                $trackedItems = $preplistItems
                    ->filter(fn (PreplistItem $preplistItem) => in_array((int) $preplistItem->id, $trackedItemIds, true))
                    ->values();

                $lines = $trackedItems->mapWithKeys(function (PreplistItem $preplistItem) use ($line, $onPoQuotationItemIds) {
                    $lineItem = $line->get($preplistItem->id);

                    if ($lineItem === null) {
                        return [$preplistItem->id => null];
                    }

                    $itemBox = $preplistItem->boxSize();
                    $supplierBox = $lineItem->supplier_box_size !== null ? (int) $lineItem->supplier_box_size : null;
                    $requestedPieces = $preplistItem->remainingPieces();

                    // Compare like-for-like per piece: divide the quote by
                    // the supplier's pack, and rank by that. The requirement
                    // is already in pieces, so mixed source packs are safe.
                    $supplierPack = $supplierBox ?? $itemBox;
                    $effectiveUnitPrice = $lineItem->unit_price !== null && $supplierPack && $supplierPack > 0
                        ? (float) $lineItem->unit_price / $supplierPack
                        : ($lineItem->unit_price !== null ? (float) $lineItem->unit_price : null);

                    $theirBoxes = $supplierPack && $supplierPack > 0
                        ? (int) ceil($requestedPieces / $supplierPack)
                        : $requestedPieces;

                    return [
                        $preplistItem->id => [
                            'id' => $lineItem->id,
                            'preplist_item_id' => $preplistItem->id,
                            'unit_price' => $lineItem->unit_price !== null ? (float) $lineItem->unit_price : null,
                            'effective_unit_price' => $effectiveUnitPrice,
                            'effective_total' => $lineItem->unit_price !== null ? $theirBoxes * (float) $lineItem->unit_price : null,
                            'needed_their_boxes' => $theirBoxes,
                            'requested_pieces' => $requestedPieces,
                            'brand' => $lineItem->brand,
                            'expiry' => $lineItem->expiry?->toDateString(),
                            'expiry_label' => $lineItem->expiry?->format('M j, Y'),
                            'supplier_box_size' => $supplierBox,
                            'item_box_size' => $itemBox,
                            'mixed_box_sizes' => $preplistItem->hasMixedBoxSizes(),
                            'min_remaining_months' => (int) $lineItem->min_remaining_months,
                            'on_po' => isset($onPoQuotationItemIds[$lineItem->id]),
                        ],
                    ];
                })->all();

                $pricedLines = collect($lines)->filter(
                    fn ($quotedLine) => $quotedLine !== null && $quotedLine['unit_price'] !== null
                );
                $priced = $pricedLines->count();

                $missingItemNames = $trackedItems
                    ->filter(function (PreplistItem $preplistItem) use ($lines) {
                        $quotedLine = $lines[$preplistItem->id] ?? null;

                        return $quotedLine === null || $quotedLine['unit_price'] === null;
                    })
                    ->map(fn (PreplistItem $preplistItem) => $preplistItem->item?->name ?? 'Item')
                    ->values()
                    ->all();

                return [
                    'quotation' => $quotation,
                    'supplier' => $quotation->supplier?->name ?? 'Supplier removed',
                    'rfq_number' => $quotation->rfq_number,
                    'status' => $priced > 0 ? 'Quoted' : 'Awaiting quote',
                    'quoted' => $priced,
                    'priced' => $priced,
                    'total' => (float) $pricedLines->sum('effective_total'),
                    'tracked_item_ids' => $trackedItemIds,
                    'tracked_count' => count($trackedItemIds),
                    'missing_item_names' => $missingItemNames,
                    'lines' => $lines,
                ];
            })
            ->values();

        // Suggestion: cheapest normalised unit price (adjusted for box-size
        // mismatch against our packaging) for each item across all priced
        // lines for this preplist. User overrides by picking in the columns.
        $suggestions = $preplistItems->map(function (PreplistItem $preplistItem) use ($sections) {
            $candidates = collect();

            foreach ($sections as $section) {
                $line = $section['lines'][$preplistItem->id] ?? null;

                if ($line !== null && $line['unit_price'] !== null) {
                    $candidates->push([
                        'supplier' => $section['supplier'],
                        'rfq_number' => $section['rfq_number'],
                        'quotation_id' => $section['quotation']->id,
                        'quote' => $line,
                    ]);
                }
            }

            $projectReferences = $this->projectReferences($preplistItem);
            $costReference = $this->weightedProjectPrice($projectReferences, 'unit_cost');
            $quotedReference = $this->weightedProjectPrice($projectReferences, 'quoted');

            $bestPrice = $candidates->min(fn (array $candidate) => (float) $candidate['quote']['effective_unit_price']);
            $bestExpiry = $candidates
                ->filter(fn (array $candidate) => $candidate['quote']['expiry'] !== null)
                ->max('quote.expiry');

            // Suggested supplier = the quote that ticks the most of the four
            // buying conditions: within the project's unit cost, within its
            // quoted price, best supplier price, freshest expiry. Ties go to
            // the cheaper quote, then the later expiry.
            $candidates = $candidates
                ->map(function (array $candidate) use ($costReference, $quotedReference, $bestPrice, $bestExpiry) {
                    $price = (float) $candidate['quote']['effective_unit_price'];
                    $expiry = $candidate['quote']['expiry'];

                    $criteria = [
                        'within_cost' => $costReference !== null && $price <= $costReference + 0.0001,
                        'within_quoted' => $quotedReference !== null && $price <= $quotedReference + 0.0001,
                        'best_price' => $bestPrice !== null && abs($price - $bestPrice) < 0.0001,
                        'best_expiry' => $expiry !== null && $bestExpiry !== null && $expiry === $bestExpiry,
                    ];

                    return $candidate + [
                        'criteria' => $criteria,
                        'score' => count(array_filter($criteria)),
                    ];
                })
                ->sortBy([
                    ['score', 'desc'],
                    ['quote.effective_unit_price', 'asc'],
                    ['quote.expiry', 'desc'],
                ])
                ->values();

            $winner = $candidates->first();
            $runnerUp = $candidates->get(1);

            $supplierLabel = fn (array $candidate) => $candidate['supplier'].' · '.$candidate['rfq_number'];

            $savingPerPiece = $winner !== null && $runnerUp !== null
                ? (float) $runnerUp['quote']['effective_unit_price'] - (float) $winner['quote']['effective_unit_price']
                : null;

            // Whole-box purchase maths for the general summary: what to
            // order to cover the requirement, and how much it overshoots.
            $winnerQuote = $winner['quote'] ?? null;
            $winnerPack = $winnerQuote !== null
                ? ($winnerQuote['supplier_box_size'] ?? $winnerQuote['item_box_size'] ?? null)
                : null;
            $winnerBoxes = $winnerQuote['needed_their_boxes'] ?? null;
            $winnerCovered = $winnerQuote === null
                ? null
                : ($winnerPack ? (int) $winnerBoxes * (int) $winnerPack : (int) $winnerBoxes);

            // Annotation: raw price win vs freshest stated expiry, so the buyer
            // sees the trade-off even though the suggestion stays price-only.
            $expiryNote = null;
            $withExpiry = $candidates->filter(fn ($candidate) => $candidate['quote']['expiry'] !== null);

            if ($winner !== null && $withExpiry->isNotEmpty()) {
                $freshest = $withExpiry->sortByDesc('quote.expiry')->first();
                $winnerExpiry = $winner['quote']['expiry'];

                if ($freshest['supplier'] === $winner['supplier'] && $winnerExpiry === $freshest['quote']['expiry']) {
                    $expiryNote = 'Best price also owns the freshest expiry.';
                } elseif ($winnerExpiry === null) {
                    $expiryNote = $supplierLabel($winner).' states no expiry; '.$supplierLabel($freshest)
                        .' has '.date('M j, Y', strtotime($freshest['quote']['expiry']));
                } else {
                    $extraDays = (int) round(abs((strtotime($freshest['quote']['expiry']) - strtotime($winnerExpiry)) / 86400));
                    $priceDelta = (float) $freshest['quote']['effective_unit_price'] - (float) $winner['quote']['effective_unit_price'];

                    $expiryNote = $supplierLabel($freshest).' lasts '.$extraDays.' days longer'
                        .($priceDelta > 0.004 ? ' for ₱'.number_format($priceDelta, 2).' more' : '');
                }
            }

            $costValues = collect($projectReferences)->pluck('unit_cost')->filter(fn ($value) => $value !== null);
            $quotedValues = collect($projectReferences)->pluck('quoted')->filter(fn ($value) => $value !== null);

            // Per-project share of the whole-box order, split by need with the
            // largest remainder so the shares add up to exactly what is bought.
            $projectAllocations = [];
            $totalReferencePieces = (int) collect($projectReferences)->sum('pieces');
            $coveredPieces = (int) ($winnerCovered ?? 0);
            $orderTotal = (float) ($winnerQuote['effective_total'] ?? 0);

            if ($totalReferencePieces > 0) {
                $exactShares = collect($projectReferences)->map(
                    fn (array $reference) => $coveredPieces * $reference['pieces'] / $totalReferencePieces
                );
                $shares = $exactShares->map(fn (float $exact) => (int) floor($exact))->all();
                $leftover = $coveredPieces - array_sum($shares);

                foreach ($exactShares->map(fn (float $exact) => $exact - floor($exact))->sortDesc()->keys() as $index) {
                    if ($leftover <= 0) {
                        break;
                    }

                    $shares[$index]++;
                    $leftover--;
                }

                foreach ($projectReferences as $index => $reference) {
                    $projectAllocations[] = $reference + [
                        'share_pieces' => $shares[$index],
                        'estimated_cost' => (float) ($orderTotal * $reference['pieces'] / $totalReferencePieces),
                    ];
                }
            }

            return [
                'preplist_item' => $preplistItem,
                'name' => $preplistItem->item?->name ?? 'Item',
                'unit' => $preplistItem->displayUnit(),
                // The saving is computed from normalised prices: per base
                // piece whenever a pack applies, otherwise in the item unit.
                'price_unit' => $winner !== null
                    && ($winner['quote']['supplier_box_size'] ?? $winner['quote']['item_box_size'] ?? null)
                        ? 'pc'
                        : $preplistItem->displayUnit(),
                'requested' => $preplistItem->displayQuantity(),
                'requested_pieces' => $preplistItem->remainingPieces(),
                // The projects' own figures, normalised per base piece so
                // they sit on the same scale as the supplier quotes. The
                // headline values are requirement-weighted; the list keeps
                // every project's own figure.
                'project_references' => $projectReferences,
                'project_allocations' => $projectAllocations,
                'project_unit_cost_per_piece' => $costReference,
                'project_quoted_per_piece' => $quotedReference,
                'project_unit_cost_range' => $costValues->isEmpty() ? null : [(float) $costValues->min(), (float) $costValues->max()],
                'project_quoted_range' => $quotedValues->isEmpty() ? null : [(float) $quotedValues->min(), (float) $quotedValues->max()],
                'mixed_box_sizes' => $preplistItem->hasMixedBoxSizes(),
                'min_remaining_months' => (int) $preplistItem->min_shelf_life_months,
                'winner' => $winner,
                'saving_per_piece' => $savingPerPiece,
                'expiry_note' => $expiryNote,
                'winner_pack' => $winnerPack,
                'winner_boxes' => $winnerBoxes,
                'winner_box_price' => $winnerQuote['unit_price'] ?? null,
                'winner_effective_price' => $winnerQuote['effective_unit_price'] ?? null,
                'winner_total' => $winnerQuote['effective_total'] ?? null,
                'winner_covered' => $winnerCovered,
                'winner_extra' => $winnerCovered !== null && $winnerQuote !== null
                    ? max(0, $winnerCovered - (int) $winnerQuote['requested_pieces'])
                    : null,
            ];
        })->values();

        // Per-item highlight map used to color the best price (green) and
        // best expiry (teal) inside the supplier columns. Best price = the
        // lowest normalised per-unit cost (fair across box-size mismatches).
        $highlights = $preplistItems->mapWithKeys(function (PreplistItem $preplistItem) use ($sections) {
            $lines = collect($sections)
                ->map(fn ($section) => $section['lines'][$preplistItem->id] ?? null)
                ->filter(fn ($line) => $line !== null && $line['effective_unit_price'] !== null);

            $bestPrice = $lines->min('effective_unit_price');
            $bestExpiry = $lines
                ->filter(fn ($line) => $line['expiry'] !== null)
                ->max('expiry');

            return [
                $preplistItem->id => [
                    'best_price' => $bestPrice !== null ? (float) $bestPrice : null,
                    'best_expiry' => $bestExpiry,
                ],
            ];
        })->all();

        $suggestionsByItem = $suggestions->keyBy(
            fn (array $suggestion) => $suggestion['preplist_item']->id
        );
        $pricedSuggestions = $suggestions
            ->filter(fn (array $suggestion) => $suggestion['winner'] !== null)
            ->values();

        $totalTrackedLines = (int) $sections->sum('tracked_count');
        $totalPricedLines = (int) $sections->sum('priced');
        $suppliersWithPrices = $sections->filter(fn (array $section) => $section['priced'] > 0)->count();

        $basketTotal = (float) $pricedSuggestions->sum(
            fn (array $suggestion) => (float) ($suggestion['winner']['quote']['effective_total'] ?? 0)
        );
        $basketSupplierCount = $pricedSuggestions
            ->map(fn (array $suggestion) => $suggestion['winner']['supplier'])
            ->unique()
            ->count();
        $unpricedItemCount = $suggestions->count() - $pricedSuggestions->count();
        $unpricedSupplierLines = (int) $sections->sum(
            fn (array $section) => count($section['missing_item_names'])
        );

        $expiryTradeoffs = $suggestions
            ->filter(fn (array $suggestion) => ! empty($suggestion['expiry_note'])
                && $suggestion['expiry_note'] !== 'Best price also owns the freshest expiry.')
            ->values();

        $awaitingPrices = $sections
            ->map(fn (array $section) => [
                'supplier' => $section['supplier'],
                'rfq_number' => $section['rfq_number'],
                'priced' => $section['priced'],
                'tracked' => $section['tracked_count'],
                'missing' => $section['missing_item_names'],
            ])
            ->filter(fn (array $section) => $section['tracked'] > 0 && count($section['missing']) > 0)
            ->values();

        $cartItems = $request->user()?->poCartItems()
            ->with(['quotationItem.quotation.supplier'])
            ->get();

        $cartQuoteItemIds = [];
        $cartPreplistIds = [];
        $cartPreplistSupplier = [];
        $cartLineIdByQuoteItem = [];

        foreach ($cartItems as $cartItem) {
            $cartQuoteItemIds[] = $cartItem->quotation_item_id;
            $cartLineIdByQuoteItem[$cartItem->quotation_item_id] = $cartItem->id;

            $preplistItemId = $cartItem->quotationItem?->preplist_item_id;
            if ($preplistItemId !== null) {
                $cartPreplistIds[] = (int) $preplistItemId;
                $cartPreplistSupplier[$preplistItemId] = $cartItem->quotationItem?->quotation?->supplier?->name ?? null;
            }
        }

        return view('Quotation.preplist', [
            'preplist' => $preplist,
            'items' => $preplistItems,
            'sections' => $sections,
            'suggestions' => $suggestions,
            'suggestionsByItem' => $suggestionsByItem,
            'highlights' => $highlights,
            'totalTrackedLines' => $totalTrackedLines,
            'totalPricedLines' => $totalPricedLines,
            'suppliersWithPrices' => $suppliersWithPrices,
            'basketTotal' => $basketTotal,
            'basketSupplierCount' => $basketSupplierCount,
            'basketItemCount' => $pricedSuggestions->count(),
            'unpricedItemCount' => $unpricedItemCount,
            'unpricedSupplierLines' => $unpricedSupplierLines,
            'expiryTradeoffs' => $expiryTradeoffs,
            'awaitingPrices' => $awaitingPrices,
            'cartQuoteItemIds' => $cartQuoteItemIds,
            'cartPreplistIds' => $cartPreplistIds,
            'cartPreplistSupplier' => $cartPreplistSupplier,
            'cartLineIdByQuoteItem' => $cartLineIdByQuoteItem,
            'compare' => $compare,
        ]);
    }

    /**
     * Show one quotation and the per-item quote breakdown.
     */
    public function show(Quotation $quotation)
    {
        $quotation->load([
            'preplist.items.item',
            'preplist.items.sources.projectItem.project',
            'supplier',
            'items.preplistItem',
        ]);

        $preplist = $quotation->preplist;
        $trackedItemIds = $quotation->trackedPreplistItemIds();
        $items = $preplist?->items
            ? $preplist->items
                ->sortBy(fn (PreplistItem $preplistItem) => mb_strtolower($preplistItem->item?->name ?? ''))
                ->filter(fn (PreplistItem $preplistItem) => in_array((int) $preplistItem->id, $trackedItemIds, true))
                ->map(function (PreplistItem $preplistItem) {
                    $unit = $preplistItem->displayUnit();
                    $requiredShelfLife = (int) $preplistItem->min_shelf_life_months;
                    $requested = $preplistItem->displayQuantity();
                    $allocations = $preplistItem->sources->map(function ($source) use ($preplistItem, $requiredShelfLife) {
                        $project = $source->projectItem?->project;

                        // Fall back to the award date plus the project's delivery
                        // period when the due date was never persisted.
                        $deliveryDueDate = $project?->delivery_due_date
                            ?? ($project?->date_awarded && $project?->delivery_days
                                ? $project->date_awarded->copy()->addDays($project->delivery_days)
                                : null);

                        return [
                            'project' => $project?->title ?? 'Project removed',
                            'reference' => $project?->reference_no ?? '—',
                            'qty' => $preplistItem->sourceDisplayQuantity($source),
                            'pieces' => $preplistItem->sourcePieces($source),
                            'unit' => $preplistItem->sourceDisplayUnit($source),
                            'box_size' => $preplistItem->sourceBoxSize($source),
                            'inherited_box_size' => $preplistItem->sourceInheritsBoxSize($source),
                            'delivery_due_date' => $deliveryDueDate?->toDateString(),
                            'required_expiry_date' => $deliveryDueDate
                                ? $deliveryDueDate->copy()->addMonths($requiredShelfLife)->toDateString()
                                : null,
                        ];
                    });

                    return [
                        'key' => (string) $preplistItem->id,
                        'name' => $preplistItem->item?->name ?? 'Item',
                        'requested' => (int) $requested,
                        'requested_pieces' => $preplistItem->remainingPieces(),
                        'unit' => $unit,
                        'box_size' => $preplistItem->boxSize(),
                        'box_sizes' => $preplistItem->boxSizes(),
                        'mixed_box_sizes' => $preplistItem->hasMixedBoxSizes(),
                        'min_remaining_months' => $requiredShelfLife,
                        'allocations' => $allocations,
                    ];
                })
                ->values()
            : collect();

        $quotationItems = $quotation->items->keyBy('preplist_item_id');

        // Why removing the supplier's quotation would be refused — shown by
        // the Remove quotation modal when non-null.
        $removeBlockedReason = session('documentRemoveBlocked') ?? $this->blockedRemoveReason($quotation);

        return view('Quotation.show', [
            'quotation' => $quotation,
            'items' => $items,
            'quotationItems' => $quotationItems,
            'removeBlockedReason' => $removeBlockedReason,
        ]);
    }

    /**
     * The reason removing the supplier's quotation document would be refused,
     * or null when removal is allowed.
     *
     * Removing the document deletes the quoted line items together with it.
     * Once a purchase order was created from this quotation, its lines
     * reference those items, so deleting them violates a foreign key.
     */
    private function blockedRemoveReason(Quotation $quotation): ?string
    {
        $itemIds = $quotation->items()->pluck('id');

        if ($itemIds->isEmpty()) {
            return null;
        }

        $poNumbers = PurchaseOrder::query()
            ->whereHas('items', fn ($query) => $query->whereIn('quotation_item_id', $itemIds))
            ->pluck('po_number')
            ->unique()
            ->values();

        if ($poNumbers->isEmpty()) {
            return null;
        }

        return 'A purchase order was already created from this quotation ('
            .$poNumbers->join(', ')
            .'). Its quoted prices and expiry data are already in use, so the quotation file cannot be removed until the purchase order is deleted first.';
    }

    /**
     * Pick the prep list line a submitted quotation row belongs to when the
     * item name alone is ambiguous — same name, different unit is two
     * different lines.
     *
     * The candidate rows all belong to this quotation's RFQ scope and share
     * the same item name, so the row's unit decides between them. Throws
     * when it still matches several or none.
     *
     * @param  array<string, mixed>  $row
     * @param  Collection<int, PreplistItem>  $candidates
     */
    private function resolveQuotedPreplistItem(array $row, $candidates): PreplistItem
    {
        // Match the row's unit against the candidate's unit.
        $unit = strtolower(trim((string) ($row['unit'] ?? '')));
        $matches = $candidates->filter(fn (PreplistItem $preplistItem) => strtolower(trim($preplistItem->displayUnit())) === $unit);

        if ($matches->count() === 1) {
            return $matches->first();
        }

        throw ValidationException::withMessages([
            'document' => 'The uploaded file is ambiguous for the item "'.$row['description'].'". Only one line per unit can be quoted.',
        ]);
    }

    public function storeDocument(Request $request, Quotation $quotation)
    {
        $current = md5(
            ($quotation->document_path ?? '').'|'
            .($quotation->document_name ?? '').'|'
            .((int) ($quotation->document_size ?? 0))
        );

        $expectedFingerprint = $request->input('expected_document_fingerprint');

        if (is_string($expectedFingerprint) && $expectedFingerprint !== '' && $expectedFingerprint !== $current) {
            throw ValidationException::withMessages([
                'document' => 'Someone else already replaced the quotation file since this page was loaded. Refresh the page and check which document is current before uploading again.',
            ]);
        }

        // A PO was created from these quoted prices — the file and its lines
        // are in use and must not be replaced or re-uploaded.
        $blocked = $this->blockedRemoveReason($quotation);

        if ($blocked !== null) {
            throw ValidationException::withMessages([
                'document' => $blocked,
            ]);
        }

        // PHP reports an upload larger than upload_max_filesize as an error
        // code instead of a normal file; without this check the file rule
        // only says "failed to upload". Give the real server limit instead.
        $uploadedDocument = $request->file('document');

        if ($uploadedDocument !== null
            && in_array($uploadedDocument->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw ValidationException::withMessages([
                'document' => 'The quotation file is larger than this server accepts (upload_max_filesize is '
                    .ini_get('upload_max_filesize')
                    .'). Nothing was uploaded; ask the administrator to raise that limit or send a smaller .xlsx file.',
            ]);
        }

        $request->validate([
            'document' => ['required', 'file', 'extensions:xlsx', 'max:10240'],
        ], [
            'document.required' => 'Choose the supplier’s completed quotation file to upload.',
            'document.extensions' => 'Upload the completed quotation as an .xlsx file.',
            'document.max' => 'The quotation file must not be larger than 10 MB.',
        ]);

        $file = $request->file('document');

        try {
            $parsed = QuotationWorkbookParser::parse($file->getRealPath());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'document' => $exception->getMessage(),
            ]);
        }

        // A quotation file is only ever accepted for the supplier it was
        // issued to. The same item (even the same unit) quoted by another
        // supplier is a different quotation and must not be swapped in.
        $fileSupplier = trim((string) ($parsed['supplier'] ?? ''));
        $quotationSupplier = trim((string) ($quotation->supplier?->name ?? ''));

        if ($fileSupplier !== '' && $quotationSupplier !== '' && strcasecmp($fileSupplier, $quotationSupplier) !== 0) {
            throw ValidationException::withMessages([
                'document' => 'This quotation was issued to '.$quotationSupplier.', but the uploaded file quotes for '.$fileSupplier.'. Upload the quotation file from the correct supplier.',
            ]);
        }

        $quotation->load(['preplist.items.item']);

        if ($quotation->preplist === null) {
            throw ValidationException::withMessages([
                'document' => 'This quotation’s prep list no longer exists; the file cannot be processed.',
            ]);
        }

        $itemsByName = [];

        foreach ($quotation->preplist->items as $preplistItem) {
            $itemsByName[mb_strtolower(trim($preplistItem->item?->name ?? 'Item'))][] = $preplistItem;
        }

        // Only the items this supplier was actually asked to quote are in
        // play: a file row for anything else must never be priced.
        $requestedIds = $quotation->trackedPreplistItemIds();

        $updates = [];

        foreach ($parsed['items'] as $row) {
            $key = mb_strtolower(trim($row['description']));
            $candidates = collect($itemsByName[$key] ?? []);

            if ($candidates->isEmpty()) {
                throw ValidationException::withMessages([
                    'document' => 'The uploaded file does not match this prep list: "'.$row['description'].'".',
                ]);
            }

            $inScope = $candidates->filter(
                fn (PreplistItem $preplistItem) => in_array((int) $preplistItem->id, $requestedIds, true)
            );

            if ($inScope->isEmpty()) {
                // A blank row for an item that was never requested is just
                // leftover template text; a price for it is not acceptable.
                if ($row['unit_price'] === null) {
                    continue;
                }

                throw ValidationException::withMessages([
                    'document' => 'The uploaded file quotes "'.$row['description'].'", which was not part of this supplier\'s RFQ. Remove that row or re-issue the RFQ with the item included.',
                ]);
            }

            // Same item name on different units is two different lines, so a
            // submitted row only maps onto a single in-scope candidate when
            // its unit picks the right one.
            $preplistItem = $inScope->count() === 1
                ? $inScope->first()
                : $this->resolveQuotedPreplistItem($row, $inScope);

            if ($row['unit_price'] !== null && $row['unit_price'] <= 0) {
                throw ValidationException::withMessages([
                    'document' => 'The unit price for "'.$row['description'].'" must be greater than zero.',
                ]);
            }

            $updates[] = [
                'preplist_item_id' => $preplistItem->id,
                'min_remaining_months' => (int) $preplistItem->min_shelf_life_months,
                'brand' => $row['brand'],
                'expiry' => $row['expiry'],
                'unit_price' => $row['unit_price'],
                'supplier_box_size' => $row['supplier_box_size'] ?? null,
                'supplier_unit' => $row['supplier_unit'] ?? null,
            ];
        }

        // Refusing to drop a quotation line that is already referenced by a
        // purchase order would otherwise trip the non-cascading foreign key on
        // purchase_order_items.quotation_item_id.
        $removedPreplistItemIds = collect($updates)
            ->where('unit_price', null)
            ->pluck('preplist_item_id')
            ->all();

        if ($removedPreplistItemIds !== []) {
            $removedQuotationItemIds = QuotationItem::query()
                ->where('quotation_id', $quotation->id)
                ->whereIn('preplist_item_id', $removedPreplistItemIds)
                ->pluck('id');

            if ($removedQuotationItemIds->isNotEmpty()
                && PurchaseOrderItem::query()->whereIn('quotation_item_id', $removedQuotationItemIds)->exists()) {
                return redirect()
                    ->route('quotation.upload', ['quotation' => $quotation->id])
                    ->withErrors(['quotation' => 'One or more lines being removed are already used by a purchase order and cannot be dropped.']);
            }
        }

        try {
            DB::transaction(function () use ($quotation, $updates) {
                foreach ($updates as $data) {
                    // A blank price means the supplier did not quote that item;
                    // make sure no stale "quoted" row remains for it.
                    if ($data['unit_price'] === null) {
                        QuotationItem::query()
                            ->where('quotation_id', $quotation->id)
                            ->where('preplist_item_id', $data['preplist_item_id'])
                            ->delete();

                        continue;
                    }

                    QuotationItem::query()->updateOrCreate(
                        [
                            'quotation_id' => $quotation->id,
                            'preplist_item_id' => $data['preplist_item_id'],
                        ],
                        [
                            'min_remaining_months' => $data['min_remaining_months'],
                            'brand' => $data['brand'],
                            'expiry' => $data['expiry'],
                            'unit_price' => $data['unit_price'],
                            'supplier_box_size' => $data['supplier_box_size'],
                            'supplier_unit' => $data['supplier_unit'],
                            'quoted_at' => now(),
                        ],
                    );
                }

                ActivityLogger::log('Edited', 'Quotation', $quotation->rfq_number ?: 'Quotation #'.$quotation->id, $quotation);
            });
        } catch (QueryException $exception) {
            $this->throwIfUniqueViolation($exception);
        }

        $path = 'quotations/'.($quotation->rfq_number ?: 'quotation-'.$quotation->id).'.xlsx';
        $oldPath = $quotation->document_path;

        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        $quotation->update([
            'document_path' => $path,
            'document_name' => $file->getClientOriginalName(),
            'document_size' => $file->getSize(),
        ]);

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect()
            ->route('quotation.show', ['quotation' => $quotation->id])
            ->with('status', 'Quotation submitted successfully.');
    }

    /**
     * Download the supplier's quotation document.
     */
    public function download(Quotation $quotation)
    {
        abort_unless(
            $quotation->document_path && Storage::disk('local')->exists($quotation->document_path),
            404,
        );

        return Storage::disk('local')->download(
            $quotation->document_path,
            $quotation->document_name ?: 'quotation.xlsx',
        );
    }

    /**
     * Remove the supplier's uploaded quotation document and clear the
     * quoted prices so the quotation returns to "Awaiting quote".
     */
    public function destroyDocument(Quotation $quotation)
    {
        // Refuse to remove the supplier's quotation when its prices are
        // already referenced by a purchase order — that is the FK the
        // delete would otherwise hit with a 500.
        $blocked = $this->blockedRemoveReason($quotation);

        if ($blocked !== null) {
            return redirect()
                ->route('quotation.show', ['quotation' => $quotation->id])
                ->with('documentRemoveBlocked', $blocked);
        }

        try {
            DB::transaction(function () use ($quotation) {
                if ($quotation->document_path) {
                    Storage::disk('local')->delete($quotation->document_path);
                }

                $quotation->items()->delete();

                $quotation->update([
                    'document_path' => null,
                    'document_name' => null,
                    'document_size' => null,
                ]);

                ActivityLogger::log('Deleted', 'Quotation', ($quotation->rfq_number ?: 'Quotation #'.$quotation->id).' (document)', $quotation);
            });
        } catch (QueryException $exception) {
            // Defensive net for an unexpected reference we did not predict —
            // surface the same friendly reason instead of a 500.
            if (str_contains($exception->getMessage(), '23000') || str_contains($exception->getMessage(), 'Integrity constraint')) {
                return redirect()
                    ->route('quotation.show', ['quotation' => $quotation->id])
                    ->with('documentRemoveBlocked', $this->blockedRemoveReason($quotation)
                        ?? 'This quotation is already in use by another record and cannot be removed.');
            }

            throw $exception;
        }

        return redirect()
            ->route('quotation.show', ['quotation' => $quotation->id])
            ->with('status', 'Quotation removed. The supplier can now submit a new file.');
    }

    /**
     * Delete a quotation record.
     *
     * A quotation may be deleted when it carries no supplier data AND no PO
     * references it — OR its prep list is gone (orphaned): an orphan can never
     * produce a PO, so deleting it is the only legitimate escape and is allowed
     * even when it already has quoted prices. Deletion is permanent; there is
     * no trash to restore from.
     */
    public function destroy(Quotation $quotation)
    {
        $quoted = $quotation->quotedItems()->exists();
        $poCount = PurchaseOrder::query()
            ->where('quotation_id', $quotation->id)
            ->count();
        $preplistExists = Preplist::query()->whereKey($quotation->preplist_id)->exists();

        if ($poCount > 0) {
            return redirect()
                ->route('quotation')
                ->withErrors([
                    'quotation' => 'This quotation is already used by purchase order'.($poCount === 1 ? '' : 's').' and can no longer be deleted.',
                ]);
        }

        if ($quoted && $preplistExists) {
            return redirect()
                ->route('quotation')
                ->withErrors([
                    'quotation' => 'This quotation has already been answered. Remove the supplier’s quotation first before deleting the entry.',
                ]);
        }

        if ($quotation->document_path) {
            Storage::disk('local')->delete($quotation->document_path);
        }

        DB::transaction(function () use ($quotation) {
            $quotation->delete();

            ActivityLogger::log('Deleted', 'Quotation', $quotation->rfq_number ?: 'Quotation #'.$quotation->id, $quotation);
        });

        return redirect()
            ->route('quotation')
            ->with('status', 'Quotation deleted successfully.');
    }
}
