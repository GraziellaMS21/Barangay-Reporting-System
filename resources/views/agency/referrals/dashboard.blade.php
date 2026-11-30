@extends('layouts.agency')

@section('title', 'Dashboard')
@section('page-heading', 'Dashboard')

@section('content')
  <x-assignment-dashboard :metrics="$metrics" :charts="$charts" :rows="$recent->map(fn ($referral) => [
      'url' => route('agency.referrals.show', $referral),
      'reference' => $referral->reference_no,
      'category' => $referral->report?->category?->name ?? ($referral->case ? 'Barangay Case' : 'Uncategorized'),
      'date' => $referral->sent_at?->format('M j, Y') ?? 'Unavailable',
  ])" :reports-url="route('agency.referrals.index', ['status' => 'all'])" />
@endsection
