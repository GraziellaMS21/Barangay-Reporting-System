@php
    $status = $aiReview['status'];
    $stale = $aiReview['stale'];
    $count = count($aiReview['suggestions']);
    $confidence = $aiReview['confidence'];
    $insufficient = mb_strlen($analysisNarrative) < \App\Services\ComplaintAiReview::MIN_NARRATIVE_LENGTH;
@endphp

<x-ui.card data-complaint-analysis
           data-analyze-url="{{ route('admin.complaints.analyze-ai', $intake) }}"
           data-retry-url="{{ route('admin.complaints.retry-ai', $intake) }}"
           data-status-url="{{ route('admin.complaints.ai-status', $intake) }}"
           data-minimum-length="{{ \App\Services\ComplaintAiReview::MIN_NARRATIVE_LENGTH }}"
           data-analysis-basis="{{ $analysisNarrative }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm font-bold text-slate-900">AI analysis</h2>
            <span class="review-badge {{ $status === 'ready' && ! $stale ? 'review-badge-blue' : ($status === 'failed' || $stale ? 'review-badge-amber' : 'review-badge-gray') }}" data-ai-state-badge role="status">
                {{ $stale ? 'AI suggestions outdated' : match ($status) {
                    'ready' => 'AI ready',
                    'analyzing' => 'Analyzing',
                    'failed' => 'AI failed',
                    default => 'Not started',
                } }}
            </span>
            <span class="review-spinner" data-ai-spinner aria-hidden="true" @if($status !== 'analyzing') hidden @endif></span>
            <span class="review-badge review-badge-gray" data-ai-confidence @if($status !== 'ready' || $confidence === null) hidden @endif>
                @if($confidence !== null) Confidence {{ number_format($confidence * 100) }}% @endif
            </span>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-bold text-slate-600" data-reviewed-count aria-live="polite">0 of {{ $count }} reviewed</span>
        </div>

        @unless($readOnly)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="inline-flex min-h-6 items-center gap-1.5 rounded-full bg-indigo-600 px-2.5 py-1 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50"
                        data-complaint-analyze @disabled($insufficient || $status === 'analyzing') @if($status === 'ready' && ! $stale) hidden @endif>
                    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                    <span data-complaint-analyze-label>{{ $stale ? 'Re-analyze' : ($status === 'failed' ? 'Retry' : 'Analyze with AI') }}</span>
                </button>
                <x-review.triage-accept-all :ready="$status === 'ready' && ! $stale && $count > 0" />
            </div>
        @endunless
    </div>
    <p class="mt-2 text-xs text-slate-600" data-ai-state-message aria-live="polite">
        @if($status === 'analyzing')
            Analysis is running. You can keep editing.
        @elseif($status === 'failed')
            {{ $aiReview['message'] }}
        @elseif($stale)
            The current narrative differs from the one analyzed. Re-analyze for current suggestions.
        @elseif($status === 'ready')
            {{ $count ? 'Review the suggestions below and save your final particulars when ready.' : 'No supported details were found. You can continue reviewing manually.' }}
        @elseif($insufficient)
            Add at least {{ \App\Services\ComplaintAiReview::MIN_NARRATIVE_LENGTH }} characters of incident details before analyzing.
        @endif
    </p>
</x-ui.card>
