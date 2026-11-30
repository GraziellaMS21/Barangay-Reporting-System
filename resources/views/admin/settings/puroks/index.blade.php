@extends('layouts.admin')

@section('title', 'Puroks & Zones')
@section('page-heading', 'Puroks & Zones')

@section('content')
<div class="w-full min-w-0 space-y-6">
    <x-ui.page-header
        title="Puroks & Zones"
        subtitle="Manage the official barangay puroks, zones, or sitios selectable on community reports and case dockets.">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" onclick="document.getElementById('modal-add-purok').showModal()">
                <i class="fa-solid fa-plus text-xs mr-1.5"></i>
                <span>Add Purok / Zone</span>
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-check text-emerald-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-ui.card>
        <div class="overflow-hidden">
            <table class="w-full text-left border-collapse text-sm responsive-card-table">
                <thead>
                    <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider bg-slate-50/50">
                        <th class="py-3 px-4 w-36">Canonical Code</th>
                        <th class="py-3 px-4">Purok / Zone Name</th>
                        <th class="py-3 px-4 w-28">Status</th>
                        <th class="py-3 px-4 w-32">Boundary</th>
                        <th class="py-3 px-4 w-24">Reports</th>
                        <th class="py-3 px-4 w-28">Last Updated</th>
                        <th class="py-3 px-4 w-44 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($puroks as $purok)
                        <tr class="hover:bg-slate-50/80 transition-colors {{ $purok->is_active ? '' : 'opacity-60' }}">
                            <td data-label="Canonical Code" class="py-3.5 px-4 font-mono text-xs">
                                <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded border border-slate-200 font-bold">
                                    {{ $purok->code }}
                                </span>
                            </td>
                            <td data-label="Purok / Zone Name" class="py-3.5 px-4 font-semibold text-slate-900">
                                {{ $purok->name }}
                            </td>
                            <td data-label="Status" class="py-3.5 px-4 text-xs">
                                @if($purok->is_active)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                        <i class="fa-solid fa-circle text-[8px]"></i> Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-500">
                                        <i class="fa-solid fa-circle text-[8px]"></i> Inactive
                                    </span>
                                @endif
                            </td>
                            <td data-label="Boundary" class="py-3.5 px-4 text-xs text-slate-500">
                                {{-- "Provisional" = geometry is present but sourced from mock prototype.
                                     Official GIS boundaries will activate via TR6.3 dataset import. --}}
                                @if($purok->has_boundary)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200" title="Provisional GIS geometry (TR2 prototype)">
                                        <i class="fa-solid fa-draw-polygon text-amber-600"></i> Provisional
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-500 border border-slate-200">
                                        <i class="fa-solid fa-ban text-slate-400"></i> None
                                    </span>
                                @endif
                            </td>
                            <td data-label="Reports" class="py-3.5 px-4 text-xs text-slate-600 font-medium">
                                {{ $purok->reports_count }}
                            </td>
                            <td data-label="Last Updated" class="py-3.5 px-4 text-xs text-slate-500">
                                {{ $purok->updated_at?->format('M d, Y') ?? '—' }}
                            </td>
                            <td data-label="Actions" class="py-3.5 px-4 text-right space-x-2.5">
                                <button type="button"
                                    onclick="openEditPurok({{ $purok->id }}, @js($purok->name), @js($purok->code))"
                                    class="text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline">
                                    Edit
                                </button>

                                {{-- Deactivate/Activate with confirmation. Deactivating stops new
                                     auto-detection (BoundaryService filters is_active=true only). --}}
                                <form method="POST"
                                      action="{{ route('admin.puroks.toggle-active', $purok) }}"
                                      class="inline"
                                      onsubmit="return confirm(@js(($purok->is_active ? 'Deactivate' : 'Activate').' "'.$purok->name.'"? '.($purok->is_active ? 'New reports will no longer be auto-tagged to this Purok.' : 'This Purok will be selectable again and auto-tagging will resume.')))">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="text-xs font-semibold {{ $purok->is_active ? 'text-amber-600 hover:text-amber-800' : 'text-emerald-600 hover:text-emerald-800' }} hover:underline">
                                        {{ $purok->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>

                                @if($purok->reports_count === 0)
                                    <form method="POST" action="{{ route('admin.puroks.destroy', $purok) }}" class="inline" onsubmit="return confirm('Permanently remove this purok?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800 hover:underline">
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400 text-sm">
                                No puroks or zones configured yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>

<!-- Add Modal -->
<dialog id="modal-add-purok" class="rounded-xl shadow-2xl p-0 w-full max-w-md backdrop:bg-slate-900/40">
    <div class="p-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <h3 class="text-lg font-bold text-slate-900">Add Purok / Zone</h3>
            <button type="button" onclick="document.getElementById('modal-add-purok').close()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('admin.puroks.store') }}" class="mt-4 space-y-4">
            @csrf
            <x-ui.form-field label="Purok / Sitio Name" name="name" required>
                <input type="text" name="name" required placeholder="e.g. Purok 8 - Maharlika"
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <x-ui.form-field label="Canonical Identifier (Optional)" name="code">
                <input type="text" name="code" placeholder="e.g. purok-8 (auto-generated if empty)"
                    class="w-full rounded-lg border-slate-300 text-sm font-mono focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" onclick="document.getElementById('modal-add-purok').close()">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save Purok</x-ui.button>
            </div>
        </form>
    </div>
</dialog>

<!-- Edit Modal -->
<dialog id="modal-edit-purok" class="rounded-xl shadow-2xl p-0 w-full max-w-md backdrop:bg-slate-900/40">
    <div class="p-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <h3 class="text-lg font-bold text-slate-900">Edit Purok / Zone</h3>
            <button type="button" onclick="document.getElementById('modal-edit-purok').close()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="form-edit-purok" method="POST" action="" class="mt-4 space-y-4">
            @csrf
            @method('PUT')
            <x-ui.form-field label="Purok / Sitio Name" name="name" required>
                <input type="text" name="name" id="edit-purok-name" required
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <x-ui.form-field label="Canonical Identifier" name="code">
                <input type="text" name="code" id="edit-purok-code"
                    class="w-full rounded-lg border-slate-300 text-sm font-mono focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" onclick="document.getElementById('modal-edit-purok').close()">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save Changes</x-ui.button>
            </div>
        </form>
    </div>
</dialog>

<script>
function openEditPurok(id, name, code) {
    const form = document.getElementById('form-edit-purok');
    form.action = "{{ url('/admin/settings/puroks') }}/" + id;
    document.getElementById('edit-purok-name').value = name;
    document.getElementById('edit-purok-code').value = code || '';
    document.getElementById('modal-edit-purok').showModal();
}
</script>
@endsection
