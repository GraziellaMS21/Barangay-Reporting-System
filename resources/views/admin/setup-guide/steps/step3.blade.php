<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 3]) }}" class="space-y-4">
  @csrf

  <div class="flex items-center justify-between">
    <p class="text-xs text-slate-600">Confirm who handles each concern category: either an internal barangay staff assignee or an external partner agency.</p>
    <a href="{{ route('admin.settings.routing-rules.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0 ml-3">
      Open full Routing Rules &rarr;
    </a>
  </div>

  <div class="overflow-x-auto border border-slate-200 rounded-xl">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase">
        <tr>
          <th class="px-3 py-2 text-left">Category</th>
          <th class="px-3 py-2 text-left">Handling Mode</th>
          <th class="px-3 py-2 text-left">Default Staff Assignee</th>
          <th class="px-3 py-2 text-left">Partner Agency (if External)</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($routingRules as $rule)
          <tr>
            <td class="px-3 py-2 font-semibold text-slate-900">{{ $rule->category?->name ?? 'Category #'.$rule->category_id }}</td>
            <td class="px-3 py-2">
              <select name="rules[{{ $rule->id }}][within_authority]" class="rounded-lg border-slate-300 text-xs">
                <option value="1" @selected((string) old("rules.{$rule->id}.within_authority", $rule->within_authority ? '1' : '0') === '1')>Internal (Barangay)</option>
                <option value="0" @selected((string) old("rules.{$rule->id}.within_authority", $rule->within_authority ? '1' : '0') === '0')>External (Partner Agency)</option>
              </select>
            </td>
            <td class="px-3 py-2">
              <select name="rules[{{ $rule->id }}][default_assignee_id]" class="rounded-lg border-slate-300 text-xs w-full">
                <option value="">-- Select staff assignee --</option>
                @foreach($staffUsers as $staff)
                  <option value="{{ $staff->id }}" @selected((string) old("rules.{$rule->id}.default_assignee_id", $rule->default_assignee_id) === (string) $staff->id)>
                    {{ $staff->name }}
                  </option>
                @endforeach
              </select>
            </td>
            <td class="px-3 py-2">
              <select name="rules[{{ $rule->id }}][partner_agency_id]" class="rounded-lg border-slate-300 text-xs w-full">
                <option value="">-- Select partner agency --</option>
                @foreach($partnerAgencies as $agency)
                  <option value="{{ $agency->id }}" @selected((string) old("rules.{$rule->id}.partner_agency_id", $rule->partner_agency_id) === (string) $agency->id)>
                    {{ $agency->name }}
                  </option>
                @endforeach
              </select>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</form>
