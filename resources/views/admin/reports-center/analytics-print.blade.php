@extends('layouts.print')

@section('title', 'Visual Analytics Summary')

@push('styles')
<style>
    @page {
        size: a4 portrait;
        margin: 12mm;
    }
    .report-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 8.5pt;
        margin-top: 0.5rem;
        margin-bottom: 1.25rem;
    }
    .report-table th,
    .report-table td {
        border: 1px solid #cbd5e1;
        padding: 5px 7px;
    }
    .report-table th {
        background: #f1f5f9;
        font-weight: bold;
        text-transform: uppercase;
        font-size: 7.5pt;
        letter-spacing: 0.05em;
    }
    .report-table tfoot td {
        background: #f8fafc;
        font-weight: bold;
    }
    .section-title {
        font-size: 10pt;
        font-weight: bold;
        color: #0f172a;
        margin-top: 1rem;
        margin-bottom: 0.25rem;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 2px;
    }
    .text-left { text-align: left; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .advisory-badge {
        display: inline-block;
        padding: 2px 8px;
        background: #fffbeb;
        border: 1px dashed #d97706;
        color: #92400e;
        font-size: 8pt;
        font-weight: bold;
        text-transform: uppercase;
        margin-bottom: 8px;
    }
    .kpi-row {
        display: table;
        width: 100%;
        margin-bottom: 1rem;
    }
    .kpi-cell {
        display: table-cell;
        width: 25%;
        border: 1px solid #e2e8f0;
        padding: 8px;
        background: #f8fafc;
        text-align: center;
    }
    .kpi-label {
        font-size: 7.5pt;
        color: #64748b;
        text-transform: uppercase;
    }
    .kpi-val {
        font-size: 14pt;
        font-weight: bold;
        color: #0f172a;
    }
</style>
@endpush

@section('content')
<div class="header-container text-center mb-4">
    <div class="advisory-badge">
        ADVISORY VISUAL ANALYTICS REPORT · FOR INTERNAL WORKLOAD &amp; DECISION SUPPORT
    </div>
    <h1 style="font-size: 14pt; font-weight: bold; margin: 0;">Barangay Calarian — Analytics &amp; Operational Summary</h1>
    <p style="font-size: 8.5pt; color: #475569; margin: 2px 0;">
        Viewing: {{ $analytics['fiscal_year']?->label ?? 'All Fiscal Years' }} · Generated on {{ $analytics['generated_at']->format('F d, Y \a\t h:i A') }}
    </p>
    <p style="font-size: 8pt; color: #64748b; margin: 2px 0;">
        Applied Filters:
        @forelse($analytics['applied_filters'] as $label => $val)
            <strong>{{ $label }}:</strong> {{ $val }}@if(!$loop->last); @endif
        @empty
            None (All Records)
        @endforelse
    </p>
</div>

{{-- 1. Volume Over Time --}}
<div class="section-title">1. Intake Volume Over Time ({{ $analytics['volume_over_time']['unit'] }})</div>
<table class="report-table">
    <thead>
        <tr>
            <th class="text-left">Period</th>
            <th class="text-right">Concerns</th>
            @if($analytics['can_view_cases'])
                <th class="text-right">Blotters</th>
                <th class="text-right">Complaints</th>
                <th class="text-right">Barangay Cases</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach($analytics['volume_over_time']['labels'] as $idx => $label)
            <tr>
                <td class="text-left">{{ $label }}</td>
                <td class="text-right">{{ $analytics['volume_over_time']['concerns'][$idx] ?? 0 }}</td>
                @if($analytics['can_view_cases'])
                    <td class="text-right">{{ $analytics['volume_over_time']['blotters'][$idx] ?? 0 }}</td>
                    <td class="text-right">{{ $analytics['volume_over_time']['complaints'][$idx] ?? 0 }}</td>
                    <td class="text-right">{{ $analytics['volume_over_time']['cases'][$idx] ?? 0 }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td class="text-left">TOTAL</td>
            <td class="text-right">{{ $analytics['volume_over_time']['totals']['concerns'] }}</td>
            @if($analytics['can_view_cases'])
                <td class="text-right">{{ $analytics['volume_over_time']['totals']['blotters'] }}</td>
                <td class="text-right">{{ $analytics['volume_over_time']['totals']['complaints'] }}</td>
                <td class="text-right">{{ $analytics['volume_over_time']['totals']['cases'] }}</td>
            @endif
        </tr>
    </tfoot>
</table>

{{-- 2. By Purok (including unknown) --}}
<div class="section-title">2. Distribution by Purok (Concerns and Formal Records)</div>
<table class="report-table">
    <thead>
        <tr>
            <th class="text-left">Purok / Location</th>
            <th class="text-right">Concerns</th>
            @if($analytics['can_view_cases'])
                <th class="text-right">Blotters</th>
                <th class="text-right">Complaints</th>
                <th class="text-right">Cases</th>
            @endif
            <th class="text-right">Total Records</th>
        </tr>
    </thead>
    <tbody>
        @foreach($analytics['purok_breakdown']['rows'] as $pRow)
            <tr>
                <td class="text-left">{{ $pRow['name'] }}</td>
                <td class="text-right">{{ $pRow['concerns'] }}</td>
                @if($analytics['can_view_cases'])
                    <td class="text-right">{{ $pRow['blotters'] }}</td>
                    <td class="text-right">{{ $pRow['complaints'] }}</td>
                    <td class="text-right">{{ $pRow['cases'] }}</td>
                @endif
                <td class="text-right font-bold">{{ $pRow['total'] }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td class="text-left">TOTAL</td>
            <td class="text-right">{{ $analytics['purok_breakdown']['totals']['concerns'] }}</td>
            @if($analytics['can_view_cases'])
                <td class="text-right">{{ $analytics['purok_breakdown']['totals']['blotters'] }}</td>
                <td class="text-right">{{ $analytics['purok_breakdown']['totals']['complaints'] }}</td>
                <td class="text-right">{{ $analytics['purok_breakdown']['totals']['cases'] }}</td>
            @endif
            <td class="text-right font-bold">{{ $analytics['purok_breakdown']['totals']['grand_total'] }}</td>
        </tr>
    </tfoot>
</table>

{{-- 3. Resolution Performance & Referrals --}}
<div class="section-title">3. Performance &amp; Referrals Overview</div>
<div class="kpi-row">
    <div class="kpi-cell">
        <div class="kpi-label">Avg Concern Resolution</div>
        <div class="kpi-val">{{ $analytics['resolution_performance']['avg_resolution_hours'] !== null ? $analytics['resolution_performance']['avg_resolution_hours'].' h' : 'N/A' }}</div>
    </div>
    <div class="kpi-cell">
        <div class="kpi-label">Concern Closure Rate</div>
        <div class="kpi-val">{{ $analytics['resolution_performance']['resolution_rate'] }}%</div>
    </div>
    <div class="kpi-cell">
        <div class="kpi-label">Total Referrals</div>
        <div class="kpi-val">{{ $analytics['referral_follow_up']['total'] }}</div>
    </div>
    <div class="kpi-cell">
        <div class="kpi-label">Follow-up Overdue</div>
        <div class="kpi-val">{{ $analytics['referral_follow_up']['overdue'] }}</div>
    </div>
</div>

{{-- 4. Personnel Workload --}}
<div class="section-title">4. Personnel Workload</div>
<table class="report-table">
    <thead>
        <tr>
            <th class="text-left">Staff Member</th>
            <th class="text-left">Role</th>
            <th class="text-right">Open Concerns</th>
            <th class="text-right">Resolved Concerns</th>
            <th class="text-right">Cases Handled</th>
            <th class="text-right">Active Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($analytics['personnel_workload']['staff'] as $stf)
            <tr>
                <td class="text-left font-medium">{{ $stf['name'] }}</td>
                <td class="text-left">{{ $stf['role'] }}</td>
                <td class="text-right">{{ $stf['open_concerns'] }}</td>
                <td class="text-right">{{ $stf['resolved_concerns'] }}</td>
                <td class="text-right">{{ $stf['cases_handled'] }}</td>
                <td class="text-right font-bold">{{ $stf['total_active'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<p style="font-size: 7.5pt; color: #64748b; margin-top: 1rem; font-style: italic;">
    * This document is generated for internal monitoring. Statutory reports must be generated via the Reports Center with verified signature blocks.
</p>
@endsection
