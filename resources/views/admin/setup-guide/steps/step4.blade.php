<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 4]) }}" class="space-y-4">
  @csrf

  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
    <p class="text-xs text-slate-600">Confirm who handles each concern category: either an internal barangay staff assignee (or manual pick on triage) or an external partner agency.</p>
    <a href="{{ route('admin.settings.routing-rules.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0">
      Open full Routing Rules &rarr;
    </a>
  </div>

  @if(! $hasActiveAgency)
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
      <strong>External routing disabled:</strong> Add at least one active partner agency in <a href="{{ route('admin.setup-guide.step', ['step' => 3]) }}" class="underline font-semibold">Step 3 (Partner Agencies)</a> first before assigning external routing.
    </div>
  @endif

  @if($externalInactiveWarnings->isNotEmpty())
    <div class="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-900">
      <strong>Action required:</strong> {{ $externalInactiveWarnings->count() }} category rule(s) point to a deactivated or missing partner agency. Switch them to Internal or select an active agency before confirming.
    </div>
  @endif

  <div class="border border-slate-200 rounded-xl overflow-hidden">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase hidden sm:table-header-group">
        <tr>
          <th class="px-3 py-2 text-left">Category</th>
          <th class="px-3 py-2 text-left">Handling Mode</th>
          <th class="px-3 py-2 text-left">Default Staff Assignee</th>
          <th class="px-3 py-2 text-left">Partner Agency (if External)</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($routingRules as $rule)
          <tr class="flex flex-col sm:table-row p-3 sm:p-0 gap-2">
            <td class="sm:px-3 sm:py-2 font-semibold text-slate-900">{{ $rule->category?->name ?? 'Category #'.$rule->category_id }}</td>
            <td class="sm:px-3 sm:py-2">
              <select name="rules[{{ $rule->id }}][within_authority]" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full sm:w-auto shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <option value="1" @selected((string) old("rules.{$rule->id}.within_authority", $rule->within_authority ? '1' : '0') === '1')>Internal (Barangay)</option>
                <option value="0" @disabled(! $hasActiveAgency) @selected((string) old("rules.{$rule->id}.within_authority", $rule->within_authority ? '1' : '0') === '0')>
                  External (Partner Agency){{ $hasActiveAgency ? '' : ' — Add a partner agency in Step 3 first' }}
                </option>
              </select>
            </td>
            <td class="sm:px-3 sm:py-2">
              <select name="rules[{{ $rule->id }}][default_assignee_id]" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <option value="">-- Select staff assignee --</option>
                <option value="manual_pick" @selected((string) old("rules.{$rule->id}.default_assignee_id", $rule->default_assignee_id === null ? 'manual_pick' : $rule->default_assignee_id) === 'manual_pick')>Manual pick on triage</option>
                @foreach($staffUsers as $staff)
                  <option value="{{ $staff->id }}" @selected((string) old("rules.{$rule->id}.default_assignee_id", $rule->default_assignee_id) === (string) $staff->id)>
                    {{ $staff->name }}
                  </option>
                @endforeach
              </select>
            </td>
            <td class="sm:px-3 sm:py-2">
              <select name="rules[{{ $rule->id }}][partner_agency_id]" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20" @disabled(! $hasActiveAgency)>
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

<div class="pt-4 border-t border-slate-200 space-y-2">
  @php
    $assigneeOpts = ['manual_pick' => 'Manual pick on triage'] + $staffUsers->pluck('name', 'id')->all();
    $agencyOpts = $partnerAgencies->pluck('name', 'id')->all();
    $modeOpts = $hasActiveAgency
        ? ['internal' => 'Internal (Barangay)', 'external' => 'External (Partner Agency)']
        : ['internal' => 'Internal (Barangay)'];
  @endphp
  <x-setup.add-row-table
    id="setup-categories-table"
    title="Concern Categories (Add & Manage)"
    :columns="[
        ['key' => 'name', 'label' => 'Category Name', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. Stray Animals'],
        ['key' => 'handling_mode', 'label' => 'Handling Mode', 'type' => 'select', 'options' => $modeOpts, 'required' => true, 'editable' => false],
        ['key' => 'default_assignee_id', 'label' => 'Default Assignee', 'type' => 'select', 'options' => $assigneeOpts, 'editable' => false],
        ['key' => 'partner_agency_id', 'label' => 'Partner Agency', 'type' => 'select', 'options' => $agencyOpts, 'editable' => false],
        ['key' => 'risk_weight', 'label' => 'Priority Weight', 'type' => 'number', 'placeholder' => '20', 'editable' => false],
    ]"
    :rows="$categoryRows ?? []"
    :store-route="route('admin.setup-guide.categories.store')"
    toggle-route-template="/admin/setup-guide/categories/__ID__/toggle"
    delete-route-template="/admin/setup-guide/categories/__ID__"
    empty-text="No categories configured."
    add-button-label="Add Category"
  />
</div>
