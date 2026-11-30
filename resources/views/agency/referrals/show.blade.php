@extends('layouts.agency')

@section('title', isset($report) ? $report->tracking_code : 'Referral: ' . $referral->reference_no)
@section('page-heading', isset($report) ? 'Assigned concern' : 'Referral ' . $referral->reference_no)

@section('content')
@if(isset($report))
  @include('assignments.show')
@else
<div class="space-y-4">
  {{-- Top Navigation & Status Header (Matching assignments/show) --}}
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-200/80 pb-3">
    <a class="text-sm font-semibold text-blue-800 inline-flex items-center gap-1.5 hover:underline" href="{{ route('agency.referrals.index') }}">
      <span>&larr; Back to Referrals</span>
    </a>

    <div class="flex items-center gap-2 flex-wrap">
      <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-xs transition">
        <i class="fa-solid fa-print"></i>
        <span>Print</span>
      </button>

      <span class="font-mono text-xs font-bold text-slate-800 bg-slate-100 px-2.5 py-1 rounded-md border border-slate-200">
        Ref: {{ $referral->reference_no }}
      </span>

      @if($referral->status === 'sent')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-0.5 text-xs font-bold text-amber-800 border border-amber-200">
          Awaiting Acknowledgment
        </span>
      @elseif($referral->status === 'acknowledged')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-100 px-3 py-0.5 text-xs font-bold text-blue-800 border border-blue-200">
          Acknowledged
        </span>
      @elseif($referral->status === 'action_taken' || $referral->status === 'in_progress')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-bold text-emerald-800 border border-emerald-200">
          Action In Progress
        </span>
      @elseif($referral->status === 'on_hold')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-0.5 text-xs font-bold text-amber-800 border border-amber-200">
          On Hold
        </span>
      @elseif($referral->status === 'returned_to_staff')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-100 px-3 py-0.5 text-xs font-bold text-red-800 border border-red-200">
          Returned to Barangay
        </span>
      @elseif($referral->status === 'closed')
        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-0.5 text-xs font-bold text-slate-700 border border-slate-200">
          Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})
        </span>
      @else
        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-0.5 text-xs font-bold text-slate-700 border border-slate-200">
          {{ ucfirst(str_replace('_', ' ', $referral->status)) }}
        </span>
      @endif

      @if($referral->report && in_array($referral->report->urgency, ['High', 'Critical'], true))
        <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-bold text-red-800 border border-red-200">
          <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
          {{ $referral->report->urgency }} priority
        </span>
      @endif
    </div>
  </div>

  @include('agency.referrals.partials.show-workspace')
</div>
@endif
@endsection
