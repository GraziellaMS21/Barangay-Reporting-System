@foreach($reports as $report)
    @php
        $expected = $report->workspaceCompletionUpdate?->expected_completion_date;
        $latest = $report->latestWorkspaceActivity;
        $overdue = !in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true)
            && ($expected?->lt(today()) || $report->due_at?->isPast());
    @endphp
    <x-ui.assigned-queue-row :url="route('assignments.show', $report)" :reference="$report->tracking_code"
        :category="$report->category?->name ?? 'Unclassified'"
        :location="collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') ?: 'Location not provided'"
        :priority="$report->urgency" action-label="View concern">
        <x-slot:summary>{{ Str::limit($report->staff_description ?: $report->description, 65) }}</x-slot:summary>
        <x-slot:status>
            @if($report->status === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification')
                <x-ui.badge color="purple">For Verification</x-ui.badge>
            @else
                <x-status-badge :status="$report->status" :show-icon="false" class="text-xs" />
            @endif
        </x-slot:status>
        <x-slot:next>
            <div class="flex flex-wrap gap-1">
                @if($report->status === 'routed')<x-ui.badge>New</x-ui.badge>@endif
                @if($report->thread_unread > 0)<x-ui.badge>{{ $report->thread_unread }} unread</x-ui.badge>@endif
                @if(in_array($report->status, ['routed', 'in_progress'], true) && ($latest?->created_at ?? $report->created_at)->lte(now()->subDays((int) config('reports.stale_update_days', 3))))
                    <x-ui.badge color="amber">No recent update</x-ui.badge>
                @endif
                @if($report->status === 'in_progress' && $latest?->from_status === 'awaiting_confirmation' && $latest?->to_status === 'in_progress')
                    <x-ui.badge color="amber">Returned for rework</x-ui.badge>
                @endif
            </div>
        </x-slot:next>
        <x-slot:target>
            <span class="text-xs text-slate-600">{{ ($expected ?? $report->due_at)?->format('M j, Y') ?? 'Not scheduled' }}</span>
            @if($overdue)<x-ui.badge color="red">Overdue</x-ui.badge>@endif
        </x-slot:target>
    </x-ui.assigned-queue-row>
@endforeach
