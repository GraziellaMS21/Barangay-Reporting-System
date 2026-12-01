@extends('layouts.admin')

@section('title', $type->value)

@section('content')
@php
    $deskIcons = [
        'Intake Desk Dashboard' => ['icon' => 'fa-shield-halved', 'color' => 'bg-emerald-500', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'desc' => 'Community incident intake, walk-in blotter entries, and initial triage'],
        'Lupon Case Desk Dashboard' => ['icon' => 'fa-scale-balanced', 'color' => 'bg-indigo-600', 'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'desc' => 'Katarungang Pambarangay conciliation, hearings management, and dispute settlement'],
        'Oversight Dashboard' => ['icon' => 'fa-landmark', 'color' => 'bg-blue-600', 'badge' => 'bg-blue-50 text-blue-700 border-blue-200', 'desc' => 'Barangay Council & Committee legislative oversight, monitoring, and statistics'],
        'Office Staff Dashboard' => ['icon' => 'fa-building-user', 'color' => 'bg-amber-600', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'desc' => 'Departmental operations, field assignments, and community response tasks'],
        'Staff Dashboard' => ['icon' => 'fa-id-card-clip', 'color' => 'bg-slate-700', 'badge' => 'bg-slate-100 text-slate-700 border-slate-300', 'desc' => 'Assigned community concerns, field duties, and operational tasks'],
    ];
    $deskMeta = $deskIcons[$type->value] ?? ['icon' => 'fa-desktop', 'color' => 'bg-blue-600', 'badge' => 'bg-blue-50 text-blue-700 border-blue-200', 'desc' => 'Operations workspace'];
    $positionName = $user->personnel?->position?->name ?? str_replace(' Dashboard', '', $type->value);
@endphp

<div class="min-w-0 space-y-6">

    <!-- Desk Hero / Header Banner -->
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-slate-900 via-slate-800 to-blue-950 p-6 text-white shadow-md">
        <!-- Background decorative ambient circles -->
        <div class="pointer-events-none absolute -right-12 -top-12 h-64 w-64 rounded-full bg-blue-500/10 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-10 right-1/3 h-48 w-48 rounded-full bg-indigo-500/10 blur-xl"></div>

        <div class="relative z-10 flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <div class="flex h-13 w-13 shrink-0 items-center justify-center rounded-xl {{ $deskMeta['color'] }} text-white shadow-inner">
                    <i class="fa-solid {{ $deskMeta['icon'] }} text-2xl" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl font-bold tracking-tight text-white">{{ $type->value }}</h1>
                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold bg-white/10 text-blue-200 border-white/20 backdrop-blur-xs">
                            {{ $positionName }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-300">{{ $deskMeta['desc'] }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-slate-400">
                        <span class="inline-flex items-center gap-1">
                            <i class="fa-regular fa-user text-slate-400"></i>
                            <strong class="text-slate-200">{{ $user->name }}</strong>
                        </span>
                        <span>&bull;</span>
                        <span class="inline-flex items-center gap-1">
                            <i class="fa-regular fa-calendar text-slate-400"></i>
                            {{ now()->format('l, F j, Y') }}
                        </span>
                        @if($user->position)
                            <span>&bull;</span>
                            <span class="inline-flex items-center gap-1 text-blue-300">
                                <i class="fa-solid fa-id-badge text-blue-400"></i>
                                {{ $user->position_label }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Header Quick Action: Assigned to Me -->
            <div class="flex shrink-0 items-center gap-2">
                <a href="{{ route('assignments.index') }}" 
                   class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold text-white backdrop-blur-md transition-all hover:bg-white/20 hover:shadow-sm border border-white/15">
                    <i class="fa-solid fa-list-check text-blue-300"></i>
                    <span>My Assigned Concerns</span>
                    @php
                        $myCount = \App\Models\Report::where('assigned_to', $user->id)->whereNotIn('status', \App\Models\Report::CLOSED_STATUSES)->count();
                    @endphp
                    @if($myCount > 0)
                        <span class="ml-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-blue-500 px-1.5 text-xs font-bold text-white">
                            {{ $myCount }}
                        </span>
                    @endif
                </a>
            </div>
        </div>
    </div>

    <!-- Quick Desk Links (Action Toolbar) -->
    @if($links)
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">
                    <i class="fa-solid fa-bolt mr-1.5 text-amber-500"></i> Desk Quick Actions
                </h2>
                <span class="text-xs text-slate-400">Common workflows for this station</span>
            </div>
            <nav aria-label="Dashboard links" class="flex flex-wrap gap-2.5">
                @foreach($links as $label => $url)
                    @php
                        $btnStyle = match(true) {
                            str_contains($label, 'phone') => ['icon' => 'fa-phone', 'class' => 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border-emerald-300'],
                            str_contains($label, 'Blotter') => ['icon' => 'fa-book-bookmark', 'class' => 'bg-blue-50 text-blue-700 hover:bg-blue-100 border-blue-300'],
                            str_contains($label, 'Complaint') => ['icon' => 'fa-file-circle-exclamation', 'class' => 'bg-purple-50 text-purple-700 hover:bg-purple-100 border-purple-300'],
                            str_contains($label, 'Cases') => ['icon' => 'fa-scale-balanced', 'class' => 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border-indigo-300'],
                            str_contains($label, 'Hearings') => ['icon' => 'fa-gavel', 'class' => 'bg-amber-50 text-amber-800 hover:bg-amber-100 border-amber-300'],
                            str_contains($label, 'Referrals') => ['icon' => 'fa-share-nodes', 'class' => 'bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border-cyan-300'],
                            default => ['icon' => 'fa-arrow-up-right-from-square', 'class' => 'bg-slate-50 text-slate-700 hover:bg-slate-100 border-slate-300'],
                        };
                    @endphp
                    <a class="inline-flex items-center gap-2 rounded-lg border px-3.5 py-2 text-xs font-semibold shadow-2xs transition-colors {{ $btnStyle['class'] }}" href="{{ $url }}">
                        <i class="fa-solid {{ $btnStyle['icon'] }}"></i>
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    @endif

    <!-- Metric KPI Cards (Clean Top KPI Row - Responsive 4-Column Grid) -->
    @if($counts)
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <i class="fa-solid fa-chart-simple text-blue-600"></i> Station Metrics &amp; Operational Counters
                </h2>
                <span class="text-xs text-slate-400">Station Overview</span>
            </div>
            <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($counts as $label => $count)
                    @php
                        $kpiMeta = match(true) {
                            str_contains($label, 'New') || str_contains($label, 'Awaiting') => [
                                'bg' => 'bg-blue-50', 'text' => 'text-blue-700', 'border' => 'border-slate-200', 'icon' => 'fa-inbox', 'chip' => 'Action required'
                            ],
                            str_contains($label, 'clarification') || str_contains($label, 'attention') || str_contains($label, 'follow-up') => [
                                'bg' => 'bg-amber-50', 'text' => 'text-amber-700', 'border' => 'border-amber-200/80 bg-gradient-to-br from-white to-amber-50/30', 'icon' => 'fa-triangle-exclamation', 'chip' => 'Needs attention'
                            ],
                            str_contains($label, 'Hearings') || str_contains($label, 'Summons') => [
                                'bg' => 'bg-indigo-50', 'text' => 'text-indigo-700', 'border' => 'border-slate-200', 'icon' => 'fa-calendar-check', 'chip' => 'Scheduled'
                            ],
                            str_contains($label, 'Active') || str_contains($label, 'Open') => [
                                'bg' => 'bg-emerald-50', 'text' => 'text-emerald-700', 'border' => 'border-slate-200', 'icon' => 'fa-circle-dot', 'chip' => 'Ongoing'
                            ],
                            str_contains($label, 'Confidential') => [
                                'bg' => 'bg-rose-50', 'text' => 'text-rose-700', 'border' => 'border-rose-200/80 bg-gradient-to-br from-white to-rose-50/30', 'icon' => 'fa-user-shield', 'chip' => 'Protected'
                            ],
                            str_contains($label, 'Location') => [
                                'bg' => 'bg-purple-50', 'text' => 'text-purple-700', 'border' => 'border-slate-200', 'icon' => 'fa-location-dot', 'chip' => 'Verification'
                            ],
                            default => [
                                'bg' => 'bg-slate-50', 'text' => 'text-slate-700', 'border' => 'border-slate-200', 'icon' => 'fa-folder-open', 'chip' => 'Total recorded'
                            ],
                        };
                    @endphp
                    <div class="card relative overflow-hidden rounded-2xl border {{ $kpiMeta['border'] }} bg-white p-5 shadow-sm transition-all duration-200 hover:shadow-md flex flex-col justify-between min-h-[110px]">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <dt class="text-xs font-semibold text-slate-500 uppercase tracking-wider truncate" title="{{ $label }}">{{ $label }}</dt>
                                <dd class="m-0 mt-1 text-3xl font-extrabold tracking-tight text-slate-900">{{ number_format($count) }}</dd>
                            </div>
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $kpiMeta['bg'] }} {{ $kpiMeta['text'] }}">
                                <i class="fa-solid {{ $kpiMeta['icon'] }} text-base"></i>
                            </div>
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs text-slate-500">
                            <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                                <span class="h-1.5 w-1.5 rounded-full {{ str_replace('text-', 'bg-', $kpiMeta['text']) }}"></span>
                                {{ $kpiMeta['chip'] }}
                            </span>
                            <span class="text-slate-400">Desk Metric</span>
                        </div>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    <!-- Visual Chart Breakdown (e.g. Kagawad Oversight Concerns Distribution) -->
    @if($chart)
        @php
            $chartTotal = max(1, array_sum($chart));
            $statusColors = [
                'submitted' => ['bar' => 'bg-blue-500', 'text' => 'text-blue-700', 'bg_chip' => 'bg-blue-50'],
                'under_review' => ['bar' => 'bg-indigo-500', 'text' => 'text-indigo-700', 'bg_chip' => 'bg-indigo-50'],
                'routed' => ['bar' => 'bg-purple-500', 'text' => 'text-purple-700', 'bg_chip' => 'bg-purple-50'],
                'in_progress' => ['bar' => 'bg-amber-500', 'text' => 'text-amber-700', 'bg_chip' => 'bg-amber-50'],
                'awaiting_confirmation' => ['bar' => 'bg-cyan-500', 'text' => 'text-cyan-700', 'bg_chip' => 'bg-cyan-50'],
                'resolved' => ['bar' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'bg_chip' => 'bg-emerald-50'],
                'closed' => ['bar' => 'bg-slate-500', 'text' => 'text-slate-700', 'bg_chip' => 'bg-slate-100'],
                'referred' => ['bar' => 'bg-sky-500', 'text' => 'text-sky-700', 'bg_chip' => 'bg-sky-50'],
                'no_action' => ['bar' => 'bg-red-400', 'text' => 'text-red-700', 'bg_chip' => 'bg-red-50'],
            ];
        @endphp
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs">
            <div class="mb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        <i class="fa-solid fa-chart-pie mr-2 text-blue-600"></i> Concerns by Status Breakdown
                    </h2>
                    <p class="text-xs text-slate-500">Distribution of all community incident reports currently tracked by this committee</p>
                </div>
                <div class="text-xs font-semibold text-slate-600 bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200 self-start sm:self-auto">
                    Total Tracked: <strong class="text-slate-900">{{ number_format($chartTotal) }}</strong>
                </div>
            </div>

            <!-- Segmented horizontal bar -->
            <div class="mb-5 flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 ring-1 ring-slate-200/50">
                @foreach($chart as $status => $count)
                    @php
                        $pct = ($count / $chartTotal) * 100;
                        $color = $statusColors[$status]['bar'] ?? 'bg-slate-400';
                    @endphp
                    @if($count > 0)
                        <div style="width: {{ $pct }}%" class="{{ $color }} transition-all duration-300 first:rounded-l-full last:rounded-r-full" title="{{ \App\Models\Report::STATUSES[$status] ?? $status }}: {{ $count }} ({{ round($pct, 1) }}%)"></div>
                    @endif
                @endforeach
            </div>

            <!-- Detailed Grid Legend -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3 text-sm">
                @foreach($chart as $status => $count)
                    @php
                        $pct = ($count / $chartTotal) * 100;
                        $label = \App\Models\Report::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status));
                        $style = $statusColors[$status] ?? ['bar' => 'bg-slate-500', 'text' => 'text-slate-700', 'bg_chip' => 'bg-slate-100'];
                    @endphp
                    <div class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50/50 p-2.5 transition-colors hover:bg-slate-50">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="h-2.5 w-2.5 rounded-full {{ $style['bar'] }} shrink-0"></span>
                            <span class="text-xs font-medium text-slate-700 truncate" title="{{ $label }}">{{ $label }}</span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-xs font-bold text-slate-900">{{ number_format($count) }}</span>
                            <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $style['bg_chip'] }} {{ $style['text'] }}">{{ round($pct, 0) }}%</span>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Hidden meter tag for strict backward compatibility with any headless tests -->
            <div class="sr-only">
                @foreach($chart as $status => $count)
                    <meter min="0" max="{{ $chartTotal }}" value="{{ $count }}" aria-label="{{ \App\Models\Report::STATUSES[$status] ?? $status }}">{{ $count }}</meter>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Activity Lists & Queues (Tanod / Intake / Lupon / Office) -->
    @if($lists)
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach($lists as $label => $records)
                @php
                    $isBlotter = str_contains(strtolower($label), 'blotter');
                    $isComplaint = str_contains(strtolower($label), 'complaint');
                    $isConcern = str_contains(strtolower($label), 'concern');
                    $headerIcon = match(true) {
                        $isBlotter => 'fa-book-bookmark text-blue-600',
                        $isComplaint => 'fa-file-circle-exclamation text-purple-600',
                        $isConcern => 'fa-ticket text-emerald-600',
                        default => 'fa-list-check text-slate-600',
                    };
                @endphp
                <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="mb-3.5 flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2 min-w-0">
                            <i class="fa-solid {{ $headerIcon }} text-sm"></i>
                            <h2 class="text-sm font-bold text-slate-900 truncate" title="{{ $label }}">{{ $label }}</h2>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                            {{ count($records) }} latest
                        </span>
                    </div>

                    <ul class="m-0 list-none divide-y divide-slate-100 p-0 text-sm">
                        @forelse($records as $record)
                            @php
                                $recordText = (string) $record;
                                // Detect if we can generate a smart link
                                $linkUrl = null;
                                if ($isComplaint && preg_match('/#(\d+)/', $recordText, $m)) {
                                    $linkUrl = route('admin.complaints.show', $m[1]);
                                } elseif ($isBlotter) {
                                    $linkUrl = route('admin.blotter.index', ['search' => $recordText]);
                                } elseif ($isConcern) {
                                    $linkUrl = route('assignments.index');
                                }
                            @endphp
                            <li class="flex items-center justify-between gap-3 py-2.5 transition-colors hover:bg-slate-50/70 rounded-md px-1.5 -mx-1.5">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 text-xs">
                                        <i class="fa-regular fa-file-lines"></i>
                                    </span>
                                    <span class="font-mono text-xs font-bold text-slate-800 truncate">{{ $recordText }}</span>
                                </div>

                                @if($linkUrl)
                                    <a href="{{ $linkUrl }}" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50 transition-colors shrink-0">
                                        <span>View</span>
                                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                    </a>
                                @else
                                    <span class="text-xs text-slate-400">Recorded</span>
                                @endif
                            </li>
                        @empty
                            <li class="py-6 text-center">
                                <i class="fa-regular fa-folder-open text-2xl text-slate-300"></i>
                                <p class="mt-1 text-xs text-slate-500">No records to show at this moment.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>
    @endif

</div>
@endsection
