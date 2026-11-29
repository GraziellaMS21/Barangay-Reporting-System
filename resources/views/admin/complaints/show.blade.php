@extends('layouts.admin')
@section('content')
<div class="p-4 max-w-3xl">
  <h1 class="text-xl font-bold mb-2">Complaint {{ $complaint->complaint_number }}</h1>
  <p class="text-sm text-gray-600 mb-4">Status: {{ $complaint->intake_status }}</p>
  <div class="mb-3"><strong>Nature:</strong> {{ $complaint->nature ?? '—' }}</div>
  <div class="mb-3"><strong>Narrative:</strong><p>{{ $complaint->narrative }}</p></div>
  <div class="mb-3"><strong>Location:</strong> {{ $complaint->incident_location ?? '—' }}</div>
  @if($complaint->case)
    <div class="mb-3"><strong>Case:</strong> <a href="{{ route('admin.cases.show', $complaint->case) }}">{{ $complaint->case->case_number }}</a></div>
  @endif

  <form method="POST" action="{{ route('admin.complaints.assess', $complaint) }}" class="mt-4 border rounded p-3">
    @csrf
    <h2 class="font-bold mb-2">Assessment</h2>
    <div class="mb-2">
      <label class="block text-xs font-bold mb-1">Intake status</label>
      <select name="intake_status" class="w-full border rounded px-2 py-1 text-sm">
        @foreach(['under_assessment','accepted','referred','returned_for_correction','withdrawn','concluded'] as $s)
          <option value="{{ $s }}" @selected($complaint->intake_status === $s)>{{ $s }}</option>
        @endforeach
      </select>
    </div>
    <div class="mb-2">
      <label class="block text-xs font-bold mb-1">Assessment notes</label>
      <textarea name="assessment_notes" rows="2" class="w-full border rounded px-2 py-1 text-sm">{{ $complaint->assessment_notes }}</textarea>
    </div>
    <div class="mb-2">
      <label class="block text-xs font-bold mb-1">Acceptance decision</label>
      <input name="acceptance_decision" class="w-full border rounded px-2 py-1 text-sm" value="{{ $complaint->acceptance_decision }}">
    </div>
    <div class="mb-2">
      <label class="block text-xs font-bold mb-1">Acceptance reason</label>
      <textarea name="acceptance_reason" rows="2" class="w-full border rounded px-2 py-1 text-sm">{{ $complaint->acceptance_reason }}</textarea>
    </div>
    <button type="submit" class="btn btn-primary">Save Assessment</button>
  </form>

  @if($complaint->intake_status === 'accepted' && ! $complaint->case_id)
    <form method="POST" action="{{ route('admin.complaints.endorse', $complaint) }}" class="mt-3">
      @csrf
      <button type="submit" class="btn btn-primary">Endorse → Create Barangay Case</button>
    </form>
  @endif
</div>
@endsection