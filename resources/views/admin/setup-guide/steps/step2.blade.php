<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 2]) }}" class="space-y-6">
  @csrf

  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
      <label for="pb-user" class="block text-xs font-bold text-slate-700 mb-1">Who is the Punong Barangay?</label>
      <select id="pb-user" name="punong_barangay_user_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
        <option value="">-- Select active official --</option>
        @foreach($activeOfficials as $official)
          <option value="{{ $official->id }}" @selected((string) old('punong_barangay_user_id', $currentPunongBarangayId) === (string) $official->id)>
            {{ $official->name }} ({{ ucfirst($official->role) }})
          </option>
        @endforeach
      </select>
    </div>

    <div>
      <label for="sec-user" class="block text-xs font-bold text-slate-700 mb-1">Who is the Barangay Secretary?</label>
      <select id="sec-user" name="barangay_secretary_user_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
        <option value="">-- Select active official --</option>
        @foreach($activeOfficials as $official)
          <option value="{{ $official->id }}" @selected((string) old('barangay_secretary_user_id', $currentSecretaryId) === (string) $official->id)>
            {{ $official->name }} ({{ ucfirst($official->role) }})
          </option>
        @endforeach
      </select>
    </div>
  </div>

  <div class="flex items-center justify-between">
    <h4 class="text-sm font-bold text-slate-900">Document Signatory Preview</h4>
    <a href="{{ route('admin.signatories.edit') }}" class="text-xs font-semibold text-blue-700 hover:underline">
      Customize document-specific exceptions &rarr;
    </a>
  </div>

  <div class="overflow-x-auto border border-slate-200 rounded-xl">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase">
        <tr>
          <th class="px-3 py-2 text-left">Document Type</th>
          <th class="px-3 py-2 text-left">Signatories</th>
          <th class="px-3 py-2 text-left">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($signatoryPreview as $docType => $sigs)
          @php
            $docConfirmed = ! empty($sigs) && collect($sigs)->every(fn ($s) => ! empty($s['is_confirmed']));
          @endphp
          <tr>
            <td class="px-3 py-2 font-semibold text-slate-900">{{ ucwords(str_replace('_', ' ', $docType)) }}</td>
            <td class="px-3 py-2 text-slate-700">
              @foreach($sigs as $sig)
                <div><strong>{{ $sig['label'] }}:</strong> {{ $sig['name'] }} ({{ $sig['position'] }})</div>
              @endforeach
            </td>
            <td class="px-3 py-2">
              <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $docConfirmed ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                {{ $docConfirmed ? 'Confirmed' : 'Pending' }}
              </span>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</form>

<div class="pt-4 border-t border-slate-200 space-y-2">
  <x-setup.add-row-table
    id="setup-document-types-table"
    title="Document Types"
    :columns="[
        ['key' => 'name', 'label' => 'Document Name', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. Barangay Clearance'],
        ['key' => 'key', 'label' => 'System Key', 'type' => 'text', 'editable' => false, 'placeholder' => 'auto-generated if blank'],
        ['key' => 'role', 'label' => 'Primary Signatory Role', 'type' => 'select', 'options' => $signatoryRoles ?? []],
    ]"
    :rows="$documentTypeRows ?? []"
    :store-route="route('admin.document-types.store')"
    update-route-template="/admin/settings/document-types/__ID__"
    toggle-route-template="/admin/settings/document-types/__ID__/toggle"
    delete-route-template="/admin/settings/document-types/__ID__"
    empty-text="No document types configured."
    add-button-label="Add Document Type"
  />
</div>
