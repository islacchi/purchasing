@extends('layouts.app')

@section('page-title', 'PURCHASE ORDER')
@section('title', 'Purchase Order - Purchasing')

@section('header-actions')
@endsection

@section('content')
    <style>
        /* Keep the table scrolling inside its card only on very narrow
           windows; otherwise it fits the 100% zoom width. */
        #mainContent { min-width: 0; }

        /* Sticky cells create their own stacking context. Lift the whole cell
           while its menu is open so the dropdown paints above the sticky
           action cells of the rows below it. */
        td.po-menu-open { z-index: 40; }

        /* The table sits in an overflow-x-auto box (which is also a vertical
           scroll container), so an absolutely positioned dropdown is clipped
           near the last rows. While a menu is open it is anchored to the
           viewport instead, which keeps it whole and stops the scroll box
           from growing a scrollbar. */
        [data-po-menu].po-menu-floating {
            position: fixed;
            right: auto;
            bottom: auto;
            margin: 0;
        }
    </style>

    @php
        // Server-side filtered list (see PurchaseOrderController@index); statuses are canonical (see PurchaseOrder::statusLabel).
        $statusStyles = [
            'Draft' => 'bg-gray-100 text-gray-600',
            'Sent to supplier' => 'bg-blue-100 text-blue-700',
            'Partially received' => 'bg-amber-100 text-amber-700',
            'Completed' => 'bg-green-100 text-green-700',
            'Cancelled' => 'bg-red-100 text-red-700',
        ];

        $peso = function ($amount) {
            return '₱' . number_format($amount, 2);
        };
    @endphp

    <div class="pb-24">

        {{-- Page heading --}}
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <p class="text-xs text-gray-500">
                Orders generated from awarded supplier quotations and direct local purchases.
            </p>
   
        </div>

        {{-- Search and filter bar --}}
        @php $poActiveFilters = collect([$supplier, $status])->filter()->count(); @endphp
        <div class="mb-6 flex flex-wrap items-center gap-4">
            <form method="GET" action="{{ route('purchase-order') }}" id="poSearchForm" class="flex max-w-xl w-full items-center gap-2">
                <input type="hidden" name="supplier" value="{{ $supplier }}">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                <div class="relative min-w-0 flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                        </svg>
                    </span>
                    <input type="text" name="q" id="poSearch" value="{{ $search }}" placeholder="Search PO number, supplier, prep list…"
                           class="w-full pl-10 pr-4 py-2 rounded-lg bg-white text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-teal-300 border border-gray-200">
                </div>
            </form>

            {{-- Filter dropdown: supplier · status · page size --}}
            <div id="poFilterWrap" class="relative">
                <button type="button" id="poFilterBtn" aria-haspopup="true" aria-expanded="false" aria-controls="poFilterMenu"
                        class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                    <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 4h18M6 9h12M10 14h4"/>
                    </svg>
                    <span>Filter</span>
                    @if ($poActiveFilters > 0)
                        <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#2a7a94] px-1 text-[10px] font-bold text-white">{{ $poActiveFilters }}</span>
                    @endif
                    <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m19 9-7 7-7-7"/>
                    </svg>
                </button>

                <div id="poFilterMenu" data-anim-drop role="group" aria-labelledby="poFilterBtn" aria-hidden="true"
                     class="hidden absolute left-0 top-full mt-2 z-30 w-64 rounded-lg border border-gray-200 bg-white py-2 shadow-lg">
                    <form method="GET" action="{{ route('purchase-order') }}" id="poFilterForm" class="space-y-2 px-2">
                        <input type="hidden" name="q" value="{{ $search }}">

                        <div>
                            <label for="poSupplier" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Supplier</label>
                            <select name="supplier" id="poSupplier" aria-label="Filter by supplier" onchange="this.form.requestSubmit()"
                                    class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                <option value="">All suppliers</option>
                                @foreach ($supplierOptions as $option)
                                    <option value="{{ $option->id }}" @selected($supplier === (string) $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="poStatus" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Status</label>
                            <select name="status" id="poStatus" aria-label="Filter by status" onchange="this.form.requestSubmit()"
                                    class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                <option value="">All statuses</option>
                                @foreach ($statusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="poPerPage" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Items per page</label>
                            <select name="per_page" id="poPerPage" aria-label="Purchase orders per page" onchange="this.form.requestSubmit()"
                                    class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                @foreach (\App\Support\Pagination::options() as $value => $label)
                                    <option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} / page</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($poActiveFilters > 0)
                            <a href="{{ route('purchase-order', array_filter(['q' => $search !== '' ? $search : null, 'per_page' => $perPage])) }}"
                               class="mt-1 flex items-center justify-center rounded-md border border-gray-200 px-2 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                Clear filters
                            </a>
                        @endif
                    </form>
                </div>
            </div>
        </div>

        {{-- Success messages are rendered once, globally, by layouts.app (partials.flash-success). --}}

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Purchase order tracker --}}
        <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-3 py-4">
                <div>
                    <h2 class="text-sm font-bold uppercase tracking-wider text-gray-700">Purchase orders</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Track issued, partially received, and completed orders.</p>
                </div>
                <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">
                    {{ $purchaseOrders->total() }} total
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-[#0e5266]">
                        <tr class="text-left text-xs font-semibold uppercase tracking-wider text-white">
                            <th scope="col" class="whitespace-nowrap px-3 py-3">PO number</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3">Supplier</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3">Prep list</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3 text-center">Items</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3 text-right">Total</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3">Status</th>
                            <th scope="col" class="whitespace-nowrap px-3 py-3">Date issued</th>
                            <th scope="col" class="sticky right-0 z-20 bg-[#0e5266] px-3 py-3 text-center">
                                Action
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($purchaseOrders as $po)
                            <tr class="group cursor-pointer transition-colors odd:bg-white even:bg-[#f2f7f8] hover:bg-[#e4edf0]"
                                data-href="{{ route('purchase-order.show', ['purchaseOrder' => $po['id']]) }}">
                                <td class="whitespace-nowrap px-3 py-4">
                                    <p class="font-semibold text-gray-900">{{ $po['number'] }}</p>
                                    @if ($po['local'])
                                        <p class="mt-0.5 text-xs font-semibold text-amber-700">Local purchase</p>
                                    @else
                                        <p class="mt-0.5 text-xs text-gray-500">from quotation {{ $po['rfq_number'] ?? '—' }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-4 text-gray-700">
                                    {{ $po['supplier'] }}
                                </td>
                                <td class="px-3 py-4 text-gray-700">
                                    {{ $po['prep_list'] ?? '—' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-center text-gray-700">
                                    {{ $po['items'] }}
                                </td>
                                <td class="break-words px-3 py-4 text-right font-semibold text-gray-900">
                                    {{ $po['pricing_tbd'] ? '—' : $peso($po['total']) }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-4">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyles[$po['status']] ?? 'bg-gray-100 text-gray-600' }}">
                                        {{ $po['status'] }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-gray-500">
                                    {{ $po['issued'] ?? 'Not issued' }}
                                </td>
                                <td class="sticky right-0 z-10 bg-inherit px-3 py-4 text-center">
                                    <div class="relative inline-block text-left">
                                        <button type="button"
                                                data-po-menu-toggle
                                                aria-haspopup="true"
                                                aria-expanded="false"
                                                aria-label="Open actions for {{ $po['number'] }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-400 transition-colors hover:bg-gray-100 hover:text-[#2a7a94] focus:outline-none focus:ring-2 focus:ring-[#2a7a94]/30">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                <circle cx="12" cy="5" r="1.8"/>
                                                <circle cx="12" cy="12" r="1.8"/>
                                                <circle cx="12" cy="19" r="1.8"/>
                                            </svg>
                                        </button>

                                        <div data-po-menu data-anim-drop
                                             class="hidden absolute right-0 top-full mt-2 w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg z-30">
                                            <a href="{{ route('purchase-order.show', ['purchaseOrder' => $po['id']]) }}"
                                               role="menuitem"
                                               class="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                                </svg>
                                                View purchase order
                                            </a>

                                            {{-- Generate and download the printable PO document. --}}
                                            <a href="{{ route('purchase-order.pdf', ['purchaseOrder' => $po['id']]) }}"
                                               role="menuitem"
                                               class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">
                                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659"/>
                                                </svg>
                                                Download PDF
                                            </a>

                                            {{-- The PO workbook (Excel) for offline use. --}}
                                            <a href="{{ route('purchase-order.workbook', ['purchaseOrder' => $po['id']]) }}"
                                               role="menuitem"
                                               class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">
                                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/>
                                                </svg>
                                                Download Excel
                                            </a>

                                            @if ($po['cancellable'])
                                                <form method="POST" action="{{ route('purchase-order.cancel', ['purchaseOrder' => $po['id']]) }}">
                                                    @csrf
                                                    <button type="button" role="menuitem"
                                                            data-po-cancel
                                                            data-po-number="{{ $po['number'] }}"
                                                            class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50">
                                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                                                        </svg>
                                                        Cancel order
                                                    </button>
                                                </form>
                                            @endif

                                            @if ($po['deletable'] && auth()->user()?->isAdministrator())
                                                <form method="POST" action="{{ route('purchase-order.destroy', ['purchaseOrder' => $po['id']]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="button" role="menuitem"
                                                            data-po-delete
                                                            data-po-number="{{ $po['number'] }}"
                                                            class="flex w-full items-center gap-2 border-t border-gray-100 px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50">
                                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0 1 16.138 21H7.862a2 2 0 0 1-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/>
                                                        </svg>
                                                        Delete order
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-sm text-gray-500">
                                    @if ($search !== '' || $supplier !== '' || $status !== '')
                                        No purchase orders match the current filters. Try clearing the search or choosing another status.
                                    @else
                                        No purchase orders yet. Purchase orders are created from a supplier quotation — click "Add to cart" on the quotation, then "Checkout" on the PO Cart.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($purchaseOrders->hasPages())
                <div class="border-t border-gray-200 px-3 py-3">
                    {{ $purchaseOrders->links() }}
                </div>
            @endif
        </div>

        {{-- Cancel order confirmation modal --}}
        <div id="poCancelModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="poCancelTitle">
            <div id="poCancelOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50"></div>

            <form id="poCancelForm" data-anim-sheet method="POST" class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
                @csrf
                <div class="flex items-start gap-3 px-5 py-4">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                        <svg class="h-5 w-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h3 id="poCancelTitle" class="text-base font-bold text-gray-900">Cancel purchase order?</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            <span id="poCancelNumber" class="font-medium text-gray-700"></span>
                            will be cancelled. The supplier should be informed as well.
                        </p>
                        <label for="poCancelReason" class="mt-3 block text-xs font-medium text-gray-600">Reason (optional)</label>
                        <input type="text" id="poCancelReason" name="reason" maxlength="255"
                               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 placeholder-gray-400 focus:border-red-400 focus:outline-none focus:ring-2 focus:ring-red-100"
                               placeholder="e.g. quantities were renegotiated">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                    <button type="button" id="poCancelDismiss"
                            class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                        Keep order
                    </button>
                    <button type="submit"
                            class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 transition-colors cursor-pointer">
                        Cancel order
                    </button>
                </div>
            </form>
        </div>

        {{-- Delete order confirmation modal --}}
        <div id="poDeleteModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="poDeleteTitle">
            <div id="poDeleteOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50"></div>

            <form id="poDeleteForm" data-anim-sheet method="POST" class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
                @csrf
                @method('DELETE')
                <div class="flex items-start gap-3 px-5 py-4">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                        <svg class="h-5 w-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0 1 16.138 21H7.862a2 2 0 0 1-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h3 id="poDeleteTitle" class="text-base font-bold text-gray-900">Delete purchase order?</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            <span id="poDeleteNumber" class="font-medium text-gray-700"></span>
                            will be permanently deleted along with its lines and allocations. This action cannot be undone.
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                    <button type="button" id="poDeleteDismiss"
                            class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                        Keep order
                    </button>
                    <button type="submit"
                            class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 transition-colors cursor-pointer">
                        Delete
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            // --- Three-dot action menus ---
            const triggers = Array.from(document.querySelectorAll('[data-po-menu-toggle]'));
            const MENU_GAP = 8;      // space between the button and the menu
            const VIEW_MARGIN = 8;   // keep the menu this far from the viewport edge

            function closeMenus(fast) {
                triggers.forEach(function (trigger) {
                    const menu = trigger.parentElement.querySelector('[data-po-menu]');
                    if (!menu) return;
                    AppAnims.closeDrop(menu, function () {
                        menu.classList.remove('po-menu-floating');
                        menu.style.top = '';
                        menu.style.left = '';
                        trigger.setAttribute('aria-expanded', 'false');
                        const td = trigger.closest('td');
                        if (td) td.classList.remove('po-menu-open');
                    }, fast !== false);
                });
            }

            function openMenu(trigger, menu) {
                // Show it first so its real height can be measured.
                AppAnims.openDrop(menu);
                menu.classList.add('po-menu-floating');

                const triggerRect = trigger.getBoundingClientRect();
                const menuWidth = menu.offsetWidth;
                const menuHeight = menu.offsetHeight;

                // Prefer opening below the button. Flip above only when the
                // menu would run off the bottom and there is more room up top.
                const spaceBelow = window.innerHeight - triggerRect.bottom - MENU_GAP - VIEW_MARGIN;
                const spaceAbove = triggerRect.top - MENU_GAP - VIEW_MARGIN;
                const opensUp = menuHeight > spaceBelow && spaceAbove > spaceBelow;

                let top = opensUp
                    ? triggerRect.top - menuHeight - MENU_GAP
                    : triggerRect.bottom + MENU_GAP;

                // Keep the whole menu inside the viewport.
                top = Math.max(VIEW_MARGIN, Math.min(top, window.innerHeight - menuHeight - VIEW_MARGIN));

                // Align its right edge with the button, then clamp horizontally.
                let left = triggerRect.right - menuWidth;
                left = Math.max(VIEW_MARGIN, Math.min(left, window.innerWidth - menuWidth - VIEW_MARGIN));

                menu.style.top = top + 'px';
                menu.style.left = left + 'px';

                trigger.setAttribute('aria-expanded', 'true');
                const td = trigger.closest('td');
                if (td) td.classList.add('po-menu-open');
            }

            triggers.forEach(function (trigger) {
                trigger.addEventListener('click', function (event) {
                    event.stopPropagation();

                    const menu = trigger.parentElement.querySelector('[data-po-menu]');
                    const isOpen = menu && !menu.classList.contains('hidden') && menu.dataset.animClosing !== '1';

                    closeMenus(true);

                    if (!isOpen) {
                        openMenu(trigger, menu);
                    }
                });
            });

            document.addEventListener('click', function (event) {
                if (!event.target.closest('[data-po-menu]') && !event.target.closest('[data-po-menu-toggle]')) {
                    closeMenus(true);
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeMenus(true);
                }
            });

            // The menu is anchored to the viewport while open, so close it
            // rather than let it drift away from its row.
            window.addEventListener('scroll', function () { closeMenus(true); }, true);
            window.addEventListener('resize', function () { closeMenus(true); });

            // --- Row navigation ---
            document.querySelectorAll('tr[data-href]').forEach(function (row) {
                row.addEventListener('click', function (event) {
                    if (event.target.closest('[data-po-menu-toggle]') || event.target.closest('[data-po-menu]')) {
                        return;
                    }
                    window.location.href = row.dataset.href;
                });
            });

            // --- Filters (GET forms; server-side search, debounced) ---
            const searchForm = document.getElementById('poSearchForm');
            const searchInput = document.getElementById('poSearch');
            let poSearchTimer = null;

            searchInput.addEventListener('input', function () {
                if (poSearchTimer) {
                    clearTimeout(poSearchTimer);
                }
                poSearchTimer = setTimeout(function () {
                    searchForm.requestSubmit();
                }, 300);
            });

            // Filter dropdown: same open/close pattern as the other modules.
            const filterWrap = document.getElementById('poFilterWrap');
            const filterBtn = document.getElementById('poFilterBtn');
            const filterMenu = document.getElementById('poFilterMenu');

            function closeFilterMenu(fast) {
                AppAnims.closeDrop(filterMenu, function () {
                    filterBtn.setAttribute('aria-expanded', 'false');
                    filterMenu.setAttribute('aria-hidden', 'true');
                }, fast !== false);
            }

            if (filterWrap && filterBtn && filterMenu) {
                filterBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const isHidden = filterMenu.classList.contains('hidden') || filterMenu.dataset.animClosing === '1';
                    if (isHidden) {
                        AppAnims.openDrop(filterMenu);
                        filterBtn.setAttribute('aria-expanded', 'true');
                        filterMenu.setAttribute('aria-hidden', 'false');
                    } else {
                        closeFilterMenu(false);
                    }
                });

                document.addEventListener('click', function (e) {
                    if (!filterWrap.contains(e.target)) closeFilterMenu(true);
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') closeFilterMenu(true);
                });
            }

            // --- Cancel order modal ---
            const cancelModal = document.getElementById('poCancelModal');
            const cancelForm = document.getElementById('poCancelForm');
            const cancelNumber = document.getElementById('poCancelNumber');
            const cancelOverlay = document.getElementById('poCancelOverlay');
            const cancelDismiss = document.getElementById('poCancelDismiss');

            function closeCancelModal() {
                AppAnims.closeModal(cancelModal);
            }

            Array.prototype.forEach.call(document.querySelectorAll('[data-po-cancel]'), function (btn) {
                btn.addEventListener('click', function () {
                    cancelForm.action = btn.closest('form').action;
                    cancelNumber.textContent = btn.getAttribute('data-po-number') || 'This purchase order';
                    AppAnims.openModal(cancelModal);
                    if (closeMenus) closeMenus();
                });
            });

            if (cancelOverlay) cancelOverlay.addEventListener('click', closeCancelModal);
            if (cancelDismiss) cancelDismiss.addEventListener('click', closeCancelModal);

            // --- Delete order modal ---
            const deleteModal = document.getElementById('poDeleteModal');
            const deleteForm = document.getElementById('poDeleteForm');
            const deleteNumber = document.getElementById('poDeleteNumber');
            const deleteOverlay = document.getElementById('poDeleteOverlay');
            const deleteDismiss = document.getElementById('poDeleteDismiss');

            function closeDeleteModal() {
                AppAnims.closeModal(deleteModal);
            }

            Array.prototype.forEach.call(document.querySelectorAll('[data-po-delete]'), function (btn) {
                btn.addEventListener('click', function () {
                    deleteForm.action = btn.closest('form').action;
                    deleteNumber.textContent = btn.getAttribute('data-po-number') || 'This purchase order';
                    AppAnims.openModal(deleteModal);
                    closeMenus();
                });
            });

            if (deleteOverlay) deleteOverlay.addEventListener('click', closeDeleteModal);
            if (deleteDismiss) deleteDismiss.addEventListener('click', closeDeleteModal);

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeCancelModal();
                    closeDeleteModal();
                }
            });
        })();
    </script>
@endsection


