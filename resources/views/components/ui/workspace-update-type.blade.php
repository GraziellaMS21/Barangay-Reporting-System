@props(['additionalTypes' => []])

@php
    $types = [];
    foreach (\App\Support\AssignmentWorkspace::UPDATE_TYPES as $type) {
        $types[$type] = \App\Models\Report::UPDATE_TYPES[$type]['label'];
    }
    $types += $additionalTypes;
    $selected = old('update_type', array_key_first($types));
    $isCustom = is_string($selected) && ! array_key_exists($selected, $types);
@endphp

<x-ui.form-field name="update_type_select" label="Update type" :error="$errors->first('update_type')" required>
    <select id="update_type_select" @unless($isCustom) name="update_type" @endunless
            class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
            onchange="
                const customField = document.getElementById('custom_update_type_input');
                const custom = this.value === 'custom';
                this.name = custom ? '' : 'update_type';
                customField.name = custom ? 'update_type' : '';
                customField.disabled = !custom;
                customField.closest('[data-custom-update]').hidden = !custom;
                if (custom) customField.focus();
            ">
        @foreach($types as $type => $label)
            <option value="{{ $type }}" @selected($selected === $type)>{{ $label }}</option>
        @endforeach
        <option value="custom" @selected($isCustom)>Other / Type custom update...</option>
    </select>

    <div data-custom-update class="space-y-1" @unless($isCustom) hidden @endunless>
        <label for="custom_update_type_input" class="block text-xs font-semibold text-slate-700">Custom update type</label>
        <input id="custom_update_type_input" type="text" value="{{ $isCustom ? $selected : '' }}"
               @if($isCustom) name="update_type" @else disabled @endif
               maxlength="100" required placeholder="e.g. Cleared drainage"
               class="w-full rounded-lg border border-blue-400 bg-blue-50/40 p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
    </div>
</x-ui.form-field>
