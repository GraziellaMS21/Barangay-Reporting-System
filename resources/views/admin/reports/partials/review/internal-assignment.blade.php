@inject('lifecycle', 'App\Services\ReportAssignmentLifecycle')
@php($stages = $lifecycle->stages($report))

<div data-assignment-monitor data-monitor-url="{{ route('admin.reports.assignment-monitor', $report) }}" class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/70 p-3.5">
        <div class="min-w-0 text-xs text-slate-800">
            <div class="text-sm font-bold">{{ $report->office?->name ?? 'Committee not assigned' }}</div>
            <div>Assigned to <strong>{{ $report->status === 'returned_to_staff' ? 'No active assignee' : ($report->assignee?->name ?? 'Unassigned') }}</strong> · {{ $report->category?->name ?? 'Uncategorized' }} · {{ $report->urgency ?? 'Normal' }}</div>
        </div>
        @if($stages[1]['current'])
            <x-ui.badge variant="info">Acknowledged</x-ui.badge>
        @elseif($stages[0]['current'] && $report->status !== 'returned_to_staff')
            <x-status-badge status="routed" />
        @else
            <x-status-badge :status="$report->status" />
        @endif
    </div>
    <x-resolution-pipeline :stages="$stages" />
    <x-updates-feed :entries="$lifecycle->updates($report)" actor="Assignee" :source="$report->assignee?->name ?? 'assignment'" show-internal />

    <div class="flex flex-wrap gap-2">
        @if(auth()->user()?->hasPermission('reports.assign') && in_array($report->status, ['routed', 'in_progress', 'on_hold'], true))
            <button type="button" class="btn btn-small btn-outline" onclick="document.getElementById('reassign-concern').showModal()">Reassign</button>
        @endif
        @if($thread && $report->status !== 'returned_to_staff')
            <button type="button" class="btn btn-small btn-outline" onclick="document.querySelector('[data-dossier-tab=coordination]')?.click(); document.getElementById('thread-body')?.focus()">Message assignee</button>
        @endif
    </div>
    @if($report->status === 'returned_to_staff')
        <p role="status" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            <a href="{{ route('admin.reports.show', $report) }}" class="font-bold underline">Returned to staff</a>
            {{ $report->statusLogs()->where('to_status', 'returned_to_staff')->reorder('id', 'desc')->value('internal_note') }}
        </p>
    @endif
    @if($report->status === 'awaiting_confirmation' && setting('closure_mode', 'resident_confirmation') === 'staff_verification')
        @include('admin.reports.partials.review.verify-assignment')
    @endif
</div>
