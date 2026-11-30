@props(['name' => 'q', 'value' => null, 'placeholder' => 'Tracking code or keyword...', 'label' => 'Search reports'])

<div class="relative w-full shrink-0 sm:w-64">
    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
    </div>
    <input type="search" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}"
           aria-label="{{ $label }}" autocomplete="off"
           {{ $attributes->class('block w-full pl-8 pr-3 py-2 text-xs border border-slate-300 rounded-lg bg-slate-50/50 focus:bg-white focus:ring-1 focus:ring-slate-900 focus:border-slate-900 text-slate-900 placeholder:text-slate-400 transition-colors') }}>
</div>
