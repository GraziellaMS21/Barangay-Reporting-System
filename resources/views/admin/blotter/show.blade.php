@extends('layouts.admin')
@section('content')
<div class="p-4 max-w-3xl">
  <h1 class="text-xl font-bold mb-2">Blotter {{ $blotter->blotter_number }}</h1>
  <p class="text-sm text-gray-600 mb-4">Status: {{ $blotter->status }} · Reported: {{ $blotter->reported_datetime?->format('Y-m-d H:i') }}</p>
  <div class="mb-3"><strong>Reporting person:</strong> {{ $blotter->reporting_person ?? '—' }}</div>
  <div class="mb-3"><strong>Persons involved:</strong> {{ $blotter->persons_involved ?? '—' }}</div>
  <div class="mb-3"><strong>Description:</strong><p>{{ $blotter->description }}</p></div>
  <div class="mb-3"><strong>Location:</strong> {{ $blotter->incident_location ?? '—' }}</div>
  <div class="mb-3"><strong>Recording officer:</strong> {{ $blotter->recordingOfficer?->name }}</div>

  <h2 class="font-bold mt-4 mb-2">Supplements</h2>
  <ul class="space-y-2">
    @forelse($blotter->supplements as $s)
      <li class="border rounded p-2 text-sm">
        <div class="text-xs text-gray-500">{{ $s->user?->name }} · {{ $s->created_at?->format('Y-m-d H:i') }} @if($s->action) · {{ $s->action }} @endif</div>
        <p>{{ $s->note }}</p>
      </li>
    @empty
      <li class="text-sm text-gray-500">No supplements.</li>
    @endforelse
  </ul>

  <form method="POST" action="{{ route('admin.blotter.supplements.store', $blotter) }}" class="mt-3">
    @csrf
    <textarea name="note" required rows="2" class="w-full border rounded px-2 py-1 text-sm" placeholder="Add supplement..."></textarea>
    <button type="submit" class="btn btn-primary mt-2">Add Supplement</button>
  </form>
</div>
@endsection