<details class="mt-4 border-t border-slate-100 pt-2">
  <summary class="cursor-pointer rounded-lg py-2 text-sm font-semibold text-blue-700 hover:text-blue-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
    View chart data as a table
  </summary>
  <p class="text-xs text-slate-500 mt-1 mb-2">Counts are report records used as provisional concern units.</p>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
      <thead>
        <tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
          <th scope="col" class="py-2 pr-3">Group</th>
          <th scope="col" class="py-2 pr-3">Concern records</th>
          @if($canViewReports)
            <th scope="col" class="py-2">Queue</th>
          @endif
        </tr>
      </thead>
      <tbody>
        @foreach($chart['labels'] as $index => $label)
          @php($count = $chart['counts'][$index] ?? 0)
          <tr class="border-b border-slate-100 last:border-0">
            <th scope="row" class="py-2 pr-3 font-medium text-slate-700">{{ $label }}</th>
            <td class="py-2 pr-3 tabular-nums text-slate-700">{{ $count }}</td>
            @if($canViewReports)
              <td class="py-1">
                @if($count > 0)
                  @php($queueFilters = array_merge($dashboardQueueFilters, $chart['drilldowns'][$index] ?? []))
                  <a href="{{ route('admin.reports.index', $queueFilters) }}" class="inline-flex min-h-10 items-center rounded-md px-2 text-sm font-semibold text-blue-700 hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                    Open matching queue
                  </a>
                @endif
              </td>
            @endif
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</details>
