@props([
    'presets' => [],
    'permissionGroups' => collect(),
    'selectedPermissions' => [],
    'selectedPreset' => '',
])

@php
    $selectedSet = collect(old('permissions', $selectedPermissions))->flip();
    $presetPayloads = collect($presets)->map(fn ($p) => [
        'label' => $p['label'] ?? '',
        'description' => $p['description'] ?? '',
        'permissions' => $p['permissions'] ?? [],
    ]);
@endphp

<div class="space-y-3" data-permission-matrix>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
        <div>
            <label for="pm-preset-select" class="block text-xs font-semibold text-slate-700 mb-1">
                Quick-Apply Role Preset (Optional)
            </label>
            <select id="pm-preset-select" name="preset"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                <option value="">-- Custom / Select a preset to pre-fill --</option>
                @foreach($presets as $presetKey => $presetMeta)
                    <option value="{{ $presetKey }}" @selected(old('preset', $selectedPreset) === $presetKey)>
                        {{ $presetMeta['label'] ?? ucfirst(str_replace('_', ' ', $presetKey)) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="rounded-lg border border-blue-200 bg-blue-50/70 px-3 py-2 text-[11px] text-blue-900 leading-relaxed min-h-[54px] flex items-center"
             data-preset-description>
            Select a preset on the left to auto-check its recommended permissions below, or check individual permissions directly.
        </div>
    </div>

    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <span class="text-xs font-bold text-slate-700">Allowed Permissions</span>
            <div class="flex items-center gap-3 text-[11px]">
                <button type="button" class="font-semibold text-blue-700 hover:underline cursor-pointer" data-pm-select-all>Select all</button>
                <button type="button" class="font-semibold text-slate-600 hover:underline cursor-pointer" data-pm-clear-all>Clear all</button>
            </div>
        </div>

        <div class="max-h-64 overflow-y-auto">
            <table class="min-w-full text-xs divide-y divide-slate-200">
                <thead class="bg-slate-50 text-slate-600 uppercase sticky top-0">
                    <tr>
                        <th class="px-3 py-2 text-left w-12">Allow</th>
                        <th class="px-3 py-2 text-left w-32">Module</th>
                        <th class="px-3 py-2 text-left">Permission Description</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($permissionGroups as $group => $perms)
                        @foreach($perms as $perm)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2">
                                    <input type="checkbox"
                                           name="permissions[]"
                                           value="{{ $perm->slug }}"
                                           data-perm-checkbox
                                           @checked($selectedSet->has($perm->slug))
                                           class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                </td>
                                <td class="px-3 py-2 font-semibold text-slate-700 capitalize">
                                    {{ str_replace('_', ' ', (string) $group) }}
                                </td>
                                <td class="px-3 py-2 text-slate-800">
                                    <span>{{ $perm->label }}</span>
                                    <span class="ml-1.5 font-mono text-[10px] text-slate-400">{{ $perm->slug }}</span>
                                </td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="3" class="px-3 py-4 text-center text-slate-500">
                                No permissions seeded yet. Permissions will be initialized automatically when setup completes.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function() {
    const presets = @json($presetPayloads);
    document.querySelectorAll('[data-permission-matrix]').forEach(function(root) {
        if (root.dataset.pmBound) return;
        root.dataset.pmBound = '1';

        const select = root.querySelector('#pm-preset-select');
        const desc = root.querySelector('[data-preset-description]');
        const boxes = () => Array.from(root.querySelectorAll('[data-perm-checkbox]'));

        if (select) {
            select.addEventListener('change', function() {
                const key = select.value;
                const meta = presets[key];
                if (!meta) {
                    if (desc) desc.textContent = 'Custom permissions: check or uncheck any permissions below.';
                    return;
                }
                if (desc) desc.textContent = meta.description || meta.label;
                const allowed = new Set(meta.permissions || []);
                boxes().forEach(function(cb) {
                    cb.checked = allowed.has(cb.value);
                });
            });
        }

        const selectAllBtn = root.querySelector('[data-pm-select-all]');
        const clearAllBtn = root.querySelector('[data-pm-clear-all]');
        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function() {
                boxes().forEach(function(cb) { cb.checked = true; });
            });
        }
        if (clearAllBtn) {
            clearAllBtn.addEventListener('click', function() {
                boxes().forEach(function(cb) { cb.checked = false; });
            });
        }
    });
})();
</script>
