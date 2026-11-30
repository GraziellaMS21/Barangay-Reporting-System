@extends('layouts.admin')

@section('title', 'Citizen Complaints Intake')

@section('content')
<div class="w-full min-w-0 space-y-6">

    <!-- Page Header -->
    <x-ui.page-header
        title="Citizen Complaints Intake"
        subtitle="Formal dispute complaints, grievances, and mediation requests awaiting verification and KP docketing"
    >
        <x-slot:actions>
            @can('cases.create')
                <a href="{{ route('admin.complaints.create') }}" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors shadow-sm">
                    <i class="fa-solid fa-plus"></i>
                    <span>Create Complaint</span>
                </a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Metrics Summary Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Complaints</p>
                    <p class="text-xl font-bold text-slate-800 mt-0.5">{{ number_format($totalCount) }}</p>
                </div>
                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-file-circle-exclamation"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pending Assessment</p>
                    <p class="text-xl font-bold text-amber-600 mt-0.5">{{ number_format($pendingCount) }}</p>
                </div>
                <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-inbox"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Needs Clarification</p>
                    <p class="text-xl font-bold text-purple-600 mt-0.5">{{ number_format($needsClarificationCount ?? 0) }}</p>
                </div>
                <div class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-circle-question"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Docketed Case</p>
                    <p class="text-xl font-bold text-emerald-600 mt-0.5">{{ number_format($docketedCount) }}</p>
                </div>
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-scale-balanced"></i>
                </div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Rejected / Referred</p>
                    <p class="text-xl font-bold text-red-600 mt-0.5">{{ number_format($rejectedCount + ($referredCount ?? 0)) }}</p>
                </div>
                <div class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-ban"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Card -->
    <x-ui.card class="p-4 bg-white border border-slate-200">
        <form method="GET" action="{{ route('admin.complaints.index') }}" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 text-sm">
            <!-- Search -->
            <div class="sm:col-span-2 xl:col-span-3">
                <label for="search" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Search Complaints</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </div>
                    <input
                        type="text"
                        name="search"
                        id="search"
                        value="{{ $search }}"
                        placeholder="Complainant, respondent, location, or facts..."
                        class="block w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                </div>
            </div>

            <!-- Status Filter -->
            <div>
                <label for="status" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Status</label>
                <select name="status" id="status" class="block w-full py-1.5 px-2 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 text-slate-800">
                    <option value="all" @selected($status === 'all')>All Statuses</option>
                    <option value="pending" @selected($status === 'pending')>Pending Assessment</option>
                    <option value="needs_clarification" @selected($status === 'needs_clarification')>Needs Clarification</option>
                    <option value="docketed" @selected($status === 'docketed')>Docketed as Case</option>
                    <option value="referred" @selected($status === 'referred')>Referred to Agency</option>
                    <option value="rejected" @selected($status === 'rejected')>Rejected / Ineligible</option>
                </select>
            </div>

            <!-- Source Filter -->
            <div>
                <label for="source" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Intake Source</label>
                <select name="source" id="source" class="block w-full py-1.5 px-2 text-xs border border-slate-300 rounded-md focus:ring-1 focus:ring-blue-500 text-slate-800">
                    <option value="">All Sources</option>
                    <option value="online_portal" @selected($source === 'online_portal')>Citizen Portal</option>
                    <option value="walk_in" @selected($source === 'walk_in')>Office Walk-in / Oral</option>
                    <option value="concern_handoff" @selected($source === 'concern_handoff')>Concern Handoff</option>
                </select>
            </div>

            <!-- Filter Action Buttons -->
            <div class="flex items-end gap-2 sm:col-span-2 md:col-span-1 xl:col-span-1">
                <button type="submit" class="flex-1 py-1.5 px-3 text-xs font-semibold text-white bg-slate-800 rounded-md hover:bg-slate-900 transition-colors">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'status', 'source']))
                    <a href="{{ route('admin.complaints.index') }}" class="py-1.5 px-2 text-xs font-medium text-slate-500 hover:text-slate-800 border border-slate-300 rounded-md bg-white text-center">
                        Clear
                    </a>
                @endif
            </div>
        </form>
    </x-ui.card>

    <!-- Complaints Table -->
    <x-ui.table>
        <x-slot:header>
            <tr>
                <th scope="col" class="py-3 pl-4 pr-3 sm:pl-6 w-[20%] sm:w-[16%] md:w-[15%]">Received</th>
                <th scope="col" class="px-3 py-3 w-[26%] sm:w-[22%] md:w-[20%]">Complainant</th>
                <th scope="col" class="px-3 py-3 w-[24%] sm:w-[22%] md:w-[20%]">Respondent</th>
                <th scope="col" class="hidden md:table-cell px-3 py-3 w-[26%]">Nature &amp; 5Ws</th>
                <th scope="col" class="px-3 py-3 w-[15%] sm:w-[12%]">Status</th>
                <th scope="col" class="py-3 pl-3 pr-4 sm:pr-6 w-[12%] sm:w-[10%] text-right">Actions</th>
            </tr>
        </x-slot:header>

        @forelse($complaints as $complaint)
            @php
                $statusColors = [
                    'pending' => 'amber',
                    'needs_clarification' => 'purple',
                    'docketed' => 'green',
                    'referred' => 'blue',
                    'rejected' => 'red',
                ];
                $currentColor = $statusColors[$complaint->status] ?? 'slate';
                $code = $complaint->complaint_number ?: ($complaint->tracking_code ?: 'CMP-' . str_pad($complaint->id, 5, '0', STR_PAD_LEFT));
            @endphp
            <tr class="hover:bg-slate-50/80 transition-colors">
                <!-- Received / Submitted -->
                <td class="py-3 pl-4 pr-3 sm:pl-6 text-xs" data-label="Received">
                    <a href="{{ route('admin.complaints.show', $complaint) }}" class="font-mono font-bold text-blue-600 hover:underline">
                        {{ $code }}
                    </a>
                    @if($complaint->tracking_code && $complaint->complaint_number)
                        <div class="text-[10px] font-mono text-slate-500">Ref: {{ $complaint->tracking_code }}</div>
                    @endif
                    <div class="font-medium text-slate-800 mt-0.5">{{ $complaint->submitted_at?->diffForHumans() }}</div>
                    <div class="text-[10px] text-slate-400">{{ $complaint->submitted_at?->format('M j, Y g:i A') }}</div>
                    @if($complaint->source === 'walk_in')
                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Office Walk-in
                        </span>
                    @elseif($complaint->source === 'concern_handoff')
                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                            Concern Handoff
                        </span>
                    @else
                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-300">
                            Unverified Online Intake
                        </span>
                    @endif
                </td>

                <!-- Complainant -->
                <td class="px-3 py-3 text-xs" data-label="Complainant">
                    <div class="font-bold text-slate-900">{{ $complaint->complainant_name }}</div>
                    @if($complaint->complainant_alias)
                        <div class="text-[10px] text-slate-500">"{{ $complaint->complainant_alias }}"</div>
                    @endif
                    <div class="text-[11px] text-slate-600 mt-0.5">{{ $complaint->complainant_contact }}</div>
                    <div class="text-[11px] text-slate-500 truncate max-w-[180px]" title="{{ $complaint->complainant_address }}">{{ $complaint->complainant_address }}</div>
                    <span class="inline-block mt-1 px-1.5 py-0.5 text-[10px] font-semibold rounded {{ $complaint->complainant_residency_claim === 'resident' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                        {{ ucfirst($complaint->complainant_residency_claim) }}
                    </span>
                </td>

                <!-- Respondent -->
                <td class="px-3 py-3 text-xs" data-label="Respondent">
                    <div class="font-bold text-slate-900">{{ $complaint->respondent_name }}</div>
                    @if($complaint->respondent_alias)
                        <div class="text-[10px] text-slate-500">"{{ $complaint->respondent_alias }}"</div>
                    @endif
                    <div class="text-[11px] text-slate-600 mt-0.5">{{ $complaint->respondent_contact ?? 'No contact' }}</div>
                    <div class="text-[11px] text-slate-500 truncate max-w-[180px]" title="{{ $complaint->respondent_address }}">{{ $complaint->respondent_address }}</div>
                </td>

                <!-- Nature & 5Ws -->
                <td class="hidden md:table-cell px-3 py-3 text-xs" data-label="Nature">
                    <p class="font-medium text-slate-800 line-clamp-2" title="{{ $complaint->what_happened }}">{{ $complaint->what_happened }}</p>
                    <div class="mt-1 text-[11px] text-slate-500 flex items-center gap-1.5">
                        <i class="fa-solid fa-location-dot text-slate-400"></i>
                        <span class="truncate max-w-[180px]">{{ $complaint->where_happened ?: 'Barangay Calarian' }}</span>
                    </div>
                    @if($complaint->case_type_suggestion)
                        <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">
                            {{ $complaint->case_type_suggestion }}
                        </span>
                    @endif
                </td>

                <!-- Status -->
                <td class="px-3 py-3 text-xs" data-label="Status">
                    <x-ui.badge :color="$currentColor" :dot="true">
                        {{ ucfirst($complaint->status) }}
                    </x-ui.badge>
                    @if($complaint->status === 'docketed' && $complaint->case)
                        <div class="mt-1">
                            <a href="{{ route('admin.cases.show', $complaint->case) }}" class="text-[10px] font-mono font-bold text-blue-600 hover:underline">
                                {{ $complaint->case->case_number }}
                            </a>
                        </div>
                    @endif
                </td>

                <!-- Actions -->
                <td class="py-3 pl-3 pr-4 sm:pr-6 text-right text-xs" data-label="Actions">
                    <a href="{{ route('admin.complaints.show', $complaint) }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-md shadow-xs transition-colors"
                       title="Review and assess complaint">
                        <i class="fa-solid fa-folder-open text-[11px]"></i>
                        <span>Review</span>
                    </a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="py-12">
                    <x-ui.empty-state
                        title="No Complaints in Queue"
                        description="There are currently no formal citizen complaints matching the active filter criteria."
                    />
                </td>
            </tr>
        @endforelse

        @if($complaints->hasPages())
            <x-slot:footer>
                <div class="p-3">
                    {{ $complaints->links() }}
                </div>
            </x-slot:footer>
        @endif
    </x-ui.table>

</div>
@endsection
