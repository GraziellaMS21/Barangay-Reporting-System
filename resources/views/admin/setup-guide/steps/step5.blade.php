<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 5]) }}" class="space-y-5">
  @csrf

  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 p-3.5 rounded-xl border border-slate-200 bg-slate-50">
    <div>
      <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Boundary Dataset Status:</span>
      <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded text-xs font-bold
        {{ $boundaryStatus === 'official' ? 'bg-emerald-100 text-emerald-800' : ($boundaryStatus === 'provisional' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800') }}">
        {{ ucfirst($boundaryStatus) }}
      </span>
      <p class="text-xs text-slate-500 mt-1">Boundary polygons are optional; puroks can be confirmed without uploading geometry.</p>
    </div>
    <a href="{{ route('admin.puroks.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0">
      Manage &amp; upload boundary datasets &rarr;
    </a>
  </div>

  <div class="border border-slate-200 rounded-xl overflow-hidden">
    <table class="min-w-full text-xs divide-y divide-slate-200">
      <thead class="bg-slate-50 text-slate-600 uppercase hidden sm:table-header-group">
        <tr>
          <th class="px-3 py-2 text-left">Purok Name</th>
          <th class="px-3 py-2 text-left">Active</th>
          <th class="px-3 py-2 text-left">Boundary</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        @forelse($puroks as $purok)
          <tr class="flex flex-col sm:table-row p-3 sm:p-0 gap-2">
            <td class="sm:px-3 sm:py-2">
              <input type="text" name="puroks[{{ $purok->id }}][name]" value="{{ old("puroks.{$purok->id}.name", $purok->name) }}" required class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs w-full max-w-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
            </td>
            <td class="sm:px-3 sm:py-2">
              <input type="hidden" name="puroks[{{ $purok->id }}][is_active]" value="0">
              <label class="inline-flex items-center gap-1.5">
                <input type="checkbox" name="puroks[{{ $purok->id }}][is_active]" value="1" @checked(old("puroks.{$purok->id}.is_active", $purok->is_active))>
                <span>Active</span>
              </label>
            </td>
            <td class="sm:px-3 sm:py-2 text-slate-500">
              {{ $purok->boundary_geometry ? 'Polygon loaded' : 'None' }}
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="3" class="px-3 py-4 text-center text-slate-500">No puroks configured yet.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
</form>
