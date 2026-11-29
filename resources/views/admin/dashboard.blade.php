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

<section class="card rounded-2xl bg-white p-4 sm:p-5 shadow-sm border border-slate-100 mb-6" aria-label="Dashboard report filters">
  <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 mb-4">
    <div>
      <h2 class="text-sm font-bold text-slate-900 m-0">Report filters</h2>
      <p class="text-xs text-slate-500 mt-1 mb-0">These filters apply to report cards and charts. Dates use the submitted date; status is each concern's current status.</p>
    </div>
    <span class="text-xs text-slate-500 whitespace-nowrap">Snapshot as of {{ $asOf->format('M d, Y g:i A') }} ({{ config('app.timezone') }})</span>
  </div>

  <form method="GET" action="{{ route('admin.dashboard') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    @if($errors->any())
      <div class="sm:col-span-2 lg:col-span-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
        <p class="font-semibold mb-1">Some report filters were not applied:</p>
        <ul class="list-disc pl-5 mb-0">
          @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif
    <div>
      <label for="dashboard-date-from" class="block text-xs font-semibold text-slate-700 mb-1">Submitted from</label>
      <input id="dashboard-date-from" type="date" name="date_from" value="{{ old('date_from', $dashboardFilters['date_from'] ?? '') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
      @error('date_from')
        <p class="text-xs text-red-700 mt-1" role="alert">{{ $message }}</p>
      @enderror
    </div>
    <div>
      <label for="dashboard-date-to" class="block text-xs font-semibold text-slate-700 mb-1">Submitted to</label>
      <input id="dashboard-date-to" type="date" name="date_to" value="{{ old('date_to', $dashboardFilters['date_to'] ?? '') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
      @error('date_to')
        <p class="text-xs text-red-700 mt-1" role="alert">{{ $message }}</p>
      @enderror
    </div>
    <div>
      <label for="dashboard-status" class="block text-xs font-semibold text-slate-700 mb-1">Current status</label>
      <select id="dashboard-status" name="status" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
        <option value="all">All statuses</option>
        @foreach(\App\Models\Report::STATUSES as $statusValue => $statusLabel)
          <option value="{{ $statusValue }}" @selected(($dashboardFilters['status'] ?? 'all') === $statusValue)>{{ $statusLabel }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="dashboard-category" class="block text-xs font-semibold text-slate-700 mb-1">Current category</label>
      <select id="dashboard-category" name="current_category_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
        <option value="">All categories</option>
        <option value="unclassified" @selected(($dashboardFilters['current_category_id'] ?? '') === 'unclassified')>Unclassified</option>
        @foreach($filterCategories as $category)
          <option value="{{ $category->id }}" @selected((string) ($dashboardFilters['current_category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="dashboard-purok" class="block text-xs font-semibold text-slate-700 mb-1">Purok</label>
      <select id="dashboard-purok" name="purok_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
        <option value="">All Puroks</option>
        <option value="unassigned" @selected(($dashboardFilters['purok_id'] ?? '') === 'unassigned')>Unassigned</option>
        @foreach($filterPuroks as $purok)
          <option value="{{ $purok->id }}" @selected((string) ($dashboardFilters['purok_id'] ?? '') === (string) $purok->id)>{{ $purok->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="dashboard-office" class="block text-xs font-semibold text-slate-700 mb-1">Office</label>
      <select id="dashboard-office" name="office_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
        <option value="">All offices</option>
        <option value="unassigned" @selected(($dashboardFilters['office_id'] ?? '') === 'unassigned')>Unassigned</option>
        @foreach($filterOffices as $office)
          <option value="{{ $office->id }}" @selected((string) ($dashboardFilters['office_id'] ?? '') === (string) $office->id)>{{ $office->name }}</option>
        @endforeach
      </select>
    </div>
    @if($canViewReports)
      <div>
        <label for="dashboard-assignee" class="block text-xs font-semibold text-slate-700 mb-1">Assignee</label>
        <select id="dashboard-assignee" name="assigned_to" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
          <option value="">All assignees</option>
          <option value="unassigned" @selected(($dashboardFilters['assigned_to'] ?? '') === 'unassigned')>Unassigned</option>
          @foreach($filterAssignees as $assignee)
            <option value="{{ $assignee->id }}" @selected((string) ($dashboardFilters['assigned_to'] ?? '') === (string) $assignee->id)>{{ $assignee->name }}</option>
          @endforeach
        </select>
      </div>
    @endif
    <div>
      <label for="dashboard-emergency" class="block text-xs font-semibold text-slate-700 mb-1">Emergency</label>
      <select id="dashboard-emergency" name="emergency" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
        <option value="all" @selected(($dashboardFilters['emergency'] ?? 'all') === 'all')>All concerns</option>
        <option value="1" @selected(($dashboardFilters['emergency'] ?? 'all') === '1')>Emergency only</option>
        <option value="0" @selected(($dashboardFilters['emergency'] ?? 'all') === '0')>Non-emergency only</option>
      </select>
    </div>
    <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center justify-between gap-3 pt-1">
      <p class="text-xs text-slate-500 m-0">Report totals count concern records by submission date; case and referral panels are separate all-time snapshots. Date/time definitions remain provisional.</p>
      <div class="flex items-center gap-2">
        <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center min-h-10 px-3 text-sm font-semibold text-slate-600 border border-slate-300 rounded-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Clear filters</a>
        <button type="submit" class="inline-flex items-center min-h-10 px-4 text-sm font-semibold text-white bg-slate-900 rounded-lg hover:bg-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">Apply filters</button>
      </div>
    </div>
  </form>
</section>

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

@if(!empty($casesEnabled) && !empty($caseMetrics))
{{-- Case Docket KPIs (Katarungang Pambarangay) --}}
<section class="mb-6" aria-label="Katarungang Pambarangay Case Metrics">
  <div class="flex items-center justify-between mb-3">
    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 flex items-center gap-2">
      <i class="fa-solid fa-scale-balanced text-blue-600"></i>
      <span>Katarungang Pambarangay & Blotter Docket</span>
    </h3>
    <span class="text-xs text-slate-400">Provisional all-time snapshot · visible cases only</span>
  </div>
  <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-4">
    <x-ui.kpi-card title="Open Cases" :value="$caseMetrics['open_cases']" color="blue" icon="fa-solid fa-folder-open" />
    <x-ui.kpi-card title="Newly Filed" :value="$caseMetrics['cases_filed']" color="slate" icon="fa-solid fa-file-circle-plus" />
    <x-ui.kpi-card title="Settled" :value="$caseMetrics['cases_settled']" color="green" icon="fa-solid fa-handshake" />
    <x-ui.kpi-card title="Escalated / CFA" :value="$caseMetrics['ready_for_next']" color="amber" icon="fa-solid fa-gavel" />
    <x-ui.kpi-card title="Avg Days to Settle" :value="$caseMetrics['avg_days_to_settle']" color="blue" icon="fa-solid fa-clock" unit="days" />
    <x-ui.kpi-card title="Overdue Cases" :value="$caseMetrics['overdue_cases']" :color="$caseMetrics['overdue_cases'] > 0 ? 'red' : 'green'" icon="fa-solid fa-calendar-xmark" />
  </div>
</section>
@endif

{{-- 1. KPI Row (4 Cards, DASH Style, Responsive Grid) --}}
<section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6 mb-6" aria-label="Operational metrics">
  
  {{-- Card 1: Needs attention (Merged Overdue + High/Critical) --}}
  @if($canViewReports)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['attention' => '1'])) }}"
       class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500 whitespace-nowrap">Needs attention</span>
      <div class="text-3xl font-bold tracking-tight text-red-600 mt-1">
        {{ $needsAttentionCount ?: 'All clear' }}
      </div>
      <span class="text-xs text-slate-400 mt-1 truncate block">
        {{ $counts['overdue'] }} overdue · {{ $counts['high_or_critical'] }} high priority
      </span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-red-50 text-red-600 group-hover:scale-105 transition-transform" aria-hidden="true">
      <i class="fa-solid fa-triangle-exclamation text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

  {{-- Intake volume ignores the current-status filter by definition. --}}
  @if($canViewReports)
    <a href="{{ route('admin.reports.index', $submissionQueueFilters) }}" class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Submitted</span>
      <div class="text-3xl font-bold tracking-tight text-slate-800 mt-1">{{ $counts['submitted'] }}</div>
      <span class="text-xs text-slate-400 mt-1">All current statuses in selected date range</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-slate-100 text-slate-600" aria-hidden="true">
      <i class="fa-solid fa-inbox text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

  @if($canViewReports && $canOpenReviewQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['awaiting_review' => '1'])) }}" class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Awaiting review</span>
      <div class="text-3xl font-bold tracking-tight text-amber-700 mt-1">{{ $counts['awaiting_review'] }}</div>
      <span class="text-xs text-slate-400 mt-1">Submitted or under review</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-amber-50 text-amber-700" aria-hidden="true">
      <i class="fa-solid fa-magnifying-glass text-lg"></i>
    </div>
  @if($canViewReports && $canOpenReviewQueue)</a>@else</div>@endif

  @if($canViewReports)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['overdue' => '1'])) }}" class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Overdue</span>
      <div class="text-3xl font-bold tracking-tight text-red-600 mt-1">{{ $counts['overdue'] }}</div>
      <span class="text-xs text-slate-400 mt-1">Open concerns past due date</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-red-50 text-red-600" aria-hidden="true">
      <i class="fa-solid fa-calendar-xmark text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

  @if($canViewReports && $canOpenReferredQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['status' => 'referred'])) }}" class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Referred concerns</span>
      <div class="text-3xl font-bold tracking-tight text-slate-700 mt-1">{{ $counts['referred'] }}</div>
      <span class="text-xs text-slate-400 mt-1">Concern records; referral records are separate</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-slate-100 text-slate-600" aria-hidden="true">
      <i class="fa-solid fa-share-nodes text-lg"></i>
    </div>
  @if($canViewReports && $canOpenReferredQueue)</a>@else</div>@endif

  @if($canViewReports && $canOpenReopenedQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['status' => 'reopened'])) }}" class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Reopened</span>
      <div class="text-3xl font-bold tracking-tight text-red-600 mt-1">{{ $counts['reopened'] }}</div>
      <span class="text-xs text-slate-400 mt-1">Current concern status</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-red-50 text-red-600" aria-hidden="true">
      <i class="fa-solid fa-arrow-rotate-left text-lg"></i>
    </div>
  @if($canViewReports && $canOpenReopenedQueue)</a>@else</div>@endif

  {{-- Card 2: In progress --}}
  @if($canViewReports && $canOpenInProgressQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['status' => 'in_progress'])) }}"
       class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500 whitespace-nowrap">In progress</span>
      <div class="text-3xl font-bold tracking-tight text-blue-600 mt-1">
        {{ $counts['in_progress'] }}
      </div>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-blue-50 text-blue-600 group-hover:scale-105 transition-transform" aria-hidden="true">
      <i class="fa-solid fa-screwdriver-wrench text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

  {{-- Card 3: Awaiting resident --}}
  @if($canViewReports && $canOpenAwaitingResidentQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['awaiting_resident' => '1'])) }}"
       class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500 whitespace-nowrap">Awaiting resident</span>
      <div class="text-3xl font-bold tracking-tight text-slate-700 mt-1">
        {{ $counts['awaiting_resident'] }}
      </div>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-slate-100 text-slate-600 group-hover:scale-105 transition-transform" aria-hidden="true">
      <i class="fa-solid fa-user-clock text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

  {{-- Card 4: Resolved --}}
  @if($canViewReports && $canOpenResolvedQueue)
    <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['status' => 'resolved'])) }}"
       class="card rounded-2xl bg-white p-6 shadow-sm hover:shadow-md transition-all duration-200 border border-slate-100 flex items-center justify-between group min-h-[110px] text-decoration-none">
  @else
    <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between min-h-[110px]">
  @endif
    <div class="flex flex-col justify-center min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500 whitespace-nowrap">Resolved</span>
      <div class="text-3xl font-bold tracking-tight text-emerald-600 mt-1">
        {{ $counts['resolved'] }}
      </div>
      @if($averageResolutionHours !== null)
        <span class="text-xs text-slate-400 mt-1 truncate block">
          {{ $averageResolutionHours }} h avg resolution
        </span>
      @endif
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-emerald-50 text-emerald-600 group-hover:scale-105 transition-transform" aria-hidden="true">
      <i class="fa-solid fa-circle-check text-lg"></i>
    </div>
  @if($canViewReports)</a>@else</div>@endif

