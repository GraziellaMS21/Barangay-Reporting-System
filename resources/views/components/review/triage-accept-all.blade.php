@props(['ready' => false])

<button type="button" class="inline-flex min-h-6 items-center gap-1.5 rounded-full bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-2.5 py-1 shadow-xs transition"
        data-accept-all @if(! $ready) hidden disabled @endif>
    <i class="fa-solid fa-check-double" aria-hidden="true"></i> Accept all AI suggestions
</button>
