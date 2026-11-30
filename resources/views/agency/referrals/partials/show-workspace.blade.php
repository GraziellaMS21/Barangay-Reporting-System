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
    $dossierTabs = ['referral-evidence' => 'Evidence', 'referral-timeline' => 'Timeline', 'referral-messages' => 'Messages'];
    $activeDossier = $errors->has('body') ? 'referral-messages' : 'referral-evidence';
@endphp

<x-resolution-pipeline agency :connected="false" :stages="[
    ['label' => 'Sent', 'done' => $referral->sent_at !== null || $acknowledged || $inProgress, 'current' => $currentStage === 'sent', 'detail' => $referral->sent_at?->format('M j, Y g:i A') ?? 'Date unavailable'],
    ['label' => 'Acknowledged', 'done' => $acknowledged || $inProgress, 'current' => $currentStage === 'acknowledged', 'detail' => $referral->acknowledged_at?->format('M j, Y g:i A') ?? ($acknowledged ? 'Date unavailable' : 'Pending')],
    ['label' => 'In Progress', 'done' => $inProgress, 'current' => $currentStage === 'progress', 'detail' => $referral->status === 'on_hold' ? 'On hold' : ($inProgress ? 'Under action' : 'Pending')],
    ['label' => 'Resolved', 'done' => $resolved, 'detail' => $resolutionDetail],
]" />

<div id="referral-workspace" class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
    <aside class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:sticky lg:top-20 lg:col-span-5">
        <div class="grid grid-cols-3 border-b border-slate-200 bg-slate-50/80" role="tablist" aria-label="Referral dossier">
            @foreach($dossierTabs as $id => $label)
                <button type="button" role="tab" id="{{ $id }}-tab" aria-controls="{{ $id }}"
                        aria-selected="{{ $activeDossier === $id ? 'true' : 'false' }}" tabindex="{{ $activeDossier === $id ? 0 : -1 }}"
                        class="border-b-2 border-transparent px-2 py-3 text-xs font-bold text-slate-600 aria-selected:border-blue-600 aria-selected:bg-white aria-selected:text-blue-700">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @foreach($dossierTabs as $id => $label)
            <div id="{{ $id }}" role="tabpanel" aria-labelledby="{{ $id }}-tab" class="space-y-4 p-4 sm:p-5" @if($activeDossier !== $id) hidden @endif>
                @include('agency.referrals.partials.show-'.str_replace('referral-', '', $id))
            </div>
        @endforeach
    </aside>

    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-7" aria-labelledby="referral-actions-heading">
        <div class="border-b border-slate-100 bg-slate-50/70 p-5">
            <h2 id="referral-actions-heading" class="flex items-center gap-2 text-sm font-bold text-slate-900">
                <i class="fa-solid fa-clipboard-check text-blue-600" aria-hidden="true"></i>
                Agency Actions
            </h2>
        </div>
        <div class="space-y-5 p-4 sm:p-5">
            @include('agency.referrals.partials.show-actions')
        </div>
    </section>
</div>

<script>
(() => {
    const workspace = document.getElementById('referral-workspace');
    if (!workspace || workspace.dataset.tabsReady) return;
    workspace.dataset.tabsReady = 'true';

    const selectTab = (tab, moveFocus = false) => {
        tab.closest('[role="tablist"]').querySelectorAll('[role="tab"]').forEach((item) => {
            const active = item === tab;
            item.setAttribute('aria-selected', String(active));
            item.tabIndex = active ? 0 : -1;
            document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
        });
        if (moveFocus) tab.focus();
    };

    workspace.addEventListener('click', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (tab) selectTab(tab);

        const shortcut = event.target.closest('[data-open-referral-tab]');
        if (shortcut) selectTab(document.getElementById(shortcut.dataset.openReferralTab + '-tab'), true);
    });

    workspace.addEventListener('keydown', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;

        const tabs = [...tab.closest('[role="tablist"]').querySelectorAll('[role="tab"]')];
        const index = tabs.indexOf(tab);
        const next = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        event.preventDefault();
        selectTab(tabs[next], true);
    });
})();
</script>
