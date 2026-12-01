@props(['name', 'label', 'original' => null, 'suggestion' => null, 'value' => null, 'readOnly' => false, 'stale' => false, 'type' => 'text', 'max' => null, 'required' => false])

<div class="min-w-0 space-y-2" data-review-row data-field="{{ $name }}" data-resident-value="{{ $original }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label for="{{ $name }}" class="block text-xs font-bold text-slate-800">
            {{ $label }} @if($required)<span class="text-red-600">*</span>@endif
        </label>
        <span class="review-badge review-badge-gray" data-final-state hidden></span>
    </div>

    <div class="space-y-2" data-ai-comparison @if(blank($suggestion)) hidden @endif>
        <div class="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-2">
            <div class="min-w-0 rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs">
                <p class="mb-1 font-semibold text-slate-700">Resident original</p>
                <p class="m-0 max-h-32 overflow-y-auto whitespace-pre-wrap break-words text-slate-700">{{ filled($original) ? $original : 'Not provided' }}</p>
            </div>
            <div class="min-w-0 rounded-lg border border-blue-200 bg-blue-50 p-2.5 text-xs">
                <p class="mb-1 font-semibold text-blue-800">AI suggestion</p>
                <p class="m-0 max-h-32 overflow-y-auto whitespace-pre-wrap break-words text-slate-800" data-ai-value-display>{{ $suggestion }}</p>
            </div>
        </div>
        @unless($readOnly)
            <x-review.triage-ai-actions :ai-present="filled($suggestion) && ! $stale" />
        @endunless
        <span class="block text-[11px] font-semibold text-slate-600">Final value (official record when saved)</span>
    </div>

    @if($type === 'textarea')
        <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $required ? 5 : 3 }}" maxlength="{{ $max }}"
                  @if($required) minlength="5" @endif @readonly($readOnly) @required($required && ! $readOnly)
                  class="w-full rounded-lg border border-slate-300 bg-white p-3 text-xs leading-relaxed text-slate-900 focus:ring-2 focus:ring-blue-500"
                  data-final-control>{{ $value }}</textarea>
    @else
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $value }}"
               @if($max !== null) maxlength="{{ $max }}" @endif @readonly($readOnly)
               class="w-full min-w-0 rounded-lg border border-slate-300 bg-white p-2.5 text-xs text-slate-800 focus:ring-2 focus:ring-blue-500"
               data-final-control>
    @endif
    @error($name)<p class="text-xs font-semibold text-red-700">{{ $message }}</p>@enderror
</div>
