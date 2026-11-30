<div class="directory-table-card">
    <form class="directory-filter-toolbar" method="GET" action="{{ route('assignments.index') }}">
        <label for="assignment-status" class="text-sm font-semibold">Status</label>
        <select id="assignment-status" name="status" class="rounded-lg border border-slate-300 p-2 text-sm">
            <option value="">All statuses</option>
            @foreach(\App\Models\Report::STATUSES as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $key === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification' ? 'For Verification' : $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-navy btn-small">Filter</button>
        <span class="ml-auto text-sm text-slate-600">{{ $reports->total() }} concerns</span>
    </form>
    <ul class="divide-y divide-slate-200">
        @forelse($reports as $report)
            @php
                $expected = $report->workspaceCompletionUpdate?->expected_completion_date;
                $latest = $report->latestWorkspaceActivity;
            @endphp
            <li class="grid grid-cols-1 gap-3 px-4 py-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_auto] xl:items-center">
                <div class="min-w-0 break-words">
                    <a class="font-bold text-blue-800 underline-offset-4 hover:underline" href="{{ route('assignments.show', $report) }}">{{ $report->tracking_code }}</a>
                    <p class="text-sm text-slate-700">{{ $report->category?->name ?? 'Unclassified' }} &middot; {{ $report->urgency ?? 'No priority' }}</p>
                    <p class="text-sm text-slate-600">{{ collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') ?: 'Location not provided' }}</p>
                </div>
                <div>
                    @if($report->status === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification')
                        <span class="text-sm font-semibold">For Verification</span>
                    @else
                        <x-status-badge :status="$report->status" />
                    @endif
                    @if($report->thread_unread > 0)<span class="text-xs font-semibold text-blue-800">{{ $report->thread_unread }} unread</span>@endif
                    @if(in_array($report->urgency, ['High', 'Critical'], true))
                        <span class="block text-xs font-bold text-red-700">{{ $report->urgency }} priority</span>
                    @endif
                    @if(in_array($report->status, ['routed', 'in_progress'], true) && ($latest?->created_at ?? $report->created_at)->lte(now()->subDays((int) config('reports.stale_update_days', 3))))
                        <span class="block text-xs font-semibold text-amber-800">No recent update</span>
                    @endif
                    @if($report->status === 'routed')<span class="ml-1 text-xs font-semibold text-blue-700">New</span>@endif
                    @if($report->status === 'in_progress' && $latest?->from_status === 'awaiting_confirmation' && $latest?->to_status === 'in_progress')
                        <span class="text-xs font-semibold text-amber-800">Returned for rework</span>
                    @endif
                </div>
                <div class="text-sm text-slate-600">
                    <span class="block">Expected completion</span>
                    {{ $expected?->format('M j, Y') ?? 'Not scheduled' }}
                    @if(!in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true) && ($expected?->lt(today()) || $report->due_at?->isPast()))
                        <span class="block font-semibold text-red-700">Overdue</span>
                    @endif
                </div>
                <a class="btn btn-outline btn-small justify-self-start" href="{{ route('assignments.show', $report) }}">View concern</a>
            </li>
        @empty
            <li class="p-6 text-sm text-slate-600">No assigned concerns match this filter.</li>
        @endforelse
    </ul>
    @if($reports->hasPages())<div class="p-4">{{ $reports->links() }}</div>@endif
</div>
