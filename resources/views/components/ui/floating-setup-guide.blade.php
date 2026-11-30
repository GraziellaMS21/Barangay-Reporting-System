@php
    $currentUser = auth()->user();
    $canManage = $currentUser && ($currentUser->isAdmin() || $currentUser->hasPermission('settings.manage'));
    if (!$canManage) {
        return;
    }

    try {
        $pendingSettings = \App\Models\Setting::where('is_confirmed', false)->where('key', '!=', 'system.setup_completed')->get();
        $pendingPositions = \App\Models\Position::where('is_confirmed', false)->get();
        $pendingSignatories = \App\Models\SignatoryAssignment::with('position')->where('is_confirmed', false)->get();
        $pendingCaseTypes = \App\Models\CaseType::where('is_confirmed', false)->get();
        $pendingDestinations = \App\Models\EscalationDestination::where('is_confirmed', false)->get();
        $pendingTemplates = \App\Models\ReportTemplate::where('is_confirmed', false)->get();

        $groups = [
            [
                'id' => 'settings',
                'title' => 'General & Numbering',
                'description' => 'Review baseline document numbers and contact parameters.',
                'count' => $pendingSettings->count(),
                'icon' => 'fa-sliders',
                'route' => route('admin.numbering.edit'),
            ],
            [
                'id' => 'positions',
                'title' => 'Positions & Lupon',
                'description' => 'Verify official barangay personnel positions and roster.',
                'count' => $pendingPositions->count(),
                'icon' => 'fa-id-badge',
                'route' => route('admin.positions.index'),
            ],
            [
                'id' => 'signatories',
                'title' => 'Official Signatories',
                'description' => 'Confirm designated signatories for official notices.',
                'count' => $pendingSignatories->count(),
                'icon' => 'fa-file-signature',
                'route' => route('admin.signatories.edit'),
            ],
            [
                'id' => 'case_types',
                'title' => 'Dispute Categories',
                'description' => 'Check Katarungang Pambarangay dispute categories.',
                'count' => $pendingCaseTypes->count(),
                'icon' => 'fa-scale-balanced',
                'route' => route('admin.case-types.index'),
            ],
            [
                'id' => 'destinations',
                'title' => 'Escalation Venues',
                'description' => 'Verify external agency referral destinations.',
                'count' => $pendingDestinations->count(),
                'icon' => 'fa-building-shield',
                'route' => route('admin.escalation-destinations.index'),
            ],
            [
                'id' => 'templates',
                'title' => 'Statutory Templates',
                'description' => 'Review automated statutory report templates.',
                'count' => $pendingTemplates->count(),
                'icon' => 'fa-file-lines',
                'route' => route('admin.templates.index'),
            ],
        ];

        // Filter out groups with 0 pending items
        $activeSteps = array_values(array_filter($groups, fn($g) => $g['count'] > 0));
        $totalPendingCount = array_sum(array_column($groups, 'count'));
        $totalCategoriesCount = count($groups);
        $completedCategoriesCount = $totalCategoriesCount - count($activeSteps);
    } catch (\Throwable $e) {
        return;
    }
@endphp

