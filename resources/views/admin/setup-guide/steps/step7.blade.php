<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 7]) }}" class="space-y-4">
  @csrf

  <div class="flex items-center justify-between">
    <p class="text-xs text-slate-600">Review configured statutory working days and local holidays, then confirm the calendar settings.</p>
    <a href="{{ route('admin.calendar.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0 ml-3">
      Edit Working Days &amp; Holidays &rarr;
    </a>
  </div>

  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div class="rounded-xl border border-slate-200 p-4 bg-slate-50">
      <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Configured Working Days</h4>
      <p class="text-sm font-semibold text-slate-900">
        {{ count($workingDays) }} day(s) per week
      </p>
      <p class="text-xs text-slate-600 mt-1">
        {{ collect($workingDays)->map(fn ($d) => \Carbon\Carbon::create()->startOfWeek(\Carbon\Carbon::SUNDAY)->addDays((int) $d)->format('l'))->implode(', ') }}
      </p>
    </div>

    <div class="rounded-xl border border-slate-200 p-4 bg-slate-50">
      <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Local Holidays</h4>
      <p class="text-sm font-semibold text-slate-900">
        {{ count($holidays) }} holiday(s) configured
      </p>
      <p class="text-xs text-slate-600 mt-1">
        Status: <strong>{{ $calendarConfirmed ? 'Confirmed' : 'Pending confirmation' }}</strong>
      </p>
    </div>
  </div>
</form>
