@props(['disabled' => false, 'aiPresent' => false, 'undo' => false])

<div class="flex flex-wrap items-center gap-3 text-xs font-bold" data-ai-field-actions>
    <button type="button" class="text-slate-600 hover:text-blue-700" data-use-original @disabled($disabled)>Use original</button>
    <button type="button" class="text-blue-600 hover:underline" data-use-ai @disabled($disabled) @if(! $aiPresent) hidden @endif>Use AI suggestion</button>
    <button type="button" class="text-emerald-600 hover:underline" data-accept-row @disabled($disabled) @if(! $aiPresent) hidden @endif>Accept AI suggestion</button>
    @if($undo)
        <button type="button" class="text-slate-500 hover:underline" data-undo-row hidden>Undo</button>
    @endif
</div>
