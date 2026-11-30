<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\CaseParty;
use App\Models\CaseStatusLog;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\Party;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Cases\CaseDocketingService;
use App\Services\Cases\PartyMatchingService;
use App\Services\FiscalYearService;
use App\Services\GeminiService;
use App\Services\NumberingService;
use App\Support\CaseStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected NumberingService $numberingService,
        protected GeminiService $gemini,
        protected CaseDocketingService $docketingService,
        protected PartyMatchingService $partyMatchingService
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
    public function create(Request $request): View
    {
        $sourceReportId = $request->query('source_report_id');
        $sourceReport = $sourceReportId ? Report::find($sourceReportId) : null;
        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $puroks = Purok::query()->orderBy('name')->get();
        $fy = $this->fiscalYearService->forNewRecord();
        $complaintPreview = $this->numberingService->preview('complaint', $fy);

        return view('admin.complaints.create', compact('sourceReport', 'caseTypes', 'puroks', 'complaintPreview'));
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
        ]);

        $complaint = DB::transaction(function () use ($validated, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $complaintNumber = $this->numberingService->next('complaint', $fy);

            $complaint = ComplaintIntake::create([
                'complaint_number' => $complaintNumber,
                'source' => $validated['source'] ?? ($validated['source_report_id'] ? 'concern_handoff' : 'walk_in'),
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
                'ai_status' => 'done', // Walk-in intake entered directly by authorized staff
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
        $canMoveToCase = empty($missingMoveFields);
        $isReadOnly = in_array($complaint->status, ['moved_to_case', 'docketed', 'rejected', 'referred'], true);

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
            'timelineEntries' => $timelineEntries,
        ]);
    }

    /**
     * Update editable particulars of a complaint intake with timeline logging.
     */
    public function updateFields(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if (in_array($complaint->status, ['moved_to_case', 'docketed', 'rejected', 'referred'], true)) {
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
        ]);

        $oldValues = [
            'complainant_name' => $complaint->complainant_name,
            'complainant_contact' => $complaint->complainant_contact,
            'complainant_address' => $complaint->complainant_address,
            'respondent_name' => $complaint->respondent_name,
            'respondent_contact' => $complaint->respondent_contact,
            'respondent_address' => $complaint->respondent_address,
            'what_happened' => $complaint->what_happened,
            'when_happened' => $complaint->when_happened?->toDateTimeString(),
            'where_happened' => $complaint->where_happened,
            'who_involved' => $complaint->who_involved,
            'relief_requested' => $complaint->relief_requested,
        ];

        $complaint->update([
            'complainant_name' => $validated['complainant_name'],
            'complainant_contact' => $validated['complainant_contact'] ?? $complaint->complainant_contact,
            'complainant_address' => $validated['complainant_address'] ?? $complaint->complainant_address,
            'respondent_name' => $validated['respondent_name'],
            'respondent_contact' => $validated['respondent_contact'] ?? null,
            'respondent_address' => $validated['respondent_address'] ?? $complaint->respondent_address,
            'what_happened' => $validated['what_happened'],
            'incident_narrative' => $validated['what_happened'],
            'when_happened' => $validated['when_happened'] ?? $complaint->when_happened,
            'where_happened' => $validated['where_happened'] ?? null,
            'who_involved' => $validated['who_involved'] ?? null,
            'relief_requested' => $validated['relief_requested'] ?? null,
            'rights_and_relief' => $validated['relief_requested'] ?? null,
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'complaint_intake.updated',
            subject: $complaint,
            old: $oldValues,
            new: $validated
        );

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
     * Move an eligible complaint intake to a Barangay Case awaiting docketing.
     */
    public function moveToCase(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        // 1. Guard against duplicate moves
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

        $case = DB::transaction(function () use ($complaint, $narrativeText, $request) {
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
     * Refer a citizen complaint to another agency or judicial forum.
     */
    public function refer(Request $request, ComplaintIntake $complaint): RedirectResponse
    {
        if (in_array($complaint->status, ['docketed', 'rejected', 'referred'])) {
            return redirect()->back()
                ->with('error', "Cannot refer an intake that is already '{$complaint->status}'.");
        }

        $validated = $request->validate([
            'referral_target' => ['required', 'string', 'max:100'],
            'referral_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $fullReason = 'Referred to '.$validated['referral_target'].': '.$validated['referral_reason'];

        $oldStatus = $complaint->status;
        $complaint->update([
            'status' => 'referred',
            'outcome_reason' => $fullReason,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'complaint_intake.referred',
            subject: $complaint,
            old: ['status' => $oldStatus],
            new: ['status' => 'referred', 'target' => $validated['referral_target'], 'reason' => $validated['referral_reason']]
        );

        return redirect()->route('admin.complaints.index')
            ->with('status', "Complaint referred to {$validated['referral_target']}.");
    }

    /**
     * Re-trigger AI extraction for this complaint intake.
     */
    public function retryAi(ComplaintIntake $complaint): RedirectResponse
    {
        if ($complaint->status === 'docketed') {
            return redirect()->back()
                ->with('error', 'Cannot re-run AI extraction on an intake that has already been docketed into an official Barangay Case.');
        }

        $this->gemini->analyzeComplaint($complaint);

        return back()->with('status', 'AI analysis was re-triggered for this complaint intake.');
    }
}
