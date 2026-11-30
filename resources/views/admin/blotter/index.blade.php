@extends('layouts.admin')

@section('title', 'Barangay Blotter Registry')

@section('content')
<div class="w-full min-w-0 space-y-6">

    <!-- Page Header -->
    <x-ui.page-header
        title="Barangay Blotter Registry"
        subtitle="Official record of incidents, disputes, and events reported to Barangay Calarian"
    >
        <x-slot:actions>
  @can('reports_center.export')
            <a href="{{ route('admin.blotter.export-csv', request()->query()) }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors" data-turbo="false">
                <i class="fa-solid fa-download"></i>
                <span>Export CSV</span>
            </a>
  @endcan

            @can('cases.create')
                <a href="{{ route('admin.blotter.create') }}" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors shadow-sm">
                    <i class="fa-solid fa-plus"></i>
                    <span>Create Blotter Entry</span>
                </a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Metrics Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Blotter Entries</p>
                    <p class="text-2xl font-bold text-slate-800 mt-1">{{ number_format($totalCount) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-book-bookmark"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Recorded (Original)</p>
                    <p class="text-2xl font-bold text-emerald-600 mt-1">{{ number_format($recordedCount) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-check"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">With Supplements / Amended</p>
                    <p class="text-2xl font-bold text-amber-600 mt-1">{{ number_format($amendedCount) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-pen-to-square"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Card -->
    <x-ui.card class="p-4 bg-white border border-slate-200">
        <form method="GET" action="{{ route('admin.blotter.index') }}" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 text-sm">
            <!-- Search -->
            <div class="sm:col-span-2 xl:col-span-2">
                <label for="search" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Search Registry</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </div>
                    <input
                        type="text"
                        name="search"
                        id="search"
                        value="{{ $search }}"
                        placeholder="Blotter #, reporter, respondent, or narrative..."
                        class="block w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                </div>
            </div>

            <!-- Status Filter -->
            <div>
                <label for="status" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Status</label>
                <select name="status" id="status" class="block w-full py-1.5 px-2 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 text-slate-800">
                    <option value="">All Statuses</option>
                    <option value="recorded" @selected($status === 'recorded')>Recorded</option>
                    <option value="amended" @selected($status === 'amended')>Amended / Supplemented</option>
                    <option value="archived" @selected($status === 'archived')>Archived</option>
                </select>
            </div>

            <!-- Purok Filter -->
            <div>
                <label for="purok_id" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Purok</label>
                <select name="purok_id" id="purok_id" class="block w-full py-1.5 px-2 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 text-slate-800">
                    <option value="">All Puroks</option>
                    @foreach($puroks as $pk)
                        <option value="{{ $pk->id }}" @selected($purokId == $pk->id)>{{ $pk->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Incident Date From -->
            <div>
                <label for="incident_date_from" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Date From</label>
                <input
                    type="date"
                    name="incident_date_from"
                    id="incident_date_from"
                    value="{{ $dateFrom }}"
                    class="block w-full py-1.5 px-2 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 text-slate-800"
                />
            </div>

            <!-- Filter Action Buttons -->
            <div class="flex items-end gap-2 sm:col-span-2 md:col-span-1 xl:col-span-1">
                <button type="submit" class="flex-1 py-1.5 px-3 text-xs font-semibold text-white bg-slate-800 rounded-md hover:bg-slate-900 transition-colors">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'status', 'purok_id', 'incident_date_from', 'incident_date_to']))
                    <a href="{{ route('admin.blotter.index') }}" class="py-1.5 px-2 text-xs font-medium text-slate-500 hover:text-slate-800 border border-slate-300 rounded-md bg-white text-center">
                        Clear
                    </a>
                @endif
            </div>
        </form>
    </x-ui.card>

    <!-- Blotter Table -->
    <x-ui.table>
        <x-slot:header>
            <tr>
                <th scope="col" class="py-3 pl-4 pr-3 sm:pl-6 w-[28%] sm:w-[22%] md:w-[20%]">Blotter No. &amp; Date</th>
                <th scope="col" class="hidden sm:table-cell px-3 py-3 w-[16%] md:w-[14%]">Incident Type</th>
                <th scope="col" class="px-3 py-3 w-[32%] sm:w-[28%] md:w-[26%]">Persons Involved</th>
                <th scope="col" class="hidden md:table-cell px-3 py-3 w-[20%]">Location</th>
                <th scope="col" class="px-3 py-3 w-[14%] sm:w-[12%]">Status</th>
                <th scope="col" class="py-3 pl-3 pr-4 sm:pr-6 w-[10%] text-right">Actions</th>
            </tr>
        </x-slot:header>

        @forelse($blotters as $entry)
            @php
                $statusColors = [
                    'recorded' => 'blue',
                    'amended' => 'amber',
                    'archived' => 'slate',
                ];
                $currentColor = $statusColors[$entry->status] ?? 'blue';
            @endphp
            <tr class="hover:bg-slate-50/80 transition-colors">
                <!-- Blotter No. & Date -->
                <td class="py-3 pl-4 pr-3 sm:pl-6 text-xs" data-label="Blotter No.">
                    <a href="{{ route('admin.blotter.show', $entry) }}" class="font-mono font-bold text-blue-600 hover:underline inline-flex items-center gap-1.5">
                        <span>{{ $entry->blotter_number }}</span>
                    </a>
                    <div class="text-[11px] text-slate-700 font-medium mt-0.5">
                        Incident: {{ $entry->incident_date?->format('M d, Y') }}
                        @if($entry->incident_time)
                            · {{ $entry->incident_time }}
                        @endif
                    </div>
                    <div class="text-[10px] text-slate-400 mt-0.5">
                        Logged {{ $entry->reported_at?->diffForHumans() }}
                    </div>
                </td>

                <!-- Incident Type -->
                <td class="hidden sm:table-cell px-3 py-3 text-xs" data-label="Type">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-800">
                        {{ $entry->incident_type ?? 'Incident Report' }}
                    </span>
                    @if($entry->source === 'concern_handoff')
                        <div class="mt-1">
                            <span class="inline-flex items-center gap-1 text-[10px] text-purple-700 font-medium bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200">
                                <i class="fa-solid fa-link text-[9px]"></i> Concern Handoff
                            </span>
                        </div>
                    @endif
                </td>

                <!-- Persons Involved -->
                <td class="px-3 py-3 text-xs" data-label="Persons">
                    <div class="font-medium text-slate-900 truncate max-w-[200px]" title="Reporter: {{ $entry->reporter_name }}">
                        <span class="text-slate-400 font-normal">Rep:</span> {{ $entry->reporter_name }}
                    </div>
                    @if($entry->respondent_name)
                        <div class="font-medium text-slate-700 truncate max-w-[200px] mt-0.5" title="Respondent / Involved: {{ $entry->respondent_name }}">
                            <span class="text-slate-400 font-normal">Resp:</span> {{ $entry->respondent_name }}
                        </div>
                    @endif
                    @if($entry->reporter_contact)
                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $entry->reporter_contact }}</div>
                    @endif
                </td>

                <!-- Location -->
                <td class="hidden md:table-cell px-3 py-3 text-xs text-slate-600" data-label="Location">
                    <div class="truncate max-w-[200px]" title="{{ $entry->incident_location }}">
                        {{ $entry->incident_location ?: 'Barangay Calarian' }}
                    </div>
                    @if($entry->purok)
                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $entry->purok->name }}</div>
                    @endif
                </td>

                <!-- Status -->
                <td class="px-3 py-3 text-xs" data-label="Status">
                    <x-ui.badge :color="$currentColor" :dot="true">
                        {{ ucfirst($entry->status) }}
                    </x-ui.badge>
                    @if(!empty($entry->supplements))
                        <div class="text-[10px] text-amber-700 font-semibold mt-1">
                            +{{ count($entry->supplements) }} Supplement(s)
                        </div>
                    @endif
                </td>

                <!-- Actions -->
                <td class="py-3 pl-3 pr-4 sm:pr-6 text-right text-xs" data-label="Actions">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.blotter.show', $entry) }}" class="p-1.5 rounded text-blue-600 hover:text-blue-900 hover:bg-blue-50 transition-colors" title="View Official Blotter Entry" aria-label="View Blotter {{ $entry->blotter_number }}">
                            <i class="fa-solid fa-folder-open"></i>
                        </a>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="py-12">
                    <x-ui.empty-state
                        title="No Blotter Entries Found"
                        description="No incident reports match the active filter criteria for this fiscal year."
                    />
                </td>
            </tr>
        @endforelse

        @if($blotters->hasPages())
            <x-slot:footer>
                <div class="p-3">
                    {{ $blotters->links() }}
                </div>
            </x-slot:footer>
        @endif
    </x-ui.table>

</div>
@endsection
