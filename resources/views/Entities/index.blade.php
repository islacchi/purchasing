@extends('layouts.app')

@section('page-title', 'ENTITIES')
@section('title', 'Entities - Purchasing')

@section('content')

    @php
        $activeTab = request('tab') === 'suppliers' ? 'suppliers' : 'entities';
        $activeFilters = collect([
            ($entityType ?? '') !== '' ? $entityType : null,
            ($linked ?? '') !== '' ? $linked : null,
        ])->filter()->count();
        $supplierActiveFilters = collect([
            ($supplierActivity ?? '') !== '' ? $supplierActivity : null,
        ])->filter()->count();
    @endphp

    {{-- Flex column: header and tabs stay put, the table inside each tab scrolls. --}}
    <div class="flex h-full min-h-0 flex-col">

    {{-- Page header --}}
    <div class="mb-4 shrink-0">
        <h2 class="text-2xl font-bold text-gray-900">Entities</h2>
        <p class="mt-1 text-xs text-gray-500">Procuring entities and suppliers — two tabs, one directory.</p>
    </div>

    {{-- Tabs --}}
    <div class="mb-4 flex shrink-0 flex-wrap items-center gap-2" role="tablist" aria-label="Entity records" data-active-tab="{{ $activeTab }}">
        <button type="button" role="tab" aria-selected="{{ $activeTab === 'entities' ? 'true' : 'false' }}" data-tab="entities"
                class="tab-btn px-4 py-2 rounded-md border text-sm font-medium transition-colors {{ $activeTab === 'entities' ? 'bg-[#2a7a94] text-white border-[#2a7a94] shadow-sm' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' }}">
            Procuring Entities
        </button>
        <button type="button" role="tab" aria-selected="{{ $activeTab === 'suppliers' ? 'true' : 'false' }}" data-tab="suppliers"
                class="tab-btn px-4 py-2 rounded-md border text-sm font-medium transition-colors {{ $activeTab === 'suppliers' ? 'bg-[#2a7a94] text-white border-[#2a7a94] shadow-sm' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' }}">
            Suppliers
        </button>
    </div>

    {{-- PROCURING ENTITIES TAB --}}
    <div class="tab-panel{{ $activeTab === 'entities' ? ' flex' : ' hidden' }} min-h-0 flex-1 flex-col" id="tab-panel-entities" data-panel="entities">
        {{-- Toolbar --}}
        <div class="mb-4 flex shrink-0 flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3 flex-1 min-w-0">
                <form method="GET" action="{{ route('entities') }}" class="flex max-w-xl w-full items-center gap-2">
                    <input type="hidden" name="tab" value="entities">
                    <div class="relative min-w-0 flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                            </svg>
                        </span>
                        <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Search procuring entities..."
                               class="h-9 w-full rounded-lg border border-gray-200 bg-white pl-10 pr-4 text-sm text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-teal-300">
                    </div>
                </form>

                {{-- Filter dropdown: entity type · project link · page size --}}
                <div id="entitiesFilterWrap" class="relative">
                    <button type="button" id="entitiesFilterBtn" aria-haspopup="true" aria-expanded="false" aria-controls="entitiesFilterMenu"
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

                    <div id="entitiesFilterMenu" data-anim-drop role="group" aria-labelledby="entitiesFilterBtn" aria-hidden="true"
                         class="hidden absolute left-0 top-full mt-2 z-10 w-64 rounded-lg border border-gray-200 bg-white py-2 shadow-lg">
                        <form method="GET" action="{{ route('entities') }}" id="entitiesFilterForm" class="space-y-2 px-2">
                            <input type="hidden" name="tab" value="entities">
                            <input type="hidden" name="q" value="{{ $search ?? '' }}">

                            <div>
                                <label for="entitiesType" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Entity type</label>
                                <select id="entitiesType" name="entity_type" aria-label="Filter by entity type" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All types</option>
                                    @foreach ($entityTypes as $type)
                                        <option value="{{ $type }}" @selected($entityType === $type)>{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="entitiesLinked" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Project link</label>
                                <select id="entitiesLinked" name="linked" aria-label="Filter by project link" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All entities</option>
                                    <option value="with" @selected($linked === 'with')>With projects</option>
                                    <option value="without" @selected($linked === 'without')>Without projects</option>
                                </select>
                            </div>

                            <div>
                                <label for="entitiesPerPage" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Items per page</label>
                                <select id="entitiesPerPage" name="per_page" aria-label="Entities per page" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    @foreach (\App\Support\Pagination::options() as $value => $label)
                                        <option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} / page</option>
                                    @endforeach
                                </select>
                            </div>

                            @if ($activeFilters > 0 || ($search ?? '') !== '')
                                <a href="{{ route('entities', ['tab' => 'entities']) }}"
                                   class="mt-1 flex items-center justify-center rounded-md border border-gray-200 px-2 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                    Clear filters
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
            </div>
            @if (auth()->user()?->canModule('entities', 'manage'))
                <a href="{{ route('entities.create', ['type' => 'procuring_entity']) }}"
                   class="flex items-center gap-2 px-4 py-2 bg-[#2a7a94] text-white rounded-lg hover:bg-[#236b80] transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span class="font-medium">Add entity</span>
                </a>
            @else
                <span class="flex cursor-not-allowed items-center gap-2 px-4 py-2 rounded-lg bg-gray-300 text-gray-500"
                      title="Your role does not have access to that module.">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span class="font-medium">Add entity</span>
                </span>
            @endif
        </div>

        {{-- Table --}}
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="min-h-0 flex-1 overflow-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-[#0e5266]">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wider text-white">
                        <th class="px-6 py-3">Name</th>
                        <th class="px-6 py-3">Type</th>
                        <th class="px-6 py-3">Contact person</th>
                        <th class="px-6 py-3">Contact no.</th>
                        <th class="px-6 py-3">Email</th>
                        <th class="px-6 py-3 w-14 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($entities as $entity)
                        <tr class="odd:bg-white even:bg-[#f2f7f8] transition-colors cursor-pointer hover:bg-[#e4edf0]"
                             data-href="{{ route('entities.show', ['type' => 'procuring_entity', 'id' => $entity['id']]) }}">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <p class="text-sm font-bold text-gray-900">{{ $entity['name'] }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $entity['address'] }}</p>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ $entity['type'] }}</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $entity['contact_person'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $entity['contact_no'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $entity['email'] }}</td>
                            <td class="px-6 py-4 text-center whitespace-nowrap">
                                <div class="relative inline-block">
                                    <button type="button" class="dropdown-trigger p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors" title="Actions">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>
                                        </svg>
                                    </button>
                                    <div data-anim-drop class="dropdown-menu hidden fixed w-36 bg-white rounded-lg border border-gray-200 shadow-lg z-[70] py-1">
                                        @if (auth()->user()?->canModule('entities', 'manage'))
                                            <a href="{{ route('entities.edit', ['type' => 'procuring_entity', 'id' => $entity['id']]) }}"
                                               class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50" title="Edit">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                                Edit
                                            </a>
                                        @else
                                            <span class="dropdown-action w-full flex cursor-not-allowed items-center gap-2 px-3 py-2 text-sm text-gray-400"
                                                  title="Your role does not have access to that module.">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                                Edit
                                            </span>
                                        @endif
                                        <form method="POST" action="{{ route('entities.destroy', ['type' => 'procuring_entity', 'id' => $entity['id']]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-red-600 hover:bg-red-50" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-sm text-gray-500">
                                {{ ($search ?? '') !== '' || $activeFilters > 0 ? 'No procuring entities match the current filters.' : 'No procuring entities found.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-gray-200 px-4 py-2 text-[11px] text-gray-500">
                <span>Showing {{ $entities->firstItem() ?? 0 }}-{{ $entities->lastItem() ?? 0 }} of {{ $entities->total() }} procuring entities</span>
                <span>Click a row for its profile</span>
            </div>
            @if ($entities->hasPages())
                <div class="border-t border-gray-200 px-4 py-3">{{ $entities->links() }}</div>
            @endif
        </div>
    </div>

    {{-- SUPPLIERS TAB --}}
    <div class="tab-panel{{ $activeTab === 'suppliers' ? ' flex' : ' hidden' }} min-h-0 flex-1 flex-col" id="tab-panel-suppliers" data-panel="suppliers">
        {{-- Toolbar --}}
        <div class="mb-4 flex shrink-0 items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3 flex-1 min-w-0">
                <form method="GET" action="{{ route('entities') }}" class="flex max-w-xl w-full items-center gap-2">
                    <input type="hidden" name="tab" value="suppliers">
                    <div class="relative min-w-0 flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                            </svg>
                        </span>
                        <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Search suppliers..."
                               class="h-9 w-full rounded-lg border border-gray-200 bg-white pl-10 pr-4 text-sm text-gray-700 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-teal-300">
                    </div>
                </form>

                {{-- Filter dropdown: history · page size --}}
                <div id="suppliersFilterWrap" class="relative">
                    <button type="button" id="suppliersFilterBtn" aria-haspopup="true" aria-expanded="false" aria-controls="suppliersFilterMenu"
                            class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                        <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 4h18M6 9h12M10 14h4"/>
                        </svg>
                        <span>Filter</span>
                        @if ($supplierActiveFilters > 0)
                            <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#2a7a94] px-1 text-[10px] font-bold text-white">{{ $supplierActiveFilters }}</span>
                        @endif
                        <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m19 9-7 7-7-7"/>
                        </svg>
                    </button>

                    <div id="suppliersFilterMenu" data-anim-drop role="group" aria-labelledby="suppliersFilterBtn" aria-hidden="true"
                         class="hidden absolute left-0 top-full mt-2 z-10 w-64 rounded-lg border border-gray-200 bg-white py-2 shadow-lg">
                        <form method="GET" action="{{ route('entities') }}" id="suppliersFilterForm" class="space-y-2 px-2">
                            <input type="hidden" name="tab" value="suppliers">
                            <input type="hidden" name="q" value="{{ $search ?? '' }}">

                            <div>
                                <label for="suppliersActivity" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">History</label>
                                <select id="suppliersActivity" name="supplier_activity" aria-label="Filter by supplier history" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    <option value="">All suppliers</option>
                                    <option value="quoted" @selected($supplierActivity === 'quoted')>Has quotations</option>
                                    <option value="ordered" @selected($supplierActivity === 'ordered')>Has purchase orders</option>
                                    <option value="none" @selected($supplierActivity === 'none')>No activity yet</option>
                                </select>
                            </div>

                            <div>
                                <label for="suppliersPerPage" class="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-gray-500">Items per page</label>
                                <select id="suppliersPerPage" name="per_page" aria-label="Suppliers per page" onchange="this.form.requestSubmit()"
                                        class="w-full rounded-md border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700 focus:outline-none focus:ring-2 focus:ring-teal-300">
                                    @foreach (\App\Support\Pagination::options() as $value => $label)
                                        <option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} / page</option>
                                    @endforeach
                                </select>
                            </div>

                            @if ($supplierActiveFilters > 0 || ($search ?? '') !== '')
                                <a href="{{ route('entities', ['tab' => 'suppliers']) }}"
                                   class="mt-1 flex items-center justify-center rounded-md border border-gray-200 px-2 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                    Clear filters
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
            </div>
            @if (auth()->user()?->canModule('entities', 'manage'))
                <a href="{{ route('entities.create', ['type' => 'supplier']) }}"
                   class="flex items-center gap-2 px-4 py-2 bg-[#2a7a94] text-white rounded-lg hover:bg-[#236b80] transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span class="font-medium">Add Supplier</span>
                </a>
            @else
                <span class="flex cursor-not-allowed items-center gap-2 px-4 py-2 rounded-lg bg-gray-300 text-gray-500"
                      title="Your role does not have access to that module.">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span class="font-medium">Add Supplier</span>
                </span>
            @endif
        </div>

        {{-- Table --}}
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="min-h-0 flex-1 overflow-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-[#0e5266]">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wider text-white">
                        <th class="px-6 py-3">Name</th>
                        <th class="px-6 py-3">Contact person</th>
                        <th class="px-6 py-3">Contact no.</th>
                        <th class="px-6 py-3">Email</th>
                        <th class="px-6 py-3 w-14 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($suppliers as $supplier)
                        <tr class="odd:bg-white even:bg-[#f2f7f8] transition-colors cursor-pointer hover:bg-[#e4edf0]"
                             data-href="{{ route('entities.show', ['type' => 'supplier', 'id' => $supplier['id']]) }}">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <p class="text-sm font-bold text-gray-900">{{ $supplier['name'] }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $supplier['address'] }}</p>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $supplier['contact_person'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $supplier['contact_no'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ $supplier['email'] }}</td>
                            <td class="px-6 py-4 text-center whitespace-nowrap">
                                <div class="relative inline-block">
                                    <button type="button" class="dropdown-trigger p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors" title="Actions">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>
                                        </svg>
                                    </button>
                                    <div data-anim-drop class="dropdown-menu hidden fixed w-36 bg-white rounded-lg border border-gray-200 shadow-lg z-[70] py-1">
                                        @if (auth()->user()?->canModule('entities', 'manage'))
                                            <a href="{{ route('entities.edit', ['type' => 'supplier', 'id' => $supplier['id']]) }}"
                                               class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50" title="Edit">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                                Edit
                                            </a>
                                        @else
                                            <span class="dropdown-action w-full flex cursor-not-allowed items-center gap-2 px-3 py-2 text-sm text-gray-400"
                                                  title="Your role does not have access to that module.">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                                Edit
                                            </span>
                                        @endif
                                        <form method="POST" action="{{ route('entities.destroy', ['type' => 'supplier', 'id' => $supplier['id']]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dropdown-action w-full flex items-center gap-2 px-3 py-2 text-sm text-red-600 hover:bg-red-50" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">
                                {{ ($search ?? '') !== '' || $supplierActiveFilters > 0 ? 'No suppliers match the current filters.' : 'No suppliers found.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-gray-200 px-4 py-2 text-[11px] text-gray-500">
                <span>Showing {{ $suppliers->firstItem() ?? 0 }}-{{ $suppliers->lastItem() ?? 0 }} of {{ $suppliers->total() }} suppliers</span>
                <span>Click a row for its profile</span>
            </div>
            @if ($suppliers->hasPages())
                <div class="border-t border-gray-200 px-4 py-3">{{ $suppliers->links() }}</div>
            @endif
        </div>
    </div>
    </div>{{-- /flex column --}}

    <script>
        // Tab switching + three-dot action dropdowns (plain JS — the rest of the
        // app uses vanilla JS + the Tailwind CDN, no Alpine/Livewire).
        (function () {
            'use strict';

            const ACTIVE_TAB_CLASSES = ['bg-[#2a7a94]', 'text-white', 'border-[#2a7a94]', 'shadow-sm'];
            const INACTIVE_TAB_CLASSES = ['bg-white', 'text-gray-700', 'border-gray-300', 'hover:bg-gray-50'];

            function selectTab(tab) {
                document.querySelectorAll('.tab-btn').forEach(function (button) {
                    ACTIVE_TAB_CLASSES.forEach(function (c) { button.classList.remove(c); });
                    INACTIVE_TAB_CLASSES.forEach(function (c) { button.classList.add(c); });
                    button.setAttribute('aria-selected', button.dataset.tab === tab ? 'true' : 'false');
                });

                const selectedButton = document.querySelector('.tab-btn[data-tab="' + tab + '"]');
                if (selectedButton) {
                    ACTIVE_TAB_CLASSES.forEach(function (c) { selectedButton.classList.add(c); });
                    INACTIVE_TAB_CLASSES.forEach(function (c) { selectedButton.classList.remove(c); });
                }

                document.querySelectorAll('.tab-panel').forEach(function (panel) {
                    const active = panel.dataset.panel === tab;
                    panel.classList.toggle('hidden', !active);
                    panel.classList.toggle('flex', active);
                });

                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.replaceState(window.history.state, '', url);
            }

            document.querySelectorAll('.tab-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    selectTab(btn.dataset.tab);
                });
            });

            function resetDropdown(menu, fast) {
                AppAnims.closeDrop(menu, function () {
                    menu.style.left = '';
                    menu.style.top = '';
                }, fast !== false);
            }

            function resetDropdowns(fast) {
                document.querySelectorAll('.dropdown-menu').forEach(function (menu) {
                    resetDropdown(menu, fast);
                });
            }

            document.querySelectorAll('.dropdown-trigger').forEach(function (trigger) {
                trigger.addEventListener('click', function (e) {
                    const menu = this.nextElementSibling;
                    const isOpen = !menu.classList.contains('hidden') && menu.dataset.animClosing !== '1';

                    resetDropdowns(true);

                    if (isOpen) {
                        return;
                    }

                    AppAnims.openDrop(menu);

                    // Render the menu with position: fixed so the table's
                    // overflow clipping cannot cut it off. Align its right
                    // edge with the trigger; flip above if there is not
                    // enough room below.
                    const rect = trigger.getBoundingClientRect();
                    const menuSize = menu.getBoundingClientRect();
                    let left = rect.right - menuSize.width;
                    if (left < 8) left = 8;

                    let top = rect.bottom + 6;
                    if (top + menuSize.height > window.innerHeight - 8) {
                        top = rect.top - menuSize.height - 6;
                    }

                    menu.style.position = 'fixed';
                    menu.style.left = left + 'px';
                    menu.style.top = top + 'px';
                    menu.style.right = 'auto';
                    menu.style.width = menuSize.width + 'px';
                    menu.classList.remove('mt-2', 'mb-2', 'top-full', 'bottom-full');
                });
            });

            // Menus are fixed-position; close them on any scroll (capture so we
            // catch the inner <main> scroller) or resize.
            window.addEventListener('scroll', function () {
                resetDropdowns(true);
            }, true);
            window.addEventListener('resize', function () {
                resetDropdowns(true);
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    resetDropdowns(true);
                }
            });

            document.addEventListener('click', function (e) {
                if (!e.target.closest('.dropdown-trigger')) {
                    resetDropdowns(true);
                }
            });

            document.querySelectorAll('.dropdown-action').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                });
            });

            document.querySelectorAll('tr[data-href]').forEach(function (row) {
                row.addEventListener('click', function (e) {
                    if (e.target.closest('.dropdown-trigger') || e.target.closest('.dropdown-menu')) {
                        return;
                    }
                    window.location.href = row.dataset.href;
                });
            });
        })();
    </script>

    <script>
        // Filter dropdowns on both tabs: open/close, Escape and click-outside.
        (function () {
            const pairs = [
                ['entitiesFilterWrap', 'entitiesFilterBtn', 'entitiesFilterMenu'],
                ['suppliersFilterWrap', 'suppliersFilterBtn', 'suppliersFilterMenu'],
            ];

            pairs.forEach(function (ids) {
                const wrap = document.getElementById(ids[0]);
                const btn = document.getElementById(ids[1]);
                const menu = document.getElementById(ids[2]);
                if (!wrap || !btn || !menu) return;

                function close(fast) {
                    AppAnims.closeDrop(menu, function () {
                        btn.setAttribute('aria-expanded', 'false');
                        menu.setAttribute('aria-hidden', 'true');
                    }, fast !== false);
                }

                btn.addEventListener('click', function (event) {
                    event.stopPropagation();
                    const hidden = menu.classList.contains('hidden') || menu.dataset.animClosing === '1';

                    if (hidden) {
                        AppAnims.openDrop(menu);
                        btn.setAttribute('aria-expanded', 'true');
                        menu.setAttribute('aria-hidden', 'false');
                    } else {
                        close(false);
                    }
                });

                document.addEventListener('click', function (event) {
                    if (!wrap.contains(event.target)) close(true);
                });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') close(true);
                });
            });
        })();
    </script>

@endsection
