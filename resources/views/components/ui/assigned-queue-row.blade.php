@props(['url', 'reference', 'category', 'location', 'priority', 'actionLabel' => 'View report'])

@php
    $urgency = strtolower($priority ?? '');
    $priorityClass = match ($urgency) {
        'critical' => 'font-bold bg-red-100 text-red-700 uppercase tracking-wide',
        'high' => 'font-bold bg-amber-100 text-amber-800 uppercase tracking-wide',
        'medium' => 'font-medium text-slate-600 bg-slate-100',
        'low' => 'font-normal text-slate-400 bg-slate-50',
        default => 'text-slate-400',
    };
@endphp

<tr @class(['queue-row relative group hover:bg-slate-50/90 transition-colors border-l-4',
    'border-l-red-600' => $urgency === 'critical',
    'border-l-amber-500' => $urgency === 'high',
    'border-l-transparent' => !in_array($urgency, ['critical', 'high'], true)])>
    <td class="queue-col-report" data-label="Report">
        <div class="flex min-w-0 items-center gap-1.5">
            <a href="{{ $url }}" class="cell-report-code shrink-0 font-mono text-xs font-bold text-blue-700 hover:text-blue-900 hover:underline">{{ $reference }}</a>
            @isset($summary)<span class="truncate text-xs text-slate-700" title="{{ $summary }}">{{ $summary }}</span>@endisset
        </div>
        <p class="mt-0.5 break-words text-[11px] text-slate-500">{{ $category }} <span class="text-slate-300">·</span> {{ $location }}</p>
        <div class="mt-1 flex flex-wrap items-center gap-1.5 md:hidden">
            {{ $status }}
            @if($urgency)<span class="rounded px-1.5 py-0.5 text-[10px] {{ $priorityClass }}">{{ ucfirst($urgency) }}</span>@endif
        </div>
    </td>
    <td class="queue-col-priority hidden md:table-cell" data-label="Priority">
        <span class="rounded px-1.5 py-0.5 text-[10px] {{ $priorityClass }}">{{ $urgency ? ucfirst($urgency) : '—' }}</span>
    </td>
    <td class="queue-col-status hidden md:table-cell" data-label="Status">{{ $status }}</td>
    <td class="queue-col-next" data-label="Next Action">{{ $next }}</td>
    <td class="queue-col-assignee" data-label="Target">{{ $target }}</td>
    <td class="queue-col-actions text-right" data-label="Actions">
        <a class="btn btn-outline btn-small whitespace-nowrap" href="{{ $url }}" aria-label="{{ $actionLabel }} {{ $reference }}">
            {{ $actionLabel }} <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
        </a>
    </td>
</tr>
