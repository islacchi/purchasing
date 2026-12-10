<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ProjectItem;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderItemAllocation;
use App\Models\Supplier;
use App\Support\Pagination;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ItemCatalogController extends Controller
{
    /**
     * Subquery that decides whether a PO line was fully received. A line's
     * qty is counted in its pack (boxes) while receipts are stored in base
     * pieces, so compare against the ordered pieces: qty x box size when a
     * pack is tracked, plain qty otherwise. This is the SQL form of
     * PurchaseOrderItem::isReceived().
     */
    private static function fullyReceivedSql(string $alias): string
    {
        return '(SELECT COALESCE(SUM(r.received_qty), 0) FROM purchase_order_receipts r'
            .' WHERE r.purchase_order_item_id = '.$alias.'.id)'
            .' >= '.$alias.'.qty * (CASE WHEN COALESCE('.$alias.'.box_size, 0) > 0 THEN '.$alias.'.box_size ELSE 1 END)';
    }

    /**
     * Show the item catalog: one row per item that appears on at least one
     * fully-received purchase order line, aggregated in SQL. Filters
     * (search, category, supplier, date range) apply server-side and
     * pagination links preserve them.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $supplier = trim((string) $request->query('supplier', ''));
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        $perPage = Pagination::perPage($request, 10);

        $fromDate = $this->dateOrNull($from);
        $toDate = $this->dateOrNull($to);

        // Category filter mirrors the project-form taxonomy: two canonical categories.
        $categoryAllowed = $category === '' ? null : (in_array($category, ['drugs and medicines', 'supplies and equipments'], true) ? $category : null);

        $lines = $this->receivedLinesQuery($fromDate, $toDate, $search, $categoryAllowed);
        $aggregate = $this->catalogAggregateQuery($lines);

        if (ctype_digit($supplier)) {
            // Keep the item's full aggregates, but only show items that this
            // supplier has a delivered line for.
            $aggregate->havingRaw(
                'SUM(CASE WHEN po.supplier_id = ? THEN 1 ELSE 0 END) > 0',
                [(int) $supplier],
            );
        }

        // Count first: the count query embeds the aggregate as a subquery, and
        // an ORDER BY on an alias that subquery no longer selects fails on MySQL.
        $suppliersUsed = $this->supplierCount($lines, $aggregate);

        $items = (clone $aggregate)
            ->orderByDesc('last_issued_on')
            ->get()
            ->map(fn ($row) => $this->catalogRow($row))
            ->values();

        $totalSpend = (float) $items->sum('spend');
        $totalUnits = (int) $items->sum('qty');
        $totalLines = (int) $items->sum('orders');
        $lastPurchase = $items->first();

        $page = max(1, (int) $request->query('page', 1));

        $pager = new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $categoryOptions = ItemCategory::query()
            ->whereIn('name', ['drugs and medicines', 'supplies and equipments'])
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();

        // Suppliers that actually appear in the date-filtered set, so the
        // dropdown only lists relevant ones.
        $filterSupplierIds = $this->receivedLinesQuery($fromDate, $toDate)
            ->distinct()
            ->pluck('po.supplier_id')
            ->filter()
            ->values()
            ->all();

        $filterSuppliers = Supplier::query()
            ->whereIn('id', $filterSupplierIds ?: [0])
            ->orderBy('name')
            ->get(['id', 'name']);

        // Human-readable label of the applied filters, used on the print sheet.
        $selectedSupplierName = ctype_digit($supplier) ? Supplier::query()->find((int) $supplier)?->name : null;

        $filterBits = [];
        if ($search !== '') {
            $filterBits[] = 'Search: "'.$search.'"';
        }
        if ($categoryAllowed) {
            $filterBits[] = ucfirst($categoryAllowed);
        }
        if ($selectedSupplierName) {
            $filterBits[] = 'Supplier: '.$selectedSupplierName;
        }
        if ($from !== '') {
            $filterBits[] = 'From '.$from;
        }
        if ($to !== '') {
            $filterBits[] = 'To '.$to;
        }
        $filterLabel = empty($filterBits) ? 'All items' : implode(' · ', $filterBits);

        return view('ItemCatalog.index', compact(
            'pager',
            'items',
            'search',
            'categoryAllowed',
            'supplier',
            'from',
            'to',
            'perPage',
            'categoryOptions',
            'filterSuppliers',
            'totalSpend',
            'totalUnits',
            'totalLines',
            'suppliersUsed',
            'lastPurchase',
            'filterLabel',
        ));
    }

    /**
     * Show the full purchase history of a single catalog item.
     */
    public function show(Item $item)
    {
        // Only this item's received lines are loaded - never the whole catalog.
        $lines = PurchaseOrderItem::query()
            ->with(['item.category', 'purchaseOrder.supplier', 'purchaseOrder.quotation', 'receipts'])
            ->where('item_id', $item->id)
            ->whereRaw(self::fullyReceivedSql('purchase_order_items'))
            ->get()
            ->sortByDesc(fn (PurchaseOrderItem $line) => ($line->purchaseOrder?->issued_on?->toDateString() ?? '').'-'.$line->id)
            ->values();

        $statsRow = $this->catalogAggregateQuery(
            $this->receivedLinesQuery()->where('poi.item_id', $item->id),
        )->first();
        $stats = $statsRow ? $this->catalogRow($statsRow) : null;

        $item->loadMissing('category');

        // Supplier breakdown for this item (all time), sorted by spend.
        $supplierBreakdown = $lines
            ->groupBy(fn (PurchaseOrderItem $line) => $line->purchaseOrder?->supplier_id)
            ->map(function (Collection $group, $supplierId) {
                $spend = (float) $group->sum(fn (PurchaseOrderItem $line) => $line->qty * (float) $line->unit_price);
                $qty = (int) $group->sum('qty');
                $bestPrice = (float) $group->min('unit_price');
                $lastLine = $group->sortByDesc('id')->first();

                return [
                    'supplier_id' => (int) $supplierId,
                    'supplier' => $lastLine?->purchaseOrder?->supplier?->name ?? 'Supplier removed',
                    'supplier_ref' => $lastLine?->purchaseOrder?->supplier?->reference_number ?? null,
                    'orders' => $group->count(),
                    'qty' => $qty,
                    'spend' => $spend,
                    'avg_price' => $qty > 0 ? round($spend / $qty, 2) : 0.0,
                    'best_price' => $bestPrice,
                    'latest_price' => (float) ($lastLine?->unit_price ?? 0),
                ];
            })
            ->sortByDesc('spend')
            ->values();

        $totalSpendAll = (float) $supplierBreakdown->sum('spend');

        $history = $lines
            ->map(function (PurchaseOrderItem $line) {
                $po = $line->purchaseOrder;
                $qty = (int) $line->qty;
                $price = (float) $line->unit_price;

                return [
                    'po_number' => $po?->po_number,
                    'po_id' => $po?->id,
                    'rfq_number' => $po?->quotation?->rfq_number,
                    'supplier' => $po?->supplier?->name ?? 'Supplier removed',
                    'qty' => $qty,
                    'unit_price' => $price,
                    'line_total' => round($qty * $price, 2),
                    'issued_on' => $po?->issued_on?->format('M j, Y'),
                    'status' => $po?->statusLabel(),
                ];
            })
            ->values();

        // Chart points: oldest first.
        $chartPoints = $lines
            ->sortBy(fn (PurchaseOrderItem $line) => ($line->purchaseOrder?->issued_on?->toDateString() ?? '').'-'.$line->id)
            ->map(fn (PurchaseOrderItem $line) => [
                'label' => $line->purchaseOrder?->issued_on?->format('M Y') ?? '',
                'price' => (float) $line->unit_price,
            ])
            ->values()
            ->all();

        $bestSupplier = $supplierBreakdown->first();

        // Outstanding quantity still to procure for this catalog item across
        // every project that requested it (stock-on-hand already deducted).
        // Eager loading `item` avoids one query per project line.
        $itemOutstanding = (int) ProjectItem::query()
            ->where('item_id', $item->id)
            ->with('item')
            ->get()
            ->sum(fn (ProjectItem $projectItem) => $projectItem->remainingQuantity());

        // Which projects actually ordered this item (via the PO lines' allocations).
        $requestedProjects = PurchaseOrderItemAllocation::query()
            ->whereIn('purchase_order_item_id', PurchaseOrderItem::query()
                ->select('id')
                ->where('item_id', $item->id))
            ->with('projectItem.project:id,title,reference_no')
            ->get()
            ->map(fn ($allocation) => $allocation->projectItem?->project)
            ->filter()
            ->unique('id')
            ->values();

        return view('ItemCatalog.show', compact(
            'item',
            'stats',
            'supplierBreakdown',
            'totalSpendAll',
            'history',
            'chartPoints',
            'bestSupplier',
            'requestedProjects',
            'itemOutstanding',
        ));
    }

    /**
     * Fully-received PO lines with their item, supplier and issue date.
     * Item-level filters are applied in SQL.
     */
    private function receivedLinesQuery(
        ?Carbon $from = null,
        ?Carbon $to = null,
        string $search = '',
        ?string $category = null,
    ): QueryBuilder {
        return DB::table('purchase_order_items as poi')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
            ->join('items as i', 'i.id', '=', 'poi.item_id')
            ->leftJoin('item_categories as ic', 'ic.id', '=', 'i.category_id')
            ->whereRaw(self::fullyReceivedSql('poi'))
            ->when($from !== null, fn ($query) => $query->where('po.issued_on', '>=', $from->toDateString()))
            ->when($to !== null, fn ($query) => $query->where('po.issued_on', '<=', $to->toDateString()))
            ->when($category !== null, fn ($query) => $query->where('ic.name', $category))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($query) use ($like) {
                    $query->where('i.name', 'like', $like)
                        ->orWhere('i.unit', 'like', $like);
                });
            });
    }

    /**
     * One row per item: totals, best price, last purchase, and the fields of
     * the item's most recent received line.
     */
    private function catalogAggregateQuery(QueryBuilder $lines): QueryBuilder
    {
        $lastIds = (clone $lines)
            ->selectRaw('poi.item_id, MAX(poi.id) as last_id')
            ->groupBy('poi.item_id');

        return (clone $lines)
            ->leftJoinSub($lastIds, 'last_ids', fn ($join) => $join->on('last_ids.item_id', '=', 'poi.item_id'))
            ->leftJoin('purchase_order_items as last_poi', 'last_poi.id', '=', 'last_ids.last_id')
            ->leftJoin('purchase_orders as last_po', 'last_po.id', '=', 'last_poi.purchase_order_id')
            ->leftJoin('suppliers as last_sup', 'last_sup.id', '=', 'last_po.supplier_id')
            ->groupBy('poi.item_id')
            ->selectRaw('
                poi.item_id as id,
                MAX(i.name) as name,
                MAX(i.unit) as unit,
                COALESCE(MAX(ic.name), ?) as category,
                COUNT(*) as orders,
                SUM(poi.qty) as qty,
                SUM(poi.qty * poi.unit_price) as spend,
                MIN(poi.unit_price) as best_price,
                MAX(po.issued_on) as last_issued_on,
                MAX(last_poi.unit_price) as last_price,
                MAX(last_sup.name) as last_supplier,
                MAX(last_po.po_number) as last_po_number
            ', ['Uncategorised']);
    }

    /**
     * Shape one aggregate row for the views.
     *
     * @return array<string, mixed>
     */
    private function catalogRow(object $row): array
    {
        $qty = (int) $row->qty;
        $spend = (float) $row->spend;

        return [
            'id' => (int) $row->id,
            'name' => $row->name ?? 'Item',
            'unit' => $row->unit ?? '',
            'category' => $row->category ?? 'Uncategorised',
            'orders' => (int) $row->orders,
            'qty' => $qty,
            'spend' => $spend,
            'avg_price' => $qty > 0 ? round($spend / $qty, 2) : 0.0,
            'best_price' => (float) $row->best_price,
            'last_price' => (float) ($row->last_price ?? 0),
            'last_supplier' => $row->last_supplier ?? 'Supplier removed',
            'last_po' => $row->last_po_number,
            'last_issued_on' => $row->last_issued_on ? Carbon::parse($row->last_issued_on) : null,
        ];
    }

    /**
     * Distinct suppliers behind the items the aggregate currently keeps.
     */
    private function supplierCount(QueryBuilder $lines, QueryBuilder $aggregate): int
    {
        $itemSuppliers = (clone $lines)
            ->select('poi.item_id', 'po.supplier_id')
            ->groupBy('poi.item_id', 'po.supplier_id');

        return (int) DB::query()
            ->fromSub($itemSuppliers, 'item_suppliers')
            ->whereIn('item_suppliers.item_id', (clone $aggregate)->reorder()->select('poi.item_id as id'))
            ->selectRaw('COUNT(DISTINCT item_suppliers.supplier_id) as aggregate')
            ->value('aggregate');
    }

    private function dateOrNull(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Exception) {
            return null;
        }
    }
}
