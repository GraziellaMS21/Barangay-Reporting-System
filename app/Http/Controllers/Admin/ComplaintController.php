<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\CaseClaim;
use App\Models\CaseParty;
use App\Models\CaseStatusLog;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\ConcernInfoRequest;
use App\Models\Party;
use App\Models\Purok;
use App\Models\RecordLink;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Cases\CaseDocketingService;
use App\Services\Cases\PartyMatchingService;
use App\Services\ComplaintAiReview;
use App\Services\ComplaintDuplicateService;
use App\Services\FiscalYearService;
use App\Services\GeminiService;
use App\Services\NumberingService;
use App\Services\RecordLinkService;
use App\Services\SharedReferralService;
use App\Support\CaseStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected NumberingService $numberingService,
        protected GeminiService $gemini,
        protected CaseDocketingService $docketingService,
        protected PartyMatchingService $partyMatchingService,
        protected RecordLinkService $recordLinkService,
        protected ComplaintDuplicateService $duplicateService,
        protected SharedReferralService $sharedReferralService,
        private ComplaintAiReview $aiReview
    ) {}

    /**
     * Display a paginated listing of citizen complaints in the intake queue.
     */
    public function index(Request $request): View
    {
        $status = $request->query('status', 'all');
        $search = trim($request->query('search', ''));
        $source = $request->query('source');

        $query = ComplaintIntake::query()
            ->with(['case', 'reviewer', 'encoder', 'purok', 'sourceReport'])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($source, fn ($q) => $q->where('source', $source))
            ->when($search, function ($q, $term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('complainant_name', 'like', "%{$term}%")
                        ->orWhere('respondent_name', 'like', "%{$term}%")
                        ->orWhere('what_happened', 'like', "%{$term}%")
                        ->orWhere('where_happened', 'like', "%{$term}%")
                        ->orWhere('incident_narrative', 'like', "%{$term}%")
                        ->orWhere('tracking_code', 'like', "%{$term}%")
                        ->orWhere('complaint_number', 'like', "%{$term}%");
                });
            })
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('submitted_at', 'desc')
            ->orderBy('id', 'desc');

        $complaints = $query->paginate(20)->withQueryString();

        // Metrics
        $pendingCount = ComplaintIntake::where('status', 'pending')->count();
        $needsClarificationCount = ComplaintIntake::where('status', 'needs_clarification')->count();
        $docketedCount = ComplaintIntake::whereIn('status', ['docketed', 'moved_to_case'])->count();
        $referredCount = ComplaintIntake::where('status', 'referred')->count();
        $rejectedCount = ComplaintIntake::where('status', 'rejected')->count();
        $totalCount = ComplaintIntake::count();

        return view('admin.complaints.index', compact(
            'complaints',
            'status',
            'search',
            'source',
            'pendingCount',
            'needsClarificationCount',
            'docketedCount',
            'referredCount',
            'rejectedCount',
            'totalCount'
        ));
    }

    /**
     * Show the form for creating a new complaint (walk-in or oral complaint at the office).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $sourceReportId = $request->query('source_report_id');
        $sourceReport = $sourceReportId ? Report::find($sourceReportId) : null;
        if ($sourceReport) {
            if ($sourceReport->linkedComplaintIntake()) {
                return redirect()->route('admin.complaints.show', $sourceReport->linkedComplaintIntake())
                    ->with('warning', 'This concern has already been endorsed to a formal complaint intake.');
            }
            if (! $sourceReport->canEndorseToIntake()) {
                return redirect()->route('admin.reports.show', $sourceReport)
                    ->withErrors(['report' => 'This report cannot be endorsed to complaint intake in its current state.']);
            }
        }
        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $puroks = Purok::query()->orderBy('name')->get();
        $fy = $this->fiscalYearService->forNewRecord();
        $complaintPreview = $this->numberingService->preview('complaint', $fy);
        $infoRequestId = $request->query('info_request_id');
        $infoRequest = ($sourceReport && $infoRequestId)
            ? ConcernInfoRequest::query()
                ->where('id', $infoRequestId)
                ->where('report_id', $sourceReport->id)
                ->where('form_type', ConcernInfoRequest::TYPE_COMPLAINT)
                ->where('status', ConcernInfoRequest::STATUS_SUBMITTED)
                ->first()
            : null;

        return view('admin.complaints.create', compact('sourceReport', 'caseTypes', 'puroks', 'complaintPreview', 'infoRequest'));
    }

    /**
     * Store a newly created complaint.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'complainant_name' => ['required', 'string', 'min:2', 'max:150'],
            'complainant_alias' => ['nullable', 'string', 'max:100'],
            'complainant_age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'complainant_contact' => ['required', 'string', 'max:50'],
            'complainant_address' => ['required', 'string', 'max:500'],
            'complainant_residency_claim' => ['required', 'string', 'in:resident,non_resident'],
            'purok_id' => ['nullable', 'exists:puroks,id'],

            'respondent_name' => ['required', 'string', 'min:2', 'max:150'],
            'respondent_alias' => ['nullable', 'string', 'max:100'],
            'respondent_address' => ['required', 'string', 'max:500'],
            'respondent_contact' => ['nullable', 'string', 'max:50'],

            'what_happened' => ['required', 'string', 'min:10', 'max:5000'],
            'who_involved' => ['nullable', 'string', 'max:1000'],
            'when_happened' => ['nullable', 'date'],
            'where_happened' => ['nullable', 'string', 'max:500'],
            'why_how_happened' => ['nullable', 'string', 'max:3000'],
            'rights_violated' => ['nullable', 'string', 'max:2000'],
            'relief_requested' => ['nullable', 'string', 'max:2000'],
            'case_type_suggestion' => ['nullable', 'string', 'max:100'],

            'source' => ['nullable', 'string', 'in:walk_in,online_portal,concern_handoff'],
            'source_report_id' => ['nullable', 'exists:reports,id'],
            'info_request_id' => ['nullable', 'integer', 'exists:concern_info_requests,id'],
        ]);

        if (! empty($validated['source_report_id'])) {
            $sourceReport = Report::find($validated['source_report_id']);
            if ($sourceReport) {
                if ($sourceReport->linkedComplaintIntake()) {
                    return back()->withErrors(['source_report_id' => 'This report has already been endorsed to a complaint intake.'])->withInput();
                }
                if (! $sourceReport->canEndorseToIntake()) {
                    return back()->withErrors(['source_report_id' => 'This report cannot be endorsed to complaint intake in its current state.'])->withInput();
                }
            }
        }

        $complaint = DB::transaction(function () use ($validated, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $complaintNumber = $this->numberingService->next('complaint', $fy);

            $complaint = ComplaintIntake::create([
                'complaint_number' => $complaintNumber,
                'source' => $validated['source'] ?? (! empty($validated['source_report_id']) ? 'concern_handoff' : 'walk_in'),
                'source_report_id' => $validated['source_report_id'] ?? null,
                'encoded_by' => $request->user()->id,
                'complainant_name' => $validated['complainant_name'],
                'complainant_alias' => $validated['complainant_alias'] ?? null,
                'complainant_age' => $validated['complainant_age'] ?? null,
                'complainant_contact' => $validated['complainant_contact'],
                'complainant_address' => $validated['complainant_address'],
                'complainant_residency_claim' => $validated['complainant_residency_claim'],
                'purok_id' => $validated['purok_id'] ?? null,

                'respondent_name' => $validated['respondent_name'],
                'respondent_alias' => $validated['respondent_alias'] ?? null,
                'respondent_address' => $validated['respondent_address'],
                'respondent_contact' => $validated['respondent_contact'] ?? null,

                'incident_narrative' => $validated['what_happened'],
                'rights_and_relief' => ($validated['rights_violated'] ?? '')."\n".($validated['relief_requested'] ?? ''),
                'what_happened' => $validated['what_happened'],
                'who_involved' => $validated['who_involved'] ?? null,
                'when_happened' => $validated['when_happened'] ?? now(),
                'where_happened' => $validated['where_happened'] ?? null,
                'why_how_happened' => $validated['why_how_happened'] ?? null,
                'rights_violated' => $validated['rights_violated'] ?? null,
                'relief_requested' => $validated['relief_requested'] ?? null,
                'case_type_suggestion' => $validated['case_type_suggestion'] ?? null,

                'status' => 'pending',
                'ai_status' => 'pending',
                'submitted_at' => now(),
            ]);

            $this->audit->log(
                by: $request->user(),
                action: 'complaint_intake.created',
                subject: $complaint,
                old: [],
                new: [
                    'complaint_number' => $complaint->complaint_number,
                    'complainant_name' => $complaint->complainant_name,
                    'respondent_name' => $complaint->respondent_name,
                    'source' => $complaint->source,
                ]
            );

            if ($complaint->source_report_id && $complaint->sourceReport) {
                $complaint->sourceReport->statusLogs()->create([
                    'user_id' => $request->user()->id,
                    'from_status' => $complaint->sourceReport->status,
                    'to_status' => $complaint->sourceReport->status,
                    'update_type' => 'status_note',
                    'note' => "Endorsed to Formal Complaint Intake ({$complaint->complaint_number}).",
                    'visible_to_resident' => false,
                ]);
            }

            if (! empty($validated['info_request_id'])) {
                $infoRequest = ConcernInfoRequest::query()
                    ->where('id', $validated['info_request_id'])
                    ->where('form_type', ConcernInfoRequest::TYPE_COMPLAINT)
                    ->where('status', ConcernInfoRequest::STATUS_SUBMITTED)
                    ->lockForUpdate()
                    ->first();

                if ($infoRequest) {
                    $infoRequest->update([
                        'status' => ConcernInfoRequest::STATUS_CONVERTED,
                        'converted_complaint_id' => $complaint->id,
                        'converted_at' => now(),
                    ]);
                }
            }

            return $complaint;
        });

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('success', "Complaint {$complaint->complaint_number} created and awaiting assessment.");
    }

    /**
     * Display the intake workspace for a complaint.
     */
    public function show(ComplaintIntake $complaint): View
    {
        $complaint->load([
            'case',
            'blotter',
            'sourceReport',
            'purok',
            'internalNotes.user',
            'clarifications.requester',
            'reviewer',
            'encoder',
        ]);

        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $puroks = Purok::query()->orderBy('name')->get();
        $staffUsers = User::query()->where('is_active', true)->orderBy('name')->get();

        $fy = $this->fiscalYearService->forNewRecord();
        $blotterPreview = $this->numberingService->preview('blotter', $fy);
        $caseNumberPreview = $this->numberingService->preview('case', $fy);

        // FC3.3.2: 30-Day Repeat Activity Analysis (Advisory flags only - never auto-reject)
        $sinceDate = now()->subDays(30);

        // Normalize complainant contact (handles 09xx, +639xx, spaces, dashes)
        $rawContact = (string) $complaint->complainant_contact;
        $normContact = (string) preg_replace('/\D+/', '', $rawContact);
        if (str_starts_with($normContact, '63') && strlen($normContact) === 12) {
            $normContact = '0'.substr($normContact, 2);
        }

        // Normalize respondent name for exact matching (lowercase, stripped punctuation, normalized whitespace)
        $cleanRespName = strtolower(trim((string) $complaint->respondent_name));
        $cleanRespName = (string) preg_replace('/[.,\-\/]/', ' ', $cleanRespName);
        $cleanRespName = (string) preg_replace('/\s+/', ' ', $cleanRespName);

        // Query all intakes in 30 days excluding current complaint across all sources (online, walk_in, concern_handoff)
        $recentIntakes = ComplaintIntake::query()
            ->where('id', '!=', $complaint->id)
            ->where('created_at', '>=', $sinceDate)
            ->get(['id', 'complainant_contact', 'respondent_name']);

        $contactRepeatCount = 0;
        if ($normContact !== '') {
            $contactRepeatCount = $recentIntakes->filter(function ($item) use ($normContact) {
                $itemDigits = (string) preg_replace('/\D+/', '', (string) $item->complainant_contact);
                if (str_starts_with($itemDigits, '63') && strlen($itemDigits) === 12) {
                    $itemDigits = '0'.substr($itemDigits, 2);
                }

                return $itemDigits !== '' && $itemDigits === $normContact;
            })->count();
        }

        $respondentRepeatCount = 0;
        if ($cleanRespName !== '') {
            $respondentRepeatCount = $recentIntakes->filter(function ($item) use ($cleanRespName) {
                $itemResp = strtolower(trim((string) $item->respondent_name));
                $itemResp = (string) preg_replace('/[.,\-\/]/', ' ', $itemResp);
                $itemResp = (string) preg_replace('/\s+/', ' ', $itemResp);

                return $itemResp !== '' && $itemResp === $cleanRespName;
            })->count();
        }

        // Missing fields check for moving to Barangay Case
        $missingMoveFields = [];
        if (empty(trim((string) $complaint->complainant_name))) {
            $missingMoveFields[] = 'Complainant Full Name';
        }
        if (empty(trim((string) $complaint->respondent_name))) {
            $missingMoveFields[] = 'Named Respondent';
        }
        $factualSummary = trim((string) ($complaint->what_happened ?: $complaint->incident_narrative));
        if (empty($factualSummary)) {
            $missingMoveFields[] = 'Factual Summary / Incident Narrative';
        }

        // Run duplicate and relationship detection if pending
        if ($complaint->status === 'pending') {
            try {
                $this->duplicateService->findMatches($complaint);
            } catch (\Throwable $e) {
                // Silently log detection error without breaking screen
            }
        }

        // Check duplicate status
        $isDuplicateChild = $complaint->isDuplicateChild();
        $primaryComplaint = $complaint->confirmedPrimary();

        $canMoveToCase = empty($missingMoveFields) && ! $isDuplicateChild;
        $isReadOnly = $isDuplicateChild || in_array($complaint->status, ['closed_duplicate', 'moved_to_case', 'docketed', 'rejected', 'referred', 'supplemental'], true);

        // Fetch suggested links for this complaint
        $suggestedLinks = RecordLink::query()
            ->where('source_type', ComplaintIntake::class)
            ->where('source_id', $complaint->id)
            ->where('status', 'suggested')
            ->with(['decidedBy'])
            ->get()
            ->map(function (RecordLink $link) {
                $targetClass = $link->target_type;
                $target = $targetClass ? $targetClass::find($link->target_id) : null;

                return [
                    'link' => $link,
                    'target' => $target,
                ];
            })
            ->filter(fn ($item) => $item['target'] !== null);

        // Fetch confirmed links in both directions
        $confirmedLinks = RecordLink::query()
            ->where(function ($q) use ($complaint) {
                $q->where(function ($sub) use ($complaint) {
                    $sub->where('source_type', ComplaintIntake::class)->where('source_id', $complaint->id);
                })->orWhere(function ($sub) use ($complaint) {
                    $sub->where('target_type', ComplaintIntake::class)->where('target_id', $complaint->id);
                });
            })
            ->where('status', 'confirmed')
            ->with(['decidedBy'])
            ->get()
            ->map(function (RecordLink $link) use ($complaint) {
                $isSource = ($link->source_type === ComplaintIntake::class && $link->source_id === $complaint->id);
                $otherType = $isSource ? $link->target_type : $link->source_type;
                $otherId = $isSource ? $link->target_id : $link->source_id;
                $other = $otherType ? $otherType::find($otherId) : null;

                return [
                    'link' => $link,
                    'other' => $other,
                    'is_child' => ($link->relationship_type === 'duplicate' && $isSource),
                    'is_primary' => ($link->relationship_type === 'duplicate' && ! $isSource),
                ];
            })
            ->filter(fn ($item) => $item['other'] !== null);

        // Check if any confirmed cross-complaint exists and whether it already has a Barangay Case
        $confirmedCross = $confirmedLinks->first(fn ($item) => $item['link']->relationship_type === 'cross_complaint' && $item['other'] instanceof ComplaintIntake);
        $crossComplaint = $confirmedCross ? $confirmedCross['other'] : null;
        $crossComplaintCase = $crossComplaint?->case;

        // Shared referrals
        $referrals = Referral::query()
            ->where('referralable_type', ComplaintIntake::class)
            ->where('referralable_id', $complaint->id)
            ->with(['preparedBy', 'createdBy'])
            ->orderByDesc('created_at')
            ->get();

        $agencyOptions = $this->sharedReferralService->getAgencyOptionsFor($complaint);

        // Timeline events for complaint intake
        $timelineEntries = AuditLog::query()
            ->where('model', ComplaintIntake::class)
            ->where('model_id', $complaint->id)
            ->with('user')
            ->orderBy('created_at', 'asc')
            ->get();

        return view('admin.complaints.show', [
            'intake' => $complaint,
            'caseTypes' => $caseTypes,
            'puroks' => $puroks,
            'staffUsers' => $staffUsers,
            'blotterPreview' => $blotterPreview,
            'caseNumberPreview' => $caseNumberPreview,
            'contactRepeatCount' => $contactRepeatCount,
            'respondentRepeatCount' => $respondentRepeatCount,
            'missingMoveFields' => $missingMoveFields,
            'canMoveToCase' => $canMoveToCase,
            'isReadOnly' => $isReadOnly,
            'isDuplicateChild' => $isDuplicateChild,
            'primaryComplaint' => $primaryComplaint,
            'suggestedLinks' => $suggestedLinks,
            'confirmedLinks' => $confirmedLinks,
            'crossComplaint' => $crossComplaint,
            'crossComplaintCase' => $crossComplaintCase,
            'referrals' => $referrals,
            'agencyOptions' => $agencyOptions,
            'timelineEntries' => $timelineEntries,
            'aiReview' => $this->aiReview->state($complaint),
            'originalParticulars' => $this->aiReview->originals($complaint),
            'analysisNarrative' => ComplaintAiReview::narrative($complaint),
        ]);
    }

    /**
     * Update editable particulars of a complaint intake with timeline logging.
     */
    public function updateFields(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if ($complaint->isParticularsReadOnly()) {
            return back()->with('error', 'Cannot edit a complaint that has already been moved, docketed, or closed.');
        }

        $validated = $request->validate([
            'complainant_name' => ['required', 'string', 'min:2', 'max:150'],
            'complainant_contact' => ['nullable', 'string', 'max:50'],
            'complainant_address' => ['nullable', 'string', 'max:500'],
            'respondent_name' => ['required', 'string', 'min:2', 'max:150'],
            'respondent_contact' => ['nullable', 'string', 'max:50'],
            'respondent_address' => ['nullable', 'string', 'max:500'],
            'what_happened' => ['required', 'string', 'min:5', 'max:5000'],
            'when_happened' => ['nullable', 'date'],
            'where_happened' => ['nullable', 'string', 'max:500'],
            'who_involved' => ['nullable', 'string', 'max:1000'],
            'relief_requested' => ['nullable', 'string', 'max:3000'],
            'ai_actions' => ['nullable', 'string', 'json', 'max:500000'],
        ]);

        $actions = $this->aiReview->validatedActions($validated['ai_actions'] ?? null);
        DB::transaction(function () use ($complaint, $request, $validated, $actions): void {
            $locked = ComplaintIntake::query()->lockForUpdate()->findOrFail($complaint->id);
            if ($locked->isParticularsReadOnly()) {
                throw ValidationException::withMessages(['what_happened' => 'This complaint is read-only.']);
            }

            $final = [
                'complainant_name' => $validated['complainant_name'],
                'complainant_contact' => $validated['complainant_contact'] ?? $locked->complainant_contact,
                'complainant_address' => $validated['complainant_address'] ?? $locked->complainant_address,
                'respondent_name' => $validated['respondent_name'],
                'respondent_contact' => $validated['respondent_contact'] ?? null,
                'respondent_address' => $validated['respondent_address'] ?? $locked->respondent_address,
                'what_happened' => $validated['what_happened'],
                'when_happened' => array_key_exists('when_happened', $validated) ? $validated['when_happened'] : $locked->when_happened?->toDateTimeString(),
                'where_happened' => $validated['where_happened'] ?? null,
                'who_involved' => $validated['who_involved'] ?? null,
                'relief_requested' => $validated['relief_requested'] ?? null,
            ];
            if ($final['when_happened'] !== null) {
                $final['when_happened'] = Carbon::parse($final['when_happened'])->toDateTimeString();
            }
            $old = $locked->only(array_keys($final));
            $old['when_happened'] = $locked->when_happened?->toDateTimeString();
            $old['field_sources'] = array_map(fn (array $decision): string => $decision['source'], $locked->ai_review_decisions ?? []);
            $originals = $this->aiReview->originals($locked);
            $decisions = $this->aiReview->recordDecisions($locked, $request->user(), $old, $final, $originals, $actions);

            $locked->update($final + [
                'original_particulars' => $originals,
                'ai_review_decisions' => $decisions,
            ]);
            $this->audit->log($request->user(), 'complaint_intake.updated', $locked,
                $old,
                $final + ['field_sources' => array_map(fn (array $decision): string => $decision['source'], $decisions)]);
        });

        return back()->with('success', 'Complaint particulars updated successfully.');
    }

    /**
     * Store an internal note or log a phone/in-person follow-up.
     */
    public function storeNote(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'note_type' => ['nullable', 'string', 'in:internal,phone_followup,in_person_followup'],
            'body' => ['required', 'string', 'min:2', 'max:3000'],
            'contacted_person' => ['nullable', 'string', 'max:150'],
            'contact_date' => ['nullable', 'date'],
        ]);

        $complaint->internalNotes()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
            'note_type' => $validated['note_type'] ?? 'internal',
            'contacted_person' => $validated['contacted_person'] ?? null,
            'contact_date' => $validated['contact_date'] ?? now()->toDateString(),
        ]);

        $label = match ($validated['note_type'] ?? 'internal') {
            'phone_followup' => 'Phone follow-up logged in internal notes.',
            'in_person_followup' => 'In-person follow-up logged in internal notes.',
            default => 'Internal note saved.',
        };

        return back()->with('success', $label);
    }

    /**
     * Move an eligible complaint intake to a Barangay Case awaiting docketing,
     * or attach as a counterclaim to an existing case, or open as a separate linked case.
     */
    public function moveToCase(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        // 1. Guard against duplicate moves or duplicate child
        if ($complaint->isDuplicateChild() || $complaint->status === 'closed_duplicate') {
            return back()->with('error', 'A complaint linked as a duplicate is closed and cannot be moved to a Barangay Case.');
        }

        if ($complaint->case_id || in_array($complaint->status, ['moved_to_case', 'docketed'], true)) {
            $case = $complaint->case;
            if ($case) {
                return redirect()->route('admin.cases.show', $case)
                    ->with('info', "This complaint was already moved to Barangay Case {$case->case_number}.");
            }
        }

        if (in_array($complaint->status, ['rejected', 'referred'], true)) {
            return back()->with('error', "Cannot move a complaint with status '{$complaint->status}' to Barangay Case.");
        }

        // 2. Requirements check: Complainant, Respondent, Factual Summary
        $hasComplainant = ! empty(trim((string) $complaint->complainant_name));
        $hasRespondent = ! empty(trim((string) $complaint->respondent_name));
        $narrativeText = trim((string) ($complaint->what_happened ?: $complaint->incident_narrative));
        $hasNarrative = ! empty($narrativeText);

        if (! $hasComplainant || ! $hasRespondent || ! $hasNarrative) {
            $missing = [];
            if (! $hasComplainant) {
                $missing[] = 'complainant';
            }
            if (! $hasRespondent) {
                $missing[] = 'respondent';
            }
            if (! $hasNarrative) {
                $missing[] = 'factual summary';
            }

            return back()->with('error', 'Cannot move to Barangay Case. Missing required items: '.implode(', ', $missing).'.');
        }

        $crossAction = $request->input('cross_action', 'new_case');
        $counterclaimCaseId = $request->input('counterclaim_case_id');

        // Option A: Add as Counterclaim to existing case
        if ($crossAction === 'add_as_counterclaim' && $counterclaimCaseId) {
            $targetCase = BarangayCase::findOrFail($counterclaimCaseId);
            $kpEligible = $request->boolean('kp_eligible', true);
            $kpIneligibilityReason = $request->input('kp_ineligibility_reason');
            $issueBar = $request->boolean('issue_bar_certificate', false) || ! $kpEligible;

            $claimStatus = $kpEligible ? 'admitted' : 'barred';
            $barTime = (! $kpEligible) ? now() : null;
            $barUser = (! $kpEligible) ? $request->user()->id : null;

            DB::transaction(function () use ($complaint, $targetCase, $narrativeText, $kpEligible, $kpIneligibilityReason, $claimStatus, $barTime, $barUser, $request) {
                CaseClaim::create([
                    'case_id' => $targetCase->id,
                    'source_complaint_id' => $complaint->id,
                    'claim_type' => 'counterclaim',
                    'complainant_name' => $complaint->complainant_name,
                    'complainant_contact' => $complaint->complainant_contact,
                    'complainant_address' => $complaint->complainant_address,
                    'respondent_name' => $complaint->respondent_name,
                    'respondent_contact' => $complaint->respondent_contact,
                    'respondent_address' => $complaint->respondent_address,
                    'allegations' => $narrativeText,
                    'relief_requested' => $complaint->relief_requested ?: $complaint->rights_and_relief,
                    'evidence' => $complaint->attachments ?? [],
                    'kp_eligible' => $kpEligible,
                    'kp_ineligibility_reason' => $kpIneligibilityReason,
                    'status' => $claimStatus,
                    'certificate_to_bar_counterclaim_issued_at' => $barTime,
                    'certificate_to_bar_counterclaim_issued_by' => $barUser,
                ]);

                // Note: complaint_intakes.case_id has a unique constraint enforcing one primary case per complaint.
                // The counterclaim relationship to the case is tracked via the case_claims table.
                $complaint->update([
                    'status' => 'moved_to_case',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                ]);

                CaseStatusLog::create([
                    'case_id' => $targetCase->id,
                    'user_id' => $request->user()->id,
                    'from_status' => $targetCase->status,
                    'to_status' => $targetCase->status,
                    'note' => 'Added Counterclaim from Complaint '.($complaint->complaint_number ?: $complaint->tracking_code).($kpEligible ? ' (admitted)' : ' (barred - KP ineligible)').'.',
                    'created_at' => now(),
                ]);

                $this->audit->log(
                    by: $request->user(),
                    action: 'case.counterclaim_added',
                    subject: $targetCase,
                    old: [],
                    new: [
                        'complaint_id' => $complaint->id,
                        'kp_eligible' => $kpEligible,
                        'status' => $claimStatus,
                    ]
                );
            });

            return redirect()->route('admin.cases.show', $targetCase)
                ->with('success', 'Complaint added as counterclaim to Case '.($targetCase->case_number ?: "#{$targetCase->id}").'.');
        }

        // Standard or Separate Linked Case move
        $case = DB::transaction(function () use ($complaint, $narrativeText, $crossAction, $counterclaimCaseId, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $title = "{$complaint->complainant_name} vs. {$complaint->respondent_name}";

            $case = BarangayCase::create([
                'case_number' => null, // Generated strictly on confirm docketing
                'blotter_record_number' => null, // Generated strictly on confirm docketing
                'fiscal_year_id' => $fy->id,
                'case_type_id' => null,
                'source' => 'complaint_intake',
                'source_report_id' => $complaint->source_report_id,
                'title' => substr($title, 0, 150),
                'narrative' => $narrativeText,
                'filed_on' => now()->toDateString(),
                'incident_date' => $complaint->when_happened?->toDateString(),
                'incident_location' => $complaint->where_happened ?? 'Barangay Calarian',
                'purok_id' => $complaint->purok_id,
                'status' => CaseStatus::FOR_DOCKETING,
                'encoded_by' => $request->user()->id,
            ]);

            // Create Primary CaseClaim record
            CaseClaim::create([
                'case_id' => $case->id,
                'source_complaint_id' => $complaint->id,
                'claim_type' => 'primary',
                'complainant_name' => $complaint->complainant_name,
                'complainant_contact' => $complaint->complainant_contact,
                'complainant_address' => $complaint->complainant_address,
                'respondent_name' => $complaint->respondent_name,
                'respondent_contact' => $complaint->respondent_contact,
                'respondent_address' => $complaint->respondent_address,
                'allegations' => $narrativeText,
                'relief_requested' => $complaint->relief_requested ?: $complaint->rights_and_relief,
                'evidence' => $complaint->attachments ?? [],
                'kp_eligible' => true,
                'status' => 'admitted',
            ]);

            // Match or create Complainant Party
            $complainantParty = $this->matchOrCreateParty(
                fullName: $complaint->complainant_name,
                alias: $complaint->complainant_alias,
                contactNumber: $complaint->complainant_contact,
                addressLine: $complaint->complainant_address,
                residencyStatus: $complaint->complainant_residency_claim ?? 'resident',
                purokId: $complaint->purok_id
            );

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $complainantParty->id,
                'role' => 'complainant',
                'residency_at_filing' => $complainantParty->residency_status,
            ]);

            // Match or create Respondent Party
            $respondentParty = $this->matchOrCreateParty(
                fullName: $complaint->respondent_name,
                alias: $complaint->respondent_alias,
                contactNumber: $complaint->respondent_contact,
                addressLine: $complaint->respondent_address,
                residencyStatus: 'resident',
                purokId: $complaint->purok_id
            );

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $respondentParty->id,
                'role' => 'respondent',
                'residency_at_filing' => $respondentParty->residency_status,
            ]);

            // Mark complaint as moved to case
            $oldStatus = $complaint->status;
            $complaint->update([
                'status' => 'moved_to_case',
                'case_id' => $case->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            // Record Case Status Log
            CaseStatusLog::create([
                'case_id' => $case->id,
                'user_id' => $request->user()->id,
                'from_status' => null,
                'to_status' => CaseStatus::FOR_DOCKETING,
                'note' => 'Moved from Complaint '.($complaint->complaint_number ?: $complaint->tracking_code).' for docketing.',
                'created_at' => now(),
            ]);

            // Timeline entries
            $this->audit->log(
                by: $request->user(),
                action: 'complaint_intake.moved_to_case',
                subject: $complaint,
                old: ['status' => $oldStatus],
                new: ['status' => 'moved_to_case', 'case_id' => $case->id]
            );

            $this->audit->log(
                by: $request->user(),
                action: 'case.created_for_docketing',
                subject: $case,
                old: [],
                new: ['source_complaint_id' => $complaint->id, 'status' => CaseStatus::FOR_DOCKETING]
            );

            // If Option B: separate linked case, create link between cases
            if ($crossAction === 'separate_linked_case' && $counterclaimCaseId) {
                $otherCase = BarangayCase::find($counterclaimCaseId);
                if ($otherCase) {
                    $this->recordLinkService->markRelated($case, $otherCase, $request->user(), 'Cross-complaint filed as separate linked case.');
                }
            }

            return $case;
        });

        return redirect()->route('admin.cases.show', $case)
            ->with('success', 'Complaint moved to Barangay Case. Complete the docketing step below.');
    }

    /**
     * Match an existing active party using PartyMatchingService, or create a new party if no exact match is found.
     */
    protected function matchOrCreateParty(
        string $fullName,
        ?string $alias,
        ?string $contactNumber,
        ?string $addressLine,
        string $residencyStatus,
        ?int $purokId
    ): Party {
        $matches = $this->partyMatchingService->findPossibleDuplicates($fullName, null, $contactNumber);

        $exactMatch = $matches->first(function (Party $candidate) use ($fullName) {
            return strcasecmp(trim($candidate->full_name), trim($fullName)) === 0;
        });

        if ($exactMatch) {
            return $exactMatch;
        }

        return Party::create([
            'full_name' => $fullName,
            'alias' => $alias,
            'contact_number' => $contactNumber,
            'address_line' => $addressLine,
            'residency_status' => $residencyStatus,
            'purok_id' => $purokId,
        ]);
    }

    /**
     * Docket the complaint as an official Katarungang Pambarangay case.
     */
    public function docket(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        // Idempotency: Prevent duplicate case creation from repeated clicks/retries
        if ($complaint->status === 'docketed' && $complaint->case) {
            return redirect()->route('admin.cases.show', $complaint->case)
                ->with('status', "This complaint has already been docketed as Case {$complaint->case->case_number}.");
        }

        if (! in_array($complaint->status, ['pending', 'needs_clarification'])) {
            return redirect()->back()
                ->with('error', "Cannot docket an intake with status '{$complaint->status}'. Only pending or clarified complaints can be docketed.");
        }

        $validated = $request->validate([
            'case_type_id' => ['required', 'exists:case_types,id'],
            'purok_id' => ['nullable', 'exists:puroks,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'what_happened' => ['required', 'string', 'min:5', 'max:5000'],
            'who_involved' => ['nullable', 'string', 'max:1000'],
            'when_happened' => ['nullable', 'string', 'max:255'],
            'where_happened' => ['nullable', 'string', 'max:1000'],
            'why_how_happened' => ['nullable', 'string', 'max:5000'],
            'rights_violated' => ['nullable', 'string', 'max:3000'],
            'relief_requested' => ['nullable', 'string', 'max:3000'],
            'field_provenance' => ['nullable', 'array'],
            'kp_eligibility' => ['required', 'array'],
            'kp_eligibility.same_barangay' => ['required'],
            'kp_eligibility.kp_matter' => ['required'],
            'kp_eligibility.non_confidential' => ['required'],
            'kp_eligibility.residency_verified' => ['required'],
            'is_confidential' => ['nullable', 'boolean'],
            'message_to_complainant' => ['nullable', 'string', 'max:500'],
        ], [
            'kp_eligibility.same_barangay.required' => 'KP eligibility requires confirming both parties reside in Barangay Calarian or adjacent areas.',
            'kp_eligibility.kp_matter.required' => 'KP eligibility requires confirming the dispute falls under Lupon jurisdiction.',
            'kp_eligibility.non_confidential.required' => 'Disputes involving VAWC or child protection cannot be docketed under KP.',
            'kp_eligibility.residency_verified.required' => 'Please confirm complainant residency verification before docketing.',
        ]);

        $case = $this->docketingService->docketComplaint($complaint, $validated, $request->user());

        return redirect()->route('admin.cases.show', $case)
            ->with('success', "Barangay Case {$case->case_number} docketed successfully from Complaint.");

        return redirect()->route('admin.cases.show', $case)
            ->with('success', "Barangay Case {$case->case_number} docketed successfully from Complaint.");
    }

    /**
     * Reject or redirect a citizen complaint intake with a mandatory reason.
     */
    public function reject(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if (in_array($complaint->status, ['docketed', 'referred', 'rejected'])) {
            return redirect()->back()
                ->with('error', "Cannot reject an intake that is already '{$complaint->status}'.");
        }

        $validated = $request->validate([
            'outcome_reason' => ['required', 'string', 'max:100'],
            'explanation_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $fullReason = $validated['outcome_reason'].': '.$validated['explanation_note'];

        $oldStatus = $complaint->status;
        $complaint->update([
            'status' => 'rejected',
            'outcome_reason' => $fullReason,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'complaint_intake.rejected',
            subject: $complaint,
            old: ['status' => $oldStatus],
            new: ['status' => 'rejected', 'reason' => $fullReason]
        );

        return redirect()->route('admin.complaints.index')
            ->with('status', 'Complaint intake request was successfully rejected.');
    }

    /**
     * Request clarification from the complainant (returns intake for correction).
     */
    public function requestClarification(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if (! in_array($complaint->status, ['pending', 'needs_clarification'])) {
            return redirect()->back()
                ->with('error', "Cannot request clarification on an intake with status '{$complaint->status}'.");
        }

        $validated = $request->validate([
            'clarification_notes' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $complaint->clarifications()->create([
            'requested_by' => $request->user()->id,
            'question' => $validated['clarification_notes'],
        ]);

        $oldStatus = $complaint->status;
        $complaint->update([
            'status' => 'needs_clarification',
            'outcome_reason' => 'Clarification requested: '.$validated['clarification_notes'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'complaint_intake.clarification_requested',
            subject: $complaint,
            old: ['status' => $oldStatus],
            new: ['status' => 'needs_clarification', 'notes' => $validated['clarification_notes']]
        );

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('status', 'Clarification requested from complainant. Intake marked as awaiting correction.');
    }

    /**
     * Refer a citizen complaint to another agency or judicial forum using SharedReferralService.
     */
    public function refer(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if (in_array($complaint->status, ['docketed', 'rejected', 'referred'])) {
            return redirect()->back()
                ->with('error', "Cannot refer an intake that is already '{$complaint->status}'.");
        }

        $validated = $request->validate([
            'agency_name' => ['nullable', 'string', 'max:150'],
            'referral_target' => ['nullable', 'string', 'max:150'],
            'referral_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'reason_category' => ['nullable', 'string', 'max:100'],
            'method' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'information_shared' => ['nullable', 'array'],
            'resident_informed' => ['nullable', 'boolean'],
            'resident_informed_how' => ['nullable', 'string', 'max:100'],
            'confirm_override' => ['nullable', 'boolean'],
        ]);

        $effectiveAgency = trim($validated['agency_name'] ?? $validated['referral_target'] ?? '');
        if ($effectiveAgency === '') {
            return back()->withInput()->with('error', 'Please select or enter the referral destination agency.');
        }

        $validated['agency_name'] = $effectiveAgency;

        // Check for linked record referral warning
        if (! $request->boolean('confirm_override')) {
            $warning = $this->sharedReferralService->checkLinkedRecordReferralWarning($complaint, $effectiveAgency);
            if ($warning) {
                return back()->withInput()->with('referral_warning', $warning['message']);
            }
        }

        $referral = $this->sharedReferralService->createReferral($complaint, $validated, $request->user());

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('status', "Complaint referred to {$effectiveAgency} (Ref: {$referral->reference_no}).");
    }

    /**
     * Link this complaint as a duplicate of another primary complaint.
     */
    public function linkDuplicate(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'exists:complaint_intakes,id'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $target = ComplaintIntake::findOrFail($validated['target_id']);

        $this->recordLinkService->linkAsDuplicate($complaint, $target, $request->user(), $validated['reason']);

        return back()->with('status', 'Complaint linked as duplicate under primary record.');
    }

    /**
     * Confirm a cross-complaint relationship between two complaints.
     */
    public function confirmCrossComplaint(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'exists:complaint_intakes,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $target = ComplaintIntake::findOrFail($validated['target_id']);

        $this->recordLinkService->confirmCrossComplaint($complaint, $target, $request->user(), $validated['reason']);

        return back()->with('status', 'Cross-complaint relationship confirmed. Both complaints remain active.');
    }

    /**
     * Mark this complaint as related to another complaint.
     */
    public function markRelated(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'exists:complaint_intakes,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $target = ComplaintIntake::findOrFail($validated['target_id']);

        $this->recordLinkService->markRelated($complaint, $target, $request->user(), $validated['reason']);

        return back()->with('status', 'Complaints linked as related.');
    }

    /**
     * Add this complaint as supplemental information to an existing primary complaint.
     */
    public function addSupplemental(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'exists:complaint_intakes,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $target = ComplaintIntake::findOrFail($validated['target_id']);

        $this->recordLinkService->addSupplemental($complaint, $target, $request->user(), $validated['reason']);

        return back()->with('status', 'Complaint attached as supplemental addendum to primary record.');
    }

    /**
     * Mark this complaint as recurring with a prior complaint.
     */
    public function markRecurring(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'exists:complaint_intakes,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $target = ComplaintIntake::findOrFail($validated['target_id']);

        $this->recordLinkService->markRecurring($complaint, $target, $request->user(), $validated['reason']);

        return back()->with('status', 'Complaint marked as recurring incident.');
    }

    /**
     * Dismiss a suggested relationship.
     */
    public function dismissLink(Request $request, ComplaintIntake $complaint, RecordLink $link): RedirectResponse
    {
        $this->recordLinkService->dismissSuggestion($link, $request->user(), $request->input('reason'));

        return back()->with('status', 'Suggestion dismissed.');
    }

    /**
     * Unlink an existing confirmed link.
     */
    public function unlink(Request $request, ComplaintIntake $complaint, RecordLink $link): RedirectResponse
    {
        $this->recordLinkService->unlink($link, $request->user(), $request->input('reason'));

        return back()->with('status', 'Relationship unlinked and restored.');
    }

    /**
     * Re-trigger AI extraction for this complaint intake.
     */
    public function aiStatus(ComplaintIntake $complaint): JsonResponse
    {
        return response()->json($this->aiReview->state($complaint))->header('Cache-Control', 'no-store');
    }

    public function analyzeAi(Request $request, ComplaintIntake $complaint): JsonResponse|RedirectResponse
    {
        return $this->runAiAnalysis($request, $complaint);
    }

    public function retryAi(Request $request, ComplaintIntake $complaint): JsonResponse|RedirectResponse
    {
        return $this->runAiAnalysis($request, $complaint, retry: true);
    }

    private function runAiAnalysis(Request $request, ComplaintIntake $complaint, bool $retry = false): JsonResponse|RedirectResponse
    {
        if ($complaint->isParticularsReadOnly()) {
            $message = $complaint->status === 'docketed'
                ? 'Cannot re-run AI extraction on an intake that has already been docketed into an official Barangay Case.'
                : 'This complaint is read-only.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }
        $validated = $request->validate([
            'narrative' => ['sometimes', 'required', 'string', 'min:'.ComplaintAiReview::MIN_NARRATIVE_LENGTH, 'max:5000'],
        ]);
        $narrative = $validated['narrative'] ?? ComplaintAiReview::narrative($complaint);
        if (mb_strlen($narrative) < ComplaintAiReview::MIN_NARRATIVE_LENGTH) {
            throw ValidationException::withMessages(['narrative' => 'Add at least 10 characters of incident details before analyzing.']);
        }

        $this->gemini->analyzeComplaint($complaint, $request->user(), $narrative, $retry);
        $state = $this->aiReview->state($complaint->refresh(), $narrative);

        if ($request->expectsJson()) {
            return response()->json($state)->header('Cache-Control', 'no-store');
        }

        return back()->with('status', $state['message'] ?? 'AI analysis is available in Complaint Particulars.');
    }
}
