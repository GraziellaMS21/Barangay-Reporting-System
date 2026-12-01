@extends('layouts.app')

@section('title', $title)

@section('content')
<div class="max-w-xl mx-auto py-10">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 text-center space-y-3 shadow-xs">
    <div class="w-12 h-12 mx-auto rounded-full flex items-center justify-center {{ $ok ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
      <i class="fa-solid {{ $ok ? 'fa-check' : 'fa-link-slash' }} text-lg" aria-hidden="true"></i>
    </div>
    <h1 class="text-lg font-bold text-slate-900">{{ $title }}</h1>
    <p class="text-sm text-slate-600 leading-relaxed">{{ $message }}</p>
    <div class="pt-2">
      <a href="{{ route('home') }}" class="btn btn-ghost">Return to Barangay Calarian Home</a>
    </div>
  </div>
</div>
@endsection
