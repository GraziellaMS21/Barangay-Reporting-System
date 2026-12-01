@php
    $currentUser = auth()->user();
    $canManage = $currentUser && ($currentUser->isAdmin() || $currentUser->hasPermission('settings.manage'));
    if (!$canManage) {
        return;
    }

    try {
        $guideService = app(\App\Services\SetupGuideService::class);
        $guideSteps = collect($guideService->steps())->take(8);
        $readiness = $guideService->readiness();
        $completedStepsCount = $guideSteps->where('done', true)->count();
        $totalStepsCount = $guideSteps->count();
        $incompleteStepsCount = $totalStepsCount - $completedStepsCount;
        $totalPendingCount = \App\Models\Setting::pendingForRegister()->count()
            + \App\Models\SignatoryAssignment::where('is_confirmed', false)->count()
            + \App\Models\CaseType::where('is_confirmed', false)->count()
            + \App\Models\EscalationDestination::where('is_confirmed', false)->count()
            + \App\Models\ReportTemplate::where('is_confirmed', false)->count();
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
                <span>Setup Readiness</span>
                <span class="text-blue-600 font-bold" id="setup-guide-progress-text">
                    {{ $completedStepsCount }} of {{ $totalStepsCount }} steps complete
                </span>
            </div>
            @php
                $pct = $totalStepsCount > 0 ? round(($completedStepsCount / $totalStepsCount) * 100) : 100;
            @endphp
            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full bg-blue-600 rounded-full transition-all duration-300" style="width: {{ $pct }}%;"></div>
            </div>
        </div>

        {{-- Panel Body (Readiness Summary) --}}
        <div class="p-5 flex-1 overflow-y-auto space-y-3">
            @foreach($readiness as $rItem)
                <div class="p-3 rounded-xl border {{ $rItem['ready'] ? 'border-emerald-200 bg-emerald-50/50' : 'border-amber-200 bg-amber-50/50' }} flex items-start justify-between gap-2.5">
                    <div>
                        <h4 class="text-xs font-bold text-slate-900">{{ $rItem['label'] }}</h4>
                        <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">{{ $rItem['description'] }}</p>
                    </div>
                    <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $rItem['ready'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $rItem['ready'] ? 'Ready' : 'Pending' }}
                    </span>
                </div>
            @endforeach

            <div class="pt-1">
                <a href="{{ route('admin.setup-guide.index') }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm transition-colors">
                    <span>{{ $incompleteStepsCount > 0 ? 'Continue setup' : 'Review setup guide' }}</span>
                    <i class="fa-solid fa-arrow-right text-[11px]"></i>
                </a>
            </div>
        </div>

        {{-- Panel Footer with Link to Full Register --}}
        <div class="p-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3 text-xs">
            <a href="{{ route('admin.pending.index') }}"
               class="font-bold text-slate-700 hover:text-slate-900 flex items-center gap-1.5 hover:underline">
                <i class="fa-solid fa-list-ul text-[10px]"></i>
                <span>Pending register ({{ $totalPendingCount }})</span>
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