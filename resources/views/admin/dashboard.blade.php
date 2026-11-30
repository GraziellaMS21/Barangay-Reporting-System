@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page-heading', 'Dashboard')

@section('content')
@php
  $needsAttentionCount = $counts['needs_attention'];
  $userName = auth()->user()?->name ?? 'Official';
  $statusFilter = $dashboardFilters['status'] ?? 'all';
  $submissionQueueFilters = $dashboardQueueFilters;
  unset($submissionQueueFilters['status']);
  $canOpenReviewQueue = in_array($statusFilter, ['all', 'submitted', 'under_review'], true);
  $canOpenInProgressQueue = $statusFilter === 'all' || $statusFilter === 'in_progress';
  $canOpenAwaitingResidentQueue = in_array($statusFilter, ['all', 'needs_info', 'awaiting_confirmation'], true);
  $canOpenReferredQueue = $statusFilter === 'all' || $statusFilter === 'referred';
  $canOpenReopenedQueue = $statusFilter === 'all' || $statusFilter === 'reopened';
  $canOpenResolvedQueue = $statusFilter === 'all' || $statusFilter === 'resolved';
@endphp

{{-- Slim Page Header: "Good day, {name}" on left, quick actions on right --}}
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
  <div>
    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Good day, {{ $userName }}</h1>
    <p class="text-sm text-slate-500 mt-0.5">{{ now()->format('l, F j, Y') }}</p>
  </div>
  <div class="flex items-center gap-2.5 flex-wrap">
    @if($canViewReports)
      <a href="{{ route('admin.reports.index') }}" class="dashboard-action-btn dashboard-action-primary">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        <span>Report queue</span>
      </a>
      <a href="{{ route('admin.reports.index', ['my_cases' => 1]) }}" class="dashboard-action-btn">
        <i class="fa-solid fa-user-check" aria-hidden="true"></i>
        <span>My cases</span>
      </a>
      <a href="{{ route('admin.map') }}" class="dashboard-action-btn">
        <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i>
        <span>Staff map</span>
      </a>
    @endif
  </div>
</div>



{{-- Emergency Alert Banner --}}
@if($counts['emergency'] > 0)
  <div class="emergency-dashboard-alert mb-6 rounded-2xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-red-50 border border-red-200" role="alert">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 rounded-full bg-red-100 text-red-600 flex items-center justify-center flex-shrink-0" aria-hidden="true">
        <i class="fa-solid fa-triangle-exclamation text-lg"></i>
      </div>
      <div>
        <strong class="text-red-900 font-semibold block">{{ $counts['emergency'] }} emergency report{{ $counts['emergency'] === 1 ? '' : 's' }} need immediate staff review</strong>
        <span class="text-xs text-red-700">This system is not monitored in real time. Verify flagged emergency reports immediately.</span>
      </div>
    </div>
    @if($canViewReports)
      <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['emergency' => '1'])) }}" class="emergency-alert-cta whitespace-nowrap px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-xl transition-colors inline-flex items-center gap-2 self-start md:self-auto">
        Review emergency reports <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
      </a>
    @endif
  </div>
@endif

@php
  $openCases = $caseMetrics['open_cases'] ?? 0;
  $settledCases = $caseMetrics['cases_settled'] ?? 0;
  $overdueCasesCount = $caseMetrics['overdue_cases'] ?? 0;
  $pipeline = [
    'Awaiting review' => $counts['awaiting_review'],
    'In progress' => $counts['in_progress'],
    'Awaiting resident' => $counts['awaiting_resident'],
    'Reopened' => $counts['reopened'],
    'Escalated / CFA (cases)' => $caseMetrics['ready_for_next'] ?? 0,
  ];
  $pipelineMax = max(1, ...array_values($pipeline));
  $queue = $needsAttentionReports->map(fn ($report) => ['type' => 'concern', 'record' => $report])
    ->concat($overdueCases->map(fn ($case) => ['type' => 'case', 'record' => $case]))->take(5);
