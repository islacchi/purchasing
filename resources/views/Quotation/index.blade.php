@extends('layouts.app')

@section('page-title', 'QUOTATION')
@section('title', 'Quotation - Purchasing')

@section('header-actions')
@endsection

@section('content')
    <div class="flex h-full min-h-0 flex-col">
        {{-- Search and filter bar --}}
        <div class="mb-6 flex shrink-0 items-center justify-between gap-4">
            <div class="flex items-center gap-4 flex-1">
                <form method="GET" action="{{ route('quotation') }}" class="flex max-w-xl w-full items-center gap-2">
                    <div class="relative min-w-0 flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                            </svg>
                        </span>
                        <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Search by supplier / prep list name / RFQ number..."
                               class="w-full pl-10 pr-4 py-2 rounded-lg bg-white text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-teal-300 border border-gray-200">
                    </div>
                </form>

                {{-- Filter dropdown: supplier · created by · quotation status · page size --}}
                <div id="quotationFilterWrap" class="relative">
                    <button type="button" id="quotationFilterBtn" aria-haspopup="true" aria-expanded="false" aria-controls="quotationFilterMenu"
                            class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                        <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 4h18M6 9h12M10 14h4"/>
                        </svg>
                        <span>Filter</span>
                        @if ($activeFilters > 0)
                            <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#2a7a94] px-1 text-[10px] font-bold text-white">{{ $activeFilters }}</span>
                        @endif
                        <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m19 9-7 7-7-7"/>
                        </svg>
                    </button>

                    <div id="quotationFilterMenu" data-anim-drop role="group" aria-labelledby="quotationFilterBtn" aria-hidden="true"
                         class="hidden absolute left-0 top-full mt-2 z-30 w-64 rounded-lg border border-gray-200 bg-white py-2 shadow-lg">
                        <form method="GET" action="{{ route('quotation') }}" id="quotationFilterForm" class="space-y-2 px-2">
                            <input type="hidden" name="q" value="{{ $search ?? '' }}">

                            <div>
                                <label for="quotationSupplier" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Supplier</label>
                                <select id="quotationSupplier" name="supplier" aria-label="Filter by supplier" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All suppliers</option>
                                    @foreach ($suppliers as $option)
                                        <option value="{{ $option->id }}" @selected((int) $supplier === $option->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="quotationCreatedBy" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Created by</label>
                                <select id="quotationCreatedBy" name="created_by" aria-label="Filter by creator" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All users</option>
                                    @foreach ($developers as $option)
                                        <option value="{{ $option->id }}" @selected((int) $createdBy === $option->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="quotationStatus" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Quotation status</label>
                                <select id="quotationStatus" name="status" aria-label="Filter by quotation status" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All statuses</option>
                                    <option value="quoted" @selected($status === 'quoted')>Quoted</option>
                                    <option value="pending" @selected($status === 'pending')>Awaiting quote</option>
                                </select>
                            </div>

                            <div>
                                <label for="quotationPerPage" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Items per page</label>
                                <select id="quotationPerPage" name="per_page" aria-label="Prep list groups per page" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    @foreach (\App\Support\Pagination::options() as $value => $label)
                                        <option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} / page</option>
                                    @endforeach
                                </select>
                            </div>

                            @if ($activeFilters > 0)
                                <a href="{{ route('quotation', array_filter(['q' => ($search ?? '') !== '' ? $search : null, 'per_page' => $perPage])) }}"
                                   class="mt-1 flex items-center justify-center rounded-md border border-gray-200 px-2 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                    Clear filters
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Success messages are rendered once, globally, by layouts.app (partials.flash-success). --}}

        @if ($errors->any())
            <div class="mb-4 shrink-0 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Quotation tracker --}}
        <div class="flex flex-1 min-h-0 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="min-h-0 min-w-0 flex-1 overflow-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="sticky top-0 z-20 bg-[#0e5266]">
                        <tr class="text-left text-xs font-semibold uppercase tracking-wider text-white">
                            <th scope="col" class="whitespace-nowrap px-6 py-3">RFQ</th>
                            <th scope="col" class="whitespace-nowrap px-6 py-3 expandable-col">Items quoted</th>
                            <th scope="col" class="whitespace-nowrap px-6 py-3 expandable-col">Status</th>
                            <th scope="col" class="sticky right-0 z-20 bg-[#0e5266] px-6 py-3 text-center expandable-col">
                                Action
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        {{-- Group the RFQ tracker by prep list so quotations sent to
                             different suppliers for the same batch stay together. --}}
                        @forelse ($preplistGroups as $preplistGroup)
                            {{-- Group header: the row that contains the prep list. Clicking it
                                 expands/collapses the quotation rows underneath. --}}
                            {{-- Group header (the bundle / "mother"): teal-tinted row with a #2a7a94
                                 accent and a #0e5266 "Bundled" pill, matching the system theme.
                                 Children stay white. --}}
                            <tr class="cursor-pointer select-none" data-group-toggle data-group-id="{{ $preplistGroup['preplist_id'] }}">
                                <td colspan="1" class="bg-[#edf3f4] px-6 py-3 transition-colors hover:bg-[#dfe9eb]">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex min-w-0 items-center gap-3 border-l-[3px] border-[#2a7a94] pl-3">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <a href="{{ route('quotation.show-preplist', ['preplist' => $preplistGroup['preplist_id']]) }}" class="text-sm font-bold text-gray-900 hover:text-[#2a7a94] hover:underline">{{ $preplistGroup['name'] }}</a>
                                                    <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#0e5266] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white"
                                                          title="Bundled — contains {{ count($preplistGroup['quotations']) }} child quotation{{ count($preplistGroup['quotations']) === 1 ? '' : 's' }}">
                                                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l9 5-9 5-9-5 9-5z"/>
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 13l9 5 9-5"/>
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 17.5l9 5 9-5"/>
                                                        </svg>
                                                        Bundled · {{ count($preplistGroup['quotations']) }}
                                                    </span>
                                                </div>
                                                <p class="mt-0.5 text-xs text-gray-500">{{ $preplistGroup['ref'] }}</p>
                                            </div>
                                        </div>
                                        <svg class="preplist-group-chevron h-4 w-4 flex-shrink-0 text-[#2a7a94] transition-transform duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 18l6-6-6-6"/>
                                        </svg>
                                    </div>
                                </td>
                            </tr>

                            @foreach ($preplistGroup['quotations'] as $quotation)
                            @php
                                $isFullyQuoted = $quotation['total'] > 0 && $quotation['quoted'] >= $quotation['total'];
                                $isPartiallyQuoted = $quotation['quoted'] > 0 && ! $isFullyQuoted;

                                $fractionColor = $isFullyQuoted
                                    ? 'text-green-600'
                                    : ($isPartiallyQuoted ? 'text-amber-500' : 'text-gray-400');
                            @endphp
                            <tr class="group cursor-pointer transition-colors bg-white hover:bg-[#e4edf0]"
                                data-href="{{ route('quotation.show', ['quotation' => $quotation['id']]) }}"
                                data-quotation-group="{{ $quotation['preplist_id'] }}">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-gray-900">{{ $quotation['supplier'] }}</p>
                                    <p class="mt-0.5 text-xs text-gray-500">{{ $quotation['rfq_number'] }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 expandable-col">
                                    <span class="font-bold {{ $fractionColor }}">
                                        {{ $quotation['quoted'] }} / {{ $quotation['total'] }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 expandable-col">
                                    @if ($quotation['status'] === 'Quoted')
                                        <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-medium text-blue-700">
                                            {{ $quotation['status'] }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">
                                            {{ $quotation['status'] }}
                                        </span>
                                    @endif
                                </td>
                                <td class="sticky right-0 z-10 bg-inherit px-6 py-4 text-center expandable-col">
                                    <div class="relative inline-block text-left">
                                        <button type="button"
                                                data-quotation-menu-toggle
                                                aria-haspopup="true"
                                                aria-expanded="false"
                                                aria-label="Open actions for {{ $quotation['supplier'] }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-400 transition-colors hover:bg-gray-100 hover:text-[#2a7a94] focus:outline-none focus:ring-2 focus:ring-[#2a7a94]/30">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                <circle cx="12" cy="5" r="1.8"/>
                                                <circle cx="12" cy="12" r="1.8"/>
                                                <circle cx="12" cy="19" r="1.8"/>
                                            </svg>
                                        </button>

                                        {{--
                                            The menu is positioned with `fixed` coordinates in JS.
                                            It lives inside an `overflow-x-auto` table wrapper, so an
                                            absolutely positioned menu would be clipped (which cut off the
                                            Delete item on rows whose menu opened upward).
                                        --}}
                                        <div data-quotation-menu data-anim-drop
                                             role="menu"
                                             class="fixed z-50 hidden w-44 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
                                            @if ($quotation['status'] === 'Awaiting quote' || $quotation['orphaned'])
                                            <form method="POST" action="{{ route('quotation.destroy', ['quotation' => $quotation['id']]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" data-quotation-delete
                                                        data-quotation-supplier="{{ $quotation['supplier'] }}"
                                                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-red-600 transition-colors hover:bg-red-50"
                                                        role="menuitem">
                                                    <svg class="h-4 w-4 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/>
                                                    </svg>
                                                    Delete
                                                </button>
                                            </form>
                                            @endif

                                            <a href="{{ route('quotation.show', ['quotation' => $quotation['id']]) }}" role="menuitem"
                                               class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 transition-colors hover:bg-gray-50">
                                                <svg class="h-4 w-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                                </svg>
                                                View
                                            </a>
                                           
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center text-sm text-gray-500">
                                    {{ $filtersActive
                                        ? 'No quotations match the current filters. Try clearing one or more filters.'
                                        : 'No quotations yet. Quotations are created when you generate the RFQ files from a prep list.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($groups->hasPages())
                <div class="shrink-0 border-t border-gray-200 px-6 py-3">
                    {{ $groups->links() }}
                </div>
            @endif
        </div>
    </div>

        @push('scripts')
        <script>
            (function () {
                // Guard against double execution if the layout ever renders @stack('scripts') itself.
                if (window.__quotationMenusBound) return;
                window.__quotationMenusBound = true;

                // Filter dropdown: open/close, Escape and click-outside to close.
                var filterWrap = document.getElementById('quotationFilterWrap');
                var filterBtn = document.getElementById('quotationFilterBtn');
                var filterMenu = document.getElementById('quotationFilterMenu');

                function closeFilterMenu(fast) {
                    AppAnims.closeDrop(filterMenu, function () {
                        filterBtn.setAttribute('aria-expanded', 'false');
                        filterMenu.setAttribute('aria-hidden', 'true');
                    }, fast !== false);
                }

                if (filterWrap && filterBtn && filterMenu) {
                    filterBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        var isHidden = filterMenu.classList.contains('hidden') || filterMenu.dataset.animClosing === '1';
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

                var toggles = document.querySelectorAll('[data-quotation-menu-toggle]');
                var openToggle = null;
                var openMenu = null;

                function closeMenu(fast) {
                    if (!openMenu) return;

                    var menu = openMenu;
                    var toggle = openToggle;
                    // Capture refs before cleanup; cleanup runs after exit (or sync for fast).
                    AppAnims.closeDrop(menu, function () {
                        toggle.setAttribute('aria-expanded', 'false');
                        menu.style.top = '';
                        menu.style.bottom = '';
                        menu.style.left = '';
                        menu.style.right = '';
                        var cell = toggle.closest('td');
                        if (cell) cell.style.zIndex = '';
                        if (openMenu === menu) {
                            openToggle = null;
                            openMenu = null;
                        }
                    }, fast !== false);
                    // Bookkeeping clears immediately so a new open can proceed; the
                    // cleanup above is defensive for coords/aria/z-index.
                    openToggle = null;
                    openMenu = null;
                }

                /**
                 * Place the menu just below the toggle, right-aligned to it.
                 * A fixed position escapes the table's horizontal scroll
                 * container, which would otherwise clip the menu.
                 * If there is no room below, flip it above the toggle.
                 */
                function positionMenu(toggle, menu) {
                    var rect = toggle.getBoundingClientRect();
                    var menuRect = menu.getBoundingClientRect();
                    var gap = 8;
                    var spaceBelow = window.innerHeight - rect.bottom;
                    var openUp = spaceBelow < menuRect.height + gap + 8 && rect.top > menuRect.height + gap;

                    menu.style.position = 'fixed';
                    menu.style.right = (window.innerWidth - rect.right) + 'px';
                    menu.style.left = 'auto';

                    if (openUp) {
                        menu.style.top = 'auto';
                        menu.style.bottom = (window.innerHeight - rect.top + gap) + 'px';
                    } else {
                        menu.style.bottom = 'auto';
                        menu.style.top = (rect.bottom + gap) + 'px';
                    }
                }

                // Exposed so the delete-modal script can collapse the open menu
                // without duplicating the toggle/menu bookkeeping.
                window.__quotationCloseMenu = closeMenu;

                Array.prototype.forEach.call(toggles, function (toggle) {
                    toggle.addEventListener('click', function (event) {
                        event.stopPropagation();

                        var menu = toggle.parentElement.querySelector('[data-quotation-menu]');
                        var wasOpen = openMenu === menu && menu.dataset.animClosing !== '1';

                        closeMenu(true);
                        if (wasOpen) return;

                        openToggle = toggle;
                        openMenu = menu;

                        AppAnims.openDrop(menu);
                        toggle.setAttribute('aria-expanded', 'true');

                        positionMenu(toggle, menu);

                        // The action cell is sticky and therefore its own stacking context.
                        // Raise it so the open menu paints above the rows below it.
                        var cell = toggle.closest('td');
                        if (cell) cell.style.zIndex = '30';
                    });
                });

                // Prep-list group toggle: clicking a prep list's group row expands
                // or collapses its quotation rows underneath with a smooth fade + slide.
                var quotationGroups = {};

                function quotationRows(groupId) {
                    return document.querySelectorAll('tr[data-quotation-group="' + groupId + '"]');
                }

                /**
                 * The Items quoted / Status / Action columns are only meaningful once
                 * at least one group is expanded, so hide them while everything is
                 * collapsed and reveal them on the first expansion.
                 */
                function refreshExpandableColumns() {
                    var anyOpen = Object.keys(quotationGroups).some(function (id) {
                        return quotationGroups[id];
                    });

                    document.querySelectorAll('.expandable-col').forEach(function (col) {
                        col.classList.toggle('hidden', !anyOpen);
                    });

                    // The group header row spans all columns while something is
                    // expanded, and only the base column while collapsed.
                    document.querySelectorAll('[data-group-toggle] td[colspan]').forEach(function (cell) {
                        cell.colSpan = anyOpen ? 4 : 1;
                    });
                }

                function setQuotationGroupOpen(groupId, open) {
                    quotationGroups[groupId] = open;
                    refreshExpandableColumns();

                    var rows = quotationRows(groupId);
                    // One uniform timing for every row in the group so the row
                    // background and its values always fade in/out together.
                    var DURATION = 180;            // ms
                    var EASE = 'cubic-bezier(0.16, 1, 0.3, 1)';

                    if (open) {
                        rows.forEach(function (row) {
                            row.classList.remove('hidden');
                        });
                        // Two-frame handoff so the display:none -> table-row change
                        // is committed before we start the fade.
                        requestAnimationFrame(function () {
                            rows.forEach(function (row) {
                                row.style.transition = 'none';
                                row.style.opacity = '0';
                            });
                            requestAnimationFrame(function () {
                                rows.forEach(function (row) {
                                    row.style.transition = 'opacity ' + DURATION + 'ms ' + EASE;
                                    row.style.opacity = '1';
                                });
                            });
                        });
                        // Reset inline styles once the transition has finished.
                        setTimeout(function () {
                            rows.forEach(function (row) {
                                row.style.transition = '';
                                row.style.opacity = '';
                            });
                        }, DURATION + 80);
                    } else {
                        rows.forEach(function (row) {
                            row.style.transition = 'opacity ' + DURATION + 'ms ' + EASE;
                            row.style.opacity = '0';
                        });
                        setTimeout(function () {
                            // Only hide if the group was not re-opened in the meantime.
                            if (!quotationGroups[groupId]) {
                                rows.forEach(function (row) {
                                    row.classList.add('hidden');
                                    row.style.transition = '';
                                    row.style.opacity = '';
                                });
                            }
                        }, DURATION + 60);
                    }

                    // Rotate the chevron to reflect the open/closed state.
                    var toggle = document.querySelector('[data-group-toggle][data-group-id="' + groupId + '"]');
                    var chevron = toggle ? toggle.querySelector('.preplist-group-chevron') : null;
                    if (chevron) chevron.style.transform = open ? 'rotate(180deg)' : '';
                }

                // Start with every prep-list group collapsed (no animation on load).
                Array.prototype.forEach.call(document.querySelectorAll('[data-group-toggle]'), function (toggle) {
                    var groupId = toggle.getAttribute('data-group-id');
                    quotationGroups[groupId] = false;
                    Array.prototype.forEach.call(quotationRows(groupId), function (row) {
                        row.classList.add('hidden');
                    });
                });

                // Hide the Items quoted / Status / Action columns on load since no
                // group is expanded yet.
                refreshExpandableColumns();

                Array.prototype.forEach.call(document.querySelectorAll('[data-group-toggle]'), function (toggle) {
                    var groupId = toggle.getAttribute('data-group-id');
                    toggle.addEventListener('click', function (event) {
                        event.stopPropagation();
                        if (event.target.closest('a')) {
                            return; // the title link navigates instead of toggling.
                        }
                        setQuotationGroupOpen(groupId, !quotationGroups[groupId]);
                    });
                });

                // Clicking anywhere outside the open menu closes it.
                document.addEventListener('click', function (event) {
                    if (!openMenu) return;
                    if (openMenu.contains(event.target) || openToggle.contains(event.target)) return;
                    closeMenu();
                });

                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') closeMenu();
                });

                // A fixed menu would drift away from its toggle if the page or
                // table scrolls, so dismiss it instead of letting it float.
                window.addEventListener('scroll', closeMenu, true);
                window.addEventListener('resize', closeMenu);

                // Clicking anywhere on a row opens that quotation's detail page,
                // unless the click landed on the three-dot menu.
                document.querySelectorAll('tr[data-href]').forEach(function (row) {
                    row.addEventListener('click', function (event) {
                        if (event.target.closest('[data-quotation-menu-toggle]') || event.target.closest('[data-quotation-menu]')) {
                            return;
                        }
                        window.location.href = row.dataset.href;
                    });
                });
            })();
        </script>
        @endpush

        {{-- Delete quotation confirmation modal --}}
        <div id="quotationDeleteModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="quotationDeleteTitle">
            <div id="quotationDeleteOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50"></div>

            <div data-anim-sheet class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
                <div class="flex items-start gap-3 px-5 py-4">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                        <svg class="h-5 w-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h3 id="quotationDeleteTitle" class="text-base font-bold text-gray-900">Delete quotation?</h3>
                        <p id="quotationDeleteSummary" class="mt-1 text-sm text-gray-500"></p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                    <button type="button" id="quotationDeleteCancel"
                            class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" id="quotationDeleteConfirm"
                            class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 transition-colors cursor-pointer">
                        Delete
                    </button>
                </div>
            </div>
        </div>

        @push('scripts')
        <script>
            // Delete quotation confirmation modal
            (function () {
                const modal = document.getElementById('quotationDeleteModal');
                const overlay = document.getElementById('quotationDeleteOverlay');
                const cancelBtn = document.getElementById('quotationDeleteCancel');
                const confirmBtn = document.getElementById('quotationDeleteConfirm');
                const summary = document.getElementById('quotationDeleteSummary');
                let deleteForm = null;

                function openModal(btn) {
                    deleteForm = btn.closest('form');
                    summary.textContent = (btn.getAttribute('data-quotation-supplier') || 'This supplier') + ' quotation will be permanently deleted. This action cannot be undone.';
                    AppAnims.openModal(modal);
                    modal.classList.add('flex');
                    confirmBtn.focus();
                    // The confirmation modal's overlay takes over the action area;
                    // collapse the open menu so the overlay is the only layer on top.
                    if (window.__quotationCloseMenu) window.__quotationCloseMenu();
                }
                function closeModal() {
                    AppAnims.closeModal(modal);
                }

                document.querySelectorAll('[data-quotation-delete]').forEach(function (btn) {
                    btn.addEventListener('click', function () { openModal(btn); });
                });
                document.getElementById('quotationDeleteCancel').addEventListener('click', closeModal);
                document.getElementById('quotationDeleteOverlay').addEventListener('click', closeModal);
                document.getElementById('quotationDeleteConfirm').addEventListener('click', function () {
                    if (deleteForm) deleteForm.submit();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal();
                });
            })();
        </script>
        @endpush
@endsection
