@extends('layouts.admin')

@section('title', 'Visual Analytics — Reports & Analytics')
@section('page-heading', 'Reports & Analytics')

@section('content')
<x-ui.page-header title="Visual Analytics & Operational Insights" subtitle="Exploratory visual analytics, operational workloads, and performance trends across barangay concerns and formal records.">
    <x-slot:actions>
        @if($analytics['fiscal_year'])
            <x-ui.badge color="blue">
                Viewing: {{ $analytics['fiscal_year']->label }}
            </x-ui.badge>
        @endif
        @if(auth()->user()?->hasPermission('reports_center.export') || auth()->user()?->role === 'admin')
            <x-ui.button variant="secondary" :href="route('admin.reports-center.analytics.export', array_merge($filters, ['format' => 'print']))" target="_blank">
                <i class="fa-solid fa-print"></i> Print View
            </x-ui.button>
            <x-ui.button variant="primary" :href="route('admin.reports-center.analytics.export', array_merge($filters, ['format' => 'csv']))" data-turbo="false" data-no-loading>
                <i class="fa-solid fa-download"></i> Export CSV
            </x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Advisory & Provenance Badges / Banner --}}
<div class="mb-6 rounded-2xl bg-slate-900 text-slate-100 p-4 shadow-sm border border-slate-800">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-start gap-3">
            <div class="w-8 h-8 rounded-lg bg-blue-600/30 text-blue-400 flex items-center justify-center flex-shrink-0 mt-0.5" aria-hidden="true">
                <i class="fa-solid fa-chart-line text-sm"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs font-bold uppercase tracking-wider text-blue-400">Decision Support System</span>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                        Advisory Analytics
                    </span>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                        Provisional GIS Data
                    </span>
                </div>
                <p class="text-xs text-slate-300 mt-1 leading-relaxed">
                    This section provides visual trend exploration and operational workloads across barangay concerns and formal records.
                </p>
            </div>
        </div>
        <div class="text-xs text-slate-400 whitespace-nowrap self-start md:self-center">
            Updated: {{ $analytics['generated_at']->format('M d, Y h:i A') }}
        </div>
    </div>
</div>

