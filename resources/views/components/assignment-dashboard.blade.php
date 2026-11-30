@props(['metrics', 'charts', 'rows', 'reportsUrl', 'heading' => 'Recent assignments', 'dateLabel' => 'Assigned', 'emptyMessage' => 'No assignments yet.'])

  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-6" aria-label="Operational metrics">
    @foreach($metrics as [$label, $value, $icon])
      <div class="card rounded-2xl bg-white p-5 shadow-sm border border-slate-200 flex items-center justify-between min-h-[110px]">
        <div class="min-w-0 pr-3">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $label }}</p>
          <p class="text-3xl font-extrabold tracking-tight text-slate-900 mt-1">{{ $value }}</p>
        </div>
        <span class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 bg-blue-50 text-blue-600" aria-hidden="true">
          <i class="fa-solid fa-{{ $icon }} text-lg"></i>
        </span>
      </div>
    @endforeach
  </section>

  <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-6">
    @foreach($charts as [$label, $type, $chart])
      <section class="card min-w-0 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
        <h2 class="text-base font-bold text-slate-900 pb-3 mb-3 border-b border-slate-100">{{ $label }}</h2>
        @if(array_sum($chart['counts']) + array_sum($chart['comparison'] ?? []) > 0)
          <div class="chart-canvas-wrap h-64 w-full relative" data-report-chart="{{ json_encode($chart) }}" data-chart-type="{{ $type }}">
            <canvas role="img" aria-label="{{ $label }}"></canvas>
          </div>
          <details class="mt-3 text-xs">
            <summary class="cursor-pointer font-semibold text-blue-700">View chart data</summary>
            <dl class="mt-2 divide-y divide-slate-100">
              @foreach($chart['labels'] as $index => $item)
                <div class="flex flex-wrap justify-between gap-2 py-1">
                  <dt>{{ $item }}</dt>
                  <dd>{{ $chart['counts'][$index] }}@if(isset($chart['comparison'])) received · {{ $chart['comparison'][$index] }} finished @endif</dd>
                </div>
              @endforeach
            </dl>
          </details>
        @else
          <p class="text-sm text-slate-500">No data for this chart yet.</p>
        @endif
      </section>
    @endforeach
  </div>

  <section class="card rounded-2xl bg-white p-5 shadow-sm border border-slate-200">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
      <h2 class="text-base font-bold text-slate-900">{{ $heading }}</h2>
      <a class="text-sm font-semibold text-blue-700 hover:underline" href="{{ $reportsUrl }}">View reports</a>
    </div>
    <x-ui.table>
      <x-slot:header>
        <tr><th scope="col" class="p-3">Reference</th><th scope="col" class="p-3">Category</th><th scope="col" class="p-3">{{ $dateLabel }}</th></tr>
      </x-slot:header>
      @forelse($rows as $row)
        <tr>
          <td class="p-3" data-label="Reference"><a class="font-semibold text-blue-700 hover:underline" href="{{ $row['url'] }}">{{ $row['reference'] }}</a></td>
          <td class="p-3" data-label="Category">{{ $row['category'] }}</td>
          <td class="p-3" data-label="{{ $dateLabel }}">{{ $row['date'] }}
            @if($row['overdue'] ?? false)
              <x-ui.badge color="red">Overdue</x-ui.badge>
            @endif</td>
        </tr>
      @empty
        <tr><td colspan="3" class="p-4 text-center text-sm text-slate-500">{{ $emptyMessage }}</td></tr>
      @endforelse
    </x-ui.table>
  </section>
