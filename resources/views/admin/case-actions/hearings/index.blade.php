@extends('layouts.admin')

@section('title', 'Conciliation Hearings')
@section('page-heading', 'Conciliation Hearings')

@section('content')
<x-ui.queue-header title="Conciliation Hearings"
    subtitle="Mediation and conciliation hearing schedule across all barangay cases." />

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Today's Hearings</span>
            <p class="mt-2 text-3xl font-extrabold text-blue-600">{{ $todayCount }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Upcoming Schedule</span>
            <p class="mt-2 text-3xl font-extrabold text-emerald-600">{{ $upcomingCount }}</p>
        </div>
    </div>

<x-ui.queue-card>
    <x-ui.queue-toolbar :action="route('admin.hearings.index')">
        <x-ui.queue-search name="q" :value="$search" placeholder="Case number, title, or venue..." />
        <label for="hearing-filter" class="sr-only">Schedule</label>
        <select id="hearing-filter" name="filter" class="rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs">
            @foreach(['upcoming' => 'Upcoming', 'today' => 'Today', 'past' => 'Past proceedings', 'all' => 'All hearings'] as $key => $label)
                <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-navy btn-small">Apply</button>
    </x-ui.queue-toolbar>
    <x-ui.queue-table class="table-fixed">
                <thead class="border-b border-slate-200 bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider">
                    <tr>
                        <th class="py-3 px-4 w-[16%]">Date & Time</th>
                        <th class="py-3 px-4 w-[22%]">Case Docket</th>
                        <th class="py-3 px-4 w-[22%]">Parties</th>
                        <th class="py-3 px-4 w-[12%]">Venue</th>
                        <th class="py-3 px-4 w-[12%]">Presided By</th>
                        <th class="py-3 px-4 w-[8%]">Status</th>
                        <th class="py-3 px-4 w-[8%] text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($hearings as $h)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td data-label="Date & Time" class="py-3 px-4 font-bold text-slate-900">
                                {{ $h->scheduled_at?->format('M d, Y · h:i A') }}
                            </td>
                            <td data-label="Case Docket" class="py-3 px-4">
                                <a href="{{ route('admin.cases.show', ['case' => $h->case, 'tab' => 'hearings']) }}" class="font-bold text-blue-600 hover:underline">
                                    {{ $h->case?->case_number }}
                                </a>
                                <p class="text-[11px] text-slate-500 truncate max-w-xs">{{ $h->case?->title }}</p>
                            </td>
                            <td data-label="Parties" class="py-3 px-4">
                                <span class="font-medium text-slate-800">C: {{ $h->case?->complainants?->pluck('full_name')->first() ?? 'N/A' }}</span>
                                <span class="block text-slate-500 text-[11px]">R: {{ $h->case?->respondents?->pluck('full_name')->first() ?? 'N/A' }}</span>
                            </td>
                            <td data-label="Venue" class="py-3 px-4">
                                {{ $h->venue ?? 'Barangay Hall' }}
                            </td>
                            <td data-label="Presided By" class="py-3 px-4">
                                {{ $h->presidedBy?->full_name ?? 'Unassigned' }}
                            </td>
                            <td data-label="Status" class="py-3 px-4">
                                <span class="rounded px-2 py-0.5 text-[11px] font-semibold {{ $h->status === 'held' ? 'bg-emerald-100 text-emerald-800' : ($h->status === 'cancelled' ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800') }}">
                                    {{ ucfirst($h->status) }}
                                </span>
                            </td>
                            <td data-label="Actions" class="py-3 px-4 text-right">
                                <a href="{{ route('admin.cases.show', ['case' => $h->case, 'tab' => 'hearings']) }}" class="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-50 shadow-sm">
                                    View Hearing
                                </a>
                            </td>
                        </tr>
                    @empty
                        <x-ui.queue-empty :columns="7" message="No hearings match your filters." />
                    @endforelse
                </tbody>
    </x-ui.queue-table>
    <x-ui.queue-pagination :records="$hearings" />
</x-ui.queue-card>
@endsection
