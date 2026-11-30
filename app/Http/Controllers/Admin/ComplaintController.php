<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarangayCase;
use App\Models\CaseParty;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\Party;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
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
        protected GeminiService $gemini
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
        $docketedCount = ComplaintIntake::where('status', 'docketed')->count();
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

        return view('admin.complaints.show', [
            'intake' => $complaint,
            'caseTypes' => $caseTypes,
            'puroks' => $puroks,
            'staffUsers' => $staffUsers,
            'blotterPreview' => $blotterPreview,
            'caseNumberPreview' => $caseNumberPreview,
            'contactRepeatCount' => $contactRepeatCount,
            'respondentRepeatCount' => $respondentRepeatCount,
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

        $case = DB::transaction(function () use ($validated, $request, $complaint) {
            $locked = ComplaintIntake::where('id', $complaint->id)->lockForUpdate()->first();
            if ($locked && $locked->status === 'docketed' && $locked->case_id) {
                return BarangayCase::find($locked->case_id);
            }

            $fy = $this->fiscalYearService->forNewRecord();
            $caseNumber = $this->numberingService->next('case', $fy);
            $caseType = CaseType::find($validated['case_type_id']);

            $title = "{$caseType->name}: {$complaint->complainant_name} vs. {$complaint->respondent_name}";

            $narrativeSections = [];
            $narrativeSections[] = $validated['what_happened'];
            if (! empty($validated['why_how_happened'])) {
                $narrativeSections[] = "Circumstances:\n".$validated['why_how_happened'];
            }
            if (! empty($validated['rights_violated'])) {
                $narrativeSections[] = "Rights Violated:\n".$validated['rights_violated'];
            }
            if (! empty($validated['relief_requested'])) {
                $narrativeSections[] = "Relief Requested:\n".$validated['relief_requested'];
            }
            $fullNarrative = implode("\n\n", $narrativeSections);

            $incidentDate = null;
            $parsedWhenHappened = null;
            if (! empty($validated['when_happened']) && $validated['when_happened'] !== 'Not specified in narrative') {
                $ts = strtotime($validated['when_happened']);
                if ($ts !== false && $ts > 0) {
                    $incidentDate = date('Y-m-d', $ts);
                    $parsedWhenHappened = date('Y-m-d H:i:s', $ts);
                }
            }

            $case = BarangayCase::create([
                'case_number' => $caseNumber,
                'fiscal_year_id' => $fy->id,
                'case_type_id' => $caseType->id,
                'source' => 'complaint_intake',
                'title' => substr($title, 0, 150),
                'narrative' => $fullNarrative,
                'filed_on' => now()->toDateString(),
                'incident_date' => $incidentDate,
                'incident_location' => $validated['where_happened'] ?? 'Barangay Calarian',
                'purok_id' => $validated['purok_id'] ?? null,
                'status' => CaseStatus::FILED,
                'encoded_by' => $request->user()->id,
                'assigned_to' => $validated['assigned_to'] ?? null,
                'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
                'eligibility_checklist' => $validated['kp_eligibility'],
            ]);

            // Complainant Party
            $complainantParty = Party::create([
                'full_name' => $complaint->complainant_name,
                'alias' => $complaint->complainant_alias,
                'contact_number' => $complaint->complainant_contact,
                'address_line' => $complaint->complainant_address,
                'residency_status' => $complaint->complainant_residency_claim ?? 'resident',
                'purok_id' => $validated['purok_id'] ?? null,
            ]);

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $complainantParty->id,
                'role' => 'complainant',
                'residency_at_filing' => $complainantParty->residency_status,
            ]);

            // Respondent Party
            $respondentParty = Party::create([
                'full_name' => $complaint->respondent_name,
                'alias' => $complaint->respondent_alias,
                'contact_number' => $complaint->respondent_contact,
                'address_line' => $complaint->respondent_address,
                'residency_status' => 'resident',
                'purok_id' => $validated['purok_id'] ?? null,
            ]);

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $respondentParty->id,
                'role' => 'respondent',
                'residency_at_filing' => $respondentParty->residency_status,
            ]);

            // Assign official complaint_number upon docketing if unassigned (e.g. online complaint)
            $complaintNumber = $complaint->complaint_number ?: $this->numberingService->next('complaint', $fy);

            // Mark complaint as docketed
            $complaint->update([
                'complaint_number' => $complaintNumber,
                'status' => 'docketed',
                'case_id' => $case->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'what_happened' => $validated['what_happened'],
                'who_involved' => $validated['who_involved'] ?? $complaint->who_involved,
                'when_happened' => $parsedWhenHappened ?? $complaint->when_happened,
                'where_happened' => $validated['where_happened'] ?? $complaint->where_happened,
                'why_how_happened' => $validated['why_how_happened'] ?? $complaint->why_how_happened,
                'rights_violated' => $validated['rights_violated'] ?? $complaint->rights_violated,
                'relief_requested' => $validated['relief_requested'] ?? $complaint->relief_requested,
                'field_provenance' => $validated['field_provenance'] ?? $complaint->field_provenance,
            ]);

            $this->audit->log(
                by: $request->user(),
                action: 'complaint_intake.docketed',
                subject: $complaint,
                old: ['status' => 'pending'],
                new: ['status' => 'docketed', 'case_id' => $case->id, 'case_number' => $case->case_number, 'complaint_number' => $complaintNumber]
            );

            return $case;
        });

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
            'clarification_notes' => ['required', 'string', 'min:5', 'max:1000'],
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
