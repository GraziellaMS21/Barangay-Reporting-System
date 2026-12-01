@props(['name', 'label', 'proof' => false])

@php
    $config = config('reports.proof_photos');
    $hint = 'Up to '.$config['max_files'].' photos, '.($config['max_size_kb'] / 1024).' MB each.';
@endphp

<x-ui.form-field :name="$name" :label="$label" :hint="$hint" :error="$errors->first($name.'.*')">
    <input id="{{ $name }}" type="file" name="{{ $name }}[]" accept="{{ $config['accept'] }}" multiple
           class="w-full min-w-0 text-xs text-slate-600 file:mr-2 file:rounded-md file:border-0 file:px-3 file:py-1 file:text-xs file:font-semibold {{ $proof ? 'file:bg-emerald-100 file:text-emerald-800 hover:file:bg-emerald-200' : 'file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100' }}">
</x-ui.form-field>
