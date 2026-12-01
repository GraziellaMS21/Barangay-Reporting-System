@php
    $before = $entry->old_values ?? [];
    $after = $entry->new_values ?? [];
    $sources = $after['field_sources'] ?? [];
    $fields = array_intersect_key($after['draft'] ?? ($sources ? $after : []), \App\Services\ComplaintAiReview::FIELDS);
@endphp

@if($fields)
    <details class="mt-1 rounded-lg border border-slate-200 bg-slate-50 p-2">
        <summary class="cursor-pointer font-semibold text-slate-700">{{ $sources ? 'Saved values and sources' : 'Draft changes' }}</summary>
        <dl class="mt-2 space-y-2">
            @foreach($fields as $field => $value)
                <div class="min-w-0">
                    <dt class="font-semibold text-slate-800">{{ \Illuminate\Support\Str::headline($field) }} @if(isset($sources[$field])) ({{ str_replace('_', ' ', $sources[$field]) }}) @endif</dt>
                    <dd class="m-0 break-words whitespace-pre-wrap text-slate-600">Before {{ filled(($before['draft'] ?? $before)[$field] ?? null) ? ($before['draft'] ?? $before)[$field] : '—' }}</dd>
                    <dd class="m-0 break-words whitespace-pre-wrap text-slate-700">After {{ filled($value) ? $value : '—' }}</dd>
                </div>
            @endforeach
        </dl>
    </details>
@elseif(str_starts_with($entry->action, 'complaint_intake.ai_analysis_'))
    <p class="mt-1 break-words text-slate-600">
        @if(isset($before['status'], $after['status']))
            {{ ucfirst($before['status']) }} &rarr; {{ ucfirst($after['status']) }}.
        @endif
        {{ $entry->reason ?? $after['model'] ?? '' }}
    </p>
@endif
