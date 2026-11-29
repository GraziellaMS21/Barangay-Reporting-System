@extends('layouts.admin')
@section('content')
<div class="p-4">
  <h1 class="text-xl font-bold mb-4">Blotter Entries</h1>
  <a href="{{ route('admin.blotter.create') }}" class="btn btn-primary mb-3">New Blotter Entry</a>
  <table class="w-full text-sm">
    <thead><tr><th>Number</th><th>Reported</th><th>Status</th><th>Recording Officer</th></tr></thead>
    <tbody>
      @foreach($entries as $e)
        <tr>
          <td><a href="{{ route('admin.blotter.show', $e) }}">{{ $e->blotter_number }}</a></td>
          <td>{{ $e->reported_datetime?->format('Y-m-d H:i') }}</td>
          <td>{{ $e->status }}</td>
          <td>{{ $e->recordingOfficer?->name }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  {{ $entries->links() }}
</div>
@endsection