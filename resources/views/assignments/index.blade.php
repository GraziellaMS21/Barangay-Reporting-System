<div class="space-y-5">

    <!-- Workspace Header & Stats Card -->
    <div class="rounded-2xl bg-gradient-to-r from-slate-900 via-slate-800 to-blue-900 p-5 text-white shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-600/30 text-blue-300 border border-blue-400/20 backdrop-blur-xs">
                    <i class="fa-solid fa-list-check text-xl"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl font-bold tracking-tight text-white">Assigned to me</h1>
                        <span class="rounded-full bg-blue-500/20 border border-blue-400/30 px-2.5 py-0.5 text-xs font-semibold text-blue-200">
                            {{ $reports->total() }} active {{ Str::plural('concern', $reports->total()) }}
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-slate-300">Community incidents, service requests, and follow-ups assigned to your desk for action</p>
                </div>
            </div>

            <!-- Quick Info -->
            <div class="flex items-center gap-2 text-xs text-slate-300 self-start sm:self-auto">
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1.5 border border-white/10">
                    <i class="fa-solid fa-clock-rotate-left text-blue-300"></i>
                    <span>Updated Live</span>
                </span>
            </div>
        </div>
    </div>

    <!-- Main Table Card with Filter Toolbar -->
    <div class="directory-table-card rounded-xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
        <form class="directory-filter-toolbar flex flex-wrap items-center gap-3 border-b border-slate-200/80 bg-slate-50/70 p-3.5" method="GET" action="{{ route('assignments.index') }}">
            <div class="flex items-center gap-2">
                <label for="assignment-status" class="text-xs font-bold uppercase tracking-wider text-slate-600">
                    <i class="fa-solid fa-filter mr-1 text-slate-400"></i> Status
                </label>
                <select id="assignment-status" name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-2xs focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                    <option value="">All statuses</option>
                    @foreach(\App\Models\Report::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $key === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification' ? 'For Verification' : $label }}</option>
                    @endforeach
                </select>
            </div>

            <button class="btn btn-navy btn-small inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold shadow-2xs transition-all">
                <i class="fa-solid fa-magnifying-glass text-[10px]"></i>
                <span>Filter</span>
            </button>

            @if(request()->has('status') && request('status') !== '')
                <a href="{{ route('assignments.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-800 underline">
                    Clear filter
                </a>
            @endif

            <span class="ml-auto inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-full border border-slate-200">
                <i class="fa-solid fa-clipboard-check text-blue-600"></i>
                <span>{{ $reports->total() }} concerns</span>
            </span>
        </form>

        <ul class="divide-y divide-slate-100">
            @forelse($reports as $report)
                @php
                    $expected = $report->workspaceCompletionUpdate?->expected_completion_date;
                    $latest = $report->latestWorkspaceActivity;
                    $isOverdue = !in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true) && ($expected?->lt(today()) || $report->due_at?->isPast());
                    $isUrgent = in_array($report->urgency, ['High', 'Critical'], true);
                @endphp
                <li class="grid grid-cols-1 gap-4 p-4 transition-colors hover:bg-slate-50/80 sm:grid-cols-2 xl:grid-cols-[2fr_1.2fr_1.2fr_auto] xl:items-center">
                    
                    <!-- Col 1: Tracking, Category, Location -->
                    <div class="min-w-0 space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a class="font-mono text-sm font-bold text-blue-700 underline-offset-4 hover:underline hover:text-blue-900" href="{{ route('assignments.show', $report) }}">
                                {{ $report->tracking_code }}
                            </a>
                            @if($report->status === 'routed')
                                <span class="inline-flex items-center gap-1 rounded-md bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700 border border-blue-200">
                                    <span class="h-1.5 w-1.5 rounded-full bg-blue-600 animate-pulse"></span>
                                    New
                                </span>
                            @endif
                            @if($isUrgent)
                                <span class="inline-flex items-center gap-1 rounded-md bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700 border border-red-200">
                                    <i class="fa-solid fa-triangle-exclamation text-[9px]"></i>
                                    {{ $report->urgency }} priority
                                </span>
                            @endif
                        </div>

                        <p class="text-xs font-semibold text-slate-800">
                            {{ $report->category?->name ?? 'Unclassified' }} &middot; <span class="font-normal text-slate-500">{{ $report->urgency ?? 'No priority' }}</span>
                        </p>

                        <p class="text-xs text-slate-600 flex items-center gap-1.5 truncate" title="{{ collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') }}">
                            <i class="fa-solid fa-location-dot text-slate-400 shrink-0 text-[11px]"></i>
                            <span class="truncate">{{ collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') ?: 'Location not provided' }}</span>
                        </p>
                    </div>

                    <!-- Col 2: Status & Operational Alerts -->
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($report->status === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification')
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-purple-50 px-2.5 py-0.5 text-xs font-semibold text-purple-700 border border-purple-200">
                                    <i class="fa-solid fa-user-check text-[10px]"></i>
                                    <span>For Verification</span>
                                </span>
                            @else
                                <x-status-badge :status="$report->status" />
                            @endif

                            @if($report->thread_unread > 0)
                                <span class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-blue-800 border border-blue-200">
                                    <i class="fa-solid fa-comment-dots text-[10px]"></i>
                                    <span>{{ $report->thread_unread }} unread</span>
                                </span>
                            @endif
                        </div>

                        @if(in_array($report->status, ['routed', 'in_progress'], true) && ($latest?->created_at ?? $report->created_at)->lte(now()->subDays((int) config('reports.stale_update_days', 3))))
                            <div class="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-800 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">
                                <i class="fa-regular fa-clock text-[10px]"></i>
                                <span>No recent update</span>
                            </div>
                        @endif

                        @if($report->status === 'in_progress' && $latest?->from_status === 'awaiting_confirmation' && $latest?->to_status === 'in_progress')
                            <div class="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-800 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">
                                <i class="fa-solid fa-rotate-left text-[10px]"></i>
                                <span>Returned for rework</span>
                            </div>
                        @endif
                    </div>

                    <!-- Col 3: Target Completion & SLA -->
                    <div class="space-y-1 text-xs">
                        <span class="block text-[11px] font-medium uppercase tracking-wider text-slate-400">Expected completion</span>
                        <div class="flex items-center gap-1.5 font-medium text-slate-700">
                            <i class="fa-regular fa-calendar-check text-slate-400"></i>
                            <span>{{ $expected?->format('M j, Y') ?? 'Not scheduled' }}</span>
                        </div>
                        @if($isOverdue)
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-red-700 bg-red-50 px-2 py-0.5 rounded border border-red-200">
                                <i class="fa-solid fa-hourglass-end text-[10px]"></i>
                                <span>Overdue</span>
                            </span>
                        @endif
                    </div>

                    <!-- Col 4: Action Button -->
                    <div class="xl:text-right">
                        <a class="btn btn-outline btn-small justify-self-start inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-400 hover:text-slate-900 transition-all shadow-2xs" href="{{ route('assignments.show', $report) }}">
                            <span>View concern</span>
                            <i class="fa-solid fa-arrow-right text-[10px] text-slate-400"></i>
                        </a>
                    </div>
                </li>
            @empty
                <li class="p-12 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-3">
                        <i class="fa-solid fa-clipboard-check text-2xl"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-800">No Assigned Concerns</h3>
                    <p class="mt-1 text-xs text-slate-500 max-w-sm mx-auto">No assigned concerns match this filter. When the barangay intake desk routes concerns to you, they will appear here.</p>
                </li>
            @endforelse
        </ul>

        @if($reports->hasPages())
            <div class="border-t border-slate-200 bg-slate-50/50 p-4">
                {{ $reports->links() }}
            </div>
        @endif
    </div>

</div>
