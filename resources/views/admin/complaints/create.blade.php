@extends('layouts.admin')
@section('content')
<div class="p-4 max-w-2xl">
  <h1 class="text-xl font-bold mb-4">New Complaint</h1>
  <form method="POST" action="{{ route('admin.complaints.store') }}">
    @csrf
    <input type="hidden" name="source" value="walk_in">
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Nature</label>
      <input name="nature" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('nature') }}">
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Narrative *</label>
      <textarea name="narrative" required rows="4" class="w-full border rounded px-2 py-1 text-sm">{{ old('narrative') }}</textarea>
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Incident location</label>
      <input name="incident_location" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('incident_location') }}">
    </div>
    <div class="mb-3">
      <label class="block text-xs font-bold mb-1">Purok ID</label>
      <input name="purok_id" class="w-full border rounded px-2 py-1 text-sm" value="{{ old('purok_id') }}">
    </div>
    <button type="submit" class="btn btn-primary">Create</button>
  </form>
</div>
@endsection