@endphp
<section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Executive summary">
  <article class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="text-sm font-semibold text-slate-600">Active workload</h2><p class="mt-2 text-3xl font-bold text-slate-900">{{ $counts['open'] + $openCases }}</p><p class="mt-2 text-xs text-slate-500">{{ $counts['open'] }} open concerns ? {{ $openCases }} open cases</p></article>
  <article class="rounded-xl border border-amber-200 bg-white p-5"><h2 class="text-sm font-semibold text-slate-600">Needs attention</h2><p class="mt-2 text-3xl font-bold text-amber-700">{{ $counts['needs_attention'] + $overdueCasesCount }}</p><p class="mt-2 text-xs text-slate-500">{{ $counts['overdue'] + $overdueCasesCount }} overdue ? {{ $counts['high_or_critical'] }} high-priority concerns</p></article>
  <article class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="text-sm font-semibold text-slate-600">Settled / Resolved</h2><p class="mt-2 text-3xl font-bold text-emerald-700">{{ $counts['resolved'] + $settledCases }}</p><p class="mt-2 text-xs text-slate-500">{{ $counts['resolved'] }} resolved concerns ? {{ $settledCases }} settled cases</p><p class="text-xs text-slate-500">{{ $averageResolutionHours !== null ? $averageResolutionHours.' h average concern resolution' : 'Concern resolution average unavailable' }}</p></article>
  <article class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="text-sm font-semibold text-slate-600">Avg. days to settle</h2><p class="mt-2 text-3xl font-bold text-slate-900">{{ $caseMetrics ? $caseMetrics['avg_days_to_settle'] : '?' }}</p><p class="mt-2 text-xs text-slate-500">Formal cases, filing to settlement</p></article>
</section>
<p class="text-xs text-slate-500">Concern figures reflect any filters supplied in the URL. Formal case figures are all-time visible cases. Totals count records; linked concerns and cases may both be counted. Formal cases have no high-priority classification.</p>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-2 items-start">
  <section class="rounded-xl border border-slate-200 bg-white p-6" aria-labelledby="pipeline-heading">
    <h2 id="pipeline-heading" class="text-base font-bold text-slate-900">Status breakdown</h2><p class="mt-1 text-xs text-slate-500">Filtered concerns and all-time formal cases; categories shown are separate status groups.</p>
    <ul class="mt-5 space-y-4">
      @foreach($pipeline as $label => $value)
        <li><div class="flex justify-between gap-4 text-sm"><span>{{ $label }}</span><strong>{{ $value }}</strong></div><div class="mt-1 h-2 rounded-full bg-slate-100" aria-hidden="true"><div class="h-2 rounded-full bg-slate-400" style="width: {{ ($value / $pipelineMax) * 100 }}%"></div></div></li>
      @endforeach
    </ul>
  </section>
  <section class="rounded-xl border border-slate-200 bg-white p-6" aria-labelledby="priority-heading">
    <h2 id="priority-heading" class="text-base font-bold text-slate-900">Priority &amp; Overdue Action Queue</h2><p class="mt-1 text-xs text-slate-500">Up to five filtered concerns and overdue visible formal cases.</p>
    <div class="mt-4 overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b border-slate-200 text-xs text-slate-500"><th class="py-3">Record</th><th class="py-3">Attention</th><th class="py-3 text-right">Action</th></tr></thead><tbody>
      @forelse($queue as $item)
        @php $record = $item['record']; @endphp
        <tr class="border-b border-slate-100"><td class="py-3 pr-3">{{ $item['type'] === 'case' ? $record->case_number : $record->tracking_code }}<span class="block text-xs text-slate-500">{{ $item['type'] === 'case' ? 'Formal case' : 'Concern' }}</span></td><td class="py-3 pr-3 text-amber-700">{{ $item['type'] === 'case' || ($record->due_at && $record->due_at->isPast()) ? 'Overdue' : 'High priority' }}</td><td class="py-3 text-right"><a class="font-semibold text-blue-700" href="{{ $item['type'] === 'case' ? route('admin.cases.show', $record) : route('admin.reports.show', $record) }}">View</a></td></tr>
      @empty
        <tr><td colspan="3" class="py-5 text-slate-500">No items currently need attention.</td></tr>
      @endforelse
    </tbody></table></div>
  </section>
</div>

