@php
  $aiResult = $report->aiResult;
  $aiReady = $report->ai_status === 'done' && $aiResult !== null && $aiResult->error === null;
  $aiNotStarted = $report->ai_status === 'pending';
  $aiPending = $report->ai_status === 'processing';
  $aiUnavailable = ! $aiReady && ! $aiPending;
  $confidence = $aiReady && $aiResult->confidence !== null ? (float) $aiResult->confidence : null;
  $highConfidenceThreshold = max(0.6, min(1, $aiConfidenceThreshold));
  $lowConfidenceThreshold = max(0, min($highConfidenceThreshold, $aiConfidenceLowThreshold));
  $lowConfidence = $confidence !== null && $confidence < $lowConfidenceThreshold;
  $suggestedCategory = $aiReady
      ? $categories->firstWhere('slug', $aiResult->suggested_category)
      : null;
  $aiCategoryId = $suggestedCategory?->id;
  $aiCategoryLabel = $suggestedCategory?->name
      ?? ($aiReady && $aiResult->suggested_category === 'unclassified' ? 'Unclassified' : null);
  $aiCategoryPresent = $aiReady && filled($aiResult->suggested_category);
  $aiUrgency = $aiReady ? $aiResult->suggested_urgency : null;
  $aiDescription = $aiReady ? $aiResult->summary : null;
  $aiUrgencyPresent = $aiUrgency !== null && $aiUrgency !== '';
  $aiDescriptionPresent = $aiDescription !== null && trim($aiDescription) !== '';
  $alreadyReviewed = $report->reviewed_at !== null;
  $voiceAudio = $report->audio;
  $voiceProvenance = is_array($voiceAudio?->provenance) ? $voiceAudio->provenance : [];
  $residentCategory = $report->residentCategory ?? (! $alreadyReviewed ? $report->category : null);
  $residentPurok = $report->residentPurok ?? (! $alreadyReviewed ? $report->purok : null);
  $residentLandmark = $report->resident_landmark ?? (! $alreadyReviewed ? $report->landmark : null);
  $residentCategoryId = $residentCategory?->id;
  $residentDescription = $report->description;
  $answers = is_array($report->answers) ? $report->answers : [];
  $questionSchema = $residentCategory?->question_schema ?? [];
  $finalCategoryId = old('category_id', $report->category_id);
  $finalUrgency = old('urgency', $report->urgency);
  $finalDescription = old('staff_description', $report->effectiveDescription());
  $finalPurokId = old('purok_id', $report->purok_id);
  $finalLandmark = old('landmark', $report->landmark);
  $categoryFinalState = $alreadyReviewed
      ? ((string) $report->category_id === (string) $aiCategoryId && $aiCategoryPresent ? 'Accepted' : ($aiReady ? 'Edited' : 'Resident'))
      : ($aiCategoryPresent ? 'AI suggested' : 'Resident');
  $urgencyFinalState = $alreadyReviewed
      ? ($aiUrgencyPresent && $report->urgency === $aiUrgency ? 'Accepted' : ($aiReady ? 'Edited' : 'Resident'))
      : ($aiUrgencyPresent ? 'AI suggested' : 'Resident');
  $descriptionFinalState = match ($report->description_provenance) {
      'ai' => 'Accepted',
      'original' => 'Resident',
      'staff_edited' => 'Edited',
      default => $alreadyReviewed
          ? ($aiDescriptionPresent && $report->staff_description === $aiDescription ? 'Accepted' : ($aiReady ? 'Edited' : 'Resident'))
          : ($aiDescriptionPresent ? 'AI suggested' : 'Resident'),
  };
  $aiConfigured = filled(config('services.gemini.key'));
  $aiFailed = $report->ai_status === 'failed';
  $categoryReviewRequired = true;
  $urgencyReviewRequired = true;
  $descriptionReviewRequired = true;
  $requiredFieldsCount = 3;
  $descriptionReviewed = $alreadyReviewed || $report->description_provenance !== null || ! $aiDescriptionPresent || $descriptionFinalState === 'Accepted' || $descriptionFinalState === 'Edited';
  $reviewedInitialCount = ($finalCategoryId ? 1 : 0) + ($finalUrgency ? 1 : 0) + ($descriptionReviewed ? 1 : 0);
  $selectedCategoryId = (int) $finalCategoryId;
  $routingDecision = $routingDecisions[$selectedCategoryId] ?? null;
  $candidateOfficeDefault = $alreadyReviewed
      ? ($report->office_id ?? $routingDecision['office_id'] ?? '')
      : ($routingDecision['office_id'] ?? $report->office_id ?? '');
  $selectedInternalOffice = $offices->firstWhere('id', (int) $candidateOfficeDefault);
  $officeDefault = old('office_id', $selectedInternalOffice ? $selectedInternalOffice->id : '');
  $assignedDefault = old('assigned_to', $report->assigned_to ?? $selectedInternalOffice?->default_assignee_id ?? '');
  $defaultMessage = old('review_note', '');
  $isOverdue = $report->due_at !== null
      && $report->due_at->isPast()
      && ! in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true);
  $hasEmergencyFlag = $report->is_emergency
      || $report->status === 'emergency_flagged'
      || ($aiReady && (bool) $aiResult->emergency_flag && ! $emergencyFlagReviewed);
  $emergencyActionOnly = $hasEmergencyFlag;
  $canResolveEmergency = ! in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true);
  $actionableDuplicates = ($actionableDuplicateSuggestions ?? $report->duplicateSuggestions)
      ->filter(fn ($suggestion) => $suggestion->decision === 'pending'
          && $suggestion->candidate !== null
          && $suggestion->candidate->status !== 'merged')
      ->sortByDesc('score')
      ->values();
  $pendingDuplicate = $actionableDuplicates->first();
  $canMergeDuplicate = ! $report->is_emergency
      && $report->status !== 'emergency_flagged'
      && in_array($report->status, ['submitted', 'under_review', 'reopened', 'returned_to_staff'], true);
  $hasPhotoMismatch = ! $hasEmergencyFlag
      && ! $photoMismatchReviewed
      && ($report->photo_mismatch || ($aiReady && (bool) $aiResult->photo_mismatch));
  $defaultWorkspaceStep = $report->reviewWorkspaceStep();
  $isAfterRoute = $defaultWorkspaceStep === 3;
  $isRouteable = !$isAfterRoute && in_array($report->status, ['submitted', 'under_review', 'reopened', 'needs_info', 'returned_to_staff'], true)
      && !$emergencyActionOnly;
  $isCompleted = in_array($report->status, [...\App\Models\Report::CLOSED_STATUSES, 'closed'], true);
  $priorityLabel = $report->urgency ?: 'not set';
  $googleMapsUrl = $report->lat !== null && $report->lng !== null
      ? 'https://www.google.com/maps/search/?api=1&query='.$report->lat.','.$report->lng
      : null;
  $isVoiceOrPhone = $report->source === \App\Models\Report::SOURCE_VOICE || $report->source === \App\Models\Report::SOURCE_PHONE_LOG || $report->audio;
  $hasInfoRequests = $report->infoRequests->isNotEmpty();
  $hasResidentReply = $report->infoRequests->whereNotNull('responded_at')->isNotEmpty();
  $unreadReplies = $infoThreadSummary['unread'] ?? 0;
  $canOpenInfoChat = $report->canOpenInfoChat();
  $canTakeNoAction = $report->canTakeNoAction();