</section>

{{-- 2. Main Operational Grid (xl:grid-cols-3) --}}
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6 items-start">

  {{-- Left (2 columns): "Needs attention" Table Card --}}
  @if($canViewReports)
  <div class="xl:col-span-2">
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
      <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100 flex-wrap gap-2">
        <div class="flex items-center gap-2.5">
          <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" aria-hidden="true">
            <i class="fa-solid fa-bell text-sm"></i>
          </div>
          <div>
            <h2 class="text-base font-bold text-slate-900 m-0">Needs attention</h2>
            <p class="text-xs text-slate-500 m-0">Highest-priority open reports ordered by urgency and deadline.</p>
          </div>
        </div>
        <div class="flex items-center gap-2">
          <a href="{{ route('admin.reports.index', array_merge($dashboardQueueFilters, ['attention' => '1'])) }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800 transition-colors inline-flex items-center gap-1">
            View all <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
          </a>
          <button type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-50 transition-colors" aria-label="Card options">
            <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
          </button>
        </div>
      </div>

      <div class="table-wrap overflow-hidden">
        <table class="data-table data-table-cards w-full text-left border-collapse" style="table-layout:fixed;">
          <thead>
            <tr class="bg-slate-50/80 text-slate-500 text-xs font-semibold uppercase tracking-wider">
              <th class="py-3 px-3.5 rounded-l-lg w-[45%]">Report</th>
              <th class="py-3 px-3.5 w-[25%]">Location</th>
              <th class="py-3 px-3.5 w-[20%]">Status</th>
              <th class="py-3 px-3.5 text-right rounded-r-lg w-[10%]"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            @forelse($needsAttentionReports as $report)
              @php
                $relativeAge = $report->created_at->diffForHumans(null, true);
                if ($report->is_emergency) {
                  $statusPillClass = 'bg-red-50 text-red-700 border-red-200';
                  $statusPillText = 'Emergency';
                } elseif ($report->due_at && $report->due_at->isPast()) {
                  $statusPillClass = 'bg-red-50 text-red-700 border-red-200';
                  $statusPillText = 'Overdue · ' . $relativeAge;
                } elseif ($report->urgency === 'Critical') {
                  $statusPillClass = 'bg-red-50 text-red-700 border-red-200';
                  $statusPillText = 'Critical · ' . $relativeAge;
                } elseif ($report->reopened_count > 0) {
                  $statusPillClass = 'bg-amber-50 text-amber-800 border-amber-200';
                  $statusPillText = 'Reopened · ' . $relativeAge;
                } else {
                  $statusPillClass = 'bg-blue-50 text-blue-700 border-blue-200';
                  $statusPillText = 'New · ' . $relativeAge;
                }
              @endphp
              <tr class="hover:bg-slate-50/80 transition-colors cursor-pointer group" tabindex="0" role="link"
                  aria-label="Open report {{ $report->tracking_code }}"
                  onclick="window.location='{{ route('admin.reports.show', $report) }}'"
                  onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location='{{ route('admin.reports.show', $report) }}';}">
                <td data-label="Report" class="py-3 px-3.5">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono font-bold text-xs text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md">{{ $report->tracking_code }}</span>
                    @if($report->category)
                      <span class="text-[11px] font-medium text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md">{{ $report->category->name }}</span>
                    @endif
                  </div>
                  @if($report->description)
                    <p class="text-xs text-slate-600 mt-1 line-clamp-2 m-0 max-w-md">{{ $report->description }}</p>
                  @endif
                </td>
                <td data-label="Location" class="py-3 px-3.5 text-xs text-slate-600 whitespace-nowrap">
                  @if($report->purok)
                    <div class="inline-flex items-center gap-1.5 font-medium">
                      <i class="fa-solid fa-location-dot text-slate-400 text-[11px]" aria-hidden="true"></i>
                      <span>{{ $report->purok->name }}</span>
                    </div>
                  @else
                    <span class="text-slate-400">Calarian</span>
                  @endif
                </td>
                <td data-label="Status" class="py-3 px-3.5 whitespace-nowrap">
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $statusPillClass }}">
                    {{ $statusPillText }}
                  </span>
                </td>
                <td data-label="" class="py-3 px-3.5 text-right whitespace-nowrap">
                  <span class="w-7 h-7 rounded-full inline-flex items-center justify-center text-slate-400 group-hover:text-blue-600 group-hover:bg-blue-50 transition-all">
                    <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                  </span>
                </td>
              </tr>
            @empty
              <tr>
                <td class="table-empty py-8 text-center" colspan="4">
                  <div class="flex flex-col items-center justify-center gap-2 text-slate-400">
                    <i class="fa-solid fa-circle-check text-2xl text-emerald-500" aria-hidden="true"></i>
                    <span class="text-xs font-medium text-slate-600">No reports need attention right now.</span>
                  </div>
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
  </div>
  @else
    <div class="xl:col-span-2">
      <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100" aria-label="Report record access">
        <h2 class="text-base font-bold text-slate-900 m-0">Needs attention</h2>
        <p class="text-sm text-slate-600 mt-2 mb-0">Dashboard access shows aggregate report metrics only. Report-level access is required to view individual concerns.</p>
      </section>
    </div>
  @endif

  {{-- Right (1 column): Compact Gemini Insights Card --}}
  <div class="xl:col-span-1">
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between" aria-labelledby="dashboard-insights-heading">
      <div>
        <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100">
          <div class="flex items-center gap-2">
            <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center" aria-hidden="true">
              <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
            </div>
            <div>
              <h2 id="dashboard-insights-heading" class="text-base font-bold text-slate-900 m-0">Gemini dashboard insights</h2>
              <p class="text-xs text-slate-500 m-0">Operational takeaways</p>
            </div>
          </div>
          <button type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-50 transition-colors" aria-label="Insights options">
            <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
          </button>
        </div>

        @php
          $actionableInsights = array_slice($dashboardInsights, 0, 3);
        @endphp
        @if(!empty($actionableInsights))
          <ul class="space-y-3 m-0 p-0 list-none">
            @foreach($actionableInsights as $insight)
              <li class="flex items-start gap-2.5 text-xs text-slate-700 leading-relaxed">
                <i class="fa-solid fa-lightbulb text-amber-500 mt-0.5 flex-shrink-0" aria-hidden="true"></i>
                <span>{{ $insight }}</span>
              </li>
            @endforeach
          </ul>
        @else
          <div class="dashboard-insights-empty py-6 text-center">
            <i class="fa-solid fa-chart-line text-slate-400 text-xl mb-2" aria-hidden="true"></i>
            <p class="empty-state text-xs text-slate-500 leading-relaxed">Insights are temporarily unavailable. Review the dashboard totals and report trends above.</p>
          </div>
        @endif
      </div>

      {{-- Show Pending duplicates only if > 0 --}}
      @if($pendingDuplicateCount > 0)
        <div class="mt-4 pt-3 border-t border-slate-100">
          @if($canViewReports)
            <a href="{{ route('admin.reports.index') }}" class="flex items-center justify-between p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-medium hover:bg-amber-100 transition-colors">
          @else
            <div class="flex items-center justify-between p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-medium">
          @endif
            <span class="flex items-center gap-2">
              <i class="fa-solid fa-copy text-amber-600" aria-hidden="true"></i>
              <span>Pending duplicates</span>
            </span>
            <strong class="px-2 py-0.5 rounded-full bg-amber-200 text-amber-900 text-xs">{{ $pendingDuplicateCount }}</strong>
          @if($canViewReports)</a>@else</div>@endif
        </div>
      @endif
    </section>
  </div>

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
