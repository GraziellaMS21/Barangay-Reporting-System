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

                {{-- Report Identity Strip --}}
                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs font-extrabold text-blue-900">{{ $report->tracking_code }}</span>
                        <span class="text-[11px] font-semibold text-slate-500">
                            {{ $report->created_at->format('M j, Y g:i A') }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap text-xs">
                        <span class="font-bold text-slate-800">{{ $report->category?->name ?? 'Unclassified' }}</span>
                        <span class="text-slate-400">&middot;</span>
                        <span class="text-slate-600">{{ $report->urgency ?? 'No priority' }}</span>
                    </div>
                </div>

                {{-- Narrative Statement --}}
                <div class="space-y-1.5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Resident Incident Description</h3>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/40 p-3.5">
                        <p class="whitespace-pre-wrap break-words text-xs text-slate-800 leading-relaxed">
                            {{ $report->staff_description ?: $report->description }}
                        </p>
                    </div>
                </div>

                {{-- Location Details --}}
                <div class="space-y-1.5 border-t border-slate-100 pt-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Location</h3>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/40 p-3.5 space-y-1.5">
                        <p class="text-xs text-slate-800 flex items-start gap-2">
                            <i class="fa-solid fa-location-dot text-red-500 mt-0.5 shrink-0 text-xs"></i>
                            <span><strong>Location:</strong> {{ collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') ?: 'Not provided' }}</span>
                        </p>
                        @if($report->lat !== null && $report->lng !== null)
                            <div class="pt-1">
                                <a class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700 hover:text-blue-900 underline" 
                                   href="https://www.google.com/maps/search/?api=1&amp;query={{ $report->lat }},{{ $report->lng }}" 
                                   target="_blank" rel="noopener">
                                    <i class="fa-solid fa-map-location-dot text-[11px]"></i>
                                    <span>View location on map</span>
                                </a>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Photo Attachments --}}
                <div class="space-y-1.5 border-t border-slate-100 pt-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Photographic Evidence</h3>
                    @if($report->photos->isNotEmpty())
                        <div class="grid grid-cols-3 gap-2">
                            @foreach($report->photos as $photo)
                                <a href="{{ route('assignments.photos.show', [$report, $photo]) }}" 
                                   class="group relative aspect-square overflow-hidden rounded-lg border border-slate-200 bg-slate-100 shadow-2xs hover:border-blue-400 transition" target="_blank">
                                    <img class="size-20 w-full h-full object-cover transition-transform group-hover:scale-105" 
                                         src="{{ route('assignments.photos.show', [$report, $photo]) }}" 
                                         alt="Concern photo {{ $loop->iteration }}">
                                </a>
                            @endforeach
                        </div>
                    @elseif($report->photo_path)
                        <a href="{{ route('assignments.photo', $report) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700 hover:underline">
                            <i class="fa-regular fa-image text-slate-400"></i>
                            <span>View concern photo</span>
                        </a>
                    @else
                        <p class="text-xs text-slate-400 italic">No photographic attachments provided.</p>
                    @endif
                </div>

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

            {{-- 2x2 Triage Summary Field Grid (Tailored for Kagawad) --}}
            <div class="p-5 border-b border-slate-100">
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

            {{-- Action Panels (Only visible when user can work on report) --}}
            @if($canAcknowledge)
                <form method="POST" action="{{ route('assignments.acknowledge', $report) }}" class="px-5 pt-4">
                    @csrf
                    <button class="btn btn-small btn-navy">Acknowledge assignment</button>
                </form>
            @endif
            @if($canWork)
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
                                <select id="update_type" name="update_type" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" required>
                                    @foreach(\App\Support\AssignmentWorkspace::UPDATE_TYPES as $type)
                                        <option value="{{ $type }}" @selected(old('update_type') === $type)>{{ \App\Models\Report::UPDATE_TYPES[$type]['label'] }}</option>
                                    @endforeach
                                </select>
                            </x-ui.form-field>

                            <x-ui.form-field name="expected_completion_date" label="Expected completion date">
                                <input id="expected_completion_date" name="expected_completion_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('expected_completion_date') }}" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                            </x-ui.form-field>

                            <div class="rounded-xl border border-blue-200 bg-blue-50/50 p-3.5 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <span class="block text-xs font-bold text-slate-800">
                                            <i class="fa-solid fa-comments text-blue-600 mr-1.5"></i>
                                            Direct Resident Communication
                                        </span>
                                        <span class="text-[11px] text-slate-500">Need more photos, details, or direct clarification from the reporter?</span>
                                    </div>
                                    <button type="button" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold shadow-2xs whitespace-nowrap"
                                            data-chat-open
                                            data-report-id="{{ $report->id }}"
                                            data-chat-user-scope="{{ auth()->id() }}"
                                            data-chat-url="{{ route('assignments.info-requests.index', $report) }}"
                                            data-chat-post-url="{{ route('assignments.info-requests.store', $report) }}"
                                            data-chat-tracking="{{ $report->tracking_code }}"
                                            data-chat-category="{{ $report->category?->name ?? 'Category not assigned' }}"
                                            data-chat-status="{{ \App\Models\Report::STATUSES[$report->status] ?? $report->status }}"
                                            data-chat-summary="{{ $report->description }}{{ $report->purok ? ' — '.$report->purok->name : '' }}">
                                        <i class="fa-solid fa-comment-dots text-xs"></i>
                                        <span>Ask Reporter for More Info</span>
                                    </button>
                                </div>
                            </div>
                            <x-ui.form-field name="message" label="Message to resident" hint="Leave blank for an internal update.">
                                <textarea id="message" name="message" maxlength="2000" rows="3" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">{{ old('message') }}</textarea>
                            </x-ui.form-field>

                            <x-ui.form-field name="internal_note" label="Internal note" hint="Private note visible only to you. Will not show in the timeline.">
                                <textarea id="internal_note" name="internal_note" maxlength="2000" rows="2" placeholder="Private memo visible to you only..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">{{ old('internal_note') }}</textarea>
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
                            <span class="text-[11px] text-slate-500">Submit resolution proposal (proof photos optional)</span>
                        </div>

                        <form method="POST" action="{{ route('assignments.resolve', $report) }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <x-ui.form-field name="note" label="Resolution note" required>
                                <textarea id="note" name="note" maxlength="2000" rows="3" required placeholder="Detail the resolution actions taken and outcome achieved..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">{{ old('note') }}</textarea>
                            </x-ui.form-field>

                            <x-ui.form-field name="proof_photos" label="Proof photos (optional)" hint="Optional: Up to 5 photos, 5 MB each.">
                                <input id="proof_photos" type="file" name="proof_photos[]" accept="{{ config('reports.proof_photos.accept') }}" multiple class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-emerald-100 file:text-emerald-800 hover:file:bg-emerald-200">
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
            @else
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
</script>

{{-- Shared "Ask Reporter for More Info" chat modal --}}
@include('admin.reports.partials.info-thread-modal')
