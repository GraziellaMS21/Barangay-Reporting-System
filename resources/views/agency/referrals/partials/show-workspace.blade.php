@php
    $resolved = $referral->outcome === 'resolved' || $referral->report?->status === 'resolved';
    $inProgress = in_array($referral->status, ['action_taken', 'in_progress', 'on_hold'], true) || $resolved
        || in_array($referral->report?->status, ['in_progress', 'for_verification', 'awaiting_confirmation'], true);
    $acknowledged = $referral->acknowledged_at !== null || $referral->status === 'acknowledged';
    $isTerminal = in_array($referral->status, ['closed', 'returned_to_staff'], true);
    $currentStage = $resolved || $isTerminal ? null : ($inProgress ? 'progress' : ($acknowledged ? 'acknowledged' : ($referral->status === 'sent' ? 'sent' : null)));
    $resolutionDetail = match (true) {
        $referral->report?->status === 'resolved' => 'Completed',
        $resolved && $referral->report !== null => 'Submitted to barangay',
        $resolved => $referral->closed_at?->format('M j, Y g:i A') ?? 'Completed',
        default => 'Pending',
    };
    $dossierTabs = [
        'referral-evidence' => [
            'label' => 'Evidence',
            'icon' => 'fa-solid fa-file-lines',
            'count' => null,
        ],
        'referral-timeline' => [
            'label' => 'Timeline',
            'icon' => 'fa-solid fa-clock-rotate-left',
            'count' => $referral->updates->count(),
        ],
        'referral-messages' => [
            'label' => 'Messages',
            'icon' => 'fa-solid fa-comments',
            'count' => null,
        ],
    ];
    $activeDossier = $errors->has('body') ? 'referral-messages' : 'referral-evidence';
@endphp

<x-resolution-pipeline agency :connected="false" :stages="[
    ['label' => 'Sent', 'done' => $referral->sent_at !== null || $acknowledged || $inProgress, 'current' => $currentStage === 'sent', 'detail' => $referral->sent_at?->format('M j, Y g:i A') ?? 'Date unavailable'],
    ['label' => 'Acknowledged', 'done' => $acknowledged || $inProgress, 'current' => $currentStage === 'acknowledged', 'detail' => $referral->acknowledged_at?->format('M j, Y g:i A') ?? ($acknowledged ? 'Date unavailable' : 'Pending')],
    ['label' => 'In Progress', 'done' => $inProgress, 'current' => $currentStage === 'progress', 'detail' => $referral->status === 'on_hold' ? 'On hold' : ($inProgress ? 'Under action' : 'Pending')],
    ['label' => 'Resolved', 'done' => $resolved, 'detail' => $resolutionDetail],
]" />

