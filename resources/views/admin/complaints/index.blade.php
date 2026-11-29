@extends('layouts.admin')
@section('content')
<div class="p-4">
  <h1 class="text-xl font-bold mb-4">Complaints</h1>
  <a href="{{ route('admin.complaints.create') }}" class="btn btn-primary mb-3">New Complaint</a>
  <table class="w-full text-sm">
    <thead><tr><th>Number</th><th>Status</th><th>Nature</th></tr></thead>
    <tbody>
      @foreach($complaints as $c)
        <tr>
          <td><a href="{{ route('admin.complaints.show', $c) }}">{{ $c->complaint_number }}</a></td>
          <td>{{ $c->intake_status }}</td>
          <td>{{ $c->nature }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  {{ $complaints->links() }}
</div>
@endsection