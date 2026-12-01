<div class="space-y-5">
  <div class="flex items-center justify-between">
    <h4 class="text-sm font-bold text-slate-900">Active Barangay Accounts</h4>
    <a href="{{ route('admin.users.index') }}" class="text-xs font-semibold text-blue-700 hover:underline">
      Manage all users &amp; permissions &rarr;
    </a>
  </div>

  <div class="overflow-x-auto border border-slate-200 rounded-xl">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase">
        <tr>
          <th class="px-3 py-2 text-left">Name</th>
          <th class="px-3 py-2 text-left">Email</th>
          <th class="px-3 py-2 text-left">Position</th>
          <th class="px-3 py-2 text-left">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($staffUsers as $u)
          <tr>
            <td class="px-3 py-2 font-semibold text-slate-900">{{ $u->name }}</td>
            <td class="px-3 py-2 text-slate-600">{{ $u->email }}</td>
            <td class="px-3 py-2">
              {{ \App\Support\BarangayPosition::label($u->position) ?? 'None' }}
              @if($u->position && in_array($u->position, $inactivePositionKeys ?? [], true))
                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">Deactivated position</span>
              @endif
            </td>
            <td class="px-3 py-2">
              <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $u->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                {{ $u->is_active ? 'Active' : 'Inactive' }}
              </span>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 1]) }}" class="space-y-4 bg-slate-50 rounded-xl p-4 border border-slate-200">
    @csrf
    <div>
      <h4 class="text-sm font-bold text-slate-900">Add a Staff Account {{ $currentStep['done'] ? '(Optional — Barangay Secretary already set)' : '(Required: assign Barangay Secretary)' }}</h4>
      <p class="text-xs text-slate-500 mt-0.5">Leave blank if you already have an active Barangay Secretary and want to continue.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label for="sg-name" class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
        <input id="sg-name" name="name" type="text" value="{{ old('name') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
      </div>
      <div>
        <label for="sg-email" class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
        <input id="sg-email" name="email" type="email" value="{{ old('email') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
      </div>
      <div>
        <label for="sg-password" class="block text-xs font-semibold text-slate-700 mb-1">Temporary Password</label>
        <input id="sg-password" name="password" type="password" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
      </div>
      <div>
        <label for="sg-position" class="block text-xs font-semibold text-slate-700 mb-1">Barangay Position</label>
        <select id="sg-position" name="position" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
          <option value="">-- Select position --</option>
          @foreach($positions as $val => $label)
            <option value="{{ $val }}" @selected(old('position', $currentStep['done'] ? '' : \App\Support\BarangayPosition::BARANGAY_SECRETARY) === $val)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="sm:col-span-2">
        <x-ui.permission-matrix :presets="$presets" :permission-groups="$permissionGroups ?? collect()" />
      </div>
    </div>

    <div class="flex justify-end">
      <button type="submit" name="add_another" value="1" class="text-xs font-semibold text-blue-700 hover:underline cursor-pointer">
        + Create and add another staff member
      </button>
    </div>
  </form>

  <div class="pt-4 border-t border-slate-200 space-y-2">
    <p class="text-xs text-slate-600">
      <strong>Barangay Positions:</strong> Custom positions get no special behavior in code; they work through their default permission preset and Step 2 signatory assignments.
    </p>
    @php
      $presetOptions = collect($presets)->mapWithKeys(fn ($meta, $k) => [$k => $meta['label'] ?? $k])->all();
    @endphp
    <x-setup.add-row-table
      id="setup-positions-table"
      title="Barangay Positions"
      :columns="[
          ['key' => 'label', 'label' => 'Position Label', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. Barangay Treasurer'],
          ['key' => 'key', 'label' => 'System Key', 'type' => 'text', 'editable' => false, 'placeholder' => 'auto-generated if blank'],
          ['key' => 'default_preset', 'label' => 'Default Preset', 'type' => 'select', 'options' => $presetOptions],
      ]"
      :rows="$positionRows ?? []"
      :store-route="route('admin.positions.store')"
      update-route-template="/admin/settings/positions/__ID__"
      toggle-route-template="/admin/settings/positions/__ID__/toggle"
      delete-route-template="/admin/settings/positions/__ID__"
      empty-text="No barangay positions configured."
      add-button-label="Add Position"
    />
  </div>
</div>
