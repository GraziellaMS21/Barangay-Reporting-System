@extends('layouts.agency')

@section('title', isset($report) ? $report->tracking_code : 'Referral: ' . $referral->reference_no)
@section('page-heading', isset($report) ? 'Assigned concern' : 'Referral ' . $referral->reference_no)

@section('content')
@if(isset($report))
  @include('assignments.show')
@else
<div class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
    <a href="{{ route('agency.referrals.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-900 inline-flex items-center">
      <i class="fa-solid fa-arrow-left mr-1.5"></i> Back to Referrals
    </a>

    <div class="flex flex-wrap items-center gap-2">
      <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-sm transition">
        <i class="fa-solid fa-print"></i>
        <span>Print / Save as PDF</span>
      </button>

      @if($referral->status === 'sent')
        <x-ui.badge color="amber">Awaiting Acknowledgment</x-ui.badge>
      @elseif($referral->status === 'acknowledged')
        <x-ui.badge color="blue">Acknowledged</x-ui.badge>
      @elseif($referral->status === 'action_taken' || $referral->status === 'in_progress')
        <x-ui.badge color="green">Action In Progress</x-ui.badge>
      @elseif($referral->status === 'on_hold')
        <x-ui.badge color="amber">On Hold</x-ui.badge>
      @elseif($referral->status === 'returned_to_staff')
        <x-ui.badge color="red">Returned to Barangay</x-ui.badge>
      @elseif($referral->status === 'closed')
        <x-ui.badge color="slate">Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})</x-ui.badge>
      @else
        <x-ui.badge color="slate">{{ ucfirst(str_replace('_', ' ', $referral->status)) }}</x-ui.badge>
      @endif
    </div>
  </div>

  @include('agency.referrals.partials.show-workspace')
</div>
@endif
@endsection
