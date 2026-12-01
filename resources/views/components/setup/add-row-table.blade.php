@props([
    'id' => 'add-row-table-' . uniqid(),
    'title' => null,
    'columns' => [],
    'rows' => [],
    'storeRoute' => null,
    'updateRouteTemplate' => null,
    'toggleRouteTemplate' => null,
    'deleteRouteTemplate' => null,
    'emptyText' => 'No items added yet.',
    'addButtonLabel' => 'Add',
])

@php
    $addableColumns = collect($columns)->filter(fn (array $col): bool => $col['addable'] ?? true)->values();
@endphp

<div id="{{ $id }}"
     class="space-y-4"
     data-add-row-table
     data-store-route="{{ $storeRoute }}"
     data-update-template="{{ $updateRouteTemplate }}"
     data-toggle-template="{{ $toggleRouteTemplate }}"
     data-delete-template="{{ $deleteRouteTemplate }}"
     data-empty-text="{{ $emptyText }}"
     data-columns='@json($columns)'>

    @if($title)
        <h4 class="text-sm font-bold text-slate-900">{{ $title }}</h4>
    @endif

    <div class="hidden rounded-lg border px-3 py-2 text-xs font-medium" data-art-feedback></div>

    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white">
        <table class="min-w-full text-xs divide-y divide-slate-200">
            <thead class="bg-slate-50 text-slate-600 uppercase hidden sm:table-header-group">
                <tr>
                    @foreach($columns as $col)
                        <th class="px-3 py-2 text-left">{{ $col['label'] }}</th>
                    @endforeach
                    <th class="px-3 py-2 text-left">Status</th>
                    <th class="px-3 py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100" data-art-tbody>
                @forelse($rows as $row)
                    @php
                        $rowId = $row['id'];
                        $isActive = (bool) ($row['is_active'] ?? true);
                        $isSystem = (bool) ($row['is_system'] ?? false);
                        $isReferenced = (bool) ($row['is_referenced'] ?? false);
                        $cells = $row['cells'] ?? [];
                    @endphp
                    <tr class="flex flex-col sm:table-row p-3 sm:p-0 gap-2 {{ $isActive ? '' : 'bg-slate-50/70 opacity-75' }}"
                        data-art-row
                        data-row-id="{{ $rowId }}"
                        data-update-url="{{ $row['update_url'] ?? '' }}"
                        data-toggle-url="{{ $row['toggle_url'] ?? '' }}"
                        data-delete-url="{{ $row['delete_url'] ?? '' }}">
                        @foreach($columns as $col)
                            @php
                                $key = $col['key'];
                                $type = $col['type'] ?? 'text';
                                $val = $cells[$key] ?? '';
                                $editable = $col['editable'] ?? true;
                            @endphp
                            <td class="sm:px-3 sm:py-2 align-middle">
                                <span class="block sm:hidden text-[10px] font-bold uppercase text-slate-400 mb-0.5">{{ $col['label'] }}</span>
                                @if(! $editable || $type === 'readonly')
                                    <span class="font-medium text-slate-900" data-cell-display="{{ $key }}">{{ $val }}</span>
                                @elseif($type === 'select')
                                    <select data-row-input="{{ $key }}"
                                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                                        @foreach(($col['options'] ?? []) as $optVal => $optLabel)
                                            <option value="{{ $optVal }}" @selected((string) $val === (string) $optVal)>{{ $optLabel }}</option>
                                        @endforeach
                                    </select>
                                @elseif($type === 'checkbox')
                                    <input type="checkbox" data-row-input="{{ $key }}" value="1" @checked((bool) $val)
                                           class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                @else
                                    <input type="{{ $type }}"
                                           data-row-input="{{ $key }}"
                                           value="{{ $val }}"
                                           placeholder="{{ $col['placeholder'] ?? '' }}"
                                           class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                                @endif
                            </td>
                        @endforeach
                        <td class="sm:px-3 sm:py-2 align-middle">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}" data-art-status-badge>
                                {{ $isActive ? 'Active' : 'Inactive' }}
                            </span>
                            @if($isSystem)
                                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600">Default</span>
                            @endif
                        </td>
                        <td class="sm:px-3 sm:py-2 align-middle sm:text-right">
                            <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                @if($updateRouteTemplate || !empty($row['update_url']))
                                    <button type="button" data-art-save
                                            class="text-xs font-semibold text-blue-700 hover:underline cursor-pointer">
                                        Save
                                    </button>
                                @endif
                                @if($toggleRouteTemplate || !empty($row['toggle_url']))
                                    <button type="button" data-art-toggle
                                            class="text-xs font-semibold text-amber-700 hover:underline cursor-pointer">
                                        {{ $isActive ? 'Deactivate' : 'Reactivate' }}
                                    </button>
                                @endif
                                @if((! $isSystem && ! $isReferenced) && ($deleteRouteTemplate || !empty($row['delete_url'])))
                                    <button type="button" data-art-delete
                                            class="text-xs font-semibold text-red-700 hover:underline cursor-pointer">
                                        Delete
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr data-art-empty>
                        <td colspan="{{ count($columns) + 2 }}" class="px-3 py-5 text-center text-slate-500">
                            {{ $emptyText }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($storeRoute && $addableColumns->isNotEmpty())
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3" data-art-add-form>
            <div class="text-xs font-bold text-slate-800">Add new item</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-{{ min(4, max(1, $addableColumns->count())) }} gap-3">
                @foreach($addableColumns as $col)
                    @php
                        $key = $col['key'];
                        $type = $col['type'] ?? 'text';
                        $required = ! empty($col['required']);
                    @endphp
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            {{ $col['label'] }}@if($required)<span class="text-red-600 ml-0.5">*</span>@endif
                        </label>
                        @if($type === 'select')
                            <select data-add-input="{{ $key }}"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                                <option value="">-- Select --</option>
                                @foreach(($col['options'] ?? []) as $optVal => $optLabel)
                                    <option value="{{ $optVal }}">{{ $optLabel }}</option>
                                @endforeach
                            </select>
                        @elseif($type === 'checkbox')
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 mt-1.5">
                                <input type="checkbox" data-add-input="{{ $key }}" value="1" class="rounded border-slate-300 text-blue-600">
                                <span>{{ $col['placeholder'] ?? 'Enabled' }}</span>
                            </label>
                        @else
                            <input type="{{ $type }}"
                                   data-add-input="{{ $key }}"
                                   placeholder="{{ $col['placeholder'] ?? '' }}"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                        @endif
                        <p class="hidden text-[11px] text-red-700 mt-1" data-add-error="{{ $key }}"></p>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end">
                <button type="button" data-art-add-btn
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">
                    <i class="fa-solid fa-plus text-[10px]"></i>
                    <span>+ {{ $addButtonLabel }}</span>
                </button>
            </div>
        </div>
    @endif
</div>

<script>
(function() {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function notify(type, message) {
        if (typeof window.showToast === 'function') {
            window.showToast(type, message);
        }
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function buildRowHtml(row, columns, updateTpl, toggleTpl, deleteTpl) {
        const isActive = Boolean(row.is_active ?? true);
        const isSystem = Boolean(row.is_system ?? false);
        const isReferenced = Boolean(row.is_referenced ?? false);
        const cells = row.cells || {};

        let cellsHtml = '';
        columns.forEach(function(col) {
            const key = col.key;
            const type = col.type || 'text';
            const val = cells[key] ?? '';
            const editable = col.editable !== false;
            let controlHtml = '';

            if (!editable || type === 'readonly') {
                controlHtml = '<span class="font-medium text-slate-900" data-cell-display="' + escapeHtml(key) + '">' + escapeHtml(val) + '</span>';
            } else if (type === 'select') {
                let opts = '';
                Object.entries(col.options || {}).forEach(function(entry) {
                    const sel = String(val) === String(entry[0]) ? ' selected' : '';
                    opts += '<option value="' + escapeHtml(entry[0]) + '"' + sel + '>' + escapeHtml(entry[1]) + '</option>';
                });
                controlHtml = '<select data-row-input="' + escapeHtml(key) + '" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">' + opts + '</select>';
            } else if (type === 'checkbox') {
                const chk = val ? ' checked' : '';
                controlHtml = '<input type="checkbox" data-row-input="' + escapeHtml(key) + '" value="1"' + chk + ' class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">';
            } else {
                controlHtml = '<input type="' + escapeHtml(type) + '" data-row-input="' + escapeHtml(key) + '" value="' + escapeHtml(val) + '" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs shadow-xs focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20">';
            }

            cellsHtml += '<td class="sm:px-3 sm:py-2 align-middle"><span class="block sm:hidden text-[10px] font-bold uppercase text-slate-400 mb-0.5">' + escapeHtml(col.label) + '</span>' + controlHtml + '</td>';
        });

        const badgeClass = isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700';
        const statusText = isActive ? 'Active' : 'Inactive';
        const defaultBadge = isSystem ? '<span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600">Default</span>' : '';

        let actionsHtml = '';
        if (updateTpl || row.update_url) {
            actionsHtml += '<button type="button" data-art-save class="text-xs font-semibold text-blue-700 hover:underline cursor-pointer">Save</button>';
        }
        if (toggleTpl || row.toggle_url) {
            actionsHtml += '<button type="button" data-art-toggle class="text-xs font-semibold text-amber-700 hover:underline cursor-pointer">' + (isActive ? 'Deactivate' : 'Reactivate') + '</button>';
        }
        if (!isSystem && !isReferenced && (deleteTpl || row.delete_url)) {
            actionsHtml += '<button type="button" data-art-delete class="text-xs font-semibold text-red-700 hover:underline cursor-pointer">Delete</button>';
        }

        const tr = document.createElement('tr');
        tr.className = 'flex flex-col sm:table-row p-3 sm:p-0 gap-2 ' + (isActive ? '' : 'bg-slate-50/70 opacity-75');
        tr.setAttribute('data-art-row', '');
        tr.setAttribute('data-row-id', row.id);
        tr.setAttribute('data-update-url', row.update_url || '');
        tr.setAttribute('data-toggle-url', row.toggle_url || '');
        tr.setAttribute('data-delete-url', row.delete_url || '');
        tr.innerHTML = cellsHtml
            + '<td class="sm:px-3 sm:py-2 align-middle"><span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ' + badgeClass + '" data-art-status-badge>' + statusText + '</span>' + defaultBadge + '</td>'
            + '<td class="sm:px-3 sm:py-2 align-middle sm:text-right"><div class="flex flex-wrap items-center gap-2 sm:justify-end">' + actionsHtml + '</div></td>';
        return tr;
    }

    document.querySelectorAll('[data-add-row-table]').forEach(function(root) {
        if (root.dataset.artBound) return;
        root.dataset.artBound = '1';

        const columns = JSON.parse(root.dataset.columns || '[]');
        const tbody = root.querySelector('[data-art-tbody]');
        const feedback = root.querySelector('[data-art-feedback]');
        const addBtn = root.querySelector('[data-art-add-btn]');

        function showFeedback(type, msg) {
            if (!feedback) return;
            feedback.textContent = msg;
            feedback.className = 'rounded-lg border px-3 py-2 text-xs font-medium ' +
                (type === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800');
            feedback.classList.remove('hidden');
            notify(type, msg);
        }

        function resolveUrl(tr, attr, tpl) {
            const explicit = tr.getAttribute(attr);
            if (explicit) return explicit;
            return (tpl || '').replace('__ID__', tr.getAttribute('data-row-id'));
        }

        async function api(url, method, payload) {
            const res = await fetch(url, {
                method: method,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: payload ? JSON.stringify(payload) : null,
            });
            const data = await res.json().catch(() => ({}));
            return { ok: res.ok, status: res.status, data: data };
        }

        if (addBtn) {
            addBtn.addEventListener('click', async function() {
                root.querySelectorAll('[data-add-error]').forEach(el => {
                    el.textContent = '';
                    el.classList.add('hidden');
                });
                const payload = {};
                root.querySelectorAll('[data-add-input]').forEach(function(input) {
                    const key = input.getAttribute('data-add-input');
                    payload[key] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : input.value;
                });

                const res = await api(root.dataset.storeRoute, 'POST', payload);
                if (!res.ok) {
                    const errors = res.data.errors || {};
                    Object.entries(errors).forEach(function(entry) {
                        const errEl = root.querySelector('[data-add-error="' + entry[0] + '"]');
                        if (errEl) {
                            errEl.textContent = Array.isArray(entry[1]) ? entry[1][0] : entry[1];
                            errEl.classList.remove('hidden');
                        }
                    });
                    showFeedback('error', res.data.message || 'Could not add item. Please check the highlighted fields.');
                    return;
                }

                const emptyRow = tbody.querySelector('[data-art-empty]');
                if (emptyRow) emptyRow.remove();

                if (res.data.row) {
                    tbody.appendChild(buildRowHtml(
                        res.data.row,
                        columns,
                        root.dataset.updateTemplate,
                        root.dataset.toggleTemplate,
                        root.dataset.deleteTemplate
                    ));
                }

                root.querySelectorAll('[data-add-input]').forEach(function(input) {
                    if (input.type === 'checkbox') input.checked = false;
                    else input.value = '';
                });
                showFeedback('success', res.data.message || 'Item added.');
            });
        }

        tbody.addEventListener('click', async function(e) {
            const tr = e.target.closest('[data-art-row]');
            if (!tr) return;

            if (e.target.closest('[data-art-save]')) {
                const payload = {};
                tr.querySelectorAll('[data-row-input]').forEach(function(input) {
                    const key = input.getAttribute('data-row-input');
                    payload[key] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : input.value;
                });
                const url = resolveUrl(tr, 'data-update-url', root.dataset.updateTemplate);
                const res = await api(url, 'PATCH', payload);
                showFeedback(res.ok ? 'success' : 'error', res.data.message || (res.ok ? 'Saved.' : 'Update failed.'));
            } else if (e.target.closest('[data-art-toggle]')) {
                const url = resolveUrl(tr, 'data-toggle-url', root.dataset.toggleTemplate);
                const res = await api(url, 'PATCH', {});
                if (res.ok && res.data.row) {
                    const nextTr = buildRowHtml(res.data.row, columns, root.dataset.updateTemplate, root.dataset.toggleTemplate, root.dataset.deleteTemplate);
                    tr.replaceWith(nextTr);
                }
                showFeedback(res.ok ? 'success' : 'error', res.data.message || (res.ok ? 'Status updated.' : 'Action failed.'));
            } else if (e.target.closest('[data-art-delete]')) {
                const url = resolveUrl(tr, 'data-delete-url', root.dataset.deleteTemplate);
                const res = await api(url, 'DELETE', {});
                if (res.ok) {
                    tr.remove();
                    if (!tbody.querySelector('[data-art-row]')) {
                        const emptyTr = document.createElement('tr');
                        emptyTr.setAttribute('data-art-empty', '');
                        emptyTr.innerHTML = '<td colspan="' + (columns.length + 2) + '" class="px-3 py-5 text-center text-slate-500">' + escapeHtml(root.dataset.emptyText) + '</td>';
                        tbody.appendChild(emptyTr);
                    }
                }
                showFeedback(res.ok ? 'success' : 'error', res.data.message || (res.ok ? 'Deleted.' : 'Could not delete item.'));
            }
        });
    });
})();
</script>
