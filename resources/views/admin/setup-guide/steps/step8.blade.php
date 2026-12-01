<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 8]) }}" class="space-y-5">
  @csrf

  <div class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 flex items-start gap-3">
    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-amber-200 text-amber-950 shrink-0">[CONFIRM WITH BARANGAY]</span>
    <p class="text-xs text-amber-950">These Katarungang Pambarangay values are statutory/legal defaults. Verify each category, destination, deadline, and template with the Barangay Secretary or Lupon before confirming.</p>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="border border-slate-200 rounded-xl p-4 space-y-2">
      <div class="flex items-center justify-between">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Case Types ({{ $caseTypes->count() }})</h4>
        <a href="{{ route('admin.case-types.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">Edit &rarr;</a>
      </div>
      <ul class="text-xs text-slate-700 space-y-1">
        @foreach($caseTypes as $ct)
          <li class="flex items-center justify-between">
            <span>{{ $ct->name }}</span>
            <span class="{{ $ct->is_confirmed ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $ct->is_confirmed ? 'Confirmed' : 'Pending' }}</span>
          </li>
        @endforeach
      </ul>
    </div>

    <div class="border border-slate-200 rounded-xl p-4 space-y-2">
      <div class="flex items-center justify-between">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Escalation Destinations ({{ $destinations->count() }})</h4>
        <a href="{{ route('admin.escalation-destinations.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">Edit &rarr;</a>
      </div>
      <ul class="text-xs text-slate-700 space-y-1">
        @foreach($destinations as $dest)
          <li class="flex items-center justify-between">
            <span>{{ $dest->name }}</span>
            <span class="{{ $dest->is_confirmed ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $dest->is_confirmed ? 'Confirmed' : 'Pending' }}</span>
          </li>
        @endforeach
      </ul>
    </div>

    <div class="border border-slate-200 rounded-xl p-4 space-y-2">
      <div class="flex items-center justify-between">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Statutory Deadlines &amp; Policy</h4>
        <a href="{{ route('admin.settings.general.edit') }}" class="text-xs font-semibold text-blue-700 hover:underline">Edit &rarr;</a>
      </div>
      <ul class="text-xs text-slate-700 space-y-1">
        @foreach($caseSettings as $cs)
          <li class="flex items-center justify-between">
            <span>{{ $cs->label ?? $cs->key }}: <strong>{{ $cs->value }}</strong></span>
            <span class="{{ $cs->is_confirmed ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $cs->is_confirmed ? 'Confirmed' : 'Pending' }}</span>
          </li>
        @endforeach
      </ul>
    </div>

    <div class="border border-slate-200 rounded-xl p-4 space-y-2">
      <div class="flex items-center justify-between">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Report Templates ({{ $templates->count() }})</h4>
        <a href="{{ route('admin.reports-center.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">Open Reports Center &rarr;</a>
      </div>
      <ul class="text-xs text-slate-700 space-y-1">
        @foreach($templates as $tpl)
          <li class="flex items-center justify-between">
            <span>{{ $tpl->title }}</span>
            <span class="{{ $tpl->is_confirmed ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $tpl->is_confirmed ? 'Confirmed' : 'Pending' }}</span>
          </li>
        @endforeach
      </ul>
    </div>
  </div>

  <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
    <input type="checkbox" name="confirm_kp_items" value="1" class="mt-0.5 rounded border-slate-300" @checked($currentStep['done'])>
    <span class="text-xs font-semibold text-slate-800">
      I confirm these Katarungang Pambarangay case types, escalation venues, deadline days, and report templates have been verified with the barangay.
    </span>
  </label>
</form>
