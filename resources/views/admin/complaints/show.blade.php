@extends('layouts.admin')

@section('title', 'Complaint ' . ($intake->complaint_number ?: $intake->tracking_code))

@section('content')
@php
    $aiSuggestions = $intake->ai_suggestions ?? [];
    $aiStatus = $intake->ai_status ?? 'pending';
    $aiReady = $aiStatus === 'done' && !empty($aiSuggestions);
    $detectedLang = $intake->detected_language ?? $aiSuggestions['detected_language'] ?? null;
    $aiConfidence = $intake->ai_confidence ?? $aiSuggestions['confidence'] ?? null;
    $referenceCode = $intake->complaint_number ?: ($intake->tracking_code ?: 'CMP-' . $intake->id);

    $isPortalSource = in_array($intake->source, ['online_portal', 'resident_portal'], true);
    $isMoved = in_array($intake->status, ['moved_to_case', 'docketed'], true);
    $isClosed = in_array($intake->status, ['rejected', 'referred'], true);
    $readOnly = $isReadOnly ?? ($isMoved || $isClosed);

    // Merged narrative and circumstances
    $mergedNarrative = $intake->what_happened;
    if (empty($mergedNarrative)) {
        $mergedNarrative = $intake->incident_narrative;
        if (!empty($intake->why_how_happened) && $intake->why_how_happened !== $intake->incident_narrative) {
            $mergedNarrative .= "\n\nCircumstances:\n" . $intake->why_how_happened;
        }
    }

    // Merged AI narrative
    $aiNarrative = null;
    if (!empty($aiSuggestions['what_happened'])) {
        $aiNarrative = $aiSuggestions['what_happened'];
        if (!empty($aiSuggestions['circumstances']) && $aiSuggestions['circumstances'] !== 'Not stated in the narrative') {
            $aiNarrative .= "\n\nCircumstances:\n" . $aiSuggestions['circumstances'];
        }
    }

    // Merged relief
    $mergedRelief = $intake->relief_requested;
    if (empty($mergedRelief)) {
        $mergedRelief = $intake->rights_and_relief;
        if (empty($mergedRelief) && !empty($intake->rights_violated)) {
            $mergedRelief = $intake->rights_violated;
        }
    }

    // Merged AI relief
    $aiRelief = null;
    if (!empty($aiSuggestions['relief_requested']) && $aiSuggestions['relief_requested'] !== 'Not stated in the narrative') {
        $aiRelief = $aiSuggestions['relief_requested'];
    } elseif (!empty($aiSuggestions['rights_violated']) && $aiSuggestions['rights_violated'] !== 'Not stated in the narrative') {
        $aiRelief = $aiSuggestions['rights_violated'];
    }

    $validWhenDate = $intake->when_happened?->format('Y-m-d\TH:i');
@endphp

