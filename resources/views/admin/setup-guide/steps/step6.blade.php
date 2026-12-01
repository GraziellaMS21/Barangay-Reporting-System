<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 6]) }}" class="space-y-4">
  @csrf

  <div class="flex items-center justify-between">
    <p class="text-xs text-slate-600">Enter real emergency hotline numbers. Contacts left blank remain hidden from residents.</p>
    <a href="{{ route('admin.settings.emergency-contacts.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0 ml-3">
      Full Emergency Contacts directory &rarr;
    </a>
  </div>

  <div class="overflow-x-auto border border-slate-200 rounded-xl">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase">
        <tr>
          <th class="px-3 py-2 text-left">Contact Name</th>
          <th class="px-3 py-2 text-left">Type</th>
          <th class="px-3 py-2 text-left">Hotline Number</th>
          <th class="px-3 py-2 text-left">Active</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($contacts as $contact)
          @php
            $displayNumber = $contact->hasRealNumber() ? $contact->number : '';
          @endphp
          <tr>
            <td class="px-3 py-2 font-semibold text-slate-900">{{ $contact->name }}</td>
            <td class="px-3 py-2 text-slate-600">{{ ucfirst($contact->type) }}</td>
            <td class="px-3 py-2">
              <input type="text" name="contacts[{{ $contact->id }}][number]" value="{{ old("contacts.{$contact->id}.number", $displayNumber) }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full max-w-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20" placeholder="Leave blank if unavailable">
            </td>
            <td class="px-3 py-2">
              <input type="hidden" name="contacts[{{ $contact->id }}][is_active]" value="0">
              <label class="inline-flex items-center gap-1.5">
                <input type="checkbox" name="contacts[{{ $contact->id }}][is_active]" value="1" @checked(old("contacts.{$contact->id}.is_active", $contact->is_active))>
                <span>Active</span>
              </label>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</form>
