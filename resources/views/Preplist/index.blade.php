@extends('layouts.app')

@section('page-title', 'PREPLIST')
@section('title', 'Preplist - Purchasing')

@section('content')
    {{-- Success messages are rendered once, globally, by layouts.app (partials.flash-success). --}}

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Flex column: the toolbar stays fixed while the table stretches and scrolls internally --}}
    <div class="flex h-full min-h-0 flex-col">

    {{-- Search and actions bar --}}
    <div class="mb-6 flex shrink-0 items-center justify-between gap-4">
        <div class="flex items-center gap-4 flex-1">
            <form method="GET" action="{{ route('preplist') }}" class="flex max-w-xl w-full items-center gap-2">
                {{-- Preserve the current date-sort across explicit searches. --}}
                <input type="hidden" name="sort" value="{{ $sort ?? 'date_desc' }}">
                <div class="relative min-w-0 flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                        </svg>
                    </span>
                    <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Search by prep list name / created by..."
                           class="w-full pl-10 pr-4 py-2 rounded-lg bg-white text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-teal-300 border border-gray-200">
                </div>

            </form>

            {{-- Filter dropdown: created by · item category · quotation status · page size --}}
            <div id="preplistFilterWrap" class="relative">
            <button type="button" id="preplistFilterBtn" aria-haspopup="true" aria-expanded="false" aria-controls="preplistFilterMenu"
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

            <div id="preplistFilterMenu" data-anim-drop role="group" aria-labelledby="preplistFilterBtn" aria-hidden="true"
                 class="hidden absolute left-0 top-full mt-2 z-30 w-64 rounded-lg border border-gray-200 bg-white py-2 shadow-lg">
                <form method="GET" action="{{ route('preplist') }}" id="preplistFilterForm" class="space-y-2 px-2">
                    <input type="hidden" name="q" value="{{ $search ?? '' }}">
                    <input type="hidden" name="sort" value="{{ $sort }}">

                    <div>
                        <label for="preplistCreatedBy" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Created by</label>
                        <select id="preplistCreatedBy" name="created_by" aria-label="Filter by creator" onchange="this.form.requestSubmit()"
                                class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                            <option value="">All users</option>
                            @foreach ($developers as $user)
                                <option value="{{ $user->id }}" @selected((int) $createdBy === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="preplistCategory" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Item category</label>
                        <select id="preplistCategory" name="category" aria-label="Filter by item category" onchange="this.form.requestSubmit()"
                                class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                            <option value="">All categories</option>
                            @foreach (['drugs and medicines' => 'Drugs and medicines', 'supplies and equipments' => 'Supplies and equipments'] as $value => $label)
                                <option value="{{ $value }}" @selected($categoryAllowed === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="preplistQuote" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Quotation status</label>
                        <select id="preplistQuote" name="quote" aria-label="Filter by quotation status" onchange="this.form.requestSubmit()"
                                class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                            <option value="">All quotation statuses</option>
                            <option value="quoted" @selected($quote === 'quoted')>Quoted</option>
                            <option value="pending" @selected($quote === 'pending')>Awaiting quote</option>
                        </select>
                    </div>

                    <div>
                        <label for="preplistPerPage" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Items per page</label>
                        <select id="preplistPerPage" name="per_page" aria-label="Prep lists per page" onchange="this.form.requestSubmit()"
                                class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                            @foreach (\App\Support\Pagination::options() as $value => $label)
                                <option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} / page</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($activeFilters > 0)
                        <a href="{{ route('preplist', array_filter(['q' => ($search ?? '') !== '' ? $search : null, 'sort' => $sort, 'per_page' => $perPage])) }}"
                           class="mt-1 flex items-center justify-center rounded-md border border-gray-200 px-2 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                            Clear filters
                        </a>
                    @endif
                </form>
            </div>
            </div>
        </div>

        {{-- + Compile prep list button (top right, below the nav bar) --}}
        @if (auth()->user()?->canModule('preplist', 'manage'))
            <a href="{{ route('preplist.create') }}"
               class="flex items-center gap-2 px-4 py-2 bg-[#2a7a94] text-white rounded-lg hover:bg-[#236b80] transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span class="font-medium">Compile prep list</span>
            </a>
        @else
            <span class="flex cursor-not-allowed items-center gap-2 px-4 py-2 rounded-lg bg-gray-300 text-gray-500"
                  title="Your role does not have access to that module.">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span class="font-medium">Compile prep list</span>
            </span>
        @endif
    </div>

    <div class="flex flex-1 min-h-0 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="min-h-0 min-w-0 flex-1 overflow-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="sticky top-0 z-20 bg-[#0e5266]">
                    @php
                        $currentSort = $sort ?? 'date_desc';
                        $sortToggle = function (string $column) use ($search, $currentSort) {
                            $active = str_starts_with($currentSort, $column.'_');
                            $asc = $column.'_asc';
                            $next = ($active && $currentSort === $asc) ? $column.'_desc' : $asc;
                            return [
                                'url' => route('preplist', array_filter(['q' => $search !== '' ? $search : null, 'sort' => $next])),
                                'aria' => $active ? ($currentSort === $asc ? 'ascending' : 'descending') : 'none',
                            ];
                        };
                        $toggleClass = 'inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-white transition-colors hover:text-teal-200 focus:outline-none focus:ring-2 focus:ring-teal-300 rounded-sm';
                    @endphp
                    <tr>
                        <th class="px-6 py-2 text-left">
                            <a href="{{ $sortToggle('name')['url'] }}" aria-sort="{{ $sortToggle('name')['aria'] }}" class="{{ $toggleClass }}">Name</a>
                        </th>
                        <th class="px-6 py-2 text-left">
                            <a href="{{ $sortToggle('created_by')['url'] }}" aria-sort="{{ $sortToggle('created_by')['aria'] }}" class="{{ $toggleClass }}">Created by</a>
                        </th>
                        <th class="px-6 py-2 text-left">
                            <a href="{{ $sortToggle('date')['url'] }}" aria-sort="{{ $sortToggle('date')['aria'] }}" class="{{ $toggleClass }}">Date Created</a>
                        </th>
                        <th class="px-6 py-2 text-left">
                            <a href="{{ $sortToggle('projects')['url'] }}" aria-sort="{{ $sortToggle('projects')['aria'] }}" class="{{ $toggleClass }}">Projects</a>
                        </th>
                        <th class="px-6 py-2 text-center">
                            <a href="{{ $sortToggle('items')['url'] }}" aria-sort="{{ $sortToggle('items')['aria'] }}" class="{{ $toggleClass }}">Total Items</a>
                        </th>
                        <th class="px-6 py-2 text-center text-xs font-semibold text-white uppercase tracking-wider">Action</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    @forelse($preplists as $preplist)
                        @php
                            $sourceProjects = $sourceProjectsByPreplist[$preplist->id] ?? collect();
                        @endphp
                        <tr class="odd:bg-white even:bg-[#f2f7f8] transition-colors cursor-pointer hover:bg-[#e4edf0]"
                            data-href="{{ route('preplist.show', ['preplist' => $preplist->id]) }}">
                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium text-gray-900">
                                {{ $preplist->name }}
                            </td>
                            <td class="px-6 py-2 whitespace-nowrap text-sm text-gray-700">
                                {{ $preplist->creator?->name ?? '—' }}
                            </td>
                            <td class="px-6 py-2 whitespace-nowrap text-sm text-gray-500">
                                {{ $preplist->created_at?->format('M d, Y g:i A') ?? '—' }}
                            </td>
                            <td class="px-6 py-2 text-sm text-gray-700">
                                <div class="relative group inline-block">
                                    <span class="cursor-pointer font-medium text-gray-900 underline decoration-dotted decoration-gray-300 underline-offset-2">
                                        {{ $sourceProjects->count() }}
                                    </span>
                                    @if($sourceProjects->isNotEmpty())
                                        <div class="hidden group-hover:block pointer-events-none absolute left-0 bottom-full mb-2 w-max max-w-xs bg-gray-900 text-white text-xs rounded-md shadow-lg px-3 py-2 z-20">
                                            @foreach($sourceProjects as $project)
                                                <div class="whitespace-nowrap py-0.5">{{ $project->title }}</div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-2 whitespace-nowrap text-sm text-gray-700 text-center">
                                {{ $preplist->items_count }}
                            </td>
                            <td class="px-6 py-2 whitespace-nowrap text-center">
                                <div class="relative inline-block text-left">
                                    <button type="button"
                                            class="dropdown-trigger p-1.5 text-gray-400 hover:text-[#2a7a94] hover:bg-gray-100 rounded-lg transition-colors"
                                            title="Actions">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M12 8a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/>
                                        </svg>
                                    </button>
                                    <div data-anim-drop class="dropdown-menu hidden fixed w-36 bg-white rounded-lg shadow-lg border border-gray-200 z-[70] py-1">
                                        <a href="{{ route('preplist.edit', ['preplist' => $preplist->id]) }}"
                                           class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                           title="Edit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            <span>Edit</span>
                                        </a>
                                        @php $blocked = ($blockedByPreplistId[$preplist->id] ?? false); @endphp
                                        @if ($blocked)
                                            <span class="w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-400 cursor-not-allowed"
                                                  title="Has at least one progressed quotation (priced lines, uploaded document, or a PO reference)">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                                <span>Delete</span>
                                            </span>
                                        @else
                                            <form method="POST" action="{{ route('preplist.destroy', ['preplist' => $preplist->id]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" data-preplist-delete class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-red-600 hover:bg-red-50 cursor-pointer" title="Delete">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                    </svg>
                                                    <span>Delete</span>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-sm text-gray-500">
                                {{ $filtersActive
                                    ? 'No prep lists match the current filters.'
                                    : 'No prep lists yet. Use “Compile prep list” to create the first one.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($preplists->hasPages())
            <div class="shrink-0 border-t border-gray-200 px-6 py-3">
                {{ $preplists->links() }}
            </div>
        @endif
    </div>
    </div>

    {{-- Delete prep list confirmation modal --}}
    <div id="preplistDeleteModal" data-anim-modal class="hidden fixed inset-0 z-[70] items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="preplistDeleteTitle">
        <div id="preplistDeleteOverlay" data-anim-overlay class="absolute inset-0 bg-gray-900/50"></div>

        <div data-anim-sheet class="relative w-full max-w-sm rounded-lg bg-white shadow-xl">
            <div class="flex items-start gap-3 px-5 py-4">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-red-50">
                    <svg class="h-5 w-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 016.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 id="preplistDeleteTitle" class="text-base font-bold text-gray-900">Delete this prep list?</h3>
                    <p class="mt-1 text-sm text-gray-500">This prep list and its items will be permanently deleted.</p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                <button type="button" id="preplistDeleteCancel"
                        class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="preplistDeleteConfirm"
                        class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 transition-colors cursor-pointer">
                    Delete
                </button>
            </div>
        </div>
    </div>

    <script>
        // Filter dropdown: open/close, Escape and click-outside to close.
        var filterWrap = document.getElementById('preplistFilterWrap');
        var filterBtn = document.getElementById('preplistFilterBtn');
        var filterMenu = document.getElementById('preplistFilterMenu');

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

        // Menus are position:fixed and anchored to the trigger by JS, so the
        // table's overflow clipping cannot cut them off. Flip above only when
        // there is no room below (the viewport is the only boundary that matters).
        function positionMenu(trigger, menu) {
            var rect = trigger.getBoundingClientRect();
            var menuWidth = menu.offsetWidth || 144;
            var menuHeight = menu.offsetHeight || 120;
            var top = rect.bottom + 8;

            if (top + menuHeight > window.innerHeight - 8) {
                top = rect.top - menuHeight - 8;
            }
            if (top < 8) {
                top = 8;
            }

            var left = rect.right - menuWidth;
            if (left < 8) {
                left = 8;
            }

            menu.style.top = top + 'px';
            menu.style.left = left + 'px';
        }

        function resetDropdown(menu, fast) {
            AppAnims.closeDrop(menu, function () {
                menu.style.top = '';
                menu.style.left = '';
            }, fast !== false);
        }
        function resetDropdowns(fast) {
            document.querySelectorAll('.dropdown-menu').forEach(function (m) {
                resetDropdown(m, fast);
            });
        }

        // Three-dots action dropdown toggling
        document.querySelectorAll('.dropdown-trigger').forEach(function (trigger) {
            trigger.addEventListener('click', function (e) {
                e.stopPropagation();
                const menu = this.nextElementSibling;
                const isOpen = !menu.classList.contains('hidden') && menu.dataset.animClosing !== '1';

                // Close all open dropdowns first (fast, to avoid cascades).
                resetDropdowns(true);

                if (!isOpen) {
                    AppAnims.openDrop(menu);
                    positionMenu(trigger, menu);
                }
            });
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.dropdown-trigger')) {
                resetDropdowns(true);
            }
        });

        // Menus are fixed-position: close them on scroll (capture, so the
        // inner <main> scroller is seen) and on resize.
        var closeMenus = function () { resetDropdowns(true); };
        document.addEventListener('scroll', closeMenus, true);
        window.addEventListener('resize', closeMenus);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeMenus();
            }
        });

        // Prevent dropdown menu clicks from closing before action runs
        document.querySelectorAll('.dropdown-menu').forEach(function (menu) {
            menu.addEventListener('click', function (e) {
                e.stopPropagation();
            });
        });

        // Make each table row navigate to its prep list detail page on click,
        // unless the click landed on the action (three-dots) dropdown.
        document.querySelectorAll('tr[data-href]').forEach(function (row) {
            row.addEventListener('click', function (e) {
                if (e.target.closest('.dropdown-trigger') || e.target.closest('.dropdown-menu')) {
                    return; // let the dropdown handle its own interaction
                }
                window.location.href = row.dataset.href;
            });
        });
    </script>

    <script>
        // Delete prep list confirmation modal
        (function () {
            var modal = document.getElementById('preplistDeleteModal');
            if (!modal) {
                return;
            }

            var overlay = document.getElementById('preplistDeleteOverlay');
            var cancelBtn = document.getElementById('preplistDeleteCancel');
            var confirmBtn = document.getElementById('preplistDeleteConfirm');
            var deleteForm = null;

            function openModal(btn) {
                deleteForm = btn.closest('form');
                // Collapse any open row action menu (fast) so it doesn't linger under the modal.
                document.querySelectorAll('.dropdown-menu').forEach(function (m) {
                    AppAnims.closeDrop(m, function () { m.style.top = ''; m.style.left = ''; }, true);
                });
                AppAnims.openModal(modal);
                modal.classList.add('flex');
                confirmBtn.focus();
            }
            function closeModal() {
                AppAnims.closeModal(modal);
            }

            document.querySelectorAll('[data-preplist-delete]').forEach(function (btn) {
                btn.addEventListener('click', function () { openModal(btn); });
            });
            overlay.addEventListener('click', closeModal);
            cancelBtn.addEventListener('click', closeModal);
            confirmBtn.addEventListener('click', function () {
                if (deleteForm) deleteForm.submit();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });
        })();
    </script>
@endsection
