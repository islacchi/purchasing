@extends('layouts.app')

@section('page-title', 'PREPLIST DETAILS')
@section('title', 'Preplist comparison - Purchasing')

@section('header-actions')
@endsection

@php
    $peso = fn ($amount) => '₱ '.number_format((float) $amount, 2);
    $totalItems = $items->count();
    $supplierCount = $sections->count();
    $comparisonReady = $sections->isNotEmpty() && $totalPricedLines > 0;
    $statusLabel = $sections->isEmpty()
        ? 'No quotations'
        : ($comparisonReady ? 'Comparison ready' : 'Awaiting quotes');
    $statusClasses = $sections->isEmpty()
        ? 'bg-white/10 text-white/70 ring-white/20'
        : ($comparisonReady
            ? 'bg-green-400/15 text-green-200 ring-green-400/30'
            : 'bg-amber-400/15 text-amber-200 ring-amber-400/30');
    $statusDotClasses = $sections->isEmpty()
        ? 'bg-white/50'
        : ($comparisonReady ? 'bg-green-400' : 'bg-amber-300');
    $unpricedLineCount = max(0, $totalTrackedLines - $totalPricedLines);
    $panelCount = ($expiryTradeoffs->isNotEmpty() ? 1 : 0) + ($awaitingPrices->isNotEmpty() ? 1 : 0);
@endphp

