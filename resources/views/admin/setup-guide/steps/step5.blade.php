<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 5]) }}" class="space-y-4">
  @csrf

  <div class="flex items-center justify-between">
    <p class="text-xs text-slate-600">Provide real contact details for each active partner agency. Leave blank if unknown — never enter placeholders.</p>
    <a href="{{ route('admin.agencies.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0 ml-3">
      Invite agency accounts &rarr;
    </a>
  </div>

  <div class="overflow-x-auto border border-slate-200 rounded-xl">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase">
        <tr>
          <th class="px-3 py-2 text-left">Agency</th>
          <th class="px-3 py-2 text-left">Contact Person</th>
          <th class="px-3 py-2 text-left">Phone</th>
          <th class="px-3 py-2 text-left">Email</th>
          <th class="px-3 py-2 text-left">Portal Accounts</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($agencies as $agency)
          <tr>
            <td class="px-3 py-2 font-semibold text-slate-900">{{ $agency->name }}</td>
            <td class="px-3 py-2">
              <input type="text" name="agencies[{{ $agency->id }}][contact_person]" value="{{ old("agencies.{$agency->id}.contact_person", $agency->contact_person) }}" class="rounded-lg border-slate-300 text-xs w-full" placeholder="e.g. Engr. Juan Reyes">
            </td>
            <td class="px-3 py-2">
              <input type="text" name="agencies[{{ $agency->id }}][contact_phone]" value="{{ old("agencies.{$agency->id}.contact_phone", $agency->contact_phone) }}" class="rounded-lg border-slate-300 text-xs w-full" placeholder="e.g. (062) 991-0000">
            </td>
            <td class="px-3 py-2">
              <input type="email" name="agencies[{{ $agency->id }}][contact_email]" value="{{ old("agencies.{$agency->id}.contact_email", $agency->contact_email) }}" class="rounded-lg border-slate-300 text-xs w-full" placeholder="office@agency.gov.ph">
            </td>
            <td class="px-3 py-2 text-slate-600">
              {{ $agency->users_count }} active
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</form>
