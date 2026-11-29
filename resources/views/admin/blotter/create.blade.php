@extends('layouts.admin')
@section('content')
<div class="p-4 max-w-2xl">
  <h1 class="text-xl font-bold mb-4">New Blotter Entry</h1>
  <form method="POST" action="{{ route('admin.blotter.store') }}">
    @csrf
    <input type="hidden" name="source" value="{{ $sourceReport ? 'concern_handoff' : 'walk_in' }}">
    @if($sourceReport)
      <input type="hidden" name="source_report_id" value="{{ $sourceReport->id }}">
    @endif
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Reporting person</label>
      <input name="reporting_person" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('reporting_person', $sourceReport?->reporter_name) }}">
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Persons involved</label>
      <textarea name="persons_involved" class="w-full border rounded px-2 py-1 text-sm" rows="2">{{ old('persons_involved') }}</textarea>
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Description *</label>
      <textarea name="description" required class="w-full border rounded px-2 py-1 text-sm" rows="4">{{ old('description', $sourceReport?->description) }}</textarea>
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Incident location</label>
      <input name="incident_location" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('incident_location', $sourceReport?->landmark) }}">
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Incident date/time</label>
      <input type="datetime-local" name="incident_datetime" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('incident_datetime') }}">
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Purok</label>
      <input name="purok_id" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('purok_id', $sourceReport?->purok_id) }}">
    </div>
    <button type="submit" class="btn btn-primary">Create</button>
  </form>
</div>
@endsection