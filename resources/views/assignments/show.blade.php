@inject('lifecycle', 'App\Services\ReportAssignmentLifecycle')

<div class="space-y-4">

    <!-- Top Navigation & Status Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-200/80 pb-3">
        <a class="text-sm font-semibold text-blue-800 inline-flex items-center gap-1.5 hover:underline" href="{{ route('assignments.index') }}">
            <span>&larr; Assigned to me</span>
        </a>

        <div class="flex items-center gap-2 flex-wrap">
            <span class="font-mono text-xs font-bold text-slate-800 bg-slate-100 px-2.5 py-1 rounded-md border border-slate-200">
                {{ $report->tracking_code }}
            </span>

            @if($report->status === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-purple-100 px-3 py-0.5 text-xs font-bold text-purple-800 border border-purple-200">
                    <i class="fa-solid fa-user-check text-[10px]"></i>
                    <strong>For Verification</strong>
                </span>
            @else
                <x-status-badge :status="$report->status" />
            @endif

            @if(in_array($report->urgency, ['High', 'Critical'], true))
                <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-bold text-red-800 border border-red-200">
                    <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                    {{ $report->urgency }} priority
                </span>
            @endif
        </div>
    </div>

    <x-resolution-pipeline :stages="$lifecycle->stages($report)" />

    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-2xs">
            <div class="flex items-center gap-2 font-bold mb-1">
                <i class="fa-solid fa-circle-exclamation text-red-600"></i>
                <span>Please correct the errors below:</span>
            </div>
            <ul class="form-errors list-disc pl-5 space-y-0.5 text-xs text-red-700" role="alert">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Main 2-Column Split Workspace (Mirroring Review Triage Layout) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

        {{-- =============================================================== --}}
        {{-- LEFT COLUMN: REFERENCE DOSSIER (STICKY ON LG)                   --}}
        {{-- =============================================================== --}}
        <aside class="lg:col-span-5 xl:col-span-5 lg:sticky lg:top-20 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            
            {{-- Dossier Tab Bar --}}
            <div class="grid grid-cols-3 border-b border-slate-200 bg-slate-50/80 text-xs font-bold text-slate-600" role="tablist" id="assigned-dossier-tabs">
                <button type="button" 
                        class="py-3 px-2 border-b-2 border-blue-600 text-blue-700 bg-white flex items-center justify-center gap-1.5 transition text-xs font-bold"
                        data-tab-target="tab-evidence" onclick="switchAssignedTab('tab-evidence')">
                    <i class="fa-regular fa-file-lines text-xs"></i>
                    <span>Evidence</span>
                </button>
                <button type="button" 
                        class="py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5 transition text-xs font-bold"
                        data-tab-target="tab-timeline" onclick="switchAssignedTab('tab-timeline')">
                    <i class="fa-solid fa-clock-rotate-left text-xs"></i>
                    <span>Timeline</span>
                    @if(count($timeline) > 0)
                        <span class="rounded-full bg-blue-100 text-blue-700 px-1.5 py-0.2 text-[10px] font-bold">{{ count($timeline) }}</span>
                    @endif
                </button>
                <button type="button" 
                        class="py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5 transition text-xs font-bold"
                        data-tab-target="tab-messages" onclick="switchAssignedTab('tab-messages')">
                    <i class="fa-solid fa-comments text-xs"></i>
                    <span>Messages</span>
                    @if(($thread['unread'] ?? 0) > 0)
                        <span class="rounded-full bg-amber-100 text-amber-800 px-1.5 py-0.2 text-[10px] font-bold">{{ $thread['unread'] }}</span>
                    @endif
                </button>
            </div>

            {{-- TAB 1: EVIDENCE & INCIDENT FACTS --}}
            <div id="tab-evidence" class="assigned-tab-panel p-5 space-y-4">
                
                {{-- Instruction Callout from Intake Desk (if present) --}}
                @if($instruction)
                    <div class="rounded-xl border border-amber-300 bg-amber-50/80 p-3.5 shadow-2xs">
                        <div class="flex items-start gap-2.5">
                            <i class="fa-solid fa-bullhorn text-amber-600 text-sm mt-0.5 shrink-0"></i>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-amber-950">
                                    Instruction to assignee
                                </h3>
                                <p class="mt-1 whitespace-pre-wrap break-words text-xs font-medium text-amber-900 leading-relaxed">
                                    {{ $instruction }}
                                </p>
                            </div>
                        </div>
                    </div>
                @endif

                <p class="text-xs text-slate-500">
                    Reported {{ $report->created_at->format('M j, Y g:i A') }}
                </p>

                <div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        {{-- Field 1: Category & Committee --}}
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Assigned Category</span>
                            <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                <i class="fa-solid fa-tag text-blue-600 text-[11px]"></i>
                                <span>{{ $report->category?->name ?? 'Unclassified' }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500">
                                Office: <strong>{{ $report->office?->name ?? 'Barangay Office' }}</strong>
                            </div>
                        </div>

                        {{-- Field 2: Priority & Response SLA --}}
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Urgency Level</span>
                            <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                <span class="h-2 w-2 rounded-full {{ in_array($report->urgency, ['High', 'Critical']) ? 'bg-red-500' : 'bg-blue-500' }}"></span>
                                <span>{{ $report->urgency ?? 'Normal Priority' }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500">
                                Purok: <strong>{{ $report->purok?->name ?? 'Calarian' }}</strong>
                            </div>
                        </div>

                    </div>
                </div>

                @include('admin.reports.partials.review.review-incident-description', ['assignmentEvidence' => true])

                @if(filled($report->staff_description) && $report->staff_description !== $report->description)
                    <div>
                        <h3 class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500">Reviewed description</h3>
                        <p class="m-0 whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs leading-relaxed text-slate-800 sm:text-sm">{{ $report->staff_description }}</p>
                    </div>
                @endif

                @include('admin.reports.partials.review.review-location', ['assignmentEvidence' => true])
            </div>

            {{-- TAB 2: TIMELINE & PROGRESS HISTORY --}}
            <div id="tab-timeline" class="assigned-tab-panel p-5 space-y-4" style="display: none;">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Timeline</h3>
                    <span class="text-[11px] text-slate-400">{{ count($timeline) }} entries</span>
                </div>

                <ol class="relative border-l border-slate-200 ml-2 space-y-3.5">
                    @forelse($timeline as $entry)
                        @php
                            $addressed = (int) $entry->notify_user_id === (int) auth()->id();
                            $instructionEntry = $addressed && $entry->to_status === 'routed' ? $entry->internal_note : null;
                            $rework = $addressed && $entry->from_status === 'awaiting_confirmation' && $entry->to_status === 'in_progress';
                        @endphp
                        <li class="relative pl-4 text-xs">
                            <span class="absolute -left-1.5 top-1 h-3 w-3 rounded-full border-2 border-white {{ $rework ? 'bg-amber-500' : 'bg-blue-600' }} shadow-2xs"></span>

                            <div class="rounded-lg bg-slate-50 p-2.5 border border-slate-100 space-y-1">
                                <div class="flex items-center justify-between gap-1 flex-wrap">
                                    <strong class="text-slate-900 font-bold">
                                        {{ $rework ? 'Returned for rework' : $entry->update_title }}
                                    </strong>
                                    <span class="text-[10px] text-slate-500">
                                        {{ $entry->created_at->format('M j, Y g:i A') }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 font-medium">
                                    By: {{ $entry->user?->name ?? 'System' }}
                                </div>
                                @if($entry->visible_to_resident || $rework)
                                    <p class="text-slate-700 break-words leading-relaxed pt-1">
                                        {{ $entry->note }}
                                    </p>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="pl-4 text-xs text-slate-500">No activity recorded yet.</li>
                    @endforelse
                </ol>
            </div>

            {{-- TAB 3: COORDINATION MESSAGES --}}
            <div id="tab-messages" class="assigned-tab-panel p-5 space-y-4" style="display: none;">
                @include('assignments.thread', ['staffThread' => false])
            </div>

        </aside>

        {{-- =============================================================== --}}
        {{-- RIGHT COLUMN: KAGAWAD ACTION STATION & RESOLUTION WORKSPACE     --}}
        {{-- =============================================================== --}}
        <section class="lg:col-span-7 xl:col-span-7 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            
            {{-- Panel Header Strip (Matching Review Triage Header Styling) --}}
            <div class="flex flex-wrap items-center justify-between gap-3 p-5 border-b border-slate-100 bg-slate-50/70">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-clipboard-check text-blue-600"></i>
                        <span>Committee / Kagawad Action Workspace</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">Assigned field tasks, inspection reporting, and concern resolution</p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    @php
                        $expected = $report->workspaceCompletionUpdate?->expected_completion_date;
                        $isOverdue = !in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true) && ($expected?->lt(today()) || $report->due_at?->isPast());
                    @endphp
                    @if($expected)
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $isOverdue ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-blue-50 text-blue-700 border border-blue-200' }}">
                            <i class="fa-regular fa-calendar-check text-[10px]"></i>
                            <span>Due: {{ $expected->format('M j, Y') }}</span>
                            @if($isOverdue) (Overdue) @endif
                        </span>
                    @endif
                </div>
            </div>

            {{-- Action Panels (Only visible when user can work on report) --}}
            @if($canAcknowledge)
                <form method="POST" action="{{ route('assignments.acknowledge', $report) }}" class="px-5 pt-4 pb-2 mb-4 border-b border-slate-100">
                    @csrf
                    <button class="btn btn-small btn-navy">Acknowledge assignment</button>
                </form>
            @endif
            @if($canWork)
                <section aria-labelledby="resident-communication-heading" class="mx-5 mt-5 rounded-xl border border-blue-200 bg-blue-50/50 p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 id="resident-communication-heading" class="text-xs font-bold text-slate-800">
                                <i class="fa-solid fa-comments text-blue-600 mr-1.5" aria-hidden="true"></i>
                                Direct Resident Communication
                            </h3>
                            <span class="text-[11px] text-slate-500">Need more photos, details, or direct clarification from the reporter?</span>
                        </div>
                        <button type="button" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold shadow-2xs"
                                data-chat-open
                                data-report-id="{{ $report->id }}"
                                data-chat-user-scope="{{ auth()->id() }}"
                                data-chat-url="{{ route('assignments.info-requests.index', $report) }}"
                                data-chat-post-url="{{ route('assignments.info-requests.store', $report) }}"
                                data-chat-tracking="{{ $report->tracking_code }}"
                                data-chat-category="{{ $report->category?->name ?? 'Category not assigned' }}"
                                data-chat-status="{{ \App\Models\Report::STATUSES[$report->status] ?? $report->status }}"
                                data-chat-summary="{{ $report->description }}{{ $report->purok ? ' — '.$report->purok->name : '' }}">
                            <i class="fa-solid fa-comment-dots text-xs" aria-hidden="true"></i>
                            <span>Ask Reporter for More Info</span>
                        </button>
                    </div>
                </section>

                <div class="p-5 space-y-5">
                    
                    {{-- Action Stepper Toolbar --}}
                    <div class="flex items-center gap-2 border-b border-slate-200 pb-3" role="tablist">
                        <button type="button" 
                                class="action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold bg-blue-600 text-white shadow-2xs transition"
                                data-action-target="action-progress" onclick="switchActionPanel('action-progress', this)">
                            <i class="fa-solid fa-pen-to-square mr-1"></i>
                            <span>1. Post Update</span>
                        </button>
                        <button type="button" 
                                class="action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
                                data-action-target="action-resolve" onclick="switchActionPanel('action-resolve', this)">
                            <i class="fa-solid fa-check-circle mr-1"></i>
                            <span>2. Mark Resolved</span>
                        </button>
                        <button type="button" 
                                class="action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
                                data-action-target="action-return" onclick="switchActionPanel('action-return', this)">
                            <i class="fa-solid fa-rotate-left mr-1"></i>
                            <span>3. Return to Staff</span>
                        </button>
                    </div>

                    {{-- 1. POST PROGRESS UPDATE PANEL --}}
                    <div id="action-progress" class="action-panel space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                                Log progress update
                            </h3>
                            <span class="text-[11px] text-slate-500">Record on-site findings or schedule updates</span>
                        </div>

                        <form method="POST" action="{{ route('assignments.updates.store', $report) }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <x-ui.form-field name="update_type" label="Update type" required>
                                @php
                                    $isKnownType = in_array(old('update_type'), \App\Support\AssignmentWorkspace::UPDATE_TYPES, true);
                                    $isCustom = old('update_type') && ! $isKnownType;
                                    $defaultType = old('update_type', \App\Support\AssignmentWorkspace::UPDATE_TYPES[0]);
                                @endphp
                                <select id="update_type_select" 
                                        class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" 
                                        onchange="handleUpdateTypeSelection(this)">
                                    @foreach(\App\Support\AssignmentWorkspace::UPDATE_TYPES as $type)
                                        <option value="{{ $type }}" @selected($defaultType === $type)>
                                            {{ \App\Models\Report::UPDATE_TYPES[$type]['label'] }}
                                        </option>
                                    @endforeach
                                    <option value="custom" @selected($isCustom)>
                                        Other / Type custom update...
                                    </option>
                                </select>

                                <div id="custom_update_type_wrap" class="mt-2" style="{{ $isCustom ? '' : 'display: none;' }}">
                                    <input type="text" 
                                           id="custom_update_type_input" 
                                           placeholder="Type custom update (e.g. Cleared drainage, Materials delivered)..." 
                                           value="{{ $isCustom ? old('update_type') : '' }}"
                                           maxlength="100"
                                           class="w-full rounded-lg border border-blue-400 bg-blue-50/40 p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                           oninput="syncCustomUpdate(this.value)">
                                    <p class="text-[10px] text-slate-500 mt-0.5">Specify custom on-site action or milestone</p>
                                </div>

                                <input type="hidden" id="final_update_type" name="update_type" value="{{ old('update_type', \App\Support\AssignmentWorkspace::UPDATE_TYPES[0]) }}" required>
                            </x-ui.form-field>

                            <x-ui.form-field name="expected_completion_date" label="Expected completion date">
                                <input id="expected_completion_date" name="expected_completion_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('expected_completion_date') }}" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                            </x-ui.form-field>

                            <x-ui.form-field name="internal_note" label="Internal note" hint="Shared with staff through the assignment log.">
                                <textarea id="internal_note" name="internal_note" maxlength="2000" rows="2" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">{{ old('internal_note') }}</textarea>
                            </x-ui.form-field>

                            <x-ui.form-field name="photos" label="Progress photos" hint="Up to 5 photos, 5 MB each.">
                                <input id="photos" type="file" name="photos[]" accept="{{ config('reports.proof_photos.accept') }}" multiple class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                            </x-ui.form-field>

                            <div class="pt-2">
                                <button class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold shadow-2xs">
                                    <i class="fa-solid fa-paper-plane text-[10px]"></i>
                                    <span>Post update</span>
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- 2. MARK RESOLVED PANEL --}}
                    <div id="action-resolve" class="action-panel space-y-3" style="display: none;">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-900">
                                Mark resolved
                            </h3>
                            <span class="text-[11px] text-slate-500">Include a proof photo or explain why one is unavailable.</span>
                        </div>

                        <form method="POST" action="{{ route('assignments.resolve', $report) }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <x-ui.form-field name="note" label="Resolution note" required>
                                <textarea id="note" name="note" maxlength="2000" rows="3" required placeholder="Detail the resolution actions taken and outcome achieved..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">{{ old('note') }}</textarea>
                            </x-ui.form-field>

                            <x-ui.form-field name="proof_photos" label="Proof photos" hint="Up to 5 photos, 5 MB each.">
                                <input id="proof_photos" type="file" name="proof_photos[]" accept="{{ config('reports.proof_photos.accept') }}" multiple class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-emerald-100 file:text-emerald-800 hover:file:bg-emerald-200">
                            </x-ui.form-field>
                            <x-ui.form-field name="no_photo_reason" label="Reason if no proof photo is available">
                                <textarea id="no_photo_reason" name="no_photo_reason" maxlength="1000" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-xs">{{ old('no_photo_reason') }}</textarea>
                            </x-ui.form-field>

                            <div class="pt-2">
                                <button class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2 text-xs font-semibold shadow-2xs border-0">
                                    <i class="fa-solid fa-check-circle text-[10px]"></i>
                                    <span>Mark resolved</span>
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- 3. RETURN TO STAFF PANEL --}}
                    <div id="action-return" class="action-panel space-y-3" style="display: none;">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                Return to staff
                            </h3>
                            <span class="text-[11px] text-slate-500">Reassign or send back to intake desk</span>
                        </div>

                        <form method="POST" action="{{ route('assignments.return', $report) }}" class="space-y-3">
                            @csrf
                            <x-ui.form-field name="reason" label="Reason" required>
                                <textarea id="reason" name="reason" maxlength="1000" rows="2" required placeholder="Reason why this cannot be completed by this committee or needs re-routing..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-slate-500 focus:ring-1 focus:ring-slate-500">{{ old('reason') }}</textarea>
                            </x-ui.form-field>

                            <div class="pt-2">
                                <button class="btn btn-outline inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 shadow-2xs">
                                    <i class="fa-solid fa-rotate-left text-[10px]"></i>
                                    <span>Return to staff</span>
                                </button>
                            </div>
                        </form>
                    </div>

                </div>
            @elseif(!$canAcknowledge)
                <div class="p-8 text-center text-slate-500 space-y-2">
                    <div class="flex h-12 w-12 mx-auto items-center justify-center rounded-full bg-slate-100 text-slate-400">
                        <i class="fa-solid fa-lock text-lg"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-800">Read-Only View</h3>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">
                        This concern is currently assigned to another officer or is in a status that does not accept direct updates.
                    </p>
                </div>
            @endif

        </section>

    </div>