<div class="max-w-7xl mx-auto space-y-6 pb-24">

    <!-- Top Navigation & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <nav class="flex text-xs text-slate-500 mb-1.5" aria-label="Breadcrumb">
                <ol class="flex items-center space-x-2">
                    <li><a href="{{ route('admin.complaints.index') }}" data-turbo="false" class="hover:text-slate-800 transition-colors font-medium">← Back to Complaints Queue</a></li>
                    <li><span class="text-slate-400">/</span></li>
                    <li class="font-semibold text-slate-800">{{ $referenceCode }}</li>
                </ol>
            </nav>
            <div class="flex items-center flex-wrap gap-2.5">
                <h1 class="text-2xl font-bold font-mono text-slate-900">{{ $referenceCode }}</h1>

                <!-- Simple Status Badges -->
                @if($intake->status === 'moved_to_case')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Moved to Barangay Case</span>
                    </span>
                @elseif($intake->status === 'docketed')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Docketed as Case</span>
                    </span>
                @elseif($intake->status === 'needs_clarification')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-purple-100 text-purple-800 border border-purple-200">
                        <span class="w-2 h-2 rounded-full bg-purple-500 animate-pulse"></span>
                        <span>Waiting for Resident Reply</span>
                    </span>
                @elseif($intake->status === 'referred')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800 border border-blue-200">
                        <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                        <span>Referred to Outside Agency</span>
                    </span>
                @elseif($intake->status === 'rejected')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        <span>Rejected / Ineligible</span>
                    </span>
                @else
                    @if($canMoveToCase)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-teal-100 text-teal-800 border border-teal-200">
                            <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                            <span>Ready to Move to Case</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            <span>Submitted / Pending Preparation</span>
                        </span>
                    @endif
                @endif

                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                    <i class="fa-solid fa-inbox text-slate-500"></i>
                    <span>Source: {{ ucfirst(str_replace('_', ' ', $intake->source)) }}</span>
                </span>

                @if($intake->tracking_code)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-mono font-bold bg-slate-100 text-slate-800 border border-slate-300">
                        <i class="fa-solid fa-hashtag text-slate-500"></i>
                        <span>Tracking: {{ $intake->tracking_code }}</span>
                    </span>
                    @if(!$intake->is_verified)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300">
                            <i class="fa-solid fa-shield-halved text-amber-600"></i>
                            <span>Unverified Online Intake</span>
                        </span>
                    @endif
                @endif
            </div>
            <p class="text-xs text-slate-600 mt-1">Submitted {{ $intake->submitted_at?->format('F j, Y \a\t g:i A') }} ({{ $intake->submitted_at?->diffForHumans() }})</p>
        </div>

        <!-- Header Actions: Secondary actions -->
        <div class="flex items-center gap-2">
            @if(!$readOnly)
                @if($isPortalSource)
                    <button type="button" onclick="openClarifyModal()" class="px-3 py-2 text-xs font-semibold text-purple-700 bg-purple-50 border border-purple-200 rounded-lg hover:bg-purple-100 transition-colors shadow-2xs">
                        <i class="fa-solid fa-circle-question mr-1"></i> Ask Resident for More Info
                    </button>
                @else
                    <button type="button" onclick="openFollowupModal()" class="px-3 py-2 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg hover:bg-amber-100 transition-colors shadow-2xs">
                        <i class="fa-solid fa-phone mr-1"></i> Log Phone/In-Person Follow-up
                    </button>
                @endif
                <button type="button" onclick="openSharedReferralModal()" class="px-3 py-2 text-xs font-semibold text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 transition-colors shadow-2xs">
                    <i class="fa-solid fa-share mr-1"></i> Refer
                </button>
                <button type="button" onclick="openRejectIntakeModal()" class="px-3 py-2 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100 transition-colors shadow-2xs">
                    <i class="fa-solid fa-ban mr-1"></i> Reject Intake
                </button>
            @endif
        </div>
    </div>

    <!-- Duplicate Child Notice -->
    @if(!empty($isDuplicateChild))
        @php
            $parentLink = $intake->duplicateParentLink();
            $primaryIntake = $intake->confirmedPrimary();
            $parentCode = $primaryIntake ? ($primaryIntake->complaint_number ?: $primaryIntake->tracking_code) : ($parentLink ? "#{$parentLink->target_id}" : 'Primary');
        @endphp
        <div class="bg-amber-50 border-2 border-amber-400 rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center text-lg font-bold shrink-0">
                    <i class="fa-solid fa-clone"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-amber-950">
                        This complaint is linked as a duplicate of {{ $parentCode }}.
                    </h3>
                    <p class="text-xs text-amber-900 mt-0.5">
                        @if($primaryIntake)
                            Primary complaint: <a href="{{ route('admin.complaints.show', $primaryIntake) }}" class="font-bold underline text-blue-700 hover:text-blue-900">{{ $parentCode }}</a>.
                        @endif
                        This record is closed and cannot be docketed.
                    </p>
                </div>
            </div>
            @if($parentLink)
                <form action="{{ route('admin.complaints.links.unlink', [$intake, $parentLink]) }}" method="POST" onsubmit="return confirm('Unlink this complaint from primary duplicate? It will be restored to active intake.')" class="shrink-0">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-link-slash text-slate-500"></i>
                        <span>Unlink Complaint</span>
                    </button>
                </form>
            @endif
        </div>
    @endif

    <!-- Read-Only Notice Once Moved to Case -->
    @if($isMoved && $intake->case)
        <div class="bg-emerald-50 border border-emerald-300 rounded-2xl p-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center text-lg font-bold shrink-0">
                    <i class="fa-solid fa-scale-balanced"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-emerald-950">This complaint has been moved to Barangay Case {{ $intake->case->case_number ?: '[For Docketing]' }}</h3>
                    <p class="text-xs text-emerald-800 mt-0.5">
                        Intake intake preparation is complete. This complaint is now in read-only status; all further case management, docketing, and mediation occur on the case docket.
                    </p>
                </div>
            </div>
            <a href="{{ route('admin.cases.show', $intake->case) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-xs transition-all flex items-center justify-center gap-1.5 shrink-0">
                <span>Open Case Docket</span>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>
    @endif

    <!-- 30-Day Repeat Activity Advisory Flags -->
    @if(($contactRepeatCount ?? 0) > 0 || ($respondentRepeatCount ?? 0) > 0)
        <div class="bg-amber-50 border border-amber-300 rounded-xl p-4 shadow-xs space-y-2">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                <h3 class="text-xs font-bold text-amber-900 uppercase tracking-wider">
                    Repeat-Activity Assessment Flags (Past 30 Days)
                </h3>
                <span class="text-[11px] font-medium text-amber-700 bg-amber-100 border border-amber-200 px-2 py-0.5 rounded-full">
                    Advisory flag only — verify facts, do not auto-reject
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                @if(($contactRepeatCount ?? 0) > 0)
                    <div class="flex items-start gap-2.5 bg-white border border-amber-200 rounded-lg p-3">
                        <i class="fa-solid fa-phone-volume text-amber-600 mt-0.5"></i>
                        <div>
                            <span class="block text-xs font-bold text-slate-800">
                                {{ $contactRepeatCount }} other complaint(s) from this contact number
                            </span>
                            <span class="block text-[11px] text-slate-500">
                                Complainant contact has filed multiple complaints within the last 30 days.
                            </span>
                        </div>
                    </div>
                @endif
                @if(($respondentRepeatCount ?? 0) > 0)
                    <div class="flex items-start gap-2.5 bg-white border border-amber-200 rounded-lg p-3">
                        <i class="fa-solid fa-user-tag text-amber-600 mt-0.5"></i>
                        <div>
                            <span class="block text-xs font-bold text-slate-800">
                                {{ $respondentRepeatCount }} other complaint(s) naming this respondent
                            </span>
                            <span class="block text-[11px] text-slate-500">
                                Respondent name matches existing intake records. Check for recurring neighborhood disputes.
                            </span>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        <!-- ========================================== -->
        <!-- MAIN COLUMN (Left 2 Cols): Information First -->
        <!-- ========================================== -->
        <div class="lg:col-span-2 space-y-6">

            <!-- Editable Particulars Form -->
            <form method="POST" action="{{ route('admin.complaints.update-fields', $intake) }}" id="complaintFieldsForm" class="space-y-6">
                @csrf
                @method('PUT')

                <!-- 1. Dispute Parties Card -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-users text-blue-600"></i>
                            <span>1. Dispute Parties</span>
                        </h2>
                        @if(!$readOnly)
                            <span class="text-[11px] text-slate-500 font-medium">Editable by staff</span>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Complainant -->
                        <div class="p-4 rounded-xl bg-blue-50/40 border border-blue-200 space-y-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-blue-900 uppercase tracking-wider text-[11px]">Complainant (Aggrieved Party)</span>
                                <x-ui.provenance-badge provenance="resident" />
                            </div>

                            <div>
                                <label for="complainant_name" class="block text-slate-700 font-semibold mb-1">Full Name <span class="text-red-600">*</span></label>
                                <input type="text" name="complainant_name" id="complainant_name" value="{{ old('complainant_name', $intake->complainant_name) }}"
                                       @if($readOnly) readonly @else required @endif
                                       class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border font-medium text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}" />
                            </div>

                            <div>
                                <label for="complainant_contact" class="block text-slate-700 font-semibold mb-1">Contact Number</label>
                                <input type="text" name="complainant_contact" id="complainant_contact" value="{{ old('complainant_contact', $intake->complainant_contact) }}"
                                       @if($readOnly) readonly @endif
                                       class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}" />
                            </div>

                            <div>
                                <label for="complainant_address" class="block text-slate-700 font-semibold mb-1">Address</label>
                                <textarea name="complainant_address" id="complainant_address" rows="2"
                                          @if($readOnly) readonly @endif
                                          class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}">{{ old('complainant_address', $intake->complainant_address) }}</textarea>
                            </div>
                        </div>

                        <!-- Respondent -->
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Respondent (Adverse Party)</span>
                                <x-ui.provenance-badge provenance="resident" />
                            </div>

                            <div>
                                <label for="respondent_name" class="block text-slate-700 font-semibold mb-1">Full Name <span class="text-red-600">*</span></label>
                                <input type="text" name="respondent_name" id="respondent_name" value="{{ old('respondent_name', $intake->respondent_name) }}"
                                       @if($readOnly) readonly @else required @endif
                                       class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border font-medium text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}" />
                            </div>

                            <div>
                                <label for="respondent_contact" class="block text-slate-700 font-semibold mb-1">Contact Number (Optional)</label>
                                <input type="text" name="respondent_contact" id="respondent_contact" value="{{ old('respondent_contact', $intake->respondent_contact) }}"
                                       @if($readOnly) readonly @endif
                                       placeholder="Not provided"
                                       class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}" />
                            </div>

                            <div>
                                <label for="respondent_address" class="block text-slate-700 font-semibold mb-1">Address (For Summons Delivery)</label>
                                <textarea name="respondent_address" id="respondent_address" rows="2"
                                          @if($readOnly) readonly @endif
                                          class="w-full text-xs rounded-lg border-slate-300 p-2.5 bg-white border text-slate-900 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}">{{ old('respondent_address', $intake->respondent_address) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. What Happened (Single Merged Narrative) & Incident Facts -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-file-lines text-indigo-600"></i>
                            <span>2. What Happened (Incident Narrative)</span>
                        </h2>
                        @if($aiReady && !empty($aiNarrative))
                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-purple-700 bg-purple-50 border border-purple-200 px-2.5 py-0.5 rounded-full">
                                <i class="fa-solid fa-wand-magic-sparkles text-purple-600 text-[10px]"></i> AI Comparison Available
                            </span>
                        @endif
                    </div>

                    <!-- Single Merged Narrative Field -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label for="what_happened" class="block text-xs font-bold text-slate-800 uppercase tracking-wider">
                                Factual Summary &amp; Circumstances <span class="text-red-600">*</span>
                            </label>

                            <!-- AI vs Resident comparison buttons: ONLY show if AI output exists! -->
                            @if(!$readOnly && !empty($aiNarrative) && trim($aiNarrative) !== '' && trim($aiNarrative) !== 'Not stated in the narrative')
                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <button type="button" onclick="setNarrativeValue('ai')" class="px-2.5 py-1 rounded text-purple-700 bg-purple-50 hover:bg-purple-100 font-semibold border border-purple-200 transition-colors">
                                        Use AI
                                    </button>
                                    <button type="button" onclick="setNarrativeValue('resident')" class="px-2.5 py-1 rounded text-blue-700 bg-blue-50 hover:bg-blue-100 font-semibold border border-blue-200 transition-colors">
                                        Use Resident
                                    </button>
                                    <button type="button" onclick="setNarrativeValue('both')" class="px-2.5 py-1 rounded text-emerald-700 bg-emerald-50 hover:bg-emerald-100 font-semibold border border-emerald-200 transition-colors">
                                        Use Both
                                    </button>
                                </div>
                            @endif
                        </div>

                        <textarea
                            name="what_happened"
                            id="what_happened"
                            rows="5"
                            @if($readOnly) readonly @else required @endif
                            minlength="5"
                            placeholder="Detailed statement of what happened, circumstances, and context..."
                            class="w-full text-xs text-slate-900 leading-relaxed font-sans rounded-lg border border-slate-300 p-3 bg-white focus:ring-2 focus:ring-blue-500 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}"
                        >{{ old('what_happened', $mergedNarrative) }}</textarea>

                        <!-- If AI output exists, show comparison snippets. If AI unavailable, show nothing extra (no empty AI: None row) -->
                        @if(!empty($aiNarrative) && trim($aiNarrative) !== '' && trim($aiNarrative) !== 'Not stated in the narrative')
                            <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 text-[11px] space-y-1.5 font-sans">
                                <div class="text-slate-700">
                                    <span class="font-bold text-purple-700">AI Extraction:</span>
                                    <span class="text-slate-800 ml-1">{{ Str::limit($aiNarrative, 250) }}</span>
                                </div>
                                <div class="text-slate-700 border-t border-slate-200/60 pt-1">
                                    <span class="font-bold text-blue-700">Resident Submitted:</span>
                                    <span class="text-slate-800 ml-1">{{ Str::limit($intake->incident_narrative ?? $intake->what_happened, 250) }}</span>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Facts Grid: Location, Date/Time, Witnesses -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                        <div>
                            <label for="when_happened" class="block text-xs font-bold text-slate-700 mb-1">Incident Date &amp; Time</label>
                            <input
                                type="datetime-local"
                                name="when_happened"
                                id="when_happened"
                                @if($readOnly) readonly @endif
                                value="{{ old('when_happened', $validWhenDate) }}"
                                class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white text-slate-800 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}"
                            />
                        </div>

                        <div>
                            <label for="where_happened" class="block text-xs font-bold text-slate-700 mb-1">Incident Location</label>
                            <input
                                type="text"
                                name="where_happened"
                                id="where_happened"
                                @if($readOnly) readonly @endif
                                value="{{ old('where_happened', $intake->where_happened) }}"
                                placeholder="Purok, Street, or Landmark"
                                class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white text-slate-800 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}"
                            />
                        </div>

                        <div>
                            <label for="who_involved" class="block text-xs font-bold text-slate-700 mb-1">Persons Involved / Witnesses</label>
                            <input
                                type="text"
                                name="who_involved"
                                id="who_involved"
                                @if($readOnly) readonly @endif
                                value="{{ old('who_involved', $intake->who_involved) }}"
                                placeholder="Witnesses or companions"
                                class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white text-slate-800 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}"
                            />
                        </div>
                    </div>
                </div>

                <!-- 3. Relief Requested (Merged Rights & Relief) -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-hand-holding-hand text-emerald-600"></i>
                            <span>3. Relief Requested &amp; Rights Violated</span>
                        </h2>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label for="relief_requested" class="block text-xs font-bold text-slate-800 uppercase tracking-wider">
                                Desired Resolution / Remedy
                            </label>

                            <!-- AI vs Resident buttons: ONLY if AI relief exists! -->
                            @if(!$readOnly && !empty($aiRelief) && trim($aiRelief) !== '' && trim($aiRelief) !== 'Not stated in the narrative')
                                <div class="flex items-center gap-1.5 text-[11px]">
                                    <button type="button" onclick="setReliefValue('ai')" class="px-2.5 py-1 rounded text-purple-700 bg-purple-50 hover:bg-purple-100 font-semibold border border-purple-200 transition-colors">
                                        Use AI
                                    </button>
                                    <button type="button" onclick="setReliefValue('resident')" class="px-2.5 py-1 rounded text-blue-700 bg-blue-50 hover:bg-blue-100 font-semibold border border-blue-200 transition-colors">
                                        Use Resident
                                    </button>
                                </div>
                            @endif
                        </div>

                        <textarea
                            name="relief_requested"
                            id="relief_requested"
                            rows="3"
                            @if($readOnly) readonly @endif
                            placeholder="State the remedy, compensation, apology, or settlement requested by the complainant..."
                            class="w-full text-xs text-slate-900 leading-relaxed font-sans rounded-lg border border-slate-300 p-3 bg-white focus:ring-2 focus:ring-blue-500 {{ $readOnly ? 'bg-slate-100 cursor-not-allowed' : '' }}"
                        >{{ old('relief_requested', $mergedRelief) }}</textarea>

                        @if(!empty($aiRelief) && trim($aiRelief) !== '' && trim($aiRelief) !== 'Not stated in the narrative')
                            <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 text-[11px] space-y-1.5 font-sans">
                                <div class="text-slate-700">
                                    <span class="font-bold text-purple-700">AI Extraction:</span>
                                    <span class="text-slate-800 ml-1">{{ Str::limit($aiRelief, 250) }}</span>
                                </div>
                                <div class="text-slate-700 border-t border-slate-200/60 pt-1">
                                    <span class="font-bold text-blue-700">Resident Submitted:</span>
                                    <span class="text-slate-800 ml-1">{{ Str::limit($intake->rights_and_relief ?? $intake->relief_requested, 250) }}</span>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- 4. Resident Original Submitted Text (Read-Only Reference) -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-bookmark text-slate-500"></i>
                            <span>4. Resident Original Submitted Text (Read-Only Reference)</span>
                        </h2>
                        <x-ui.provenance-badge provenance="resident" />
                    </div>

                    <div class="space-y-3 text-xs font-sans">
                        <div>
                            <span class="block font-semibold text-slate-500 text-[11px] uppercase tracking-wider mb-1">Submitted Incident Narrative:</span>
                            <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-slate-800 whitespace-pre-wrap leading-relaxed">{{ $intake->incident_narrative ?: ($intake->what_happened ?: 'No raw narrative provided.') }}</div>
                        </div>

                        <div>
                            <span class="block font-semibold text-slate-500 text-[11px] uppercase tracking-wider mb-1">Submitted Rights &amp; Relief:</span>
                            <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-slate-800 whitespace-pre-wrap leading-relaxed">{{ $intake->rights_and_relief ?: ($intake->relief_requested ?: 'No relief statement provided.') }}</div>
                        </div>
                    </div>
                </div>

                <!-- 5. Supplemental Information & Addenda -->
                @if(!empty($intake->supplements) && count($intake->supplements) > 0)
                    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                            <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                                <i class="fa-solid fa-folder-plus text-blue-600"></i>
                                <span>Supplemental Information &amp; Addenda ({{ count($intake->supplements) }})</span>
                            </h2>
                        </div>
                        <div class="space-y-3">
                            @foreach($intake->supplements as $supp)
                                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2 text-xs">
                                    <div class="flex items-center justify-between text-[11px] text-slate-600 font-semibold border-b border-slate-200/60 pb-1.5">
                                        <span class="flex items-center gap-1.5">
                                            <i class="fa-solid fa-file-circle-plus text-blue-600"></i>
                                            <span class="font-bold text-slate-900">Addendum from {{ $supp['source_complaint_code'] ?? 'Supplemental Record' }}</span>
                                            @if(!empty($supp['added_by_name']))
                                                <span>(Added by {{ $supp['added_by_name'] }})</span>
                                            @endif
                                        </span>
                                        <span class="font-mono text-slate-500">{{ \Carbon\Carbon::parse($supp['added_at'])->format('M d, Y g:i A') }}</span>
                                    </div>
                                    @if(!empty($supp['narrative']))
                                        <div>
                                            <span class="block text-[10px] font-bold uppercase text-slate-500 mb-0.5">Supplemental Narrative:</span>
                                            <p class="text-slate-800 whitespace-pre-wrap leading-relaxed">{{ $supp['narrative'] }}</p>
                                        </div>
                                    @endif
                                    @if(!empty($supp['relief_requested']))
                                        <div class="pt-1">
                                            <span class="block text-[10px] font-bold uppercase text-slate-500 mb-0.5">Additional Relief Requested:</span>
                                            <p class="text-slate-800 whitespace-pre-wrap leading-relaxed">{{ $supp['relief_requested'] }}</p>
                                        </div>
                                    @endif
                                    @if(!empty($supp['reason']))
                                        <div class="text-[11px] text-slate-500 italic">
                                            Reason: {{ $supp['reason'] }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Save Changes Button -->
                @if(!$readOnly)
                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="submit" class="px-5 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-xs transition-all inline-flex items-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <span>Save Complaint Particulars</span>
                        </button>
                    </div>
                @endif
            </form>

        </div>

        <!-- ========================================== -->
        <!-- RIGHT COLUMN: Workflow & Secondary Actions -->
        <!-- ========================================== -->
        <div class="space-y-6">

            <!-- Primary Action Card: Move to Barangay Case -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center justify-between">
                    <span>Intake Transition</span>
                    <i class="fa-solid fa-scale-balanced text-blue-600"></i>
                </h3>

                @if($isMoved)
                    <div class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs space-y-2">
                        <div class="font-bold flex items-center gap-1.5 text-emerald-900">
                            <i class="fa-solid fa-circle-check text-emerald-600"></i>
                            <span>Moved to Barangay Case</span>
                        </div>
                        <p class="text-[11px] text-emerald-700 leading-relaxed">
                            This complaint has been transferred to the Barangay Case docketing queue.
                        </p>
                        @if($intake->case)
                            <a href="{{ route('admin.cases.show', $intake->case) }}" class="w-full py-2.5 px-3 rounded-lg font-bold text-xs text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition-all flex items-center justify-center gap-1.5">
                                <i class="fa-solid fa-gavel"></i>
                                <span>Open Case {{ $intake->case->case_number ?: '[For Docketing]' }}</span>
                            </a>
                        @endif
                    </div>
                @elseif($isClosed)
                    <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs space-y-2">
                        <div class="font-bold text-slate-800">Intake Closed ({{ ucfirst($intake->status) }})</div>
                        <p class="text-[11px] text-slate-600">{{ $intake->outcome_reason }}</p>
                    </div>
                @elseif(!empty($crossComplaint) && !empty($crossComplaintCase))
                    <!-- Cross-Complaint Prompt Decision -->
                    <div class="p-4 bg-purple-50 border border-purple-200 rounded-xl space-y-3 text-xs">
                        <div class="font-bold flex items-center gap-1.5 text-purple-900">
                            <i class="fa-solid fa-arrows-left-right text-purple-600"></i>
                            <span>Cross-Complaint Detected</span>
                        </div>
                        <p class="text-[11px] text-purple-800 leading-relaxed">
                            A cross-complaint <strong>{{ $crossComplaint->complaint_number ?: $crossComplaint->tracking_code }}</strong> exists for this incident (Case: <strong>{{ $crossComplaintCase->case_number ?: '#'.$crossComplaintCase->id }}</strong>).
                        </p>

                        <div class="space-y-2 pt-1">
                            <!-- Option A: Add as Counterclaim -->
                            <button type="button" onclick="openCounterclaimModal()" class="w-full py-2.5 px-3 rounded-lg font-bold text-xs text-white bg-purple-600 hover:bg-purple-700 shadow-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-plus-circle"></i>
                                <span>Add as Counterclaim to Case</span>
                            </button>

                            <!-- Option B: Open as Separate Linked Case -->
                            <form method="POST" action="{{ route('admin.complaints.move-to-case', $intake) }}">
                                @csrf
                                <input type="hidden" name="cross_action" value="separate_linked_case" />
                                <input type="hidden" name="counterclaim_case_id" value="{{ $crossComplaintCase->id }}" />
                                <button type="submit" class="w-full py-2 px-3 rounded-lg text-xs font-semibold text-purple-800 bg-white hover:bg-purple-100 border border-purple-300 transition-colors cursor-pointer">
                                    Open as Separate Linked Case
                                </button>
                            </form>

                            <!-- Option C: Proceed alone -->
                            <form method="POST" action="{{ route('admin.complaints.move-to-case', $intake) }}">
                                @csrf
                                <input type="hidden" name="cross_action" value="new_case" />
                                <button type="submit" class="w-full py-1.5 px-3 text-[11px] text-slate-500 hover:text-slate-700 underline text-center cursor-pointer">
                                    Proceed with this complaint alone
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <!-- Move to Case Button & Enablement Rule -->
                    <form method="POST" action="{{ route('admin.complaints.move-to-case', $intake) }}" class="space-y-3">
                        @csrf
                        <button type="submit"
                                @if(!$canMoveToCase) disabled @endif
                                class="w-full py-3 px-4 rounded-xl font-bold text-xs text-white {{ $canMoveToCase ? 'bg-emerald-600 hover:bg-emerald-700 shadow-sm cursor-pointer' : 'bg-slate-300 cursor-not-allowed opacity-80' }} transition-all flex items-center justify-center gap-2">
                            <i class="fa-solid fa-arrow-right"></i>
                            <span>Move to Barangay Case</span>
                        </button>
                    </form>

                    @if(!$canMoveToCase)
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1.5">
                            <div class="font-bold flex items-center gap-1 text-amber-800">
                                <i class="fa-solid fa-circle-info text-amber-600"></i>
                                <span>Required before moving to case:</span>
                            </div>
                            <ul class="list-disc list-inside text-[11px] text-amber-800 space-y-0.5 ml-1">
                                @foreach($missingMoveFields as $missingField)
                                    <li>{{ $missingField }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <p class="text-[11px] text-slate-500 text-center">
                            Creates a Barangay Case in <strong>For Docketing</strong> status. Docket numbers are generated upon official confirmation.
                        </p>
                    @endif
                @endif
            </div>

            <!-- "Ask Resident for More Info" OR "Log Follow-up" Panel -->
            @if($isPortalSource)
                <!-- Online Portal: Clarification Thread with Complainant -->
                <x-ui.card class="p-5 bg-white border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-comments text-purple-600"></i>
                            <span>Clarification Thread</span>
                        </h3>
                        @if($intake->status === 'needs_clarification')
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-800">
                                Awaiting Resident
                            </span>
                        @endif
                    </div>

                    @if($intake->clarifications->isNotEmpty())
                        <div class="space-y-3 text-xs max-h-64 overflow-y-auto pr-1">
                            @foreach($intake->clarifications as $cl)
                                <div class="p-3 rounded-lg bg-purple-50/60 border border-purple-200 space-y-2">
                                    <div class="flex items-center justify-between text-[10px] text-purple-900 font-semibold border-b border-purple-200/50 pb-1">
                                        <span>Staff Request by {{ $cl->requester?->name ?? 'Staff' }}</span>
                                        <span class="font-mono text-purple-700">{{ $cl->created_at?->format('M d, g:i A') }}</span>
                                    </div>
                                    <p class="text-slate-800 whitespace-pre-wrap">{{ $cl->question }}</p>

                                    @if($cl->responded_at && $cl->response)
                                        <div class="mt-2 pt-2 border-t border-purple-200/80 bg-white p-2.5 rounded-lg border border-purple-100">
                                            <div class="flex items-center justify-between text-[10px] text-emerald-800 font-bold mb-1">
                                                <span><i class="fa-solid fa-reply mr-1"></i> Resident Reply</span>
                                                <span class="font-mono text-emerald-600">{{ $cl->responded_at->format('M d, g:i A') }}</span>
                                            </div>
                                            <p class="text-slate-900 whitespace-pre-wrap">{{ $cl->response }}</p>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-500 italic">No clarification requests sent to resident yet.</p>
                    @endif

                    @if(!$readOnly)
                        <button type="button" onclick="openClarifyModal()" class="w-full py-2 px-3 rounded-lg text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 transition-colors flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-paper-plane text-[10px]"></i>
                            <span>Send Clarification Request</span>
                        </button>
                    @endif
                </x-ui.card>
            @else
                <!-- Walk-In / Blotter Source: Phone / In-Person Follow-up Logging -->
                <x-ui.card class="p-5 bg-white border border-slate-200 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-phone text-amber-600"></i>
                            <span>Phone &amp; In-Person Follow-up</span>
                        </h3>
                    </div>

                    <p class="text-xs text-slate-600">
                        Record calls or station visits with the parties. Saved directly into internal notes.
                    </p>

                    @if(!$readOnly)
                        <button type="button" onclick="openFollowupModal()" class="w-full py-2 px-3 rounded-lg text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-300 transition-colors flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-plus text-[10px]"></i>
                            <span>Log Phone / In-Person Contact</span>
                        </button>
                    @endif
                </x-ui.card>
            @endif

            <!-- Internal Notes (Staff-only, Never visible to resident) -->
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-lock text-slate-500"></i>
                        <span>Internal Notes (Staff Only)</span>
                    </h3>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-600">
                        {{ $intake->internalNotes->count() }} Note(s)
                    </span>
                </div>

                <!-- Add Internal Note Form -->
                <form method="POST" action="{{ route('admin.complaints.notes.store', $intake) }}" class="space-y-2">
                    @csrf
                    <input type="hidden" name="note_type" value="internal" />
                    <textarea
                        name="body"
                        rows="2"
                        required
                        minlength="2"
                        placeholder="Add private staff note (only visible to barangay personnel)..."
                        class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white focus:ring-2 focus:ring-blue-500"
                    ></textarea>
                    <div class="flex justify-end">
                        <button type="submit" class="px-3 py-1.5 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg shadow-2xs transition-colors">
                            Save Note
                        </button>
                    </div>
                </form>

                <!-- Notes List -->
                @if($intake->internalNotes->isNotEmpty())
                    <div class="space-y-2.5 pt-2 border-t border-slate-100 max-h-64 overflow-y-auto pr-1">
                        @foreach($intake->internalNotes as $note)
                            <div class="p-3 rounded-lg {{ $note->note_type === 'internal' ? 'bg-slate-50 border border-slate-200' : 'bg-amber-50/70 border border-amber-200' }} text-xs space-y-1.5">
                                <div class="flex items-center justify-between text-[10px] font-semibold text-slate-600">
                                    <span class="flex items-center gap-1 font-bold text-slate-800">
                                        @if($note->note_type === 'phone_followup')
                                            <i class="fa-solid fa-phone text-amber-600"></i> Phone Follow-up
                                        @elseif($note->note_type === 'in_person_followup')
                                            <i class="fa-solid fa-user-group text-amber-600"></i> In-Person Follow-up
                                        @else
                                            <i class="fa-solid fa-note-sticky text-slate-500"></i> Internal Note
                                        @endif
                                        <span>by {{ $note->user?->name ?? 'Staff' }}</span>
                                    </span>
                                    <span class="font-mono text-slate-400">{{ $note->created_at?->format('M d, g:i A') }}</span>
                                </div>

                                @if($note->contacted_person)
                                    <div class="text-[11px] text-slate-600">
                                        <span class="font-semibold">Contacted:</span> {{ $note->contacted_person }}
                                        @if($note->contact_date)
                                            ({{ $note->contact_date->format('M d, Y') }})
                                        @endif
                                    </div>
                                @endif

                                <p class="text-slate-800 leading-relaxed whitespace-pre-wrap">{{ $note->body }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-400 italic">No internal notes added yet.</p>
                @endif
            </x-ui.card>

            <!-- Related Complaints & Cross-Complaints Card -->
            @if(($suggestedLinks && $suggestedLinks->isNotEmpty()) || ($confirmedLinks && $confirmedLinks->isNotEmpty()))
                <x-ui.card class="p-5 bg-white border border-slate-200 space-y-4 text-xs">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                            <i class="fa-solid fa-code-compare text-blue-600"></i>
                            <span>Related Complaints</span>
                        </h3>
                        @if($suggestedLinks->isNotEmpty())
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">
                                {{ $suggestedLinks->count() }} Suggested
                            </span>
                        @endif
                    </div>

                    <!-- Suggested Links -->
                    @if($suggestedLinks->isNotEmpty())
                        <div class="space-y-3">
                            <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">Suggested Relationships</span>
                            @foreach($suggestedLinks as $item)
                                @php
                                    $link = $item['link'];
                                    $target = $item['target'];
                                    $targetCode = $target->complaint_number ?: $target->tracking_code;
                                    $relType = $link->relationship_type;
                                @endphp
                                <div class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl space-y-2">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-1.5 font-bold text-slate-900">
                                            <a href="{{ route('admin.complaints.show', $target) }}" target="_blank" class="text-blue-700 hover:underline">
                                                {{ $targetCode }}
                                            </a>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase
                                                {{ $relType === 'cross_complaint' ? 'bg-purple-100 text-purple-800 border border-purple-200' : '' }}
                                                {{ $relType === 'duplicate' ? 'bg-red-100 text-red-800 border border-red-200' : '' }}
                                                {{ $relType === 'related' ? 'bg-blue-100 text-blue-800 border border-blue-200' : '' }}
                                                {{ $relType === 'recurring' ? 'bg-indigo-100 text-indigo-800 border border-indigo-200' : '' }}
                                                {{ $relType === 'supplemental' ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : '' }}">
                                                {{ str_replace('_', ' ', $relType) }}
                                            </span>
                                        </div>
                                        @if($link->score)
                                            <span class="text-[10px] font-mono text-slate-500">
                                                {{ round($link->score * 100) }}% match
                                            </span>
                                        @endif
                                    </div>

                                    @if(!empty($link->matched_signals))
                                        <div class="text-[11px] text-slate-600 space-y-0.5">
                                            @foreach($link->matched_signals as $sig)
                                                <div class="flex items-center gap-1">
                                                    <i class="fa-solid fa-circle-check text-amber-600 text-[9px]"></i>
                                                    <span>{{ $sig }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="flex items-center flex-wrap gap-1.5 pt-1 border-t border-amber-200/50">
                                        <button type="button" onclick="openCompareModal({{ $target->id }})" class="px-2 py-1 bg-white hover:bg-slate-50 border border-slate-300 rounded text-[11px] font-semibold text-slate-700 cursor-pointer">
                                            <i class="fa-solid fa-arrows-split-up-and-left mr-1"></i> Compare
                                        </button>

                                        @if($relType === 'cross_complaint')
                                            <form action="{{ route('admin.complaints.links.cross-complaint', $intake) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target_id" value="{{ $target->id }}" />
                                                <input type="hidden" name="reason" value="Confirmed reversed party cross-complaint." />
                                                <button type="submit" class="px-2 py-1 bg-purple-600 hover:bg-purple-700 text-white rounded text-[11px] font-bold cursor-pointer">
                                                    Confirm Cross-Complaint
                                                </button>
                                            </form>
                                        @elseif($relType === 'duplicate')
                                            <form action="{{ route('admin.complaints.links.duplicate', $intake) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target_id" value="{{ $target->id }}" />
                                                <input type="hidden" name="reason" value="Confirmed duplicate submission of existing complaint." />
                                                <button type="submit" onclick="return confirm('Link this complaint as a duplicate of {{ $targetCode }}? This will close this intake as duplicate.')" class="px-2 py-1 bg-red-600 hover:bg-red-700 text-white rounded text-[11px] font-bold cursor-pointer">
                                                    Link Duplicate
                                                </button>
                                            </form>
                                        @elseif($relType === 'supplemental')
                                            <form action="{{ route('admin.complaints.links.supplemental', $intake) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target_id" value="{{ $target->id }}" />
                                                <input type="hidden" name="reason" value="Attached as supplemental addendum to primary record." />
                                                <button type="submit" class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[11px] font-bold cursor-pointer">
                                                    Add Supplemental
                                                </button>
                                            </form>
                                        @elseif($relType === 'recurring')
                                            <form action="{{ route('admin.complaints.links.recurring', $intake) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target_id" value="{{ $target->id }}" />
                                                <input type="hidden" name="reason" value="Confirmed recurring incident with prior complaint." />
                                                <button type="submit" class="px-2 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-[11px] font-bold cursor-pointer">
                                                    Mark Recurring
                                                </button>
                                            </form>
                                        @else
                                            <form action="{{ route('admin.complaints.links.related', $intake) }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target_id" value="{{ $target->id }}" />
                                                <input type="hidden" name="reason" value="Confirmed related dispute." />
                                                <button type="submit" class="px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded text-[11px] font-bold cursor-pointer">
                                                    Mark Related
                                                </button>
                                            </form>
                                        @endif

                                        <form action="{{ route('admin.complaints.links.dismiss', [$intake, $link]) }}" method="POST" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="px-2 py-1 text-slate-500 hover:text-slate-700 text-[11px] font-semibold cursor-pointer">
                                                Dismiss
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Confirmed Links -->
                    @if($confirmedLinks->isNotEmpty())
                        <div class="space-y-3 pt-2 {{ $suggestedLinks->isNotEmpty() ? 'border-t border-slate-100' : '' }}">
                            <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">Confirmed Relationships</span>
                            @foreach($confirmedLinks as $item)
                                @php
                                    $link = $item['link'];
                                    $other = $item['other'];
                                    $otherCode = $other->complaint_number ?: $other->tracking_code;
                                    $relType = $link->relationship_type;
                                @endphp
                                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-1.5 font-bold text-slate-900">
                                            <a href="{{ route('admin.complaints.show', $other) }}" class="text-blue-700 hover:underline">
                                                {{ $otherCode }}
                                            </a>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase
                                                {{ $relType === 'cross_complaint' ? 'bg-purple-100 text-purple-800 border border-purple-200' : 'bg-slate-200 text-slate-800' }}">
                                                {{ str_replace('_', ' ', $relType) }}
                                            </span>
                                        </div>
                                        <form action="{{ route('admin.complaints.links.unlink', [$intake, $link]) }}" method="POST" class="inline" onsubmit="return confirm('Unlink relationship with {{ $otherCode }}?')">
                                            @csrf
                                            <button type="submit" class="text-[11px] text-red-600 hover:text-red-800 font-semibold cursor-pointer">
                                                Unlink
                                            </button>
                                        </form>
                                    </div>
                                    <div class="text-[11px] text-slate-500 flex items-center justify-between">
                                        <span>By: {{ $link->decidedBy?->name ?? 'Staff' }}</span>
                                        <span>{{ $link->decided_at?->format('M d, Y') }}</span>
                                    </div>
                                    @if($link->reason)
                                        <p class="text-[11px] text-slate-600 italic">{{ $link->reason }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            @endif

            <!-- Related Records Panel -->
            @php
                $hasBlotter = !empty($intake->blotter_id) || !empty($intake->blotter);
                $hasReport = !empty($intake->source_report_id) || !empty($intake->sourceReport);
                $hasCase = !empty($intake->case_id) || !empty($intake->case);
            @endphp
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-3 text-xs">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i class="fa-solid fa-diagram-project text-blue-600"></i>
                    <span>Related Records</span>
                </h3>

                @if(!$hasBlotter && !$hasReport && !$hasCase)
                    <p class="text-slate-500 italic text-[11px]">Direct complaint intake. No linked blotter or concern records.</p>
                @else
                    <div class="space-y-2">
                        @if($hasCase && ($caseRecord = $intake->case))
                            <div class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 space-y-1">
                                <span class="block text-[10px] font-bold uppercase text-emerald-900">Barangay Case</span>
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-bold text-emerald-800">{{ $caseRecord->case_number ?: '[For Docketing]' }}</span>
                                    <a href="{{ route('admin.cases.show', $caseRecord) }}" class="text-[11px] font-bold text-emerald-700 hover:underline">View Case →</a>
                                </div>
                                <span class="block text-[11px] text-slate-600">{{ \App\Support\CaseStatus::label($caseRecord->status) }}</span>
                            </div>
                        @endif

                        @if($hasBlotter && ($blotterRecord = $intake->blotter))
                            <div class="p-2.5 rounded-lg bg-blue-50 border border-blue-200 space-y-1">
                                <span class="block text-[10px] font-bold uppercase text-blue-900">Incident Blotter</span>
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-bold text-blue-800">{{ $blotterRecord->blotter_number }}</span>
                                    <a href="{{ route('admin.blotter.show', $blotterRecord) }}" class="text-[11px] font-bold text-blue-700 hover:underline">View Blotter →</a>
                                </div>
                                <span class="block text-[11px] text-slate-600">{{ ucfirst($blotterRecord->status) }}</span>
                            </div>
                        @endif

                        @if($hasReport && ($reportRecord = $intake->sourceReport))
                            <div class="p-2.5 rounded-lg bg-purple-50 border border-purple-200 space-y-1">
                                <span class="block text-[10px] font-bold uppercase text-purple-900">Originating Concern</span>
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-bold text-purple-800">{{ $reportRecord->tracking_code }}</span>
                                    <a href="{{ route('admin.reports.show', $reportRecord) }}" class="text-[11px] font-bold text-purple-700 hover:underline">View Concern →</a>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </x-ui.card>

            <!-- Complaint Timeline & History -->
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-3 text-xs">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-slate-500"></i>
                    <span>Timeline &amp; Audit Trail</span>
                </h3>

                <div class="space-y-3">
                    <div class="flex items-start gap-2 text-[11px]">
                        <span class="w-5 h-5 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center shrink-0 mt-0.5 font-bold text-[10px]">
                            <i class="fa-solid fa-file-circle-plus"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="font-bold text-slate-800">Intake Submitted</span>
                            <span class="text-slate-500 block text-[10px]">{{ $intake->submitted_at?->format('M d, Y g:i A') }}</span>
                        </div>
                    </div>

                    @foreach($timelineEntries as $entry)
                        <div class="flex items-start gap-2 text-[11px] border-t border-slate-100 pt-2">
                            <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center shrink-0 mt-0.5 text-[10px]">
                                <i class="fa-solid fa-pen"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-slate-800">{{ ucfirst(str_replace(['complaint_intake.', '_'], ['', ' '], $entry->action)) }}</span>
                                <span class="text-slate-500 block text-[10px]">{{ $entry->user?->name ?? 'System' }} • {{ $entry->created_at?->format('M d, Y g:i A') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

        </div>

    </div>

    <!-- Clarification Modal -->
    <div id="clarifyModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-circle-question text-purple-600"></i>
                    <span>Ask Resident for More Information</span>
                </h3>
                <button type="button" onclick="closeClarifyModal()" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <form action="{{ route('admin.complaints.clarify', $intake) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="clarification_notes" class="block text-xs font-bold text-slate-700 mb-1">
                        Question / Information Needed <span class="text-red-500">*</span>
                    </label>
                    <textarea name="clarification_notes" id="clarification_notes" rows="4" required minlength="5" placeholder="Specify what facts, documents, or respondent details are needed..." class="w-full text-xs border border-slate-300 rounded-lg p-2.5 focus:ring-2 focus:ring-purple-500"></textarea>
                    <p class="text-[11px] text-slate-400 mt-1">This sets status to 'Waiting for resident reply' and displays your question on the resident tracking portal.</p>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeClarifyModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-lg shadow-xs">
                        Send to Resident
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Log Phone / In-Person Follow-up Modal -->
    <div id="followupModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-phone text-amber-600"></i>
                    <span>Log Phone or In-Person Follow-up</span>
                </h3>
                <button type="button" onclick="closeFollowupModal()" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <form action="{{ route('admin.complaints.notes.store', $intake) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="followup_type" class="block text-xs font-bold text-slate-700 mb-1">Contact Method <span class="text-red-500">*</span></label>
                    <select name="note_type" id="followup_type" required class="w-full text-xs border border-slate-300 rounded-lg p-2.5 bg-white">
                        <option value="phone_followup">Phone Call</option>
                        <option value="in_person_followup">In-Person Office Visit / Tanod Interview</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="contacted_person" class="block text-xs font-bold text-slate-700 mb-1">Person Contacted</label>
                        <input type="text" name="contacted_person" id="contacted_person" placeholder="e.g. Complainant / Respondent" class="w-full text-xs border border-slate-300 rounded-lg p-2.5 bg-white" />
                    </div>
                    <div>
                        <label for="contact_date" class="block text-xs font-bold text-slate-700 mb-1">Contact Date</label>
                        <input type="date" name="contact_date" id="contact_date" value="{{ date('Y-m-d') }}" class="w-full text-xs border border-slate-300 rounded-lg p-2.5 bg-white" />
                    </div>
                </div>
                <div>
                    <label for="followup_body" class="block text-xs font-bold text-slate-700 mb-1">Details &amp; Outcome <span class="text-red-500">*</span></label>
                    <textarea name="body" id="followup_body" rows="4" required minlength="2" placeholder="Record statement, agreement, or information obtained..." class="w-full text-xs border border-slate-300 rounded-lg p-2.5 focus:ring-2 focus:ring-amber-500"></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeFollowupModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-lg shadow-xs">
                        Save to Internal Notes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Shared Referral Modal Component (Replaces legacy duplicated referModal) -->
    <x-shared-referral-modal
        :record="$intake"
        :action-url="route('admin.complaints.refer', $intake)"
        :agency-options="$agencyOptions"
        modal-id="sharedReferralModal"
    />

    <!-- Counterclaim Prompt Modal (When confirmed cross-complaint has a case) -->
    @if(!empty($crossComplaint) && !empty($crossComplaintCase))
        <div id="counterclaimModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-scale-balanced text-purple-600"></i>
                        <span>Add Counterclaim to Case {{ $crossComplaintCase->case_number ?: '#'.$crossComplaintCase->id }}</span>
                    </h3>
                    <button type="button" onclick="closeCounterclaimModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.complaints.move-to-case', $intake) }}" class="space-y-4 text-xs font-sans">
                    @csrf
                    <input type="hidden" name="cross_action" value="add_as_counterclaim" />
                    <input type="hidden" name="counterclaim_case_id" value="{{ $crossComplaintCase->id }}" />

                    <div class="p-3 bg-purple-50 rounded-xl border border-purple-200 text-purple-900 space-y-1">
                        <div class="font-bold">Consolidated KP Mediation Rule:</div>
                        <p class="text-[11px] text-purple-800 leading-relaxed">
                            This complaint will be attached as a counterclaim to Case {{ $crossComplaintCase->case_number ?: '#'.$crossComplaintCase->id }}. Both parties' claims and relief requests are mediated together before the same conciliator/Pangkat.
                        </p>
                    </div>

                    <!-- KP Eligibility Check for Counterclaim -->
                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-2.5">
                        <span class="block font-bold text-slate-900">KP Counterclaim Eligibility Check:</span>
                        <label class="flex items-start gap-2 cursor-pointer">
                            <input type="checkbox" name="kp_eligible" value="1" checked id="kp_eligible_check" onchange="toggleKpEligibility(this)" class="rounded text-purple-600 mt-0.5" />
                            <div>
                                <span class="font-bold text-slate-800">Counterclaim passes Katarungang Pambarangay criteria</span>
                                <span class="block text-[11px] text-slate-500">Subject to barangay authority, parties within territorial jurisdiction, non-exempt.</span>
                            </div>
                        </label>

                        <div id="kp_ineligible_wrap" class="hidden pt-2 border-t border-slate-200 space-y-2">
                            <label class="block font-bold text-red-700">Reason for KP Ineligibility <span class="text-red-500">*</span></label>
                            <textarea name="kp_ineligibility_reason" rows="2" placeholder="Explain why the counterclaim cannot be mediated under KP..." class="w-full text-xs border border-red-300 rounded-lg p-2 bg-white"></textarea>
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-slate-700">
                                <input type="checkbox" name="issue_bar_certificate" value="1" checked class="rounded text-red-600" />
                                <span>Issue "Certificate to Bar Counterclaim" immediately</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" onclick="closeCounterclaimModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-lg shadow-xs cursor-pointer flex items-center gap-1.5">
                            <i class="fa-solid fa-plus-circle"></i>
                            <span>Confirm &amp; Add Counterclaim</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Side-by-Side Compare Modal(s) for Suggested Candidates -->
    @if(!empty($suggestedLinks))
        @foreach($suggestedLinks as $item)
            @php
                $target = $item['target'];
                $targetCode = $target->complaint_number ?: $target->tracking_code;
                $intakeCode = $intake->complaint_number ?: $intake->tracking_code;
            @endphp
            <div id="compareModal_{{ $target->id }}" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
                <div class="bg-white rounded-2xl max-w-4xl w-full p-6 shadow-2xl border border-slate-200 max-h-[90vh] overflow-y-auto space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-arrows-split-up-and-left text-blue-600"></i>
                            <span>Side-by-Side Comparison: {{ $intakeCode }} vs. {{ $targetCode }}</span>
                        </h3>
                        <button type="button" onclick="closeCompareModal({{ $target->id }})" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                            <i class="fa-solid fa-xmark text-lg"></i>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs font-sans">
                        <!-- Current Intake -->
                        <div class="p-4 bg-blue-50/50 border border-blue-200 rounded-xl space-y-3">
                            <div class="flex items-center justify-between border-b border-blue-200/60 pb-1.5">
                                <span class="font-bold text-blue-900 text-sm">{{ $intakeCode }} (Current)</span>
                                <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-bold uppercase">{{ $intake->status }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Complainant:</span>
                                <span class="font-bold text-slate-900">{{ $intake->complainant_name }}</span>
                                <span class="block text-[11px] text-slate-500">{{ $intake->complainant_address }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Respondent:</span>
                                <span class="font-bold text-slate-900">{{ $intake->respondent_name }}</span>
                                <span class="block text-[11px] text-slate-500">{{ $intake->respondent_address }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Incident Details:</span>
                                <span class="text-slate-700">{{ $intake->when_happened?->format('M d, Y g:i A') ?? 'Not specified' }} &bull; {{ $intake->where_happened ?? 'Calarian' }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Narrative:</span>
                                <p class="p-2.5 bg-white rounded-lg border border-blue-100 text-slate-800 text-[11px] leading-relaxed max-h-36 overflow-y-auto whitespace-pre-wrap">{{ $intake->what_happened ?: $intake->incident_narrative }}</p>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Relief Requested:</span>
                                <p class="p-2 bg-white rounded-lg border border-blue-100 text-slate-800 text-[11px] leading-relaxed">{{ $intake->relief_requested ?: $intake->rights_and_relief ?: 'None specified' }}</p>
                            </div>
                        </div>

                        <!-- Target Candidate -->
                        <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-3">
                            <div class="flex items-center justify-between border-b border-slate-200 pb-1.5">
                                <span class="font-bold text-slate-900 text-sm">{{ $targetCode }} (Candidate)</span>
                                <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-800 text-[10px] font-bold uppercase">{{ $target->status }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Complainant:</span>
                                <span class="font-bold text-slate-900">{{ $target->complainant_name }}</span>
                                <span class="block text-[11px] text-slate-500">{{ $target->complainant_address }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Respondent:</span>
                                <span class="font-bold text-slate-900">{{ $target->respondent_name }}</span>
                                <span class="block text-[11px] text-slate-500">{{ $target->respondent_address }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase">Incident Details:</span>
                                <span class="text-slate-700">{{ $target->when_happened?->format('M d, Y g:i A') ?? 'Not specified' }} &bull; {{ $target->where_happened ?? 'Calarian' }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Narrative:</span>
                                <p class="p-2.5 bg-white rounded-lg border border-slate-200 text-slate-800 text-[11px] leading-relaxed max-h-36 overflow-y-auto whitespace-pre-wrap">{{ $target->what_happened ?: $target->incident_narrative }}</p>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Relief Requested:</span>
                                <p class="p-2 bg-white rounded-lg border border-slate-200 text-slate-800 text-[11px] leading-relaxed">{{ $target->relief_requested ?: $target->rights_and_relief ?: 'None specified' }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" onclick="closeCompareModal({{ $target->id }})" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 cursor-pointer">
                            Close Comparison
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    @endif

    <!-- Reject Intake Modal -->
    <div id="rejectModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-ban text-red-600"></i>
                    <span>Reject Complaint Intake</span>
                </h3>
                <button type="button" onclick="closeRejectIntakeModal()" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <form action="{{ route('admin.complaints.reject', $intake) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="outcome_reason" class="block text-xs font-bold text-slate-700 mb-1">Reason for Rejection <span class="text-red-600">*</span></label>
                    <select name="outcome_reason" id="outcome_reason" required class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white">
                        <option value="">-- Select Reason --</option>
                        <option value="Duplicate intake of existing complaint or case">Duplicate intake of existing complaint or case</option>
                        <option value="Not proceeding: Non-resident / Lack of territorial jurisdiction">Not proceeding: Non-resident / Lack of territorial jurisdiction</option>
                        <option value="Not proceeding: Exempt matter / VAWC / Child Protection">Not proceeding: Exempt matter / VAWC / Child Protection</option>
                        <option value="Not proceeding: Criminal offense beyond Lupon jurisdiction">Not proceeding: Criminal offense beyond Lupon jurisdiction</option>
                        <option value="Not proceeding: Incomplete or unverifiable information">Not proceeding: Incomplete or unverifiable information</option>
                        <option value="Not proceeding: Resolved informally by parties">Not proceeding: Resolved informally by parties</option>
                        <option value="Not proceeding: Withdrawn by complainant">Not proceeding: Withdrawn by complainant</option>
                    </select>
                </div>
                <div>
                    <label for="explanation_note" class="block text-xs font-bold text-slate-700 mb-1">Detailed Explanation <span class="text-red-600">*</span></label>
                    <textarea name="explanation_note" id="explanation_note" rows="3" required minlength="5" placeholder="Explain why this intake is rejected or closed..." class="w-full text-xs rounded-lg border border-slate-300 p-2.5 bg-white"></textarea>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeRejectIntakeModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-xs">
                        Confirm Rejection
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- Helper JavaScript for Modals & AI comparison -->
<script>
    const aiNarrativeText = @json($aiNarrative);
    const residentNarrativeText = @json($intake->incident_narrative ?? $intake->what_happened);
    const aiReliefText = @json($aiRelief);
    const residentReliefText = @json($intake->rights_and_relief ?? $intake->relief_requested);

    function setNarrativeValue(mode) {
        const textarea = document.getElementById('what_happened');
        if (!textarea) return;
        if (mode === 'ai' && aiNarrativeText) {
            textarea.value = aiNarrativeText;
        } else if (mode === 'resident' && residentNarrativeText) {
            textarea.value = residentNarrativeText;
        } else if (mode === 'both' && aiNarrativeText && residentNarrativeText) {
            textarea.value = residentNarrativeText + "\n\n[AI Extracted Circumstances]:\n" + aiNarrativeText;
        }
    }

    function setReliefValue(mode) {
        const textarea = document.getElementById('relief_requested');
        if (!textarea) return;
        if (mode === 'ai' && aiReliefText) {
            textarea.value = aiReliefText;
        } else if (mode === 'resident' && residentReliefText) {
            textarea.value = residentReliefText;
        }
    }

    function openClarifyModal() {
        document.getElementById('clarifyModal')?.classList.remove('hidden');
    }
    function closeClarifyModal() {
        document.getElementById('clarifyModal')?.classList.add('hidden');
    }

    function openFollowupModal() {
        document.getElementById('followupModal')?.classList.remove('hidden');
    }
    function closeFollowupModal() {
        document.getElementById('followupModal')?.classList.add('hidden');
    }

    function openReferModal() {
        document.getElementById('sharedReferralModal')?.classList.remove('hidden');
    }
    function closeReferModal() {
        document.getElementById('sharedReferralModal')?.classList.add('hidden');
    }

    function openCompareModal(id) {
        document.getElementById('compareModal_' + id)?.classList.remove('hidden');
    }
    function closeCompareModal(id) {
        document.getElementById('compareModal_' + id)?.classList.add('hidden');
    }

    function openCounterclaimModal() {
        document.getElementById('counterclaimModal')?.classList.remove('hidden');
    }
    function closeCounterclaimModal() {
        document.getElementById('counterclaimModal')?.classList.add('hidden');
    }
    function toggleKpEligibility(checkbox) {
        const wrap = document.getElementById('kp_ineligible_wrap');
        if (!checkbox.checked) {
            wrap?.classList.remove('hidden');
        } else {
            wrap?.classList.add('hidden');
        }
    }

    function openRejectIntakeModal() {
        document.getElementById('rejectModal')?.classList.remove('hidden');
    }
    function closeRejectIntakeModal() {
        document.getElementById('rejectModal')?.classList.add('hidden');
    }
</script>
@endsection
