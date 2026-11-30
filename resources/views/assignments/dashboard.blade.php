@extends('layouts.agency')

@section('title', 'Dashboard')
@section('page-heading', 'Dashboard')

@section('content')
  <x-assignment-dashboard :metrics="$metrics" :charts="$charts" :rows="$attention"
      :reports-url="route('assignments.index')" heading="Needs attention" date-label="Target"
      empty-message="No open assignments need attention." />
@endsection