</div>

<script>
function switchAssignedTab(panelId) {
    document.querySelectorAll('.assigned-tab-panel').forEach(el => el.style.display = 'none');
    const panel = document.getElementById(panelId);
    if (panel) panel.style.display = 'block';
    if (panelId === 'tab-evidence') requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));

    document.querySelectorAll('#assigned-dossier-tabs button').forEach(btn => {
        if (btn.getAttribute('data-tab-target') === panelId) {
            btn.className = 'py-3 px-2 border-b-2 border-blue-600 text-blue-700 bg-white flex items-center justify-center gap-1.5 transition text-xs font-bold';
        } else {
            btn.className = 'py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5 transition text-xs font-bold';
        }
    });
}

function switchActionPanel(panelId, activeBtn) {
    document.querySelectorAll('.action-panel').forEach(el => el.style.display = 'none');
    const target = document.getElementById(panelId);
    if (target) target.style.display = 'block';

    document.querySelectorAll('.action-tab-btn').forEach(btn => {
        btn.className = 'action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition';
    });
    if (activeBtn) {
        activeBtn.className = 'action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold bg-blue-600 text-white shadow-2xs transition';
    }
}

function handleUpdateTypeSelection(select) {
    const customWrap = document.getElementById('custom_update_type_wrap');
    const customInput = document.getElementById('custom_update_type_input');
    const finalInput = document.getElementById('final_update_type');
    if (!customWrap || !finalInput) return;
    if (select.value === 'custom') {
        customWrap.style.display = 'block';
        if (customInput) {
            customInput.focus();
            finalInput.value = customInput.value.trim();
        }
    } else {
        customWrap.style.display = 'none';
        finalInput.value = select.value;
    }
}

function syncCustomUpdate(val) {
    const finalInput = document.getElementById('final_update_type');
    if (finalInput) {
        finalInput.value = val.trim();
    }
}
</script>

{{-- Shared "Ask Reporter for More Info" chat modal --}}
@include('admin.reports.partials.info-thread-modal')
