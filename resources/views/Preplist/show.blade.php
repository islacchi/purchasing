@extends('layouts.app')

@section('page-title', 'PREP LIST')
@section('title', 'Prep List - Purchasing')

@section('header-actions')
@endsection

@section('content')
    <style>
        /* Anti-delete warning overlay — floats above the content area. */
        #quotationWarningBanner {
            position: fixed;
            top: 9rem;
            left: calc(5rem + 2rem);
            right: 2rem;
            z-index: 60;
            pointer-events: none;
            opacity: 1;
            transform: translateY(0);
            transition: opacity 300ms ease, transform 300ms ease;
        }
        html.sidebar-expanded #quotationWarningBanner { left: calc(16rem + 2rem); }
        #quotationWarningBanner.is-hiding { opacity: 0; transform: translateY(-4px); }
    </style>
    @php
        $linked = $linkedQuotations ?? collect();
        $linkedCount = $linked->count();
        $quotedCount = $linked->filter(fn ($q) => (int) ($q->priced_items_count ?? 0) > 0)->count();
        $awaitingCount = $linkedCount - $quotedCount;

        $sourceProjects = $preplist->sourceProjects();

        $perProject = [];
        foreach ($preplist->items as $preplistItem) {
            foreach ($preplistItem->sources as $source) {
                $projectId = $source->projectItem?->project?->id;
                if ($projectId === null) {
                    continue;
                }
                $perProject[$projectId] = ($perProject[$projectId] ?? 0) + $preplistItem->sourcePieces($source);
            }
        }
        $projectTotals = collect($perProject);

        $itemRows = $preplist->items
            ->sortBy(fn ($preplistItem) => mb_strtolower($preplistItem->item?->name ?? ''))
            ->map(function ($preplistItem) {
            $displayUnit = $preplistItem->displayUnit();
            $requested = $preplistItem->displayQuantity();
            $mixed = $preplistItem->hasMixedBoxSizes();
            $packs = $preplistItem->boxSizes();
            $sources = $preplistItem->sources->map(function ($source) use ($preplistItem) {
                return [
                    'name' => $source->projectItem?->project?->title ?? 'Project removed',
                    'reference' => $source->projectItem?->project?->reference_no ?? '—',
                    'qty' => $preplistItem->sourceDisplayQuantity($source),
                    'pieces' => $preplistItem->sourcePieces($source),
                    'box_size' => $preplistItem->sourceBoxSize($source),
                    'inherited_box_size' => $preplistItem->sourceInheritsBoxSize($source),
                    'unit' => $preplistItem->sourceDisplayUnit($source),
                    'brand' => trim((string) ($source->projectItem?->brand ?? '')),
                ];
            });

            return [
                'id' => $preplistItem->id,
                'name' => $preplistItem->item?->name ?? 'Item',
                'unit' => $displayUnit,
                'requested' => $requested,
                'mixed_box_sizes' => $mixed,
                'box_sizes' => $packs,
                'shelf_life' => (int) $preplistItem->min_shelf_life_months,
                'source_count' => $sources->count(),
                'source_pieces_total' => $preplistItem->remainingPieces(),
                'sources' => $sources,
                'status' => $requested > 0 ? 'To procure' : 'Fulfilled',
            ];
        });

        $totalRequestedPieces = $itemRows->sum('source_pieces_total');

        // Same description with a different unit is two different items:
        // flag both rows so the user can tell them apart.
        $unitsByItemName = $itemRows
            ->groupBy(fn (array $row) => mb_strtolower(trim($row['name'])))
            ->map(fn ($group) => $group->pluck('unit')->unique()->values());

        $itemRows = $itemRows->map(function (array $row) use ($unitsByItemName) {
            $units = $unitsByItemName[mb_strtolower(trim($row['name']))] ?? collect();
            $row['same_name_units'] = $units->count() > 1 ? $units->all() : [];

            return $row;
        });

        $hasBlocked = ($blockedQuotations ?? collect())->isNotEmpty();
    @endphp

    <div class="flex h-full min-h-0 flex-col">

        {{-- Page header with status chips --}}
        <div class="mb-3 flex shrink-0 flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">{{ $preplist->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $preplist->reference_no }}</p>
            </div>

            @if ($linkedCount > 0)
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">
                        {{ $linkedCount }} linked quotation{{ $linkedCount === 1 ? '' : 's' }}
                    </span>
                    @if ($awaitingCount > 0)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            {{ $awaitingCount }} awaiting quote
                        </span>
                    @endif
                    @if ($quotedCount > 0)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-blue-500"></span>
                            {{ $quotedCount }} quoted
                        </span>
                    @endif
                </div>
            @endif
        </div>

        @if ($errors->any())
            <div class="mb-4 shrink-0 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($hasBlocked)
            {{-- Fixed overlay — floats above the view; does not affect layout --}}
            <div id="quotationWarningBanner" class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-lg" role="alert">
                <div>
                    <p class="font-semibold">This prep list cannot be deleted yet.</p>
                    <p class="mt-0.5 text-xs text-amber-700">
                        It is linked to progressed quotation{{ ($blockedQuotations ?? collect())->count() === 1 ? '' : 's' }}. Remove the supplier data first:
                    </p>
                    <ul class="mt-2 space-y-0.5 text-xs text-amber-700">
                        @foreach ($blockedQuotations as $quotation)
                            <li>&bull; {{ $quotation->rfq_number ?: 'Quotation #'.$quotation->id }} ({{ $quotation->supplier?->name ?? 'Supplier removed' }}) —
                                @php
                                    $reasons = array_values(array_filter([
                                        (int) ($quotation->priced_items_count ?? 0) > 0 ? 'has priced items' : null,
                                        $quotation->document_path ? 'a file was uploaded' : null,
                                        \App\Models\PurchaseOrder::query()->where('quotation_id', $quotation->id)->exists() ? 'a purchase order references it' : null,
                                    ]));
                                    echo implode(', ', $reasons);
                                @endphp
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{-- Main two-column layout --}}
        <div class="grid min-h-0 flex-1 auto-rows-[minmax(0,1fr)] grid-cols-1 gap-4 lg:grid-cols-[300px_1fr]">

            {{-- LEFT COLUMN --}}
            <div class="h-full min-h-0 space-y-3 overflow-y-auto">
                {{-- Prep list info --}}
                <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
                    <p class="px-4 pt-3 text-[11px] font-semibold uppercase tracking-wider text-gray-500">Prep list info</p>
                    <div class="divide-y divide-gray-100 px-4 pb-2">
                        <div class="flex items-center justify-between py-2 text-sm">
                            <span class="text-gray-500">Created by</span>
                            <span class="font-semibold text-gray-900">{{ $preplist->creator?->name ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between py-2 text-sm">
                            <span class="text-gray-500">Date created</span>
                            <span class="font-semibold text-gray-900">{{ $preplist->created_at?->format('M d, Y g:i A') ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between py-2 text-sm">
                            <span class="text-gray-500">Projects</span>
                            <span class="font-semibold text-gray-900">{{ $sourceProjects->count() }}</span>
                        </div>
                        <div class="flex items-center justify-between py-2 text-sm">
                            <span class="text-gray-500">Total items</span>
                            <span class="font-semibold text-gray-900">{{ $itemRows->count() }}</span>
                        </div>
                        <div class="py-2 text-sm">
                            <span class="block text-gray-500">Notes</span>
                            @if ($preplist->notes)
                                <p class="mt-1 max-h-48 overflow-y-auto whitespace-pre-line text-gray-800 [overflow-wrap:anywhere]">{{ $preplist->notes }}</p>
                            @else
                                <p class="mt-1 text-sm italic text-gray-400">No notes</p>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Source projects --}}
                <div class="rounded-lg border border-gray-200 bg-white shadow-sm p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Source projects</p>
                    <div class="mt-2 space-y-3">
                        @forelse ($sourceProjects as $project)
                            <a href="{{ route('projects.show', ['project' => $project->id]) }}"
                               class="block rounded-lg border border-gray-200 bg-white p-3 transition-all hover:border-[#2a7a94] hover:shadow-sm focus:outline-none focus:ring-2 focus:ring-teal-300"
                               title="Open project details">
                                <p class="text-sm font-semibold leading-snug text-[#2a7a94]">{{ $project->title }}</p>
                                <div class="mt-2 flex items-center justify-between gap-3">
                                    <p class="text-xs text-gray-500">{{ $project->reference_no }}</p>
                                    @if ($projectTotals->get($project->id))
                                        <span class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-800">{{ number_format($projectTotals[$project->id]) }} pcs</span>
                                    @endif
                                </div>
                            </a>
                        @empty
                            <p class="rounded-lg border border-dashed border-gray-300 bg-white px-3 py-4 text-center text-sm text-gray-500">
                                No source projects recorded.
                            </p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- RIGHT COLUMN — Items table --}}
            <div class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-3">
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-gray-700">Items · {{ $itemRows->count() }} {{ $itemRows->count() === 1 ? 'line' : 'lines' }} · across {{ $sourceProjects->count() }} {{ $sourceProjects->count() === 1 ? 'project' : 'projects' }}</h3>
                        <p class="mt-0.5 text-xs text-gray-500">Total to procure: {{ number_format($totalRequestedPieces) }} pcs</p>
                    </div>
                </div>
                <div class="min-h-0 flex-1 overflow-auto">
                    <table class="w-full table-fixed">
                        <colgroup>
                            <col class="w-[32%]">
                            <col class="w-[14%]">
                            <col class="w-[17%]">
                            <col class="w-[21%]">
                            <col class="w-[16%]">
                        </colgroup>
                        <thead class="sticky top-0 z-10 bg-[#0e5266]">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-white">
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5">Item</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5 text-center">Requested</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5">Shelf life</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5">Sources</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5 text-center">Status</th>
                            </tr>
                        </thead>
                        @forelse ($itemRows as $row)
                            <tbody class="{{ $loop->odd ? 'bg-white' : 'bg-[#f2f7f8]' }}">
                                <tr class="transition-colors hover:bg-[#e4edf0]">
                                    <td class="px-4 py-2.5 align-top">
                                        <div class="flex items-start gap-1.5">
                                            @if ($row['source_count'] > 0)
                                                <button type="button"
                                                        data-toggle-sources="{{ $row['id'] }}"
                                                        aria-expanded="false"
                                                        aria-label="Toggle {{ $row['source_count'] }} source line{{ $row['source_count'] === 1 ? '' : 's' }}"
                                                        title="Toggle source lines"
                                                        class="mt-0.5 shrink-0 rounded p-0.5 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                                    <svg class="source-chevron h-4 w-4 -rotate-90 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                                    </svg>
                                                </button>
                                            @endif
                                            <p class="break-words text-sm font-medium leading-snug text-gray-900">{{ $row['name'] }}</p>
                                        </div>
                                        @if (! empty($row['same_name_units']))
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800"
                                                  title="The same description appears with different units: {{ implode(', ', $row['same_name_units']) }}. They are different items.">
                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m0 3.75h.008M10.29 3.86 1.82 18a1.5 1.5 0 0 0 1.29 2.25h17.78a1.5 1.5 0 0 0 1.29-2.25L13.71 3.86a1.5 1.5 0 0 0-2.58 0Z"/>
                                                </svg>
                                                Same name · different unit
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2.5 text-center align-top">
                                        <span class="text-sm font-semibold text-gray-900">{{ number_format($row['requested']) }}</span>
                                        <span class="text-xs text-gray-500">{{ $row['unit'] }}</span>
                                        @if ($row['mixed_box_sizes'])
                                            <span class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800" title="Source projects use different box sizes; the total is shown in pieces.">Mixed packs</span>
                                            <span class="mt-1 block text-[10px] font-medium text-amber-700">
                                                Mixed box sizes ({{ implode(' / ', $row['box_sizes']) }}) — total shown in pieces.
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 align-top text-sm text-gray-700">
                                        @if ($row['shelf_life'] > 0)
                                            &ge; {{ $row['shelf_life'] }} month{{ $row['shelf_life'] === 1 ? '' : 's' }}
                                        @else
                                            Non-perishable
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 align-top text-sm text-gray-700">
                                        {{ $row['source_count'] }} project{{ $row['source_count'] === 1 ? '' : 's' }} · {{ number_format($row['source_pieces_total']) }} pcs
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2.5 text-center align-top">
                                        @if ($row['status'] === 'To procure')
                                            <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-700">
                                                To procure
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600">
                                                Fulfilled
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                                @foreach ($row['sources'] as $source)
                                    <tr class="source-row hidden transition-colors hover:bg-[#e4edf0]" data-source-of="{{ $row['id'] }}">
                                        <td colspan="5" class="border-t border-dashed border-gray-200 py-1.5 pl-10 pr-4 text-xs text-gray-500">
                                            <span class="mr-1 text-gray-400">↳</span>Contributes <span class="font-semibold text-gray-800">{{ number_format($source['qty']) }} {{ $source['unit'] }}</span>
                                            @if (! empty($source['box_size']))
                                                <span class="text-gray-400">({{ number_format($source['pieces']) }} pcs · {{ $source['box_size'] }}/box)</span>
                                            @endif
                                            @if (! empty($source['inherited_box_size']))
                                                <span class="text-amber-700">inherits {{ $source['box_size'] }}/box from another project</span>
                                            @endif
                                            · <span class="text-gray-700">{{ $source['name'] }}</span> · <span class="text-gray-500">{{ $source['reference'] }}</span>
                                            @if ($source['brand'] !== '')
                                                · <span class="text-gray-500">Brand: <span class="font-medium text-gray-700">{{ $source['brand'] }}</span></span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @empty
                            <tbody class="bg-white">
                                <tr>
                                    <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">
                                        No items recorded for this prep list.
                                    </td>
                                </tr>
                            </tbody>
                        @endforelse
                    </table>
                </div>
            </div>

        </div>

        {{-- Footer actions — same placement and design as the other detail pages --}}
        <div class="no-print mt-4 flex shrink-0 flex-wrap items-center justify-between gap-3">
            <a href="{{ route('preplist') }}"
               class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
                </svg>
                Back to list
            </a>
            <div class="flex flex-wrap items-center gap-3">
                @if ($hasBlocked)
                    <button type="button" disabled
                            class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-400 cursor-not-allowed"
                            title="Linked quotations with supplier data (prices/documents/POs) must be cleared first">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        Delete
                    </button>
                @else
                    <form id="preplistDeleteForm" method="POST" action="{{ route('preplist.destroy', ['preplist' => $preplist->id]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="button" id="preplistDeleteBtn" aria-haspopup="dialog"
                                class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-red-600 transition-colors hover:bg-red-50">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                            Delete
                        </button>
                    </form>
                @endif

                @if (auth()->user()?->canModule('preplist', 'manage'))
                    <a href="{{ route('preplist.edit', ['preplist' => $preplist->id]) }}"
                       class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                        Edit prep list
                    </a>
                @else
                    <button type="button" data-access-restricted-modal-toggle
                            title="Your role does not have access to that module."
                            class="flex cursor-not-allowed items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                        Edit prep list
                    </button>
                @endif

                @if (auth()->user()?->canModule('preplist', 'manage'))
                    <a href="{{ route('preplist.local-purchase', ['preplist' => $preplist->id]) }}"
                       class="flex items-center gap-2 rounded-lg border border-[#2a7a94] px-4 py-2 text-sm font-medium text-[#2a7a94] transition-colors hover:bg-[#2a7a94]/5"
                       title="Buy these lines directly from a local store — no quotation needed">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.225c-.668 0-1.189-.578-1.119-1.243l1.263-12A1.125 1.125 0 016.029 7.5h11.942a1.125 1.125 0 011.119 1.257z"/>
                        </svg>
                        Local purchase
                    </a>
                    <a href="{{ route('preplist.generate-rfq', ['preplist' => $preplist->id]) }}"
                       class="flex items-center gap-2 rounded-lg bg-[#2a7a94] px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-[#236b80]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
                        </svg>
                        Generate RFQ for supplier
                    </a>
                @else
                    <button type="button" data-access-restricted-modal-toggle
                            title="Your role does not have access to that module."
                            class="flex cursor-not-allowed items-center gap-2 rounded-lg bg-gray-300 px-4 py-2 text-sm font-medium text-gray-500">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
                        </svg>
                        Generate RFQ for supplier
                    </button>
                @endif
            </div>
        </div>
    </div>{{-- /flex column --}}

    {{-- Delete prep list confirmation modal --}}
    <div id="preplistDeleteModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="preplistDeleteTitle">
        <div id="preplistDeleteOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50"></div>

        <div data-anim-sheet class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
            <div class="flex items-start gap-3 px-5 py-4">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                    <svg class="h-5 w-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 id="preplistDeleteTitle" class="text-base font-bold text-gray-900">Delete prep list?</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        <span class="font-medium text-gray-700">{{ $preplist->name }}</span>
                        and all of its items will be permanently deleted. This action cannot be undone.
                    </p>
                    @if (isset($linkedQuotations) && $linkedQuotations->isNotEmpty())
                        <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                            <p class="font-semibold">These quotations will also be deleted (no supplier data yet):</p>
                            <ul class="mt-1 space-y-0.5">
                                @foreach ($linkedQuotations as $quotation)
                                    <li>&bull; {{ $quotation->rfq_number ?: 'Quotation #'.$quotation->id }} ({{ $quotation->supplier?->name ?? 'Supplier removed' }})</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                <button type="button" id="preplistDeleteCancel"
                        class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="preplistDeleteConfirm"
                        class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-700 cursor-pointer">
                    Delete
                </button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // Delete prep list confirmation modal
    (function () {
        const btn = document.getElementById('preplistDeleteBtn');
        const modal = document.getElementById('preplistDeleteModal');
        const overlay = document.getElementById('preplistDeleteOverlay');
        const cancelBtn = document.getElementById('preplistDeleteCancel');
        const confirmBtn = document.getElementById('preplistDeleteConfirm');
        const form = document.getElementById('preplistDeleteForm');

        function openModal() {
            AppAnims.openModal(modal);
            modal.classList.add('flex');
            confirmBtn.focus();
        }
        function closeModal() {
            AppAnims.closeModal(modal, function () {
                if (btn) btn.focus();
            });
        }

        if (btn) { btn.addEventListener('click', openModal); }
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
        if (overlay) overlay.addEventListener('click', closeModal);
        if (confirmBtn && form) confirmBtn.addEventListener('click', () => form.submit());
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    })();
</script>
@endpush

@push('scripts')
<script>
    // Collapsible source lines under each item row.
    (function () {
        document.querySelectorAll('[data-toggle-sources]').forEach(function (button) {
            button.addEventListener('click', function () {
                var itemId = button.getAttribute('data-toggle-sources');
                var chevron = button.querySelector('.source-chevron');
                var expanded = button.getAttribute('aria-expanded') === 'true';

                document.querySelectorAll('.source-row[data-source-of="' + itemId + '"]').forEach(function (row) {
                    row.classList.toggle('hidden', expanded);
                });

                button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                if (chevron) {
                    chevron.classList.toggle('-rotate-90', expanded);
                }
            });
        });
    })();
</script>
@endpush

@push('scripts')
<script>
    // Auto-dismiss the anti-delete warning after a few seconds.
    (function () {
        var banner = document.getElementById('quotationWarningBanner');
        if (!banner) return;

        setTimeout(function () { banner.classList.add('is-hiding'); }, 4000);
        setTimeout(function () { banner.classList.add('hidden'); }, 4350);
    })();
</script>
@endpush
