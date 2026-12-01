@extends('layouts.admin')

@section('title', 'Setup Guide · Step ' . $stepNumber)
@section('page-heading', 'Post-Setup Guide')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

  {{-- Progress Stepper --}}
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 sm:p-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
      <div>
        <h2 class="text-base font-bold text-slate-900">Barangay Configuration Checklist</h2>
        <p class="text-xs text-slate-500">Step {{ $stepNumber }} of {{ count($steps) }} · Progress is derived from your saved barangay data.</p>
      </div>
      <a href="{{ route('admin.pending.index') }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900 underline">
        Advanced Pending Register &rarr;
      </a>
    </div>

    <nav aria-label="Setup Guide Steps" class="overflow-x-auto pb-1">
      <ol class="flex flex-wrap sm:flex-nowrap items-center gap-2">
        @foreach($steps as $num => $st)
          @php
            $isCurrent = $num === $stepNumber;
            $isDone = $st['done'];
            $isSkipped = $st['skipped'] ?? false;
          @endphp
          <li>
            <a href="{{ route('admin.setup-guide.step', ['step' => $num]) }}"
               class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors
                 {{ $isCurrent ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : ($isDone ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100' : ($isSkipped ? 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100')) }}">
              <span class="w-4 h-4 rounded-full inline-flex items-center justify-center text-[10px] font-bold
                {{ $isCurrent ? 'bg-white text-blue-700' : ($isDone ? 'bg-emerald-600 text-white' : ($isSkipped ? 'bg-amber-500 text-white' : 'bg-slate-200 text-slate-700')) }}">
                @if($isDone && ! $isCurrent)
                  <i class="fa-solid fa-check"></i>
                @elseif($isSkipped && ! $isCurrent)
                  <i class="fa-solid fa-forward"></i>
                @else
                  {{ $num }}
                @endif
              </span>
              <span>{{ $st['title'] }}</span>
              @if($st['required'])
                <span class="text-[10px] uppercase tracking-wider {{ $isCurrent ? 'text-blue-100' : 'text-amber-700' }}">*</span>
              @endif
            </a>
          </li>
        @endforeach
      </ol>
    </nav>
  </div>

  {{-- Flash / Validation Errors --}}
  @php
    $fyRolloverGuide = app(\App\Services\FiscalYearService::class)->rolloverStatus();
  @endphp
  @if($fyRolloverGuide['needs_rollover'] && auth()->user()?->hasPermission('fiscal_year.manage'))
    <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <p class="text-sm font-bold text-amber-950">
          Fiscal Year Notice:
          @if($fyRolloverGuide['is_expired'])
            {{ $fyRolloverGuide['active_year'] ? 'FY ' . $fyRolloverGuide['active_year']->year . ' has ended' : 'No active fiscal year is open' }}.
          @else
            FY {{ $fyRolloverGuide['active_year']->year }} ends in {{ $fyRolloverGuide['days_remaining'] }} day(s).
          @endif
        </p>
        <p class="text-xs text-amber-900 mt-0.5">
          Open fiscal year {{ $fyRolloverGuide['target_year'] }} or review in
          <a href="{{ route('admin.fiscal-years.index') }}" class="underline font-semibold">Fiscal Year Settings</a>.
        </p>
      </div>
      <form method="POST" action="{{ route('admin.fiscal-years.open-next') }}" class="shrink-0">
        @csrf
        <input type="hidden" name="year" value="{{ $fyRolloverGuide['target_year'] }}">
        <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold cursor-pointer">
          Open fiscal year {{ $fyRolloverGuide['target_year'] }}
        </button>
      </form>
    </div>
  @endif
  @if(session('success'))
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 font-medium">
      {{ session('success') }}
    </div>
  @endif
  @if(session('info'))
    <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 font-medium">
      {{ session('info') }}
    </div>
  @endif
  @if($errors->any())
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
      <ul class="list-disc list-inside space-y-1">
        @foreach($errors->all() as $err)
          <li>{{ $err }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  {{-- Step Card --}}
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-7 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 border-b border-slate-100 pb-4">
      <div>
        <div class="flex items-center gap-2 mb-1">
          <span class="text-xs font-bold uppercase tracking-wider text-blue-700">Step {{ $stepNumber }}</span>
          @if($currentStep['required'])
            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800">Required</span>
          @else
            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700">Optional / Skippable</span>
          @endif
          @if($currentStep['done'])
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">
              <i class="fa-solid fa-circle-check"></i> Configured
            </span>
          @elseif($currentStep['skipped'] ?? false)
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800">
              <i class="fa-solid fa-forward"></i> Skipped
            </span>
          @else
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600">
              Not started
            </span>
          @endif
        </div>
        <h3 class="text-xl font-bold text-slate-900">{{ $currentStep['title'] }}</h3>
      </div>
    </div>

    {{-- Impact Callouts --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
      <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5">
        <p class="text-xs font-bold uppercase tracking-wider text-emerald-800 mb-1">What this unlocks</p>
        <p class="text-xs text-emerald-950 leading-relaxed">{{ $currentStep['unlocks'] }}</p>
      </div>
      <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3.5">
        <p class="text-xs font-bold uppercase tracking-wider text-amber-800 mb-1">If you skip this</p>
        <p class="text-xs text-amber-950 leading-relaxed">{{ $currentStep['if_skipped'] }}</p>
      </div>
    </div>

    {{-- Step Body --}}
    @include("admin.setup-guide.steps.step{$stepNumber}")

    {{-- Navigation Controls --}}
    @if($stepNumber < 9)
      <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-slate-100">
        <div>
          @if($stepNumber > 1)
            <a href="{{ route('admin.setup-guide.step', ['step' => $stepNumber - 1]) }}"
               class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50">
              <i class="fa-solid fa-arrow-left text-xs"></i> Back
            </a>
          @endif
        </div>

        <div class="flex flex-wrap items-center gap-2.5 justify-end">
          @if(! $currentStep['required'])
            <form method="POST" action="{{ route('admin.setup-guide.skip', ['step' => $stepNumber]) }}">
              @csrf
              <button type="submit"
                      class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                Skip for now
              </button>
            </form>
          @endif
          <button type="submit" form="setup-guide-step-form"
                  class="inline-flex items-center justify-center gap-2 px-5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm cursor-pointer">
            <span>Save and continue</span>
            <i class="fa-solid fa-arrow-right text-xs"></i>
          </button>
        </div>
      </div>
    @else
      <div class="flex items-center justify-between pt-4 border-t border-slate-100">
        <a href="{{ route('admin.setup-guide.step', ['step' => 8]) }}"
           class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50">
          <i class="fa-solid fa-arrow-left text-xs"></i> Back
        </a>
        <a href="{{ route('admin.dashboard') }}"
           class="inline-flex items-center justify-center gap-2 px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow-sm">
          <span>Go to Dashboard</span>
          <i class="fa-solid fa-check text-xs"></i>
        </a>
      </div>
    @endif
  </div>
</div>
@endsection
