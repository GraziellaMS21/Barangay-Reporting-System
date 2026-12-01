@extends('layouts.app')

@section('title', $title . ' - Barangay Calarian')

@section('hero')
  <section class="hero">
    <div class="hero-inner">
      <div>
        <h1>{{ $title }}</h1>
        <p>{{ $ok ? 'Barangay Calarian has received your submitted details.' : 'This form link cannot be opened.' }}</p>
      </div>
      <div class="hero-seal" aria-hidden="true"><img src="{{ asset('storage/calarian-seal.png') }}" alt=""></div>
    </div>
  </section>
@endsection

@section('content')
<div style="max-width: 640px; margin: 0 auto;">
  <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-4 shadow-md">
    <div class="w-14 h-14 mx-auto rounded-full flex items-center justify-center {{ $ok ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
      <i class="fa-solid {{ $ok ? 'fa-check' : 'fa-link-slash' }} text-xl" aria-hidden="true"></i>
    </div>
    <h2 class="text-lg font-bold text-slate-900">{{ $title }}</h2>
    <p class="text-sm text-slate-600 leading-relaxed">{{ $message }}</p>
    <div class="pt-2">
      <a href="{{ route('home') }}" class="btn btn-navy">Return to Barangay Calarian Home</a>
    </div>
  </div>
</div>
@endsection
