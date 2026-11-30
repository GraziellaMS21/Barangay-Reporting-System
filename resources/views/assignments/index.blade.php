@php
    $isAgencyListing = isset($referrals);
    $indexRoute = $isAgencyListing ? 'agency.referrals.index' : 'assignments.index';
    $resultCount = ($isAgencyListing ? $referrals : $reports)->total();
    $defaultStatus = $isAgencyListing ? 'active' : '';
    $statusLabels = $isAgencyListing ? [
        'active' => 'Active',
        'sent' => 'Awaiting acknowledgment',
        'acknowledged' => 'Acknowledged',
        'action_taken' => 'Action taken',
        'in_progress' => 'In progress',
        'on_hold' => 'On hold',
        'returned_to_staff' => 'Returned',
        'closed' => 'Closed',
        'all' => 'All reports',
    ] : ['' => 'All statuses'] + \App\Models\Report::STATUSES;

    if (!$isAgencyListing && setting('closure_mode') === 'staff_verification') {
        $statusLabels['awaiting_confirmation'] = 'For Verification';
    }
@endphp

<div class="grid min-w-0 gap-5">
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="page-heading">
        <h2>Reports</h2>
        <p>{{ $isAgencyListing ? 'Review concerns and case referrals assigned to your agency.' : 'Review community concerns assigned to you.' }}</p>
    </div>
</div>

<x-ui.queue-card>
    <form method="GET" action="{{ route($indexRoute) }}" role="search" class="queue-compact-toolbar">
        <x-ui.queue-search id="queue-search" :value="$search" />
        <label for="assignment-status" class="sr-only">Status</label>
        <select id="assignment-status" name="status" class="order-first w-full min-w-0 max-w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs sm:order-none sm:w-auto">
            @foreach($statusLabels as $key => $label)
                <option value="{{ $key }}" @selected(($status ?? $defaultStatus) === $key)>{{ $label }}@if($isAgencyListing) ({{ $counts[$key] ?? 0 }})@endif</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-navy btn-small">Apply</button>
        @if($search !== '' || ($status ?? $defaultStatus) !== $defaultStatus)
            <a href="{{ route($indexRoute) }}" class="text-xs font-medium text-slate-600 hover:underline">Clear</a>
        @endif
        <span class="ml-auto text-xs text-slate-500">{{ $resultCount }} {{ Str::plural('report', $resultCount) }}</span>
    </form>

    <div class="table-wrap">
        <table class="data-table data-table-queue is-comfortable table-fixed w-full">
            <thead>
                <tr>
                    <th scope="col" class="queue-th-report w-[30%]">Report</th>
                    <th scope="col" class="queue-th-priority w-[12%] hidden md:table-cell">Priority</th>
                    <th scope="col" class="queue-th-status w-[16%] hidden md:table-cell">Status</th>
                    <th scope="col" class="queue-th-next w-[16%]">Next Action</th>
                    <th scope="col" class="queue-th-assignee w-[12%]">Target</th>
                    <th scope="col" class="queue-th-actions w-[14%] text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @if($resultCount === 0 || ($isAgencyListing ? $referrals : $reports)->isEmpty())
                    <x-ui.queue-empty :columns="6" />
                @elseif($isAgencyListing)
                    @include('agency.referrals.partials.report-list')
                @else
                    @include('assignments.partials.report-list')
                @endif
            </tbody>
        </table>
    </div>

    <x-ui.queue-pagination :records="$isAgencyListing ? $referrals : $reports" />
</x-ui.queue-card>
</div>