<div id="referral-workspace" class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
    {{-- LEFT COLUMN: REFERENCE DOSSIER (Mirroring assignments/show) --}}
    <aside class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:sticky lg:top-20 lg:col-span-5">
        {{-- Dossier Tab Bar (Responsive, Clean, Accessible) --}}
        <div class="flex border-b border-slate-200 bg-slate-50/80 p-1.5 gap-1" role="tablist" aria-label="Referral dossier">
            @foreach($dossierTabs as $id => $tab)
                <button type="button" 
                        role="tab" 
                        id="{{ $id }}-tab" 
                        aria-controls="{{ $id }}"
                        aria-selected="{{ $activeDossier === $id ? 'true' : 'false' }}" 
                        tabindex="{{ $activeDossier === $id ? 0 : -1 }}"
                        class="dossier-tab-btn flex-1 py-2 px-3 text-xs font-bold rounded-xl transition text-center flex items-center justify-center gap-1.5 {{ $activeDossier === $id ? 'bg-white text-blue-700 shadow-2xs border border-slate-200/60' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-transparent' }}"
                        onclick="switchAgencyDossierTab('{{ $id }}', this)">
                    <i class="{{ $tab['icon'] }} text-[11px]"></i>
                    <span>{{ $tab['label'] }}</span>
                    @if(isset($tab['count']) && $tab['count'] > 0)
                        <span class="ml-1 rounded-full bg-slate-200 px-1.5 py-0.2 text-[10px] text-slate-700 font-semibold">{{ $tab['count'] }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        @foreach($dossierTabs as $id => $tab)
            <div id="{{ $id }}" role="tabpanel" aria-labelledby="{{ $id }}-tab" class="dossier-tab-panel space-y-4 p-4 sm:p-5" @if($activeDossier !== $id) style="display: none;" @endif>
                @include('agency.referrals.partials.show-'.str_replace('referral-', '', $id))
            </div>
        @endforeach
    </aside>

    {{-- RIGHT COLUMN: AGENCY ACTIONS & RESOLUTION WORKSPACE --}}
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-7" aria-labelledby="referral-actions-heading">
        {{-- Panel Header Strip (Matching Review Triage & Kagawad Workspace Header Styling) --}}
        <div class="flex flex-wrap items-center justify-between gap-3 p-5 border-b border-slate-100 bg-slate-50/70">
            <div>
                <h2 id="referral-actions-heading" class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-clipboard-check text-blue-600" aria-hidden="true"></i>
                    <span>Agency Actions</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">Referral updates, field inspection progress, and department resolution</p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                @php
                    $expected = $referral->expected_completion_date;
                    $isOverdue = !in_array($referral->status, ['closed', 'returned_to_staff'], true) && ($expected?->lt(today()) || ($referral->follow_up_at && \Carbon\Carbon::parse($referral->follow_up_at)->isPast()));
                @endphp
                @if($expected)
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $isOverdue ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-blue-50 text-blue-700 border border-blue-200' }}">
                        <i class="fa-regular fa-calendar-check text-[10px]"></i>
                        <span>Due: {{ $expected->format('M j, Y') }}</span>
                        @if($isOverdue) (Overdue) @endif
                    </span>
                @elseif($referral->follow_up_at)
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200">
                        <i class="fa-regular fa-calendar text-[10px]"></i>
                        <span>Follow-up: {{ \Carbon\Carbon::parse($referral->follow_up_at)->format('M j, Y') }}</span>
                    </span>
                @endif
            </div>
        </div>

        <div class="p-5 space-y-5">
            @include('agency.referrals.partials.show-actions')
        </div>
    </section>
</div>

<script>
window.switchAgencyDossierTab = function(tabId, triggerBtn) {
    const aside = triggerBtn ? triggerBtn.closest('aside') : document.getElementById('referral-workspace')?.querySelector('aside');
    if (!aside) return;

    // Toggle panels
    aside.querySelectorAll('.dossier-tab-panel').forEach(panel => {
        panel.style.display = panel.id === tabId ? 'block' : 'none';
    });

    // Toggle buttons
    aside.querySelectorAll('.dossier-tab-btn').forEach(btn => {
        const isActive = btn.getAttribute('aria-controls') === tabId || btn === triggerBtn;
        btn.setAttribute('aria-selected', String(isActive));
        btn.tabIndex = isActive ? 0 : -1;
        if (isActive) {
            btn.className = 'dossier-tab-btn flex-1 py-2 px-3 text-xs font-bold rounded-xl transition text-center flex items-center justify-center gap-1.5 bg-white text-blue-700 shadow-2xs border border-slate-200/60';
        } else {
            btn.className = 'dossier-tab-btn flex-1 py-2 px-3 text-xs font-bold rounded-xl transition text-center flex items-center justify-center gap-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-transparent';
        }
    });
};

window.switchActionPanel = function(panelId, triggerBtn) {
    const section = triggerBtn ? triggerBtn.closest('section') : document.getElementById('referral-workspace')?.querySelector('section');
    if (!section) return;

    // Toggle panels
    section.querySelectorAll('.action-panel').forEach(panel => {
        panel.style.display = panel.id === panelId ? 'block' : 'none';
    });

    // Toggle buttons
    section.querySelectorAll('.action-tab-btn').forEach(btn => {
        const isActive = btn.getAttribute('aria-controls') === panelId || btn === triggerBtn;
        btn.setAttribute('aria-selected', String(isActive));
        btn.tabIndex = isActive ? 0 : -1;
        if (isActive) {
            btn.className = 'action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold transition flex items-center gap-1.5 bg-blue-600 text-white shadow-2xs';
        } else {
            btn.className = 'action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold transition flex items-center gap-1.5 bg-slate-100 text-slate-700 hover:bg-slate-200';
        }
    });
};

window.handleUpdateTypeSelection = function(select) {
    const customWrap = document.getElementById('custom_update_type_wrap');
    const customInput = document.getElementById('custom_update_type_input');
    const hiddenField = document.getElementById('final_update_type');

    if (select.value === 'custom') {
        if (customWrap) customWrap.style.display = 'block';
        if (customInput) {
            customInput.focus();
            if (hiddenField) hiddenField.value = customInput.value.trim();
        }
    } else {
        if (customWrap) customWrap.style.display = 'none';
        if (hiddenField) hiddenField.value = select.value;
    }
};

window.syncCustomUpdate = function(val) {
    const hiddenField = document.getElementById('final_update_type');
    if (hiddenField) {
        hiddenField.value = val.trim();
    }
};

(() => {
    const workspace = document.getElementById('referral-workspace');
    if (!workspace || workspace.dataset.tabsReady) return;
    workspace.dataset.tabsReady = 'true';

    // Handle shortcut links to tabs (e.g. data-open-referral-tab="referral-timeline")
    workspace.addEventListener('click', (event) => {
        const shortcut = event.target.closest('[data-open-referral-tab]');
        if (shortcut) {
            const targetId = shortcut.dataset.openReferralTab;
            const targetBtn = document.getElementById(targetId + '-tab');
            if (targetBtn) {
                window.switchAgencyDossierTab(targetId, targetBtn);
                targetBtn.focus();
            }
        }
    });

    // Keyboard navigation for role="tab" elements
    workspace.addEventListener('keydown', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;

        const tablist = tab.closest('[role="tablist"]');
        const tabs = [...tablist.querySelectorAll('[role="tab"]')];
        const index = tabs.indexOf(tab);
        const next = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        event.preventDefault();
        tabs[next].click();
        tabs[next].focus();
    });
})();
</script>