@endphp

<style>
  .rw-fade-in {
    animation: rwFadeSlideIn 0.22s ease-out;
  }
  @keyframes rwFadeSlideIn {
    from { opacity: 0; transform: translateY(6px); }
    to { opacity: 1; transform: translateY(0); }
  }
  @keyframes rwShakeX {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
  }
  .rw-shake {
    animation: rwShakeX 0.25s ease-in-out 2;
  }
  .rw-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .rw-clamp.is-expanded {
    display: block;
    -webkit-line-clamp: unset;
  }
  .review-activity-list {
    margin: 0;
    padding: 0;
    list-style: none;
    max-height: 420px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }
  @media (prefers-reduced-motion: reduce) {
    .rw-fade-in, .rw-shake { animation: none !important; }
  }
</style>

<div class="review-workflow space-y-4" data-review-workflow
     data-is-after-route="{{ $isAfterRoute ? 'true' : 'false' }}"
     data-has-unverified-audio="{{ $report->hasUnverifiedAudio() ? 'true' : 'false' }}"
     data-ai-state="{{ $aiReady ? 'ready' : ($aiPending ? 'pending' : 'unavailable') }}"
     data-ai-poll-url="{{ route('admin.reports.review-ai', $report) }}"
     data-description-save-url="{{ route('admin.reports.review-description', $report) }}"
     data-confidence-high="{{ $highConfidenceThreshold }}"
     data-confidence-low="{{ $lowConfidenceThreshold }}"
     data-default-step="{{ $defaultWorkspaceStep }}">

    @if($errors->any())
    <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-semibold text-rose-900">{{ $errors->first() }}</div>
  @endif

  @include('admin.reports.partials.review.review-header')
  @include('admin.reports.partials.review.review-referral-banner')

  {{-- Linked Concern Alert Banner --}}
  @if($isLinked && $primaryConcern)
    <div class="rounded-2xl border-2 border-indigo-200 bg-indigo-50/90 p-4 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold text-lg shadow-sm shrink-0">
          <i class="fa-solid fa-link" aria-hidden="true"></i>
        </div>
        <div>
          <div class="flex items-center gap-2 flex-wrap">
            <span class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700 bg-indigo-100 px-2 py-0.5 rounded-full">Linked Child Concern</span>
            <span class="text-xs text-slate-600">This report is linked to primary concern</span>
            <a href="{{ route('admin.reports.show', $primaryConcern) }}" class="font-mono text-sm font-black text-indigo-800 hover:text-indigo-950 underline decoration-2">
              {{ $primaryConcern->tracking_code }}
            </a>
            <x-status-badge :status="$primaryConcern->status" class="text-[10px]" />
          </div>
          <p class="text-xs text-indigo-900/80 mt-0.5 m-0">
            Routing, committee assignment, and resolution take place on the primary concern. Resident tracking mirrors the primary status automatically.
          </p>
        </div>
      </div>
      <div class="flex items-center gap-2 self-end sm:self-center shrink-0">
        @if(auth()->user()?->isStaff())
          <button type="button" class="rounded-lg border border-indigo-300 bg-white hover:bg-indigo-50 text-indigo-700 text-xs font-bold px-3 py-1.5 transition shadow-sm" data-open-dialog="promote-primary-modal">
            <i class="fa-solid fa-arrow-up-right-from-square mr-1" aria-hidden="true"></i> Promote to Primary
          </button>
          <button type="button" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3 py-1.5 transition shadow-sm" data-open-dialog="unmerge-modal">
            <i class="fa-solid fa-link-slash mr-1 text-slate-500" aria-hidden="true"></i> Unlink
          </button>
        @endif
        <a href="{{ route('admin.reports.show', $primaryConcern) }}" class="rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-3 py-1.5 transition shadow-sm">
          Open Primary <i class="fa-solid fa-arrow-right ml-1" aria-hidden="true"></i>
        </a>
      </div>
    </div>
  @endif

  {{-- 2. Main 2-Column Split Workspace --}}
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    {{-- =============================================================== --}}
    {{-- LEFT COLUMN: STICKY REFERENCE DOSSIER                           --}}
    {{-- =============================================================== --}}
    <aside class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-20 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
      {{-- Dossier Tab Bar (4 Tabs) --}}
      <div class="grid grid-cols-4 border-b border-slate-200 bg-slate-50/70 text-xs font-bold" role="tablist" aria-label="Reference Dossier Tabs">
        <button type="button" class="py-3 px-2 border-b-2 border-blue-600 text-blue-700 bg-white flex items-center justify-center gap-1 transition"
                data-dossier-tab="evidence" role="tab" aria-selected="true" title="Evidence">
          <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
          <span class="truncate">Evidence</span>
        </button>
        <button type="button" class="py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1 transition"
                data-dossier-tab="coordination" role="tab" aria-selected="false" title="Internal Coordination">
          <i class="fa-solid fa-comments text-amber-600" aria-hidden="true"></i>
          <span class="truncate">Coord</span>
          @if(isset($thread) && ($thread['unread'] ?? 0) > 0)
            <span class="rounded-full bg-amber-500 text-white px-1.5 py-0.2 text-[10px] font-bold">{{ $thread['unread'] }}</span>
          @endif
        </button>
        <button type="button" class="py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1 transition"
                data-dossier-tab="timeline" role="tab" aria-selected="false" title="Timeline">
          <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
          <span class="truncate">Timeline</span>
          @if(count($activityEntries) > 0)
            <span class="rounded-full bg-blue-100 text-blue-700 px-1.5 py-0.2 text-[10px] font-bold">{{ count($activityEntries) }}</span>
          @endif
        </button>
        <button type="button" class="py-3 px-2 border-b-2 border-transparent text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1 transition"
                data-dossier-tab="duplicates" role="tab" aria-selected="false" title="Duplicates">
          <i class="fa-solid fa-copy" aria-hidden="true"></i>
          <span class="truncate">Duplicates</span>
          @if($linkedReports->isNotEmpty())
            <span class="rounded-full px-1.5 py-0.2 text-[10px] font-bold bg-indigo-100 text-indigo-800">+{{ $linkedReports->count() }}</span>
          @elseif($actionableDuplicates->isNotEmpty() && $report->status !== 'merged')
            <span class="rounded-full px-1.5 py-0.2 text-[10px] font-bold bg-amber-100 text-amber-800">{{ $actionableDuplicates->count() }}</span>
          @endif
        </button>
      </div>

      {{-- TAB 1: EVIDENCE --}}
      <div class="dossier-panel rw-fade-in p-4 space-y-4" data-dossier-panel="evidence">
        @include('admin.reports.partials.review.review-reporter')
        @include('admin.reports.partials.review.review-overview')
        @include('admin.reports.partials.review.review-location')
      </div>

      {{-- TAB 2: INTERNAL COORDINATION THREAD --}}
      <div class="dossier-panel rw-fade-in p-4 space-y-4 hidden" data-dossier-panel="coordination">
        <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 text-xs text-amber-900">
          <div class="flex items-center gap-1.5 font-bold mb-1">
            <i class="fa-solid fa-lock text-amber-600"></i>
            <span>Internal Committee Coordination</span>
          </div>
          <p class="text-[11px] text-amber-800 leading-relaxed">
            Private backchannel between intake officers and the assigned committee member. <strong>Never visible to the resident reporter.</strong>
          </p>
        </div>
        @include('assignments.thread', ['staffThread' => true, 'thread' => $thread])
      </div>

      {{-- TAB 3: TIMELINE & NOTES --}}
      @include('admin.reports.partials.review.review-timeline')

      {{-- TAB 4: DUPLICATES --}}
      @include('admin.reports.partials.review.review-duplicates')
    </aside>

    {{-- =============================================================== --}}
    {{-- RIGHT COLUMN: GUIDED 3-STEP PROGRESSIVE ACTION WORKSPACE        --}}
    {{-- =============================================================== --}}
    <section class="lg:col-span-7 xl:col-span-8 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
      {{-- Interactive 3-Step Progress Header --}}
      <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70">
        <div class="flex items-center justify-between max-w-2xl mx-auto">
          <button type="button" class="rw-stepper-btn flex items-center gap-2 focus:outline-none group" data-workspace-step="1">
            <span class="rw-step-dot w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold transition-all duration-200">1</span>
            <span class="text-left leading-tight">
              <span class="block text-xs sm:text-sm font-bold text-slate-900">Review &amp; Triage</span>
              <span class="hidden sm:block text-[10px] text-slate-500">Verify category, urgency &amp; details</span>
            </span>
          </button>

          <div class="flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 rounded-full overflow-hidden">
            <div id="rw-connector-1" class="h-full bg-blue-600 transition-all duration-300" style="width:0%"></div>
          </div>

          <button type="button" class="rw-stepper-btn flex items-center gap-2 focus:outline-none group" data-workspace-step="2" @disabled($defaultWorkspaceStep < 2)>
            <span class="rw-step-dot w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold transition-all duration-200">2</span>
            <span class="text-left leading-tight">
              <span class="block text-xs sm:text-sm font-bold text-slate-600">Route &amp; Assign</span>
              <span class="hidden sm:block text-[10px] text-slate-500">Choose committee or external agency</span>
            </span>
          </button>

          <div class="flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 rounded-full overflow-hidden">
            <div id="rw-connector-2" class="h-full bg-blue-600 transition-all duration-300" style="width:0%"></div>
          </div>

          <button type="button" class="rw-stepper-btn flex items-center gap-2 focus:outline-none group" data-workspace-step="3" @disabled($defaultWorkspaceStep < 3)>
            <span class="rw-step-dot w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold transition-all duration-200">3</span>
            <span class="text-left leading-tight">
              <span class="block text-xs sm:text-sm font-bold text-slate-600">Work &amp; Resolve</span>
              <span class="hidden sm:block text-[10px] text-slate-500">Monitor progress &amp; verify resolution</span>
            </span>
          </button>
        </div>
      </div>

      @if($errors->reviewInfo->any())
        <p class="px-5 pt-3 text-sm text-red-700" role="alert">Review info was not saved. Open Review &amp; Triage to correct the fields.</p>
      @endif

      @if($isLinked && $primaryConcern)
        <div class="p-8 text-center space-y-4">
          <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-indigo-100 text-indigo-700 text-2xl font-bold shadow-sm">
            <i class="fa-solid fa-lock" aria-hidden="true"></i>
          </div>
          <div class="max-w-md mx-auto space-y-2">
            <h3 class="text-base font-bold text-slate-900">Workflow Managed on Primary Concern</h3>
            <p class="text-xs text-slate-600 leading-relaxed">
              This report is linked to primary concern <strong class="font-mono text-indigo-700">{{ $primaryConcern->tracking_code }}</strong>. Review triage, committee assignment, and resolution take place on the primary concern.
            </p>
            <div class="inline-flex items-center gap-2 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2 text-xs">
              <span class="text-slate-500 font-medium">Primary Status:</span>
              <x-status-badge :status="$primaryConcern->status" class="text-xs" />
              @if($primaryConcern->assignedTo)
                <span class="text-slate-400">·</span>
                <span class="text-slate-700 font-semibold">Assigned: {{ $primaryConcern->assignee?->name ?? 'Committee' }}</span>
              @endif
            </div>
          </div>
          <div class="pt-2 flex flex-wrap items-center justify-center gap-3">
            <a href="{{ route('admin.reports.show', $primaryConcern) }}" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2.5 transition shadow-sm inline-flex items-center gap-2">
              <span>Open Primary Concern ({{ $primaryConcern->tracking_code }})</span>
              <i class="fa-solid fa-arrow-right text-[11px]" aria-hidden="true"></i>
            </a>
            @if(auth()->user()?->isStaff())
              <button type="button" class="rounded-xl border border-indigo-300 bg-white hover:bg-indigo-50 text-indigo-700 text-xs font-bold px-4 py-2.5 transition shadow-sm" data-open-dialog="promote-primary-modal">
                <i class="fa-solid fa-arrow-up-right-from-square mr-1" aria-hidden="true"></i> Promote to Primary
              </button>
              <button type="button" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-4 py-2.5 transition shadow-sm" data-open-dialog="unmerge-modal">
                <i class="fa-solid fa-link-slash mr-1 text-slate-500" aria-hidden="true"></i> Unlink
              </button>
            @endif
          </div>
        </div>
      @elseif($defaultWorkspaceStep === 1)
        <form id="review-form" method="POST" action="{{ route('admin.reports.review', $report) }}">
          @csrf
          @method('PATCH')
          @include('admin.reports.partials.review.review-triage')
        </form>
      @else
        @include('admin.reports.partials.review.review-locked')
        @if(!$isAfterRoute && !$emergencyActionOnly)
          <form id="review-form" method="POST" action="{{ route('admin.reports.review', $report) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="category_id" value="{{ $report->category_id }}">
            <input type="hidden" name="urgency" value="{{ $report->urgency }}">
            <input type="hidden" name="staff_description" value="{{ $report->staff_description ?? $report->description }}">
            <input type="hidden" name="purok_id" value="{{ $report->purok_id }}">
            <input type="hidden" name="landmark" value="{{ $report->landmark }}">
            @include('admin.reports.partials.review.review-dispatch')
          </form>
        @else
          @include('admin.reports.partials.review.review-dispatch')
        @endif
      @endif

      {{-- STEP 3 PANEL: WORK & RESOLVE (only for standalone / primary concerns) --}}
      @if(!$isLinked)
        @include('admin.reports.partials.review.review-resolution')
      @endif
    </section>
  </div>

  {{-- Auxiliary action forms & Modals --}}
  @include('admin.reports.partials.review.review-modals')
</div>

{{-- Scripts --}}
@include('admin.reports.partials.review.review-scripts')
