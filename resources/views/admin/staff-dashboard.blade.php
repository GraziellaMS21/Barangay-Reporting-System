@extends('layouts.admin')

@section('title', $type->value)

@section('content')
  <div class="min-w-0 space-y-5">
    <x-ui.page-header :title="$type->value" :subtitle="$user->name.' · '.($user->personnel?->position?->name ?? str_replace(' Dashboard', '', $type->value))" />

    @if($links)
      <nav aria-label="Dashboard links" class="flex flex-wrap gap-2">
        @foreach($links as $label => $url)
          <a class="btn btn-navy" href="{{ $url }}">{{ $label }}</a>
        @endforeach
      </nav>
    @endif

    @if($counts)
      <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($counts as $label => $count)
          <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-sm font-semibold text-slate-600">{{ $label }}</dt>
            <dd class="m-0 text-2xl font-bold text-slate-900">{{ number_format($count) }}</dd>
          </div>
        @endforeach
      </dl>
    @endif

    @if($chart)
      <section class="rounded-xl border border-slate-200 bg-white p-4">
        <h2 class="mb-3 text-base font-bold">Concerns by status</h2>
        @foreach($chart as $status => $count)
          <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
            <span class="w-44">{{ \App\Models\Report::STATUSES[$status] ?? $status }}</span>
            <meter class="min-w-16 flex-1" aria-label="{{ \App\Models\Report::STATUSES[$status] ?? $status }}" min="0" max="{{ array_sum($chart) }}" value="{{ $count }}"></meter>
            <span>{{ $count }}</span>
          </div>
        @endforeach
      </section>
    @endif

    @if($lists)
      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach($lists as $label => $records)
          <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="mb-2 text-base font-bold">{{ $label }}</h2>
            <ul class="m-0 list-none divide-y divide-slate-100 p-0 text-sm">
              @forelse($records as $record)
                <li class="break-words py-2">{{ $record }}</li>
              @empty
                <li class="py-2 text-slate-500">No records to show.</li>
              @endforelse
            </ul>
          </section>
        @endforeach
      </div>
    @endif
  </div>
@endsection