{{-- Filter Card --}}
<section class="card rounded-2xl bg-white p-5 shadow-sm border border-slate-200/80 mb-6" aria-label="Analytics filters">
    <form method="GET" action="{{ route('admin.reports-center.analytics') }}" class="space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-sm font-bold text-slate-900 m-0 flex items-center gap-2">
                <i class="fa-solid fa-filter text-blue-600"></i>
                <span>Filter Analytics Views</span>
            </h2>
            @if(!empty($analytics['applied_filters']))
                <a href="{{ route('admin.reports-center.analytics') }}" class="text-xs font-semibold text-red-600 hover:text-red-800 transition-colors inline-flex items-center gap-1">
                    <i class="fa-solid fa-rotate-left text-[11px]"></i> Reset Filters
                </a>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div>
                <label for="filter-fy" class="block text-xs font-semibold text-slate-700 mb-1">Fiscal Year</label>
                <select id="filter-fy" name="fiscal_year_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:ring-2 focus:ring-blue-600">
                    @foreach($fiscalYears as $fy)
                        <option value="{{ $fy->id }}" @selected(($filters['fiscal_year_id'] ?? $analytics['fiscal_year']?->id) == $fy->id)>
                            {{ $fy->label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-date-from" class="block text-xs font-semibold text-slate-700 mb-1">Date From</label>
                <input id="filter-date-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:ring-2 focus:ring-blue-600">
            </div>

            <div>
                <label for="filter-date-to" class="block text-xs font-semibold text-slate-700 mb-1">Date To</label>
                <input id="filter-date-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:ring-2 focus:ring-blue-600">
            </div>

            <div>
                <label for="filter-category" class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
                <select id="filter-category" name="category_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:ring-2 focus:ring-blue-600">
                    <option value="">All Categories</option>
                    <option value="unclassified" @selected(($filters['category_id'] ?? '') === 'unclassified')>Unclassified</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-purok" class="block text-xs font-semibold text-slate-700 mb-1">Purok</label>
                <select id="filter-purok" name="purok_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:ring-2 focus:ring-blue-600">
                    <option value="">All Puroks</option>
                    <option value="unassigned" @selected(($filters['purok_id'] ?? '') === 'unassigned')>Unknown / Unassigned</option>
                    @foreach($puroks as $purok)
                        <option value="{{ $purok->id }}" @selected(($filters['purok_id'] ?? '') == $purok->id)>{{ $purok->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-lg transition-colors flex items-center justify-center gap-1.5 shadow-sm">
                    <i class="fa-solid fa-magnifying-glass"></i> Filter
                </button>
            </div>
        </div>
    </form>
</section>

{{-- ========================================== --}}
{{-- VIEW 1: Volume Over Time (Concerns, Blotters, Complaints, Cases) --}}
{{-- ========================================== --}}
<section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 mb-6" aria-labelledby="heading-volume">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 mb-4 border-b border-slate-100">
        <div>
            <h3 id="heading-volume" class="text-base font-bold text-slate-900 m-0">1. Intake Volume Over Time</h3>
            <p class="text-xs text-slate-500 m-0 mt-0.5">Recorded concern submissions and formal records grouped by {{ $analytics['volume_over_time']['unit'] }}.</p>
        </div>
        <div class="flex items-center gap-3 text-xs flex-wrap">
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-medium">
                Concerns: <strong>{{ $analytics['volume_over_time']['totals']['concerns'] }}</strong>
            </span>
            @if($analytics['can_view_cases'])
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-medium">
                    Blotters: <strong>{{ $analytics['volume_over_time']['totals']['blotters'] }}</strong>
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 font-medium">
                    Complaints: <strong>{{ $analytics['volume_over_time']['totals']['complaints'] }}</strong>
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-medium">
                    Cases: <strong>{{ $analytics['volume_over_time']['totals']['cases'] }}</strong>
                </span>
            @endif
        </div>
    </div>

    @php($vot = $analytics['volume_over_time'])
    @php($votChart = [
        'labels' => $vot['labels'],
        'counts' => $vot['concerns'],
        'unit' => $vot['unit'],
    ])

    @if(array_sum($vot['concerns']) > 0 || array_sum($vot['blotters']) > 0 || array_sum($vot['complaints']) > 0 || array_sum($vot['cases']) > 0)
        <div class="chart-canvas-wrap h-64 w-full relative mb-6" data-report-chart="{{ json_encode($votChart, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="line">
            <canvas role="img" aria-label="Intake volume over time chart"></canvas>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border border-slate-100 rounded-xl overflow-hidden">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider">
                    <tr>
                        <th class="py-2.5 px-3">Period ({{ $vot['unit'] }})</th>
                        <th class="py-2.5 px-3 text-right">Concerns</th>
                        @if($analytics['can_view_cases'])
                            <th class="py-2.5 px-3 text-right">Blotters</th>
                            <th class="py-2.5 px-3 text-right">Complaints</th>
                            <th class="py-2.5 px-3 text-right">Barangay Cases</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @foreach($vot['labels'] as $idx => $label)
                        <tr class="hover:bg-slate-50/60">
                            <td class="py-2 px-3 font-medium">{{ $label }}</td>
                            <td class="py-2 px-3 text-right font-mono text-blue-700">{{ $vot['concerns'][$idx] ?? 0 }}</td>
                            @if($analytics['can_view_cases'])
                                <td class="py-2 px-3 text-right font-mono text-slate-700">{{ $vot['blotters'][$idx] ?? 0 }}</td>
                                <td class="py-2 px-3 text-right font-mono text-amber-700">{{ $vot['complaints'][$idx] ?? 0 }}</td>
                                <td class="py-2 px-3 text-right font-mono text-emerald-700">{{ $vot['cases'][$idx] ?? 0 }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="py-12 text-center text-slate-400">
            <i class="fa-solid fa-chart-line text-2xl mb-2 text-slate-300" aria-hidden="true"></i>
            <p class="text-xs">No volume records match the selected date range and filters.</p>
        </div>
    @endif
</section>

{{-- ========================================== --}}
{{-- 2-COLUMN ROW: VIEW 2 (Category & Status) & VIEW 4 (Resolution Performance) --}}
{{-- ========================================== --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    {{-- VIEW 2: By Category and Status --}}
    @php($catStatus = $analytics['category_and_status'])
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 flex flex-col justify-between" aria-labelledby="heading-cat-status">
        <div>
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                <div>
                    <h3 id="heading-cat-status" class="text-base font-bold text-slate-900 m-0">2. Concerns by Category &amp; Status</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Distribution across classification categories with open vs resolved counts.</p>
                </div>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                    {{ $catStatus['totals']['total'] }} concerns
                </span>
            </div>

            @if($catStatus['totals']['total'] > 0)
                <div class="chart-canvas-wrap h-56 w-full relative mb-4" data-report-chart="{{ json_encode($catStatus['chart'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="horizontal-bar">
                    <canvas role="img" aria-label="Concerns by category chart"></canvas>
                </div>

                <div class="overflow-x-auto max-h-56 overflow-y-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-semibold sticky top-0">
                            <tr>
                                <th class="py-2 px-2.5">Category</th>
                                <th class="py-2 px-2 text-right">Open</th>
                                <th class="py-2 px-2 text-right">Resolved</th>
                                <th class="py-2 px-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @foreach($catStatus['categories'] as $cat)
                                @if($cat['total'] > 0)
                                    <tr class="hover:bg-slate-50/60">
                                        <td class="py-1.5 px-2.5 font-medium truncate max-w-[150px]">{{ $cat['name'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono text-amber-700">{{ $cat['open'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono text-emerald-700">{{ $cat['resolved'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $cat['total'] }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-12 text-center text-slate-400">
                    <p class="text-xs">No concern records match this selection.</p>
                </div>
            @endif
        </div>
    </section>

    {{-- VIEW 4: Resolution Performance --}}
    @php($res = $analytics['resolution_performance'])
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 flex flex-col justify-between" aria-labelledby="heading-performance">
        <div>
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                <div>
                    <h3 id="heading-performance" class="text-base font-bold text-slate-900 m-0">4. Resolution Performance</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Time to resolve concerns and formal dispute settlement benchmarks.</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                    <span class="text-xs font-semibold text-slate-500 block">Avg Concern Resolution</span>
                    <strong class="text-2xl font-bold text-slate-900 block mt-1">
                        {{ $res['avg_resolution_hours'] !== null ? $res['avg_resolution_hours'].' hrs' : 'N/A' }}
                    </strong>
                    <span class="text-[11px] text-slate-500">
                        {{ $res['avg_resolution_days'] !== null ? '≈ '.$res['avg_resolution_days'].' working days' : 'No timestamped closures' }}
                    </span>
                </div>

                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                    <span class="text-xs font-semibold text-slate-500 block">Concern Closure Rate</span>
                    <strong class="text-2xl font-bold text-emerald-700 block mt-1">
                        {{ $res['resolution_rate'] }}%
                    </strong>
                    <span class="text-[11px] text-slate-500">
                        {{ $res['closed_concerns'] }} closed of {{ $res['total_concerns'] }} total
                    </span>
                </div>

                @if($analytics['can_view_cases'])
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                        <span class="text-xs font-semibold text-slate-500 block">Avg Case Settlement</span>
                        <strong class="text-2xl font-bold text-blue-700 block mt-1">
                            {{ $res['avg_days_to_settle'] !== null ? $res['avg_days_to_settle'].' days' : 'N/A' }}
                        </strong>
                        <span class="text-[11px] text-slate-500">From filing to Lupon settlement</span>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                        <span class="text-xs font-semibold text-slate-500 block">Settled Formal Cases</span>
                        <strong class="text-2xl font-bold text-slate-900 block mt-1">
                            {{ $res['settled_cases'] }}
                        </strong>
                        <span class="text-[11px] text-slate-500">
                            {{ $res['open_cases'] }} active in conciliation
                        </span>
                    </div>
                @endif
            </div>

            <div class="space-y-2 mt-4 pt-4 border-t border-slate-100">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-600">Open concerns pipeline</span>
                    <span class="font-bold text-amber-700">{{ $res['open_concerns'] }} pending resolution</span>
                </div>
                <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                    @php($openPercent = $res['total_concerns'] > 0 ? ($res['open_concerns'] / $res['total_concerns']) * 100 : 0)
                    <div class="h-2 rounded-full bg-amber-500" style="width: {{ $openPercent }}%"></div>
                </div>
            </div>
        </div>

        <p class="text-[11px] text-slate-500 mt-4 leading-normal italic">
            * Average resolution time only accounts for records with verified created_at and resolved_at timestamps.
        </p>
    </section>
</div>

{{-- ========================================== --}}
{{-- VIEW 3: By Purok (concerns + formal records, unknown shown explicitly) --}}
{{-- ========================================== --}}
@php($purokData = $analytics['purok_breakdown'])
<section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 mb-6" aria-labelledby="heading-purok">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 mb-4 border-b border-slate-100">
        <div>
            <h3 id="heading-purok" class="text-base font-bold text-slate-900 m-0">3. Distribution by Purok</h3>
            <p class="text-xs text-slate-500 m-0 mt-0.5">Concerns and formal records per Purok. Unknown/unverified locations are shown separately.</p>
        </div>
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700">
            Total records: {{ $purokData['totals']['grand_total'] }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-1">
            <div class="chart-canvas-wrap h-64 w-full relative" data-report-chart="{{ json_encode($purokData['chart'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-chart-type="horizontal-bar">
                <canvas role="img" aria-label="Records by purok chart"></canvas>
            </div>
        </div>

        <div class="lg:col-span-2 overflow-x-auto">
            <table class="w-full text-left text-xs border border-slate-100 rounded-xl overflow-hidden">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider">
                    <tr>
                        <th class="py-2.5 px-3">Location / Purok</th>
                        <th class="py-2.5 px-3 text-right">Concerns</th>
                        @if($analytics['can_view_cases'])
                            <th class="py-2.5 px-3 text-right">Blotters</th>
                            <th class="py-2.5 px-3 text-right">Complaints</th>
                            <th class="py-2.5 px-3 text-right">Cases</th>
                        @endif
                        <th class="py-2.5 px-3 text-right font-bold">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @foreach($purokData['rows'] as $pRow)
                        <tr class="hover:bg-slate-50/60 {{ $pRow['id'] === 'unassigned' ? 'bg-amber-50/30 font-medium' : '' }}">
                            <td class="py-2 px-3 font-semibold {{ $pRow['id'] === 'unassigned' ? 'text-amber-800' : 'text-slate-900' }}">
                                {{ $pRow['name'] }}
                                @if($pRow['id'] === 'unassigned')
                                    <span class="text-[10px] font-normal text-amber-700 ml-1">(unverified)</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-right font-mono text-blue-700">{{ $pRow['concerns'] }}</td>
                            @if($analytics['can_view_cases'])
                                <td class="py-2 px-3 text-right font-mono text-slate-700">{{ $pRow['blotters'] }}</td>
                                <td class="py-2 px-3 text-right font-mono text-amber-700">{{ $pRow['complaints'] }}</td>
                                <td class="py-2 px-3 text-right font-mono text-emerald-700">{{ $pRow['cases'] }}</td>
                            @endif
                            <td class="py-2 px-3 text-right font-mono font-bold">{{ $pRow['total'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="bg-slate-50 font-bold border-t border-slate-200">
                        <td class="py-2.5 px-3">TOTAL</td>
                        <td class="py-2.5 px-3 text-right font-mono text-blue-700">{{ $purokData['totals']['concerns'] }}</td>
                        @if($analytics['can_view_cases'])
                            <td class="py-2.5 px-3 text-right font-mono text-slate-700">{{ $purokData['totals']['blotters'] }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-amber-700">{{ $purokData['totals']['complaints'] }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-emerald-700">{{ $purokData['totals']['cases'] }}</td>
                        @endif
                        <td class="py-2.5 px-3 text-right font-mono">{{ $purokData['totals']['grand_total'] }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ========================================== --}}
{{-- 2-COLUMN ROW: VIEW 5 (Referrals) & VIEW 6 (Personnel Workload) --}}
{{-- ========================================== --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    {{-- VIEW 5: Referral Follow-up --}}
    @php($refData = $analytics['referral_follow_up'])
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 flex flex-col justify-between" aria-labelledby="heading-referrals">
        <div>
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                <div>
                    <h3 id="heading-referrals" class="text-base font-bold text-slate-900 m-0">5. External Referral Follow-up</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">External agency referral statuses and SLA compliance.</p>
                </div>
            </div>

            @if($analytics['can_manage_referrals'])
                <div class="grid grid-cols-2 gap-3 mb-4">
                    <div class="p-3.5 rounded-xl bg-blue-50/60 border border-blue-200/60">
                        <span class="text-xs font-semibold text-blue-800 block">Total Referrals</span>
                        <strong class="text-2xl font-bold text-blue-900 block mt-1">{{ $refData['total'] }}</strong>
                    </div>

                    <div class="p-3.5 rounded-xl {{ $refData['overdue'] > 0 ? 'bg-red-50 border border-red-200' : 'bg-emerald-50 border border-emerald-200' }}">
                        <span class="text-xs font-semibold {{ $refData['overdue'] > 0 ? 'text-red-800' : 'text-emerald-800' }} block">Overdue Follow-up</span>
                        <strong class="text-2xl font-bold {{ $refData['overdue'] > 0 ? 'text-red-700' : 'text-emerald-700' }} block mt-1">
                            {{ $refData['overdue'] }}
                        </strong>
                        <span class="text-[10px] text-slate-500">Requires agency update</span>
                    </div>
                </div>

                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Top Referred Agencies</h4>
                    @forelse($refData['top_offices'] as $off)
                        <div class="flex items-center justify-between p-2 rounded-lg bg-slate-50 text-xs">
                            <span class="font-semibold text-slate-800">{{ $off['name'] }}</span>
                            <span class="font-mono font-bold text-blue-700">{{ $off['count'] }} referrals</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 py-3 text-center">No agency referrals recorded.</p>
                    @endforelse
                </div>
            @else
                <div class="py-8 text-center text-slate-400">
                    <p class="text-xs">Referral analytics require the <code>referrals.manage</code> permission.</p>
                </div>
            @endif
        </div>
    </section>

    {{-- VIEW 6: Personnel Workload --}}
    @php($pw = $analytics['personnel_workload'])
    <section class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 flex flex-col justify-between" aria-labelledby="heading-workload">
        <div>
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                <div>
                    <h3 id="heading-workload" class="text-base font-bold text-slate-900 m-0">6. Personnel Workload</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Active assigned concerns and formal records per staff member.</p>
                </div>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                    {{ $pw['total_staff'] }} staff members
                </span>
            </div>

            @if($pw['unassigned_open'] > 0)
                <div class="mb-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-center justify-between">
                    <span class="flex items-center gap-1.5 font-medium">
                        <i class="fa-solid fa-inbox text-amber-600"></i>
                        <span>Unassigned queue (needs triage):</span>
                    </span>
                    <strong class="font-mono text-sm">{{ $pw['unassigned_open'] }}</strong>
                </div>
            @endif

            <div class="overflow-x-auto max-h-60 overflow-y-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold sticky top-0">
                        <tr>
                            <th class="py-2 px-2.5">Staff Officer</th>
                            <th class="py-2 px-2 text-right">Open Concerns</th>
                            <th class="py-2 px-2 text-right">Cases</th>
                            <th class="py-2 px-2 text-right font-bold">Active Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($pw['staff'] as $stf)
                            <tr class="hover:bg-slate-50/60">
                                <td class="py-2 px-2.5">
                                    <div class="font-semibold text-slate-900">{{ $stf['name'] }}</div>
                                    <span class="text-[10px] text-slate-400">{{ $stf['role'] }}</span>
                                </td>
                                <td class="py-2 px-2 text-right font-mono text-blue-700">{{ $stf['open_concerns'] }}</td>
                                <td class="py-2 px-2 text-right font-mono text-slate-700">{{ $stf['cases_handled'] }}</td>
                                <td class="py-2 px-2 text-right font-mono font-bold">{{ $stf['total_active'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-4 text-center text-slate-400">No personnel records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

@endsection