<div id="floating-setup-guide"
     class="fixed bottom-5 right-5 z-40 font-sans transition-all duration-300 ease-in-out"
     data-user-id="{{ $currentUser->id }}"
     style="display: none;">

    {{-- Collapsed Trigger Badge / Button --}}
    <button type="button"
            id="setup-guide-toggle-btn"
            class="group inline-flex items-center gap-2.5 px-4 py-2.5 rounded-full bg-slate-900 text-white shadow-2xl hover:bg-slate-800 border border-slate-700/80 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-all cursor-pointer"
            aria-expanded="false"
            aria-controls="setup-guide-panel"
            aria-label="Toggle Setup & Confirmations Guide">
        <span class="relative flex h-2.5 w-2.5">
            @if($totalPendingCount > 0)
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500"></span>
            @else
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
            @endif
        </span>

        <span class="text-xs font-bold tracking-wide flex items-center gap-1.5">
            <i class="fa-solid fa-list-check text-blue-400 text-sm"></i>
            <span id="setup-guide-badge-label">
                @if($totalPendingCount > 0)
                    Setup Guide: {{ $totalPendingCount }} pending
                @else
                    Setup Complete (All Confirmed)
                @endif
            </span>
        </span>

        <span class="text-xs text-slate-400 group-hover:text-slate-200 transition-colors">
            <i class="fa-solid fa-chevron-up text-[10px] transform transition-transform duration-200" id="setup-guide-chevron"></i>
        </span>
    </button>

    {{-- Expanded Walkthrough Panel --}}
    <div id="setup-guide-panel"
         class="hidden absolute bottom-14 right-0 w-[92vw] sm:w-[380px] max-h-[82vh] bg-white rounded-2xl shadow-2xl border border-slate-200 flex flex-col overflow-hidden animate-in fade-in slide-in-from-bottom-2 duration-200">

        {{-- Panel Header --}}
        <div class="px-5 py-4 bg-gradient-to-r from-slate-900 via-slate-800 to-blue-950 text-white flex items-center justify-between border-b border-slate-800">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-blue-600/30 border border-blue-400/30 flex items-center justify-center text-blue-300">
                    <i class="fa-solid fa-wand-magic-sparkles text-sm"></i>
                </div>
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-200">Setup &amp; Confirmations</h3>
                    <p class="text-[11px] text-slate-400">Barangay baseline sign-off guide</p>
                </div>
            </div>
            <div class="flex items-center gap-1">
                <button type="button"
                        id="setup-guide-minimize-btn"
                        class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition-colors text-xs"
                        title="Collapse panel"
                        aria-label="Collapse panel">
                    <i class="fa-solid fa-minus"></i>
                </button>
                <button type="button"
                        id="setup-guide-dismiss-btn"
                        class="text-slate-400 hover:text-rose-300 p-1.5 rounded-lg hover:bg-white/10 transition-colors text-xs"
                        title="Dismiss guide for now"
                        aria-label="Dismiss guide">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>

        {{-- Progress Bar Strip --}}
        <div class="px-5 py-3 bg-slate-50 border-b border-slate-200">
            <div class="flex items-center justify-between text-xs font-semibold text-slate-700 mb-1.5">
                <span>Verification Progress</span>
                <span class="text-blue-600 font-bold" id="setup-guide-progress-text">
                    {{ $completedCategoriesCount }} of {{ $totalCategoriesCount }} sections confirmed
                </span>
            </div>
            @php
                $pct = $totalCategoriesCount > 0 ? round(($completedCategoriesCount / $totalCategoriesCount) * 100) : 100;
            @endphp
            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full bg-blue-600 rounded-full transition-all duration-300" style="width: {{ $pct }}%;"></div>
            </div>
        </div>

        {{-- Panel Body (Scrollable) --}}
        <div class="p-5 flex-1 overflow-y-auto space-y-4">
            @if(count($activeSteps) > 0)
                <div class="space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Pending Actions</span>
                        <span class="text-[11px] font-semibold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">
                            {{ $totalPendingCount }} items pending
                        </span>
                    </div>
                    <p class="text-xs text-slate-700 leading-relaxed">
                        Verify functional defaults so official records and reports operate under signed-off parameters.
                    </p>
                </div>

                {{-- Interactive Next Steps List --}}
                <div class="space-y-2.5 pt-1">
                    @foreach($activeSteps as $index => $step)
                        <div class="p-3.5 rounded-xl border {{ $index === 0 ? 'border-blue-200 bg-blue-50/50 shadow-sm' : 'border-slate-200 bg-white hover:bg-slate-50/80' }} transition-all">
                            <div class="flex items-start justify-between gap-2.5">
                                <div class="flex items-start gap-2.5">
                                    <span class="mt-0.5 w-6 h-6 rounded-md {{ $index === 0 ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600' }} flex items-center justify-center text-xs shrink-0">
                                        <i class="fa-solid {{ $step['icon'] }} text-[11px]"></i>
                                    </span>
                                    <div>
                                        <h4 class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                            {{ $step['title'] }}
                                            <span class="inline-flex items-center px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                {{ $step['count'] }}
                                            </span>
                                        </h4>
                                        <p class="text-[11px] text-slate-700 mt-0.5 leading-snug">
                                            {{ $step['description'] }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                                <a href="{{ $step['route'] }}"
                                   class="text-[11px] font-bold text-slate-700 hover:text-slate-900 inline-flex items-center gap-1">
                                    <span>Manage section</span>
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i>
                                </a>
                                <a href="{{ route('admin.pending.index') }}#group-{{ $step['id'] }}"
                                   class="text-[11px] font-bold text-blue-600 hover:text-blue-800 inline-flex items-center gap-1">
                                    <span>Confirm in Register</span>
                                    <i class="fa-solid fa-check text-[10px]"></i>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                {{-- All Completed State --}}
                <div class="py-8 px-4 text-center">
                    <div class="w-12 h-12 mx-auto rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-xl mb-3 shadow-inner">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <h4 class="text-sm font-bold text-slate-900">All Setup &amp; Defaults Confirmed</h4>
                    <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                        Zero placeholder configurations remain. All barangay settings, positions, and statutory templates are officially verified.
                    </p>
                </div>
            @endif
        </div>

        {{-- Panel Footer with Link to Full Register --}}
        <div class="p-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3 text-xs">
            <a href="{{ route('admin.pending.index') }}"
               class="font-bold text-blue-700 hover:text-blue-900 flex items-center gap-1.5 hover:underline">
                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                <span>View all pending confirmations</span>
            </a>
            <button type="button"
                    onclick="document.getElementById('setup-guide-toggle-btn').click()"
                    class="px-2.5 py-1 rounded bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    const root = document.getElementById('floating-setup-guide');
    if (!root) return;

    const userId = root.dataset.userId || 'guest';
    const storageKeyExpanded = `setup_guide_expanded_${userId}`;
    const storageKeyDismissed = `setup_guide_dismissed_${userId}`;

    const toggleBtn = document.getElementById('setup-guide-toggle-btn');
    const panel = document.getElementById('setup-guide-panel');
    const chevron = document.getElementById('setup-guide-chevron');
    const minimizeBtn = document.getElementById('setup-guide-minimize-btn');
    const dismissBtn = document.getElementById('setup-guide-dismiss-btn');

    // Check dismissed state
    const isDismissed = localStorage.getItem(storageKeyDismissed) === 'true';

    // Show root widget
    root.style.display = isDismissed ? 'none' : 'block';

    function setExpanded(expanded) {
        if (expanded) {
            panel.classList.remove('hidden');
            toggleBtn.setAttribute('aria-expanded', 'true');
            if (chevron) chevron.classList.add('rotate-180');
            localStorage.setItem(storageKeyExpanded, 'true');
        } else {
            panel.classList.add('hidden');
            toggleBtn.setAttribute('aria-expanded', 'false');
            if (chevron) chevron.classList.remove('rotate-180');
            localStorage.setItem(storageKeyExpanded, 'false');
        }
    }

    // Restore expanded state if not dismissed
    const shouldExpand = localStorage.getItem(storageKeyExpanded) === 'true';
    if (!isDismissed && shouldExpand) {
        setExpanded(true);
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            const isCurrentlyExpanded = !panel.classList.contains('hidden');
            setExpanded(!isCurrentlyExpanded);
        });
    }

    if (minimizeBtn) {
        minimizeBtn.addEventListener('click', () => {
            setExpanded(false);
        });
    }

    if (dismissBtn) {
        dismissBtn.addEventListener('click', () => {
            setExpanded(false);
            root.style.display = 'none';
            localStorage.setItem(storageKeyDismissed, 'true');
        });
    }

    // Allow reopening if user clicks header pending-badge or trigger
    window.addEventListener('open-setup-guide', () => {
        root.style.display = 'block';
        localStorage.setItem(storageKeyDismissed, 'false');
        setExpanded(true);
    });
})();
</script>