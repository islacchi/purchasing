<?php

namespace App\Http\Controllers;

use App\Models\ProcuringEntity;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Support\ActivityLogger;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EntityController extends Controller
{
    /**
     * Procuring-entity types accepted by the form and the list filter.
     *
     * @var list<string>
     */
    private const ENTITY_TYPES = [
        'Regional Office',
        'Government Hospital',
        'Provincial Hospital',
        'Rural Health Unit',
        'Non Government Organization',
        'Government Agency',
        'Local Government Unit',
    ];

    /**
     * Show the entities and suppliers pages with their real database records.
     * The procuring-entity tab is searched, filtered and paginated
     * server-side, alphabetically by name.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $entityType = trim((string) $request->query('entity_type', ''));
        $linked = trim((string) $request->query('linked', ''));
        $supplierActivity = trim((string) $request->query('supplier_activity', ''));
        $perPage = Pagination::perPage($request, 10);

        $entities = ProcuringEntity::query()
            ->withCount('projects')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('contact_no', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when(in_array($entityType, self::ENTITY_TYPES, true), fn ($query) => $query->where('type', $entityType))
            ->when($linked === 'with', fn ($query) => $query->has('projects'))
            ->when($linked === 'without', fn ($query) => $query->doesntHave('projects'))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $suppliers = Supplier::query()
            ->withCount(['quotations', 'purchaseOrders'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('contact_no', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($supplierActivity === 'quoted', fn ($query) => $query->has('quotations'))
            ->when($supplierActivity === 'ordered', fn ($query) => $query->has('purchaseOrders'))
            ->when($supplierActivity === 'none', fn ($query) => $query->doesntHave('quotations')->doesntHave('purchaseOrders'))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return view('Entities.index', compact(
            'entities',
            'suppliers',
            'search',
            'entityType',
            'linked',
            'supplierActivity',
            'perPage',
        ) + ['entityTypes' => self::ENTITY_TYPES]);
    }

    /**
     * Show the add form for the selected entity type.
     */
    public function create(string $type)
    {
        $this->assertType($type);

        return view('Entities.form', [
            'type' => $type,
            'id' => null,
            'record' => [],
        ]);
    }

    /**
     * RFQs sent to a supplier, newest first, with live quotation status.
     *
     * @return array<int, array{name: string, reference: string|null, rfq_number: string, id: int, status: string}>
     */
    private function supplierQuotationHistory(Supplier $supplier): array
    {
        return Quotation::query()
            ->where('supplier_id', $supplier->id)
            ->with('preplist:id,name,reference_no')
            ->withCount(['items as priced_items' => fn ($query) => $query->whereNotNull('unit_price')])
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn ($quotation) => [
                'id' => $quotation->id,
                'name' => $quotation->preplist?->name ?? 'Prep list removed',
                'reference' => $quotation->preplist?->reference_no ?? $quotation->rfq_number,
                'rfq_number' => $quotation->rfq_number,
                'status' => $quotation->priced_items > 0 ? 'Quoted' : 'Awaiting quote',
            ])
            ->all();
    }

    /**
     * Completed purchase order lines from this supplier, aggregated per item.
     *
     * @return array<int, array>
     */
    private function supplierPurchaseHistory(Supplier $supplier): array
    {
        $lines = PurchaseOrderItem::query()
            ->with(['item.category', 'receipts', 'purchaseOrder.quotation'])
            ->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->get()
            ->filter(fn ($line) => (int) $line->receipts->sum('received_qty') >= (int) $line->qty)
            ->values();

        return $lines
            ->groupBy('item_id')
            ->map(function ($group) {
                $item = $group->first()->item;
                $qty = (int) $group->sum('qty');
                $spend = (float) $group->sum(fn ($line) => $line->qty * (float) $line->unit_price);
                $best = (float) $group->min('unit_price');
                $last = $group->sortByDesc('id')->first();

                return [
                    'item_id' => $item?->id,
                    'name' => $item?->name ?? 'Item',
                    'unit' => $item?->unit ?? '',
                    'category' => $item?->category?->name ?? '',
                    'orders' => $group->count(),
                    'qty' => $qty,
                    'spend' => $spend,
                    'avg_price' => $qty > 0 ? round($spend / $qty, 2) : 0.0,
                    'best_price' => $best,
                    'latest_price' => (float) ($last?->unit_price ?? 0),
                    'last_po' => $last?->purchaseOrder?->po_number,
                ];
            })
            ->sortByDesc('spend')
            ->values()
            ->all();
    }

    /**
     * Show a procuring entity or supplier.
     */
    public function show(string $type, $id)
    {
        $this->assertType($type);

        $model = $this->modelForType($type);
        $record = $model::query()->findOrFail($id);

        if ($type === 'procuring_entity') {
            // Real projects that reference this entity (linked from the profile).
            $relatedProjects = Project::query()
                ->where('procuring_entity_id', $record->id)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(fn (Project $project) => [
                    'id' => $project->id,
                    'name' => $project->title,
                    'reference' => $project->reference_no,
                    'status' => $project->statusLabel(),
                    'statusColor' => $project->statusColor(),
                ])
                ->values()
                ->all();

            return view('Entities.show', [
                'type' => $type,
                'id' => (int) $id,
                'entity' => $record->toArray(),
                'relatedProjects' => $relatedProjects,
            ]);
        }

        return view('Entities.show', [
            'type' => $type,
            'id' => (int) $id,
            'supplier' => $record->toArray(),
            'quotationHistory' => $this->supplierQuotationHistory($record),
            'purchaseHistory' => $this->supplierPurchaseHistory($record),
        ]);
    }

    /**
     * Store a new entity or supplier.
     */
    public function store(Request $request, string $type)
    {
        $this->assertType($type);

        // Normalise the name before validation and storage so a stray space
        // can no longer produce a duplicate.
        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validated = $request->validate($this->rules($type, null));

        $record = DB::transaction(function () use ($type, $validated) {
            $record = $type === 'procuring_entity'
                ? ProcuringEntity::query()->create($validated)
                : Supplier::query()->create($validated);

            ActivityLogger::log('Created', 'Entities', $record->name, $record);

            return $record;
        });

        $label = $type === 'procuring_entity' ? 'Procuring Entity' : 'Supplier';

        return redirect()
            ->route('entities', ['tab' => $this->indexTab($type)])
            ->with('status', $label.' created successfully.');
    }

    /**
     * Show the edit form for the selected entity.
     */
    public function edit(string $type, $id)
    {
        $this->assertType($type);

        $model = $this->modelForType($type);
        $record = $model::query()->findOrFail($id)->toArray();

        return view('Entities.form', [
            'type' => $type,
            'id' => (int) $id,
            'record' => $record,
        ]);
    }

    /**
     * Update the selected entity.
     */
    public function update(Request $request, string $type, $id)
    {
        $this->assertType($type);

        $model = $this->modelForType($type);
        $record = $model::query()->findOrFail($id);

        // Normalise the name before validation and storage so a stray space
        // can no longer produce a duplicate.
        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validated = $request->validate($this->rules($type, (int) $id));

        DB::transaction(function () use ($record, $validated) {
            $record->update($validated);

            ActivityLogger::log('Edited', 'Entities', $record->name, $record);
        });

        $label = $type === 'procuring_entity' ? 'Procuring Entity' : 'Supplier';

        return redirect()
            ->route('entities', ['tab' => $this->indexTab($type)])
            ->with('status', $label.' updated successfully.');
    }

    /**
     * Delete the selected entity.
     */
    public function destroy(string $type, $id)
    {
        $this->assertType($type);

        $model = $this->modelForType($type);
        $entity = $model::query()->findOrFail($id);

        if ($type === 'supplier') {
            $quotationCount = Quotation::query()->where('supplier_id', $entity->id)->count();
            $poCount = PurchaseOrder::query()->where('supplier_id', $entity->id)->count();

            if ($quotationCount > 0 || $poCount > 0) {
                return redirect()
                    ->route('entities', ['tab' => $this->indexTab($type)])
                    ->withErrors(['entity' => 'This supplier is already referenced by '
                        .($quotationCount > 0 ? $quotationCount.' quotation(s)' : '')
                        .($quotationCount > 0 && $poCount > 0 ? ' and ' : '')
                        .($poCount > 0 ? $poCount.' purchase order(s)' : '')
                        .', and cannot be deleted.']);
            }
        } else {
            $projectCount = Project::where('procuring_entity_id', $entity->id)->count();

            if ($projectCount > 0) {
                return redirect()
                    ->route('entities', ['tab' => $this->indexTab($type)])
                    ->withErrors(['entity' => 'This procuring entity is already referenced by '.$projectCount.' project(s), and cannot be deleted.']);
            }
        }

        DB::transaction(function () use ($entity) {
            $entity->delete();

            ActivityLogger::log('Deleted', 'Entities', $entity->name, $entity);
        });

        $label = $type === 'procuring_entity' ? 'Procuring Entity' : 'Supplier';

        return redirect()
            ->route('entities', ['tab' => $this->indexTab($type)])
            ->with('status', $label.' deleted successfully.');
    }

    /**
     * Validate the request for the selected entity type.
     */
    private function rules(string $type, ?int $ignoreId = null): array
    {
        if ($type === 'procuring_entity') {
            return [
                'name' => ['required', 'string', 'max:255'],
                'type' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::in(self::ENTITY_TYPES),
                ],
                'address' => ['nullable', 'string', 'max:255'],
                'contact_person' => ['nullable', 'string', 'max:255'],
                'contact_no' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
            ];
        }

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                $ignoreId === null
                    ? Rule::unique('suppliers', 'name')
                    : Rule::unique('suppliers', 'name')->ignore($ignoreId),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_no' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * Map the entity type to the matching entities index tab.
     */
    private function indexTab(string $type): string
    {
        return $type === 'supplier' ? 'suppliers' : 'entities';
    }

    /**
     * Return the valid model class for an entity type.
     */
    private function modelForType(string $type): string
    {
        if ($type === 'procuring_entity') {
            return ProcuringEntity::class;
        }

        if ($type === 'supplier') {
            return Supplier::class;
        }

        $this->assertType($type);

        return Supplier::class;
    }

    /**
     * Ensure the route only accepts the supported entity types.
     */
    private function assertType(string $type): void
    {
        if (! in_array($type, ['procuring_entity', 'supplier'], true)) {
            abort(404);
        }
    }
}