@if($canManageReferrals)
{{-- 3. Referrals Needing Attention Table (Full Width) --}}
<section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 mb-6" aria-labelledby="referrals-attention-heading">
  <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100 flex-wrap gap-2">
    <div class="flex items-center gap-2.5">
      <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" aria-hidden="true">
        <i class="fa-solid fa-building-shield text-sm"></i>
      </div>
      <div>
        <h2 id="referrals-attention-heading" class="text-base font-bold text-slate-900 m-0">Referrals needing attention</h2>
        <p class="text-xs text-slate-500 m-0">All-time referral records awaiting dispatch or follow-up; independent of report filters.</p>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <a href="{{ route('admin.referrals.index') }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800 transition-colors inline-flex items-center gap-1">
        All referrals ({{ $pendingReferralCount }}) <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
      </a>
      <button type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-50 transition-colors" aria-label="Referrals options">
        <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
      </button>
    </div>
  </div>

  <div class="table-wrap overflow-hidden">
    <table class="data-table data-table-cards w-full text-left border-collapse" style="table-layout:fixed;">
      <thead>
        <tr class="bg-slate-50/80 text-slate-500 text-xs font-semibold uppercase tracking-wider">
          <th class="py-3 px-3.5 rounded-l-lg w-[28%]">REF no.</th>
          <th class="py-3 px-3.5 w-[28%]">Agency</th>
          <th class="py-3 px-3.5 w-[20%]">Status</th>
          <th class="py-3 px-3.5 w-[16%]">Follow-up</th>
          <th class="py-3 px-3.5 text-right rounded-r-lg w-[8%]"><span class="sr-only">Actions</span></th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @forelse($pendingReferrals as $referral)
          @php($referralOverdue = $referral->isOverdue())
          @php($referralLabel = $referral->reference_no ?? ($canViewReports ? $referral->report?->tracking_code : null) ?? ($canViewCases ? $referral->case?->case_number : null) ?? 'Referral')
          @php($referralUrl = $referral->report_id && $canViewReports ? route('admin.reports.show', $referral->report_id) : ($referral->case_id && $canViewCases ? route('admin.cases.show', $referral->case_id) : route('admin.referrals.index')))
          <tr class="hover:bg-slate-50/80 transition-colors cursor-pointer group" tabindex="0" role="link"
              aria-label="Open referral {{ $referralLabel }}"
              onclick="window.location='{{ $referralUrl }}'"
              onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location='{{ $referralUrl }}';}">
            <td data-label="REF no." class="py-3 px-3.5">
              <div class="font-mono font-bold text-xs text-blue-700">{{ $referral->reference_no ?? 'Not assigned' }}</div>
              @if($canViewReports && $referral->report?->tracking_code)
                <div class="text-[11px] text-slate-400 flex items-center gap-1 mt-0.5">
                  <i class="fa-solid fa-ticket text-[10px]" aria-hidden="true"></i>
                  <span>{{ $referral->report->tracking_code }}</span>
                </div>
              @elseif($canViewCases && $referral->case?->case_number)
                <div class="text-[11px] text-slate-400 flex items-center gap-1 mt-0.5">
                  <i class="fa-solid fa-scale-balanced text-[10px]" aria-hidden="true"></i>
                  <span>{{ $referral->case->case_number }}</span>
                </div>
              @endif
            </td>
            <td data-label="Agency" class="py-3 px-3.5">
              <div class="font-semibold text-xs text-slate-800">{{ $referral->office?->name }}</div>
              @if($referral->office?->type)
                <span class="inline-block text-[10px] font-medium uppercase px-1.5 py-0.2 bg-slate-100 text-slate-600 rounded mt-0.5">{{ $referral->office->type }}</span>
              @endif
            </td>
            <td data-label="Status" class="py-3 px-3.5 whitespace-nowrap">
              @if($referral->status === 'prepared')
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                  <i class="fa-solid fa-paper-plane text-[10px]" aria-hidden="true"></i> Not sent
                </span>
              @elseif($referralOverdue)
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200">
                  <i class="fa-solid fa-triangle-exclamation text-[10px]" aria-hidden="true"></i> Follow-up overdue
                </span>
              @else
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                  <i class="fa-solid fa-clock text-[10px]" aria-hidden="true"></i> {{ \App\Models\Referral::STATUSES[$referral->status] ?? $referral->status }}
                </span>
              @endif
            </td>
            <td data-label="Follow-up" class="py-3 px-3.5 whitespace-nowrap text-xs">
              @if($referral->follow_up_at)
                <span class="{{ $referralOverdue ? 'text-red-700 font-bold' : 'text-slate-700 font-medium' }}">
                  @if($referralOverdue)
                    <i class="fa-solid fa-clock-rotate-left mr-1 text-[11px]" aria-hidden="true"></i>
                  @endif
                  {{ $referral->follow_up_at->format('M d, Y') }}
                </span>
              @else
                <span class="text-slate-400">Not scheduled</span>
              @endif
            </td>
            <td data-label="" class="py-3 px-3.5 text-right whitespace-nowrap">
              <span class="w-7 h-7 rounded-full inline-flex items-center justify-center text-slate-400 group-hover:text-blue-600 group-hover:bg-blue-50 transition-all">
                <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
              </span>
            </td>
          </tr>
        @empty
          <tr>
            <td class="table-empty py-8 text-center" colspan="5">
              <div class="flex flex-col items-center justify-center gap-2 text-slate-400">
                <i class="fa-solid fa-check text-2xl text-emerald-500" aria-hidden="true"></i>
                <span class="text-xs font-medium text-slate-600">No referrals need attention.</span>
              </div>
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
@endif