@section('content')

    {{-- Back to tracker --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('quotation') }}"
           class="inline-flex items-center gap-2 text-sm font-medium text-gray-600 transition-colors hover:text-[#2a7a94]">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
            </svg>
            Back to tracker
        </a>
    </div>

    {{-- Page header --}}
    <section class="mt-3 overflow-hidden rounded-xl border border-[#0e5266] bg-white shadow-md">
        <div class="flex flex-col gap-4 bg-[#0e5266] px-6 py-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-teal-300">Quotation · Preplist details</p>
                <div class="mt-1 flex flex-wrap items-center gap-3">
                    <h2 class="text-[26px] font-bold leading-tight tracking-tight text-white">{{ $preplist->name }}</h2>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide ring-1 {{ $statusClasses }}">
                        <span class="h-1.5 w-1.5 rounded-full {{ $statusDotClasses }}"></span>
                        {{ $statusLabel }}
                    </span>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <button type="button" id="preplistPrintBtn"
                        class="inline-flex items-center gap-2 rounded-lg border border-white/20 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-white/20"
                        title="Print an officio landscape sheet with the full comparison">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 9V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v5M6 17h12M6 13H4a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-2m-12 0v6a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-6"/>
                    </svg>
                    Print comparison
                </button>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 px-6 py-3 text-xs text-gray-500">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-2.5 py-1 font-medium text-[#0e5266] ring-1 ring-teal-200">
                <svg class="h-3.5 w-3.5 text-[#2a7a94]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.25 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25h12A2.25 2.25 0 0 0 20.25 18V9.75m-6-6v6h6m-6-6 6 6"/>
                </svg>
                {{ $preplist->reference_no }}
            </span>
            <span class="text-gray-300">·</span>
            <span>Created {{ $preplist->created_at?->format('M j, Y') ?? '—' }}</span>
            <span class="text-gray-300">·</span>
            <span>{{ $supplierCount }} supplier{{ $supplierCount === 1 ? '' : 's' }}</span>
            <span class="text-gray-300">·</span>
            <span>{{ $totalItems }} item{{ $totalItems === 1 ? '' : 's' }}</span>
        </div>
    </section>

    {{-- KPI strip --}}
    <section class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Items</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-gray-900">{{ $totalItems }}</p>
                    <p class="mt-0.5 text-[11px] text-gray-500">All lines in this prep list</p>
                </div>
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-50 text-[#2a7a94]">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3.75h6A1.5 1.5 0 0 1 16.5 5.25v.75H18A2.25 2.25 0 0 1 20.25 8.25v10.5A2.25 2.25 0 0 1 18 21H6a2.25 2.25 0 0 1-2.25-2.25V8.25A2.25 2.25 0 0 1 6 6h1.5v-.75A1.5 1.5 0 0 1 9 3.75Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.25 11.25h7.5m-7.5 3.75h7.5m-7.5 3h4.5"/>
                    </svg>
                </span>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Suppliers</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-gray-900">{{ $supplierCount }}</p>
                    <p class="mt-0.5 text-[11px] text-gray-500">{{ $suppliersWithPrices }} have priced lines</p>
                </div>
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-sky-50 text-sky-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3.75 20.25h16.5M5.25 20.25V6L12 3.75 18.75 6v14.25M9 9h.008M15 9h.008M9 12.75h.008M15 12.75h.008M9 16.5h.008M15 16.5h.008M12 20.25v-3.75"/>
                    </svg>
                </span>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Priced lines</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-gray-900">{{ $totalPricedLines }} <span class="text-base font-semibold text-gray-400">/ {{ $totalTrackedLines }}</span></p>
                    @if ($unpricedLineCount > 0)
                        <p class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-amber-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            {{ $unpricedLineCount }} still awaiting prices
                        </p>
                    @else
                        <p class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-green-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-green-600"></span>
                            All tracked lines priced
                        </p>
                    @endif
                </div>
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3.75m0 3.75h.008M10.34 3.75l-8.4 14.55A1.5 1.5 0 0 0 3.24 20.6h17.52a1.5 1.5 0 0 0 1.3-2.3L13.66 3.75a1.5 1.5 0 0 0-2.6 0Z"/>
                    </svg>
                </span>
            </div>
        </div>

        <div class="rounded-xl border border-[#0e5266] bg-[#0e5266] p-4 shadow-md">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-teal-200">Best-price basket</p>
                    @if ($basketItemCount > 0)
                        <p class="mt-1 text-2xl font-bold tabular-nums text-white">{{ $peso($basketTotal) }}</p>
                        <p class="mt-0.5 text-[11px] text-teal-100/80">Across {{ $basketSupplierCount }} supplier{{ $basketSupplierCount === 1 ? '' : 's' }} · {{ $basketItemCount }} of {{ $totalItems }} items</p>
                    @else
                        <p class="mt-1 text-2xl font-bold tabular-nums text-white/50">—</p>
                        <p class="mt-0.5 text-[11px] text-teal-100/80">No priced quotes yet</p>
                    @endif
                </div>
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-white">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 7.5h12l1.5 12.75h-15L6 7.5Zm3 0V6a3 3 0 1 1 6 0v1.5"/>
                    </svg>
                </span>
            </div>
        </div>
    </section>

    @if ($sections->isEmpty())
        {{-- No quotations --}}
        <div class="mt-4 overflow-hidden rounded-xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center shadow-sm">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.25 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25h12A2.25 2.25 0 0 0 20.25 18V9.75m-6-6v6h6m-6-6 6 6"/>
                </svg>
            </span>
            <p class="mt-3 text-sm font-semibold text-gray-700">No quotations yet for this prep list.</p>
            <p class="mt-1 text-xs text-gray-500">Generate the RFQ from the prep list, then come back once suppliers reply.</p>
            <div class="mt-4 flex flex-wrap justify-center gap-2">
                <a href="{{ route('quotation') }}"
                   class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 transition-colors hover:bg-gray-50">
                    Back to tracker
                </a>
                <a href="{{ route('preplist.show', ['preplist' => $preplist->id]) }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-[#2a7a94] px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#236b80]">
                    Open prep list
                </a>
            </div>
        </div>
    @else
        {{-- General comparison: how much to buy from whom to cover the whole requirement. --}}
        @if ($compare === 'general')
            <section class="mt-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Best purchase summary</h3>
                        <p class="mt-0.5 text-[11px] text-gray-500">Cheapest supplier per item, ordered in whole supplier boxes so the total requirement is covered.</p>
                    </div>
                    <span class="rounded-full bg-green-50 px-2.5 py-1 text-[10px] font-semibold text-green-800 ring-1 ring-green-200">
                        Best basket {{ $peso($basketTotal) }}
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px]">
                        <thead class="bg-gray-50">
                            <tr class="text-left text-[10px] font-semibold uppercase tracking-wider text-gray-500">
                                <th class="px-5 py-2.5">Item</th>
                                <th class="px-3 py-2.5">Best supplier</th>
                                <th class="px-3 py-2.5 text-right">Unit price</th>
                                <th class="px-3 py-2.5 text-right">Need</th>
                                <th class="px-3 py-2.5 text-right">Order</th>
                                <th class="px-3 py-2.5 text-right">Covers</th>
                                <th class="px-3 py-2.5 text-right">Extra</th>
                                <th class="px-5 py-2.5 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @forelse ($suggestions->filter(fn ($suggestion) => $suggestion['winner'] !== null) as $suggestion)
                                <tr>
                                    <td class="px-5 py-2.5">
                                        <p class="font-medium text-gray-900">{{ $suggestion['name'] }}</p>
                                        <p class="text-[10px] text-gray-500">{{ $suggestion['requested'] }} {{ $suggestion['unit'] }} requested</p>
                                    </td>
                                    <td class="px-3 py-2.5 text-gray-700">
                                        {{ $suggestion['winner']['supplier'] }}
                                        <span class="block text-[10px] text-gray-400">{{ $suggestion['winner']['rfq_number'] }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums text-gray-700">
                                        {{ $suggestion['winner_box_price'] !== null ? $peso($suggestion['winner_box_price']) : '—' }}
                                        <span class="block text-[10px] text-gray-400">{{ $suggestion['winner_effective_price'] !== null ? $peso($suggestion['winner_effective_price']).'/pc' : '' }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums text-gray-700">{{ number_format($suggestion['requested_pieces']) }} pcs</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums font-semibold text-gray-900">
                                        {{ $suggestion['winner_boxes'] }}{{ $suggestion['winner_pack'] ? ' box'.($suggestion['winner_boxes'] === 1 ? '' : 'es').' of '.$suggestion['winner_pack'] : ' unit'.($suggestion['winner_boxes'] === 1 ? '' : 's') }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums text-gray-700">{{ number_format($suggestion['winner_covered']) }} pcs</td>
                                    <td class="px-3 py-2.5 text-right tabular-nums {{ $suggestion['winner_extra'] > 0 ? 'text-amber-700' : 'text-gray-400' }}">
                                        {{ $suggestion['winner_extra'] > 0 ? '+'.number_format($suggestion['winner_extra']) : '—' }}
                                    </td>
                                    <td class="px-5 py-2.5 text-right tabular-nums font-semibold text-gray-900">{{ $suggestion['winner_total'] !== null ? $peso($suggestion['winner_total']) : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-5 py-10 text-center text-sm text-gray-500">No priced quotes yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($suggestions->contains(fn ($suggestion) => $suggestion['winner_extra'] > 0))
                            <tfoot class="border-t border-gray-200 bg-gray-50">
                                <tr>
                                    <td colspan="8" class="px-5 py-2.5 text-[10px] text-gray-500">
                                        Ordering whole supplier boxes can overshoot the requirement (Extra); the surplus stays as on-hand stock.
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="border-t border-gray-200">
                    <div class="px-5 py-3">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Per-project allocation of the best purchase</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px]">
                            <thead class="bg-gray-50">
                                <tr class="text-left text-[10px] font-semibold uppercase tracking-wider text-gray-500">
                                    <th class="px-5 py-2">Project</th>
                                    <th class="px-3 py-2">Item</th>
                                    <th class="px-3 py-2 text-right">Need</th>
                                    <th class="px-3 py-2 text-right" title="This project's share of the whole-box purchase, split by need">≈ Order</th>
                                    <th class="px-3 py-2 text-right" title="What the whole-box order adds over this project's need">Extra</th>
                                    <th class="px-3 py-2 text-right">≈ Cost</th>
                                    <th class="px-3 py-2 text-right">vs Cost</th>
                                    <th class="px-5 py-2 text-right">vs Quoted</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-xs">
                                @foreach ($suggestions->filter(fn ($suggestion) => $suggestion['winner'] !== null && ! empty($suggestion['project_allocations'])) as $suggestion)
                                    @php
                                        $winnerPerPiece = $suggestion['winner_effective_price'] !== null ? (float) $suggestion['winner_effective_price'] : null;
                                    @endphp
                                    @foreach ($suggestion['project_allocations'] as $reference)
                                        @php
                                            $vsCost = $winnerPerPiece !== null && $reference['unit_cost'] ? (($winnerPerPiece - $reference['unit_cost']) / $reference['unit_cost']) * 100 : null;
                                            $vsQuoted = $winnerPerPiece !== null && $reference['quoted'] ? (($winnerPerPiece - $reference['quoted']) / $reference['quoted']) * 100 : null;
                                            $extraPieces = (int) $reference['share_pieces'] - (int) $reference['pieces'];
                                        @endphp
                                        <tr>
                                            <td class="px-5 py-2 font-medium text-gray-700">{{ $reference['reference'] ?? $reference['title'] }}</td>
                                            <td class="px-3 py-2 text-gray-600">{{ $suggestion['name'] }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums text-gray-600">{{ number_format($reference['pieces']) }} pcs</td>
                                            <td class="px-3 py-2 text-right tabular-nums text-gray-600">≈ {{ number_format($reference['share_pieces']) }} pcs</td>
                                            <td class="px-3 py-2 text-right tabular-nums {{ $extraPieces > 0 ? 'text-amber-700' : 'text-gray-400' }}">{{ $extraPieces > 0 ? '+'.number_format($extraPieces) : '—' }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums text-gray-800">{{ $peso($reference['estimated_cost']) }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums {{ $vsCost !== null && $vsCost > 0 ? 'text-red-600' : 'text-green-700' }}">{{ $vsCost === null ? '—' : ($vsCost <= 0 ? '-' : '+').number_format(abs($vsCost), 0).'%' }}</td>
                                            <td class="px-5 py-2 text-right tabular-nums {{ $vsQuoted !== null && $vsQuoted > 0 ? 'text-red-600' : 'text-green-700' }}">{{ $vsQuoted === null ? '—' : ($vsQuoted <= 0 ? '-' : '+').number_format(abs($vsQuoted), 0).'%' }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        @endif

        {{-- Supplier comparison board --}}
        <section class="mt-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-gray-200 px-5 py-4 xl:flex-row xl:items-center xl:justify-between">
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Supplier comparison</h3>
                    <p class="mt-0.5 text-[11px] text-gray-500">Prices per smallest unit; totals cover the remaining quantity.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-2.5 py-1 text-[10px] font-semibold text-green-800 ring-1 ring-green-200">
                        <span class="h-2 w-2 rounded-full bg-green-600"></span>
                        Lowest price
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-violet-50 px-2.5 py-1 text-[10px] font-semibold text-violet-800 ring-1 ring-violet-200">
                        <span class="h-2 w-2 rounded-full bg-violet-600"></span>
                        Longest expiry
                    </span>
                    <button type="button"
                            class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600"
                            aria-label="How prices are compared"
                            title="Quoted box price divided by the supplier's box size, so different packs compare fairly.">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 10.5v5.25M12 7.5h.008"/>
                        </svg>
                    </button>
                </div>
            </div>

            {{-- What the columns are compared against. --}}
            <div class="flex flex-wrap items-center gap-1.5 border-b border-gray-100 bg-gray-50/60 px-5 py-2">
                <span class="mr-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Compare</span>
                @foreach ([
                    'supplier' => 'Supplier vs supplier',
                    'unit_cost' => 'vs Unit Cost',
                    'quoted' => 'vs Quoted Price',
                    'general' => 'General',
                ] as $modeKey => $modeLabel)
                    <a href="{{ route('quotation.show-preplist', ['preplist' => $preplist->id, 'compare' => $modeKey]) }}"
                       class="rounded-md px-2.5 py-1 text-[10px] font-semibold transition-colors {{ $compare === $modeKey ? 'bg-[#0e5266] text-white shadow-sm' : 'bg-white text-gray-500 ring-1 ring-gray-200 hover:text-gray-700' }}">
                        {{ $modeLabel }}
                    </a>
                @endforeach
            </div>

            <div class="max-h-[72vh] overflow-auto">
                <table class="w-full border-separate border-spacing-0 text-left" style="min-width: {{ 292 + ($sections->count() * 230) }}px">
                    <caption class="sr-only">Quotation comparison for {{ $preplist->name }}: items by supplier with best price and best expiry</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="sticky left-0 top-0 z-30 w-[292px] min-w-[292px] border-b border-r border-gray-200 bg-gray-50 px-5 py-4 align-top">
                                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Item / requested</p>
                                <p class="mt-1 text-[11px] font-medium text-gray-500">Aligned across every supplier</p>
                            </th>
                            @foreach ($sections as $section)
                                @php
                                    $sectionTracked = (int) $section['tracked_count'];
                                    $sectionPriced = (int) $section['priced'];
                                    $sectionProgress = $sectionTracked > 0 ? min(100, round(($sectionPriced / $sectionTracked) * 100)) : 0;
                                @endphp
                                <th scope="col" class="sticky top-0 z-20 min-w-[230px] border-b border-gray-200 bg-gray-50 px-4 py-3 align-top">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="truncate text-[12px] font-bold uppercase tracking-wider text-gray-800" title="{{ $section['supplier'] }}">{{ $section['supplier'] }}</p>
                                            <p class="mt-0.5 text-[10px] font-medium text-gray-400">{{ $section['rfq_number'] }}</p>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide ring-1 {{ $sectionPriced > 0 ? 'bg-green-50 text-green-700 ring-green-200' : 'bg-gray-100 text-gray-500 ring-gray-200' }}">
                                            {{ $sectionPriced > 0 ? 'Quoted' : 'Awaiting quote' }}
                                        </span>
                                    </div>
                                    <div class="mt-2.5 flex items-center gap-2">
                                        <div class="h-1 flex-1 overflow-hidden rounded-full bg-gray-200">
                                            <div class="h-full rounded-full {{ $sectionPriced >= $sectionTracked && $sectionTracked > 0 ? 'bg-[#2a7a94]' : 'bg-amber-400' }}" style="width: {{ $sectionProgress }}%"></div>
                                        </div>
                                        <span class="text-[10px] font-semibold tabular-nums {{ $sectionPriced >= $sectionTracked && $sectionTracked > 0 ? 'text-gray-500' : 'text-amber-700' }}">{{ $sectionPriced }}/{{ $sectionTracked }}</span>
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($items as $preplistItem)
                            @php
                                $itemName = $preplistItem->item?->name ?? 'Item';
                                $requested = $preplistItem->displayQuantity();
                                $unit = $preplistItem->displayUnit();
                                $itemBox = $preplistItem->boxSize();
                                $mixedBoxSizes = $preplistItem->hasMixedBoxSizes();
                                $boxSizes = $preplistItem->boxSizes();
                                $suggestion = $suggestionsByItem->get($preplistItem->id);
                                $itemHighlight = $highlights[$preplistItem->id] ?? ['best_price' => null, 'best_expiry' => null];
                                $remainingPieces = $preplistItem->remainingPieces();
                            @endphp
                            <tr id="item-{{ $preplistItem->id }}" class="group" data-item-row>
                                <th scope="row" class="sticky left-0 z-10 w-[292px] min-w-[292px] border-b border-r border-gray-100 bg-white px-5 py-4 text-left align-top group-hover:bg-gray-50">
                                    <p class="text-sm font-semibold leading-snug text-gray-900">{{ $itemName }}</p>
                                    <p class="mt-1 text-[11px] text-gray-500">
                                        {{ $requested }} {{ $unit }}
                                        @if ($mixedBoxSizes)
                                            <span class="text-gray-300">·</span> Mixed packs ({{ implode(' / ', $boxSizes) }})
                                        @elseif ($itemBox)
                                            <span class="text-gray-300">·</span> Box of {{ $itemBox }}
                                        @endif
                                    </p>
                                    @php
                                        $projectReferences = $suggestion['project_references'] ?? [];
                                    @endphp
                                    @if ($projectReferences !== [])
                                        <div class="mt-1 space-y-0.5">
                                            @foreach ($projectReferences as $reference)
                                                <p class="text-[10px] leading-snug text-gray-500">
                                                    <span class="font-medium text-gray-600">{{ $reference['reference'] ?? $reference['title'] }}</span>
                                                    · {{ number_format($reference['pieces']) }} pcs
                                                    @if ($reference['unit_cost'] !== null)
                                                        · cost <span class="font-semibold text-gray-700">{{ $peso($reference['unit_cost']) }}</span>/pc
                                                    @endif
                                                    @if ($reference['quoted'] !== null)
                                                        · quoted <span class="font-semibold text-gray-700">{{ $peso($reference['quoted']) }}</span>/pc
                                                    @endif
                                                </p>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($suggestion && $suggestion['winner'])
                                        <div class="mt-2.5 inline-flex max-w-full items-center gap-1.5 rounded-md bg-teal-50 px-2 py-1 text-[10px] font-semibold text-[#0e5266] ring-1 ring-teal-100" title="Suggested supplier: {{ $suggestion['winner']['supplier'] }} ({{ $suggestion['winner']['rfq_number'] }}) — scored on within unit cost, within quoted price, best price and best expiry">
                                            <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v3.75M12 17.25V21M3 12h3.75M17.25 12H21M5.64 5.64l2.65 2.65m7.42 7.42 2.65 2.65m0-13.37-2.65 2.65M8.29 15.71l-2.65 2.65"/>
                                            </svg>
                                            <span class="truncate">Suggested: {{ $suggestion['winner']['supplier'] }}</span>
                                            <span class="shrink-0 rounded-full bg-white px-1.5 py-0.5 text-[9px] font-bold text-[#0e5266] ring-1 ring-teal-200">{{ $suggestion['winner']['score'] ?? 0 }}/4</span>
                                            @foreach (($suggestion['winner']['criteria'] ?? []) as $criterion => $met)
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $met ? 'bg-teal-500' : 'bg-gray-300' }}" title="{{ ucfirst(str_replace('_', ' ', $criterion)) }}: {{ $met ? 'yes' : 'no' }}"></span>
                                            @endforeach
                                        </div>
                                        @if (! is_null($suggestion['saving_per_piece']) && $suggestion['saving_per_piece'] > 0.0001)
                                            <p class="mt-1 text-[10px] font-medium text-green-700">
                                                Saves {{ $suggestion['saving_per_piece'] >= 0.01 ? $peso($suggestion['saving_per_piece']) : '< ₱ 0.01' }} / {{ $suggestion['price_unit'] }} vs next best
                                            </p>
                                        @endif
                                    @else
                                        <div class="mt-2.5 inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2 py-1 text-[10px] font-semibold text-gray-500 ring-1 ring-gray-200">
                                            No priced quote
                                        </div>
                                    @endif
                                </th>

                                @foreach ($sections as $section)
                                    @php
                                        $line = $section['lines'][$preplistItem->id] ?? null;
                                        $tracked = in_array((int) $preplistItem->id, $section['tracked_item_ids'], true);
                                        $hasPrice = $line !== null && $line['unit_price'] !== null;
                                        $quoteEffective = $line['effective_unit_price'] ?? null;
                                        $lineIsBestPrice = $hasPrice
                                            && $itemHighlight['best_price'] !== null
                                            && abs((float) $line['effective_unit_price'] - (float) $itemHighlight['best_price']) < 0.0001;
                                        $lineIsBestExpiry = $hasPrice
                                            && $line['expiry'] !== null
                                            && $itemHighlight['best_expiry'] !== null
                                            && $line['expiry'] === $itemHighlight['best_expiry'];
                                        $linePremium = $hasPrice && ! $lineIsBestPrice && $itemHighlight['best_price'] !== null
                                            ? (float) $line['effective_unit_price'] - (float) $itemHighlight['best_price']
                                            : 0.0;
                                        $linePremiumPct = $linePremium > 0 && (float) $itemHighlight['best_price'] > 0
                                            ? ($linePremium / (float) $itemHighlight['best_price']) * 100
                                            : 0.0;
                                        $supplierBox = $line['supplier_box_size'] ?? null;
                                        $packBox = $supplierBox ?? ($line['item_box_size'] ?? null);
                                        $packLabel = $packBox ? 'box of '.$packBox : 'unit';
                                        // effective_unit_price is per base piece
                                        // whenever a pack applies.
                                        $effectiveUnit = $packBox ? 'pc' : $unit;
                                        $boxMismatch = $hasPrice
                                            && $supplierBox !== null
                                            && $line['item_box_size'] !== null
                                            && $supplierBox !== $line['item_box_size'];
                                        $lineInCart = $hasPrice && in_array($line['id'], $cartQuoteItemIds ?? [], true);
                                        $otherSupplierHolds = $hasPrice && ! $lineInCart && in_array($preplistItem->id, $cartPreplistIds ?? [], true);
                                        $otherSupplierName = $otherSupplierHolds ? ($cartPreplistSupplier[$preplistItem->id] ?? 'that supplier') : null;

                                        // What this cell is measured against:
                                        // other suppliers, the project's unit
                                        // cost, or its quoted price. General
                                        // mode keeps the supplier view and adds
                                        // the summary panel.
                                        $boardMode = $compare === 'general' ? 'supplier' : $compare;
                                        $reference = match ($boardMode) {
                                            'unit_cost' => $suggestion['project_unit_cost_per_piece'] ?? null,
                                            'quoted' => $suggestion['project_quoted_per_piece'] ?? null,
                                            default => null,
                                        };
                                        $referenceDelta = $reference !== null && $quoteEffective !== null
                                            ? (float) $quoteEffective - (float) $reference
                                            : null;
                                        $referencePct = $reference !== null && (float) $reference > 0 && $referenceDelta !== null
                                            ? ($referenceDelta / (float) $reference) * 100
                                            : null;
                                        $cellGood = $boardMode === 'supplier'
                                            ? $lineIsBestPrice
                                            : ($referenceDelta !== null && $referenceDelta <= 0.0001);
                                        $referenceLabel = $boardMode === 'unit_cost' ? 'cost' : 'quoted';

                                        // The same quote judged against each project's
                                        // own figure - the per-project comparison.
                                        $projectDeltas = collect($suggestion['project_references'] ?? [])
                                            ->map(function ($reference) use ($boardMode, $quoteEffective) {
                                                $value = $boardMode === 'unit_cost'
                                                    ? ($reference['unit_cost'] ?? null)
                                                    : ($reference['quoted'] ?? null);

                                                if ($value === null || $value <= 0 || $quoteEffective === null) {
                                                    return null;
                                                }

                                                return [
                                                    'label' => $reference['reference'] ?? 'Project',
                                                    'pct' => (((float) $quoteEffective - (float) $value) / (float) $value) * 100,
                                                ];
                                            })
                                            ->filter()
                                            ->values();
                                        $worstPct = $projectDeltas->isEmpty() ? null : (float) $projectDeltas->max('pct');

                                        // General mode: mark the cell of the
                                        // scored suggested supplier.
                                        $isSuggested = $compare === 'general'
                                            && $line !== null
                                            && ($suggestion['winner']['quote']['id'] ?? null) === $line['id'];
                                    @endphp

                                    @if (! $tracked)
                                        <td class="border-b border-gray-100 bg-white px-4 py-4 align-top group-hover:bg-gray-50">
                                            <div class="flex flex-col items-start justify-center">
                                                <p class="text-lg font-light text-gray-300">—</p>
                                                <p class="mt-1 text-[10px] font-medium text-gray-400" title="This supplier did not include the item in its RFQ">Not in this RFQ</p>
                                            </div>
                                        </td>
                                    @elseif (! $hasPrice)
                                        <td data-gap class="border-b border-gray-100 bg-white px-4 py-4 align-top group-hover:bg-gray-50">
                                            <div class="flex flex-col items-start justify-center">
                                                <p class="text-lg font-light text-gray-300">—</p>
                                                <p class="mt-1 text-[10px] font-medium text-gray-400" title="Awaiting this supplier's price">No price</p>
                                            </div>
                                        </td>
                                    @else
                                        <td class="tabular-nums border-b px-4 py-4 align-top {{ $isSuggested ? 'ring-2 ring-inset ring-[#2a7a94]' : '' }} {{ $cellGood ? 'border-green-100 bg-green-50/70 group-hover:bg-green-50' : 'border-gray-100 bg-white group-hover:bg-gray-50' }}">
                                            <div class="flex flex-col">
                                                <div class="flex items-start justify-between gap-2">
                                                    <div>
                                                        <p class="text-[15px] font-bold {{ $cellGood ? 'text-green-800' : 'text-gray-900' }}">
                                                            {{ $peso($line['effective_unit_price']) }}
                                                            <span class="text-[10px] font-semibold {{ $cellGood ? 'text-green-700/70' : 'text-gray-400' }}">/ {{ $effectiveUnit }}</span>
                                                        </p>
                                                        <p class="mt-0.5 text-[10px] text-gray-500">
                                                            {{ $peso($line['unit_price']) }} <span class="text-gray-400">/ {{ $packLabel }}</span>
                                                        </p>
                                                    </div>
                                                    @if ($isSuggested)
                                                        <span class="shrink-0 rounded-full bg-[#2a7a94] px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white">Suggested</span>
                                                    @elseif ($cellGood)
                                                        <span class="shrink-0 rounded-full bg-green-600 px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white">{{ $boardMode === 'supplier' ? 'Best price' : 'Within '.$referenceLabel }}</span>
                                                    @endif
                                                </div>

                                                <p class="mt-1.5 text-[10px] text-gray-500">
                                                    {{ $line['brand'] ?: '—' }}
                                                    <span class="text-gray-300">·</span>
                                                    @if ($line['expiry_label'])
                                                        Exp. {{ $line['expiry_label'] }}
                                                    @else
                                                        No expiry stated
                                                    @endif
                                                    @if ($lineIsBestExpiry)
                                                        <span class="ml-1 inline-flex items-center rounded-full bg-violet-50 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-violet-800 ring-1 ring-violet-200">Best expiry</span>
                                                    @endif
                                                </p>

                                                @if ($boxMismatch)
                                                    <p class="mt-1 text-[10px] font-medium text-amber-700">
                                                        Supplier box of {{ $supplierBox }} · {{ number_format($line['needed_their_boxes']) }} boxes needed
                                                    </p>
                                                @elseif ($line['mixed_box_sizes'])
                                                    <p class="mt-1 text-[10px] font-medium text-amber-700">
                                                        Mixed source packs · {{ number_format($line['needed_their_boxes']) }} boxes needed
                                                    </p>
                                                @endif

                                                <p class="mt-0.5 text-[10px] text-gray-400">
                                                    {{ number_format($line['needed_their_boxes']) }} × {{ $peso($line['unit_price']) }}
                                                    ≈ <span class="font-semibold text-gray-600">{{ $peso($line['effective_total']) }}</span>
                                                </p>

                                                <div class="mt-1 flex items-center justify-between gap-2">
                                                    <div class="min-w-0">
                                                        @if ($boardMode !== 'supplier')
                                                            @if ($referenceDelta === null)
                                                                <p class="text-[10px] font-semibold text-gray-400">No project {{ $referenceLabel }}</p>
                                                            @else
                                                                <p class="text-[10px] font-semibold {{ $worstPct !== null && $worstPct > 10 ? 'text-red-600' : ($referenceDelta <= 0.0001 ? 'text-green-700' : 'text-amber-700') }}">
                                                                    @if ($referenceDelta <= 0.0001)
                                                                        {{ $peso(abs($referenceDelta)) }} below {{ $referenceLabel }}
                                                                    @else
                                                                        +{{ $peso($referenceDelta) }} above {{ $referenceLabel }}
                                                                    @endif
                                                                </p>
                                                                @if ($projectDeltas->isNotEmpty())
                                                                    <p class="mt-0.5 text-[9px] leading-tight text-gray-400">
                                                                        @foreach ($projectDeltas as $delta)
                                                                            {{ $delta['label'] }} {{ $delta['pct'] <= 0 ? '-' : '+' }}{{ number_format(abs($delta['pct']), 0) }}%@if (! $loop->last) · @endif
                                                                        @endforeach
                                                                    </p>
                                                                @endif
                                                            @endif
                                                        @elseif ($lineIsBestPrice)
                                                            <p class="text-[10px] font-semibold text-green-700">Lowest per-{{ $effectiveUnit }} price</p>
                                                        @elseif ($linePremium > 0.004)
                                                            <p class="text-[10px] font-semibold {{ $linePremiumPct > 10 ? 'text-red-600' : 'text-amber-700' }}">
                                                                +{{ $peso($linePremium) }} / {{ $effectiveUnit }} (+{{ number_format($linePremiumPct, 1) }}%)
                                                            </p>
                                                        @else
                                                            <p class="text-[10px] font-semibold text-gray-400">Matches the best price</p>
                                                        @endif
                                                    </div>
                                                    <div class="flex shrink-0 items-center gap-1">
                                                        @if ($lineInCart)
                                                            <span class="inline-flex items-center gap-1 rounded-md bg-green-50 px-2 py-1.5 text-[10px] font-semibold text-green-700 ring-1 ring-green-200">
                                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="m4.5 12.75 6 6 9-13.5"/>
                                                                </svg>
                                                                In cart
                                                            </span>
                                                            <button type="button"
                                                                    data-cart-remove-open
                                                                    data-item-name="{{ $itemName }}"
                                                                    data-supplier="{{ $section['supplier'] }}"
                                                                    data-cart-item-id="{{ $cartLineIdByQuoteItem[$line['id']] ?? '' }}"
                                                                    class="flex h-7 w-7 items-center justify-center rounded-md text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600"
                                                                    title="In your cart from {{ $section['supplier'] }} — click to remove"
                                                                    aria-label="Remove {{ $itemName }} from cart">
                                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 7.5h12m-10.5 0V6A1.5 1.5 0 0 1 9 4.5h6A1.5 1.5 0 0 1 16.5 6v1.5m-9 0v10.5A2.25 2.25 0 0 0 9.75 20.25h4.5A2.25 2.25 0 0 0 16.5 18V7.5M10.5 11.25v5.25m3-5.25v5.25"/>
                                                                </svg>
                                                            </button>
                                                        @elseif (($line['on_po'] ?? false) === true)
                                                            <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-md bg-gray-100 px-2 py-1.5 text-[10px] font-semibold text-gray-400 ring-1 ring-gray-200" title="Already on a purchase order — cannot add">
                                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.25 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25h12A2.25 2.25 0 0 0 20.25 18V9.75m-6-6v6h6m-6-6 6 6"/>
                                                                </svg>
                                                                On PO
                                                            </span>
                                                        @elseif ($remainingPieces <= 0)
                                                            <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-md bg-gray-100 px-2 py-1.5 text-[10px] font-semibold text-gray-400 ring-1 ring-gray-200" title="Fully covered by on-hand stock — nothing to order">
                                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20.25 7.5 12 3.75 3.75 7.5m16.5 0v9L12 20.25m8.25-12.75L12 11.25m0 9-8.25-4.5v-9m8.25 13.5v-9m-8.25-4.5L12 11.25"/>
                                                                </svg>
                                                                Covered
                                                            </span>
                                                        @elseif ($otherSupplierHolds)
                                                            <button type="button"
                                                                    data-swap-open
                                                                    data-item-name="{{ $itemName }}"
                                                                    data-price="{{ $peso($line['unit_price']) }}"
                                                                    data-from-supplier="{{ $otherSupplierName }}"
                                                                    data-to-supplier="{{ $section['supplier'] }}"
                                                                    data-quotation-item-id="{{ $line['id'] }}"
                                                                    class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2.5 py-1.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200 transition-colors hover:bg-amber-100"
                                                                    title="In your cart from {{ $otherSupplierName }} — click to switch to {{ $section['supplier'] }}"
                                                                    aria-label="Switch {{ $itemName }} from {{ $otherSupplierName }} to {{ $section['supplier'] }}">
                                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4.5 3 8.25l4 3.75M3 8.25h13m4 7.5 4 3.75-4 3.75M21 19.5H8"/>
                                                                </svg>
                                                                Swap
                                                            </button>
                                                        @else
                                                            <form method="POST" action="{{ route('po-cart.add') }}">
                                                                @csrf
                                                                <input type="hidden" name="quotation_item_id" value="{{ $line['id'] }}">
                                                                <button type="submit"
                                                                        class="inline-flex items-center gap-1 rounded-md bg-[#2a7a94] px-2.5 py-1.5 text-[10px] font-semibold text-white transition-colors hover:bg-[#236b80]"
                                                                        title="Add {{ $itemName }} at {{ $section['supplier'] }}'s price to your PO cart"
                                                                        aria-label="Add {{ $itemName }} from {{ $section['supplier'] }} to the PO cart">
                                                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4.5v15m7.5-7.5h-15"/>
                                                                    </svg>
                                                                    Add
                                                                </button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>

                    <tfoot>
                        <tr>
                            <td class="sticky bottom-0 left-0 z-30 w-[292px] min-w-[292px] border-r border-t-2 border-gray-200 bg-gray-50 px-5 py-4 align-top">
                                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-500">Supplier totals</p>
                                <p class="mt-1 text-[10px] text-gray-400">Priced lines only</p>
                            </td>
                            @foreach ($sections as $section)
                                <td class="sticky bottom-0 z-20 border-t-2 border-gray-200 bg-gray-50 px-4 py-3.5 align-top">
                                    <p class="text-sm font-bold tabular-nums text-gray-900">{{ $peso($section['total']) }}</p>
                                    <p class="mt-0.5 text-[10px] font-medium {{ $section['priced'] < $section['tracked_count'] ? 'text-amber-700' : 'text-gray-500' }}">
                                        {{ $section['priced'] }} of {{ $section['tracked_count'] }} priced
                                    </p>
                                    @if ($section['priced'] > 0)
                                        <form method="POST" action="{{ route('po-cart.add') }}" class="mt-2">
                                            @csrf
                                            <input type="hidden" name="quotation_id" value="{{ $section['quotation']->id }}">
                                            <button type="submit"
                                                    class="inline-flex w-full items-center justify-center gap-1 rounded-md border border-[#2a7a94] bg-white px-2.5 py-1.5 text-[10px] font-semibold text-[#0e5266] transition-colors hover:bg-teal-50"
                                                    title="Add all priced lines from {{ $section['supplier'] }} to the PO cart at remaining quantities">
                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.25 3h2.25l.6 3M6.75 13.5h10.5l4.5-9H4.8m1.95 9a2.25 2.25 0 1 0 4.5 0m-4.5 0h4.5m6 0a2.25 2.25 0 1 0 4.5 0"/>
                                                </svg>
                                                Add all
                                            </button>
                                        </form>
                                    @else
                                        <span class="mt-2 inline-flex w-full cursor-not-allowed items-center justify-center rounded-md bg-gray-100 px-2.5 py-1.5 text-[10px] font-semibold text-gray-400 ring-1 ring-gray-200" title="Nothing to add yet — this supplier hasn't quoted any priced line">
                                            Nothing to add
                                        </span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        {{-- Suggested basket strip --}}
        <section class="mt-4 flex flex-col gap-3 rounded-xl border border-green-200 bg-gradient-to-r from-green-50 via-emerald-50 to-teal-50 px-5 py-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-green-600 text-white shadow-sm">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="m4.5 12.75 6 6 9-13.5"/>
                    </svg>
                </span>
                <div>
                    @if ($basketItemCount > 0)
                        <p class="text-sm font-bold text-gray-900">Suggested basket: <span class="tabular-nums">{{ $peso($basketTotal) }}</span></p>
                        <p class="mt-0.5 text-[11px] text-gray-600">
                            Buy each item from its suggested supplier. This spans
                            {{ $basketSupplierCount }} supplier{{ $basketSupplierCount === 1 ? '' : 's' }}
                            and covers {{ $basketItemCount }} of {{ $totalItems }} items.
                        </p>
                    @else
                        <p class="text-sm font-bold text-gray-900">No suggested basket yet</p>
                        <p class="mt-0.5 text-[11px] text-gray-600">No priced quotes have been submitted for this prep list.</p>
                    @endif
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end">
                @if ($unpricedSupplierLines > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-2.5 py-1 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">
                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3.75m0 3.75h.008M10.34 3.75l-8.4 14.55A1.5 1.5 0 0 0 3.24 20.6h17.52a1.5 1.5 0 0 0 1.3-2.3L13.66 3.75a1.5 1.5 0 0 0-2.6 0Z"/>
                        </svg>
                        {{ $unpricedSupplierLines }} supplier line{{ $unpricedSupplierLines === 1 ? '' : 's' }} still unpriced
                    </span>
                    <button type="button" data-gaps-toggle aria-pressed="false"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-white/80 px-3 py-1.5 text-[10px] font-semibold text-amber-800 transition-colors hover:bg-amber-50"
                            title="Hide items that already have a price from every supplier">
                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3.75 4.5h16.5M6 9.75h12M9.75 15h4.5M12 20.25h.008"/>
                        </svg>
                        <span data-gaps-label>Show gaps only</span>
                    </button>
                @elseif ($totalTrackedLines > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-2.5 py-1 text-[10px] font-semibold text-green-700 ring-1 ring-green-200">
                        <span class="h-1.5 w-1.5 rounded-full bg-green-600"></span>
                        All tracked lines priced
                    </span>
                @endif
                @if ($unpricedItemCount > 0)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-2.5 py-1 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">
                        {{ $unpricedItemCount }} item{{ $unpricedItemCount === 1 ? '' : 's' }} without a priced quote
                    </span>
                @endif
                @if ($basketItemCount > 0)
                    <form method="POST" action="{{ route('po-cart.bulk-add') }}">
                        @csrf
                        <input type="hidden" name="preplist_id" value="{{ $preplist->id }}">
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-[#0e5266] px-3 py-1.5 text-[10px] font-semibold text-white transition-colors hover:bg-[#0c4757]"
                                title="Add every item at its suggested supplier to the PO cart, skipping what is already in the cart, on a PO, or covered by stock">
                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.25 3h2.25l.6 3M6.75 13.5h10.5l4.5-9H4.8m1.95 9a2.25 2.25 0 1 0 4.5 0m-4.5 0h4.5m6 0a2.25 2.25 0 1 0 4.5 0"/>
                            </svg>
                            Add suggested basket
                        </button>
                    </form>
                @endif
            </div>
        </section>

        {{-- Expiry trade-offs and missing prices --}}
        @if ($panelCount > 0)
            <section class="mt-4 grid gap-4 {{ $panelCount > 1 ? 'xl:grid-cols-2' : '' }}">
                @if ($expiryTradeoffs->isNotEmpty())
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm {{ $panelCount === 1 ? 'xl:col-span-2' : '' }}">
                        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 7.5V12l3 1.5"/>
                                    </svg>
                                </span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700">Expiry trade-offs</h3>
                            </div>
                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-200">
                                {{ $expiryTradeoffs->count() }} item{{ $expiryTradeoffs->count() === 1 ? '' : 's' }}
                            </span>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @foreach ($expiryTradeoffs as $tradeoff)
                                <a href="#item-{{ $tradeoff['preplist_item']->id }}" class="flex items-start justify-between gap-4 px-5 py-3 transition-colors hover:bg-gray-50">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-900">{{ $tradeoff['name'] }}</p>
                                        <p class="mt-0.5 text-[11px] leading-relaxed text-gray-500">{{ $tradeoff['expiry_note'] }}</p>
                                        @if ($tradeoff['winner'])
                                            <p class="mt-0.5 text-[10px] font-medium text-[#0e5266]">
                                                Suggested: {{ $tradeoff['winner']['supplier'] }} · {{ $tradeoff['winner']['rfq_number'] }}
                                            </p>
                                        @endif
                                    </div>
                                    <svg class="mt-1 h-4 w-4 shrink-0 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 12h15m0 0-6-6m6 6-6 6"/>
                                    </svg>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($awaitingPrices->isNotEmpty())
                    <div id="awaiting-prices" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm {{ $panelCount === 1 ? 'xl:col-span-2' : '' }}">
                        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gray-100 text-gray-500">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.25 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25h12A2.25 2.25 0 0 0 20.25 18V9.75m-6-6v6h6m-6-6 6 6"/>
                                    </svg>
                                </span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700">Awaiting prices</h3>
                            </div>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-bold text-gray-600 ring-1 ring-gray-200">
                                {{ $unpricedSupplierLines }} line{{ $unpricedSupplierLines === 1 ? '' : 's' }}
                            </span>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @foreach ($awaitingPrices as $gap)
                                <div class="flex items-start justify-between gap-4 px-5 py-2.5">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-gray-700">
                                            {{ $gap['supplier'] }}
                                            <span class="font-normal text-gray-400">· {{ $gap['rfq_number'] }}</span>
                                        </p>
                                        <p class="mt-0.5 text-[10px] text-gray-500">Missing: {{ implode(', ', $gap['missing']) }}</p>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-semibold tabular-nums text-amber-700">{{ $gap['priced'] }} / {{ $gap['tracked'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>
        @endif
    @endif

    {{-- Print-only sheet: what window.print() sends to the printer (officio landscape). --}}
    @php
        $winnerByItem = collect($suggestions ?? [])->keyBy(fn ($s) => $s['preplist_item']->id);
    @endphp
    <div id="preplistPrintSheet" class="print-sheet" aria-hidden="true">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16pt; border-bottom:2.5pt solid #0e5266; padding-bottom:6pt; margin-bottom:8pt;">
            <div>
                <h1 style="margin:0; font-size:15pt; font-weight:700; color:#0e5266;">Quotation Comparison</h1>
                <p style="margin:2pt 0 0; font-size:9pt; color:#333;">{{ $preplist->name }} · {{ $preplist->reference_no }}</p>
                <p style="margin:1pt 0 0; font-size:8pt; color:#666;">Generated {{ now()->format('F j, Y · g:i A') }} by Purchasing</p>
            </div>
            <div style="text-align:right; font-size:8pt; color:#333;">
                @foreach ($sections as $section)
                    <p style="margin:0 0 1.5pt;"><span style="font-weight:700;">{{ $section['supplier'] }}</span> — {{ $section['rfq_number'] }} ({{ $section['status'] }})</p>
                @endforeach
            </div>
        </div>

        <table style="width:100%; border-collapse:collapse; font-size:8pt;">
            <thead>
                @php
                    $printHead = 'border:1px solid #000; padding:4pt; background:#b8cce4; color:#111; text-align:center; font-size:7pt; font-weight:700; text-transform:uppercase; vertical-align:middle;';
                @endphp
                <tr>
                    <th style="{{ $printHead }}">Item</th>
                    <th style="{{ $printHead }}">Brand</th>
                    <th style="{{ $printHead }}">Project ref.</th>
                    <th style="{{ $printHead }}">Unit cost</th>
                    <th style="{{ $printHead }}">Quoted price</th>
                    <th style="{{ $printHead }}">Unit</th>
                    <th style="{{ $printHead }}">Qty</th>
                    <th style="{{ $printHead }}">Total quantity</th>
                    @foreach ($sections as $section)
                        <th style="{{ $printHead }}">{{ $section['supplier'] }}</th>
                    @endforeach
                    <th style="{{ $printHead }}">Suggested</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $preplistItem)
                    @php
                        $printName = $preplistItem->item?->name ?? 'Item';
                        $printUnit = $preplistItem->displayUnit();
                        $printQuantity = $preplistItem->displayQuantity();
                        $printHighlight = $highlights[$preplistItem->id] ?? ['best_price' => null, 'best_expiry' => null];
                        $printBest = $printHighlight['best_price'];
                        $printBestExpiry = $printHighlight['best_expiry'];
                        $printWinner = $winnerByItem->get($preplistItem->id);
                    @endphp
                    <tr>
                        <td style="border:1px solid #000; padding:4pt; font-weight:600; vertical-align:top;">
                            {{ $printName }}
                        </td>
                        @php
                            $printReferences = $printWinner['project_references'] ?? [];
                            $printProjectCost = $printWinner['project_unit_cost_per_piece'] ?? null;
                            $printProjectQuoted = $printWinner['project_quoted_per_piece'] ?? null;
                            $printCell = 'border:1px solid #000; padding:4pt; vertical-align:top; font-size:7pt;';
                            // A dashed divider makes each compiled project's block
                            // distinct when one item spans several projects.
                            $printDivider = fn (bool $last) => $last
                                ? ''
                                : 'border-bottom:0.5pt dashed #999; margin-bottom:2pt; padding-bottom:2pt;';
                        @endphp
                        <td style="{{ $printCell }}">
                            @forelse ($printReferences as $reference)
                                <div style="{{ $printDivider($loop->last) }}">{{ $reference['brand'] ?: '—' }}</div>
                            @empty
                                <span style="color:#999;">—</span>
                            @endforelse
                        </td>
                        <td style="{{ $printCell }}">
                            @forelse ($printReferences as $reference)
                                <div style="{{ $printDivider($loop->last) }}">{{ $reference['reference'] ?: $reference['title'] }}</div>
                            @empty
                                <span style="color:#999;">—</span>
                            @endforelse
                        </td>
                        <td style="{{ $printCell }} text-align:right;">
                            @forelse ($printReferences as $reference)
                                <div style="{{ $printDivider($loop->last) }}">{{ $reference['unit_cost'] !== null ? $peso($reference['unit_cost']) : '—' }}</div>
                            @empty
                                <span style="color:#999;">—</span>
                            @endforelse
                            @if (count($printReferences) > 1 && $printProjectCost !== null)
                                <div style="margin-top:2pt; padding-top:2pt; border-top:0.5pt solid #666; font-weight:700;">{{ $peso($printProjectCost) }}</div>
                            @endif
                        </td>
                        <td style="{{ $printCell }} text-align:right;">
                            @forelse ($printReferences as $reference)
                                <div style="{{ $printDivider($loop->last) }}">{{ $reference['quoted'] !== null ? $peso($reference['quoted']) : '—' }}</div>
                            @empty
                                <span style="color:#999;">—</span>
                            @endforelse
                            @if (count($printReferences) > 1 && $printProjectQuoted !== null)
                                <div style="margin-top:2pt; padding-top:2pt; border-top:0.5pt solid #666; font-weight:700;">{{ $peso($printProjectQuoted) }}</div>
                            @endif
                        </td>
                        <td style="{{ $printCell }}">{{ $printUnit }}</td>
                        <td style="{{ $printCell }} text-align:right;">
                            @forelse ($printReferences as $reference)
                                <div style="{{ $printDivider($loop->last) }}">{{ number_format($reference['qty']) }}</div>
                            @empty
                                <span style="color:#999;">—</span>
                            @endforelse
                        </td>
                        <td style="{{ $printCell }} text-align:right;">
                            <div style="font-weight:700;">{{ number_format($printQuantity) }}</div>
                            <div style="color:#555;">{{ $printUnit }}</div>
                            @if ($preplistItem->remainingPieces() !== (int) $printQuantity)
                                <div style="color:#555;">{{ number_format($preplistItem->remainingPieces()) }} pcs</div>
                            @endif
                        </td>
                        @foreach ($sections as $section)
                            @php
                                $printLine = $section['lines'][$preplistItem->id] ?? null;
                                $printPrice = $printLine !== null && $printLine['effective_unit_price'] !== null ? (float) $printLine['effective_unit_price'] : null;
                                $printIsBest = $printPrice !== null && $printBest !== null && abs($printPrice - $printBest) < 0.0001;
                                $printIsExpiry = $printLine !== null && $printLine['expiry'] !== null && $printBestExpiry !== null && $printLine['expiry'] === $printBestExpiry;
                                // Supplier quotation details: the pack the price applies to.
                                $printPack = $printLine !== null
                                    ? ($printLine['supplier_box_size'] ?? $printLine['item_box_size'] ?? null)
                                    : null;
                                $printPriceUnit = $printPack ? 'pc' : $printUnit;
                            @endphp
                            <td style="border:1px solid #000; padding:4pt; {{ $printIsBest ? 'font-weight:700;' : '' }}">
                                @if ($printPrice !== null)
                                    {{ $peso($printPrice) }}<span style="font-weight:400; font-size:7pt; color:#555;"> / {{ $printPriceUnit }}</span>{{ $printIsBest ? ' ✔' : '' }}<br>
                                    @if ($printPack)
                                        <span style="font-weight:400; font-size:7pt; color:#555;">Box of {{ $printPack }} · {{ $peso($printLine['unit_price']) }} / box</span><br>
                                    @endif
                                    <span style="font-size:7pt; color:#555; {{ $printIsExpiry ? 'font-weight:700; color:#0e5266;' : '' }}">{{ ($printLine['brand'] ?: '—') }} · Exp. {{ $printLine['expiry_label'] ?? 'n/a' }}{{ $printIsExpiry ? ' ✔' : '' }}</span>
                                @else
                                    <span style="color:#999;">No quote</span>
                                @endif
                            </td>
                        @endforeach
                        <td style="border:1px solid #000; padding:4pt;">
                            @if ($printWinner && $printWinner['winner'])
                                @php
                                    $printWinnerQuote = $printWinner['winner']['quote'];
                                    $printWinnerPack = $printWinnerQuote['supplier_box_size'] ?? $printWinnerQuote['item_box_size'] ?? null;
                                @endphp
                                <span style="font-weight:600;">{{ $printWinner['winner']['supplier'] }}</span><br>
                                @if ($printWinnerPack)
                                    <span style="font-size:7pt; color:#555;">Box of {{ $printWinnerPack }} · {{ $peso($printWinnerQuote['unit_price']) }} / box</span>
                                @else
                                    <span style="font-size:7pt; color:#555;">{{ $peso($printWinnerQuote['unit_price']) }}</span>
                                @endif
                            @else
                                <span style="color:#999;">Awaiting quote</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p style="margin:6pt 0 0; font-size:7pt; color:#666;">✔ = best price (green on screen) or best expiry (violet on screen). Brand and expiry are exactly as the suppliers stated them — verify both before awarding.</p>
    </div>

    {{-- Remove-from-cart confirmation modal --}}
    <div id="cartItemModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="cartItemModalTitle">
        <div id="cartItemModalOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50" data-close-cart-item></div>

        <div data-anim-sheet class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
            <div class="flex items-start gap-3 px-5 py-4">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-teal-50">
                    <svg class="h-5 w-5 text-[#2a7a94]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 3h2l.4 2M7 13h10l4-8H5.4m1.6 10a2 2 0 100 4m8-4a2 2 0 100 4M8 13h8"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 id="cartItemModalTitle" class="text-base font-bold text-gray-900">Item is in your cart</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        <span id="cartItemModalContext" class="font-medium text-gray-700"></span> is in your cart. Remove it, or keep it?
                    </p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                <button type="button" data-close-cart-item
                        class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50">
                    Keep it
                </button>
                <form id="cartItemRemoveForm" method="POST" action="#">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-md bg-[#2a7a94] px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-[#236b80]">
                        Remove
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- Switch-supplier confirmation modal --}}
    <div id="swapSupplierModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="swapSupplierTitle">
        <div data-anim-overlay class="absolute inset-0 bg-gray-900/50" data-close-swap-modal></div>

        <div data-anim-sheet class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
            <div class="flex items-start gap-3 px-5 py-4">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-amber-50">
                    <svg class="h-5 w-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 4L3 8l4 4M3 8h13m4 8l-4-4m4 4l-4 4M21 16H8"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 id="swapSupplierTitle" class="text-base font-bold text-gray-900">Switch supplier?</h3>
                    <p class="mt-1 text-sm text-gray-500"><span id="swapSupplierContext" class="font-medium text-gray-700"></span></p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                <button type="button" data-close-swap-modal
                        class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50">
                    Keep current
                </button>
                <form id="swapSupplierForm" method="POST" action="{{ route('po-cart.add') }}">
                    @csrf
                    <input type="hidden" name="quotation_item_id" id="swapSupplierItemId" value="">
                    <button type="submit" class="rounded-md bg-[#2a7a94] px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-[#236b80]">
                        Switch
                    </button>
                </form>
            </div>
        </div>
    </div>

    <style>
        [data-gaps-toggle][aria-pressed="true"] { background-color: #fef3c7; border-color: #f59e0b; }
        .print-sheet { display: none; }
        @media print {
            /* Officio (8.5 x 13 in), landscape */
            @page { size: 13in 8.5in; margin: 10mm; }
            body * { visibility: hidden; }
            #preplistPrintSheet, #preplistPrintSheet * { visibility: visible; }
            #preplistPrintSheet { display: block !important; position: absolute; inset: 0; background: #fff; }
            #preplistPrintSheet table { page-break-inside: auto; }
            #preplistPrintSheet tr { page-break-inside: avoid; }
            table thead { display: table-header-group; }
            html, body { overflow: visible !important; height: auto !important; background: #fff !important; }
        }
    </style>

    @push('scripts')
    <script>
        document.getElementById('preplistPrintBtn')?.addEventListener('click', function () {
            window.print();
        });
    </script>
    <script>
        (function () {
            var toggle = document.querySelector('[data-gaps-toggle]');
            if (!toggle) {
                return;
            }

            var label = toggle.querySelector('[data-gaps-label]');
            var rows = document.querySelectorAll('tbody tr[data-item-row]');
            var gapCells = document.querySelectorAll('[data-gap]');
            var gapRowCount = Array.prototype.filter.call(rows, function (row) {
                return !!row.querySelector('[data-gap]');
            }).length;
            var active = false;

            function apply() {
                Array.prototype.forEach.call(rows, function (row) {
                    row.classList.toggle('hidden', active && !row.querySelector('[data-gap]'));
                });
                Array.prototype.forEach.call(gapCells, function (cell) {
                    cell.style.outline = active ? '2px solid #fcd34d' : '';
                    cell.style.outlineOffset = active ? '-2px' : '';
                    cell.style.backgroundColor = active ? '#fffbeb' : '';
                });

                toggle.setAttribute('aria-pressed', active ? 'true' : 'false');
                if (label) {
                    label.textContent = active ? 'Showing gaps · ' + gapRowCount : 'Show gaps only';
                }
            }

            toggle.addEventListener('click', function () {
                active = !active;
                apply();
            });
        })();
    </script>
    <script>
        (function () {
            var modal = document.getElementById('cartItemModal');
            if (!modal) {
                return;
            }

            var overlay = document.getElementById('cartItemModalOverlay');
            var context = document.getElementById('cartItemModalContext');
            var closeButtons = modal.querySelectorAll('[data-close-cart-item]');
            var form = document.getElementById('cartItemRemoveForm');
            var triggers = document.querySelectorAll('[data-cart-remove-open]');

            function openModal(trigger) {
                var itemName = trigger.getAttribute('data-item-name') || 'Item';
                var supplier = trigger.getAttribute('data-supplier') || '';
                var cartItemId = trigger.getAttribute('data-cart-item-id');

                context.textContent = itemName + (supplier ? ' from ' + supplier : '');
                if (cartItemId) {
                    form.setAttribute('action', '{{ url('/cart/items') }}/' + cartItemId);
                }

                AppAnims.openModal(modal);
                modal.classList.add('flex');
            }
            function closeModal() {
                AppAnims.closeModal(modal);
            }

            Array.prototype.forEach.call(triggers, function (trigger) {
                trigger.addEventListener('click', function () { openModal(trigger); });
            });
            Array.prototype.forEach.call(closeButtons, function (btn) {
                btn.addEventListener('click', closeModal);
            });
            if (overlay) {
                overlay.addEventListener('click', closeModal);
            }
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });
        })();
    </script>
    <script>
        (function () {
            var modal = document.getElementById('swapSupplierModal');
            if (!modal) {
                return;
            }

            var context = document.getElementById('swapSupplierContext');
            var itemId = document.getElementById('swapSupplierItemId');
            var closeButtons = modal.querySelectorAll('[data-close-swap-modal]');
            var triggers = document.querySelectorAll('[data-swap-open]');

            function openModal(trigger) {
                var itemName = trigger.getAttribute('data-item-name') || 'Item';
                var from = trigger.getAttribute('data-from-supplier') || 'the other supplier';
                var to = trigger.getAttribute('data-to-supplier') || 'this supplier';
                var price = trigger.getAttribute('data-price') || '';

                context.textContent = itemName + ' is in your cart from ' + from
                    + '. Switch to ' + to + (price ? ' at ' + price : '') + '?';
                if (itemId) {
                    itemId.value = trigger.getAttribute('data-quotation-item-id') || '';
                }

                AppAnims.openModal(modal);
                modal.classList.add('flex');
            }
            function closeModal() {
                AppAnims.closeModal(modal);
            }

            Array.prototype.forEach.call(triggers, function (trigger) {
                trigger.addEventListener('click', function () { openModal(trigger); });
            });
            Array.prototype.forEach.call(closeButtons, function (btn) {
                btn.addEventListener('click', closeModal);
            });
            var overlay = modal.querySelector('.absolute');
            if (overlay) {
                overlay.addEventListener('click', closeModal);
            }
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });
        })();
    </script>
    @endpush

@endsection
