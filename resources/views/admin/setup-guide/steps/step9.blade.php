<div class="space-y-6">
  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    @foreach($readiness as $rKey => $rItem)
      <div class="rounded-xl border p-4 {{ $rItem['ready'] ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/60' }}">
        <div class="flex items-center justify-between mb-1.5">
          <span class="text-xs font-bold uppercase tracking-wider {{ $rItem['ready'] ? 'text-emerald-800' : 'text-amber-800' }}">
            {{ $rItem['ready'] ? 'Ready' : 'Not Ready' }}
          </span>
          <i class="fa-solid {{ $rItem['ready'] ? 'fa-circle-check text-emerald-600' : 'fa-clock text-amber-600' }}"></i>
        </div>
        <h4 class="text-sm font-bold text-slate-900">{{ $rItem['label'] }}</h4>
        <p class="text-xs text-slate-600 mt-1">{{ $rItem['description'] }}</p>
        @if(! empty($rItem['missing_steps']))
          <div class="mt-2 flex flex-wrap gap-1.5">
            @foreach($rItem['missing_steps'] as $ms)
              <a href="{{ route('admin.setup-guide.step', ['step' => $ms]) }}" class="text-[11px] font-semibold text-blue-700 underline">
                Fix Step {{ $ms }}
              </a>
            @endforeach
          </div>
        @endif
      </div>
    @endforeach
  </div>

  <div class="border border-slate-200 rounded-xl p-4 space-y-3">
    <h4 class="text-sm font-bold text-slate-900">Step-by-Step Checklist Status</h4>
    <ul class="divide-y divide-slate-100 text-xs">
      @foreach(collect($steps)->take(8) as $num => $st)
        <li class="py-2 flex items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold text-slate-900">Step {{ $num }}: {{ $st['title'] }}</span>
            @if($st['required'])
              <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Required</span>
            @endif
            @if($st['status'] === 'configured')
              <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Configured</span>
            @elseif($st['status'] === 'skipped')
              <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Skipped</span>
            @else
              <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">Not started</span>
            @endif
          </div>
          <a href="{{ route('admin.setup-guide.step', ['step' => $num]) }}" class="font-semibold text-blue-700 hover:underline shrink-0">
            {{ $st['done'] ? 'Review' : 'Open Step ' . $num }} &rarr;
          </a>
        </li>
      @endforeach
    </ul>
  </div>

  <div class="border border-slate-200 rounded-xl p-4 bg-slate-50 space-y-2">
    <h4 class="text-sm font-bold text-slate-900">Recommended Dry-Run Checklist</h4>
    <ol class="list-decimal list-inside text-xs text-slate-700 space-y-1.5">
      <li>Submit a test resident concern on <a href="{{ route('reports.create') }}" target="_blank" class="text-blue-700 underline">/report</a>.</li>
      <li>Route or assign the concern in <a href="{{ route('admin.reports.index') }}" class="text-blue-700 underline">/admin/reports</a>.</li>
      <li>Propose and confirm resolution to verify status transitions and notifications.</li>
      <li>Delete or archive the test concern before opening the portal to residents.</li>
    </ol>
  </div>
</div>