{{-- 4. Analytics Section (2-Column Row) --}}
<section class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6" aria-label="Report analytics">
  
  {{-- Chart 1: Reports by category (horizontal-bar chart) --}}
  @php($categoryChart = $chartData['category'])
  <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
    <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
      <div>
        <h2 class="text-base font-bold text-slate-900 m-0">Reports by category</h2>
        <p class="text-xs text-slate-500 m-0">Distribution of non-emergency reports across barangay categories.</p>
      </div>
      <button type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-50 transition-colors" aria-label="Category chart options">
        <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
      </button>
    </div>
    @if(array_sum($categoryChart['counts']) > 0)
      <div class="chart-canvas-wrap h-64 w-full relative" data-report-chart="{{ json_encode($categoryChart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="horizontal-bar"
        @if($canViewReports) data-report-queue-url="{{ route('admin.reports.index') }}" data-dashboard-filters="{{ json_encode($dashboardQueueFilters, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" @endif>
        <canvas role="img" aria-label="Reports by category"></canvas>
      </div>
      @include('admin.partials.dashboard-chart-data-table', ['chart' => $categoryChart, 'canViewReports' => $canViewReports, 'dashboardQueueFilters' => $dashboardQueueFilters])
    @else
      <div class="py-12 text-center text-slate-400">
        <p class="chart-empty-state text-xs">No reports yet.</p>
      </div>
    @endif
  </section>

  {{-- Chart 2: Submission trend (line chart) --}}
  @php($trendChart = $chartData['trend'])
  <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
    <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
      <div>
        <h2 class="text-base font-bold text-slate-900 m-0">Submission trend by {{ $trendChart['unit'] }}</h2>
        <p class="text-xs text-slate-500 m-0">Submissions in the selected range; calendar weeks are used for shorter ranges and months for ranges over six months.</p>
      </div>
      <button type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-50 transition-colors" aria-label="Weekly chart options">
        <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
      </button>
    </div>
    @if(array_sum($trendChart['counts']) > 0)
      <div class="chart-canvas-wrap h-64 w-full relative" data-report-chart="{{ json_encode($trendChart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="line"
        @if($canViewReports) data-report-queue-url="{{ route('admin.reports.index') }}" data-dashboard-filters="{{ json_encode($dashboardQueueFilters, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" @endif>
        <canvas role="img" aria-label="Submission trend by {{ $trendChart['unit'] }}"></canvas>
      </div>
      @include('admin.partials.dashboard-chart-data-table', ['chart' => $trendChart, 'canViewReports' => $canViewReports, 'dashboardQueueFilters' => $dashboardQueueFilters])
    @else
      <div class="py-12 text-center text-slate-400">
        <p class="chart-empty-state text-xs">No reports match this range.</p>
      </div>
    @endif
  </section>

</section>

{{-- 5. Collapsible "More charts & breakdowns" (Collapsed by default) --}}
<details class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 mb-6 group" id="dashboard-more-charts-details">
  <summary class="flex items-center justify-between cursor-pointer list-none select-none">
    <div class="flex items-center gap-3">
      <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center" aria-hidden="true">
        <i class="fa-solid fa-chart-pie text-sm"></i>
      </div>
      <div>
        <span class="text-sm font-bold text-slate-900 block">More charts &amp; breakdowns</span>
        <span class="text-xs text-slate-500">View status pipeline, purok distribution, and urgency breakdown</span>
      </div>
    </div>
    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 group-open:bg-blue-50 group-open:text-blue-700 transition-colors">
      <span id="more-charts-toggle-text">Expand</span>
      <i class="fa-solid fa-chevron-down text-[10px] group-open:rotate-180 transition-transform" aria-hidden="true"></i>
    </span>
  </summary>

  <section class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-6 pt-6 border-t border-slate-100" aria-label="More charts">
    @foreach(['status' => ['Reports by status', 'horizontal-bar'], 'purok' => ['Reports by purok', 'horizontal-bar'], 'urgency' => ['Urgency breakdown', 'bar']] as $key => [$title, $type])
      @php($chart = $chartData[$key])
      <div class="p-4 rounded-xl bg-slate-50/60 border border-slate-100 flex flex-col justify-between">
        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-3">{{ $title }}</h3>
        @if(array_sum($chart['counts']) > 0)
          <div class="chart-canvas-wrap h-52 w-full relative" data-report-chart="{{ json_encode($chart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="{{ $type }}"
            @if($canViewReports) data-report-queue-url="{{ route('admin.reports.index') }}" data-dashboard-filters="{{ json_encode($dashboardQueueFilters, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" @endif>
            <canvas role="img" aria-label="{{ $title }}"></canvas>
          </div>
          @include('admin.partials.dashboard-chart-data-table', ['chart' => $chart, 'canViewReports' => $canViewReports, 'dashboardQueueFilters' => $dashboardQueueFilters])
        @else
          <div class="py-10 text-center text-slate-400">
            <p class="chart-empty-state text-xs">No reports yet.</p>
          </div>
        @endif
      </div>
    @endforeach
  </section>
</details>

@endsection
