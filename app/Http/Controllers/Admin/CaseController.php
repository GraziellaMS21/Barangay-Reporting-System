<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarangayCase;
use App\Models\CaseNote;
use App\Models\CaseStatusLog;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\Purok;
use App\Models\RecordLink;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Cases\PartyMatchingService;
use App\Services\CaseStatusService;
use App\Services\FiscalYearContext;
use App\Services\FiscalYearGuard;
use App\Services\FiscalYearService;
use App\Services\KatarungangPambarangayService;
use App\Services\NumberingService;
use App\Services\SummonsCounterService;
use App\Support\CaseStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaseController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected CaseStatusService $statusService,
        protected FiscalYearService $fiscalYearService,
        protected FiscalYearContext $fiscalYearContext,
        protected FiscalYearGuard $fiscalYearGuard,
        protected NumberingService $numberingService,
        protected SummonsCounterService $summonsCounter,
        protected PartyMatchingService $partyMatching
    ) {}

    /**
     * Display a paginated docket list of barangay cases.
     */
    public function index(Request $request): View|RedirectResponse
    {
        // Enforce module separation: Redirect legacy pending_intake tab to dedicated Complaints module
        if ($request->query('tab') === 'pending_intake') {
            return redirect()->route('admin.complaints.index');
        }

        $user = $request->user();
        $viewingFy = $this->fiscalYearContext->viewing();
        $selectedFy = $request->query('fiscal_year_id', $viewingFy?->id);

        $status = $request->query('status');
        $caseTypeId = $request->query('case_type_id');
        $purokId = $request->query('purok_id');
        $residency = $request->query('residency');
        $assignedTo = $request->query('assigned_to');
        $search = trim($request->query('search', ''));

        $query = BarangayCase::query()
            ->visibleTo($user)
            ->with([
                'caseType',
                'purok',
                'fiscalYear',
                'assignedTo',
                'complainants',
                'respondents',
                'activeSummons',
                'complaintIntake',
            ])
            ->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($caseTypeId, fn ($q) => $q->where('case_type_id', $caseTypeId))
            ->when($purokId, fn ($q) => $q->where('purok_id', $purokId))
            ->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))
            ->when($residency, function ($q) use ($residency) {
                $q->whereHas('parties', fn ($p) => $p->where('parties.residency_status', $residency));
            })
            ->when($search, function ($q, $term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('case_number', 'like', "%{$term}%")
                        ->orWhere('title', 'like', "%{$term}%")
                        ->orWhereHas('parties', function ($p) use ($term) {
                            $p->where('full_name', 'like', "%{$term}%")
                                ->orWhere('alias', 'like', "%{$term}%");
                        });
                });
            })
            ->orderBy('filed_on', 'desc')
            ->orderBy('id', 'desc');

        $cases = $query->paginate(20)->withQueryString();

        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->get();
        $puroks = Purok::query()->orderBy('name')->get();
        $staffMembers = User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission('cases.view'));

        return view('admin.cases.index', compact(
            'cases',
            'caseTypes',
            'puroks',
            'staffMembers',
            'selectedFy',
            'status',
            'caseTypeId',
            'purokId',
            'residency',
            'assignedTo',
            'search'
        ));
    }

    /**
     * Export filtered docket cases as streaming CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $viewingFy = $this->fiscalYearContext->viewing();
        $selectedFy = $request->query('fiscal_year_id', $viewingFy?->id);

        $cases = BarangayCase::query()
            ->visibleTo($user)
            ->with(['caseType', 'complainants', 'respondents', 'fiscalYear'])
            ->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))
            ->orderBy('filed_on', 'desc')
            ->get();

        $fileName = 'cases-docket-'.now()->format('Ymd-His').'.csv';

        return Response::stream(function () use ($cases) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Case Number',
                'Fiscal Year',
                'Case Type',
                'Title',
                'Status',
                'Filed On',
                'Complainants',
                'Respondents',
                'Confidential',
            ]);

            foreach ($cases as $case) {
                fputcsv($handle, [
                    $case->case_number,
                    $case->fiscalYear?->label ?? 'N/A',
                    $case->caseType?->name ?? 'Unclassified',
                    $case->title,
                    $case->status,
                    $case->filed_on?->format('Y-m-d'),
                    $case->complainants->pluck('full_name')->implode('; '),
                    $case->respondents->pluck('full_name')->implode('; '),
                    $case->is_confidential ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Show the form for docketing a new case (Gated per Decision D-6).
     */
    public function create(Request $request): RedirectResponse
    {
        // Enforce Decision D-6: Cases cannot be created directly without an originating complaint intake
        $sourceIntakeId = $request->query('intake_id');
        if ($sourceIntakeId) {
            $sourceIntake = ComplaintIntake::find($sourceIntakeId);
            if ($sourceIntake) {
                return redirect()->route('admin.complaints.show', $sourceIntake);
            }
        }

        $sourceReportId = $request->query('source_report_id');
        if ($sourceReportId) {
            $params = ['source_report_id' => $sourceReportId];
            if ($request->filled('returnTo')) {
                $params['returnTo'] = $request->query('returnTo');
            }

            return redirect()->route('admin.complaints.create', $params)
                ->with('warning', 'Barangay Cases cannot be created directly from reports (Decision D-6). Please endorse as a Complaint Intake first.');
        }

        return redirect()->route('admin.complaints.index')
            ->with('warning', 'Barangay Cases cannot be created directly (Decision D-6). Every case must originate from an eligible Complaint Intake.');
    }

    /**
     * Store a newly docketed case in storage.
     *
     * Decision D-6: ALL case creation must go through CaseDocketingService via
     * the Complaints module docket action (admin.complaints.docket).
     * This route is fully closed — it redirects unconditionally to prevent
     * bypass of eligibility checks, idempotency guards, and audit logging.
     */
    public function store(Request $request): RedirectResponse
    {
        $sourceIntakeId = $request->input('source_intake_id');

        // If a source_intake_id was supplied, redirect to the proper docket action
        // in the Complaints module, which enforces CaseDocketingService.
        if ($sourceIntakeId && ($intake = ComplaintIntake::find($sourceIntakeId))) {
            return redirect()->route('admin.complaints.show', $intake)
                ->with('warning', 'Cases must be docketed from the Complaint review screen (D-6). Use the "Docket Case" action on the complaint below.');
        }

        // No valid source_intake_id — block entirely.
        return redirect()->route('admin.complaints.index')
            ->with('error', 'Direct case creation is forbidden per Katarungang Pambarangay rule D-6. Cases must originate from an eligible Complaint Intake.');
    }

    /**
     * Display full case workspace.
     */
    public function show(Request $request, BarangayCase $case): View
    {
        $user = $request->user();

        // Enforce confidentiality visibility rule
        if (! BarangayCase::visibleTo($user)->where('id', $case->id)->exists()) {
            abort(404);
        }

        // Throttle audit log for viewing confidential or sensitive case (max 1 per hour per user)
        $cacheKey = "case_view_audit_{$case->id}_{$user->id}";
        if (! Cache::has($cacheKey)) {
            $this->audit->log($user, 'case.viewed', $case);
            Cache::put($cacheKey, true, now()->addMinutes(60));
        }

        $case->load([
            'caseType',
            'fiscalYear',
            'purok',
            'encodedBy',
            'assignedTo',
            'caseParties.party.purok',
            'activeSummons.respondentCaseParty.party',
            'summons.respondentCaseParty.party',
            'summons.servedBy',
            'summons.hearing',
            'summons.issuedBy',
            'hearings.presidedBy',
            'hearings.summons',
            'escalations.destination',
            'escalations.requestedByParty.party',
            'escalations.signedByUser',
            'statusLogs.user',
            'notes.user',
            'sourceReport',
            'claims.certificateBarIssuedBy',
            'claims.sourceComplaint',
        ]);

        $staffMembers = User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission('cases.view'));

        $summonsStats = $this->summonsCounter->forCase($case);
        $nextStep = app(KatarungangPambarangayService::class)->determineNextStep($case);

        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $puroks = Purok::query()->orderBy('name')->get();

        $fy = $this->fiscalYearService->forNewRecord();
        $caseNumberPreview = $this->numberingService->preview('case', $fy);
        $blotterPreview = $this->numberingService->preview('blotter', $fy);

        $linkedCases = RecordLink::query()
            ->where(function ($q) use ($case) {
                $q->where(function ($sub) use ($case) {
                    $sub->where('source_type', BarangayCase::class)->where('source_id', $case->id);
                })->orWhere(function ($sub) use ($case) {
                    $sub->where('target_type', BarangayCase::class)->where('target_id', $case->id);
                });
            })
            ->where('status', 'confirmed')
            ->get()
            ->map(function (RecordLink $link) use ($case) {
                $isSource = ($link->source_type === BarangayCase::class && $link->source_id === $case->id);
                $otherId = $isSource ? $link->target_id : $link->source_id;
                $otherCase = BarangayCase::find($otherId);

                return [
                    'link' => $link,
                    'case' => $otherCase,
                    'relationship_type' => $link->relationship_type,
                    'reason' => $link->reason,
                ];
            })
            ->filter(fn ($item) => $item['case'] !== null);

        return view('admin.cases.show', compact(
            'case',
            'staffMembers',
            'summonsStats',
            'nextStep',
            'caseTypes',
            'puroks',
            'caseNumberPreview',
            'blotterPreview',
            'linkedCases'
        ));
    }

    /**
     * Confirm and docket a case that is in 'for_docketing' status.
     * Generates official case number and blotter reference number strictly at this moment.
     */
    public function docket(Request $request, BarangayCase $case): RedirectResponse
    {
        // 1. Guard against double docketing
        if ($case->status !== CaseStatus::FOR_DOCKETING && ! empty($case->case_number)) {
            return redirect()->route('admin.cases.show', $case)
                ->with('info', "This case is already docketed as {$case->case_number}.");
        }

        // 2. Validate KP eligibility (3 criteria + residency verification method) and docket inputs
        $validated = $request->validate([
            'case_type_id' => ['required', 'exists:case_types,id'],
            'purok_id' => ['nullable', 'exists:puroks,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'message_to_complainant' => ['nullable', 'string', 'max:500'],
            'is_confidential' => ['nullable', 'boolean'],
            'kp_eligibility' => ['required', 'array'],
            'kp_eligibility.same_barangay' => ['accepted'],
            'kp_eligibility.kp_matter' => ['accepted'],
            'kp_eligibility.non_confidential' => ['accepted'],
            'kp_eligibility.residency_verification_method' => ['required', 'string', Rule::in(array_keys(BarangayCase::RESIDENCY_VERIFICATION_METHODS))],
            'kp_eligibility.residency_verification_other' => ['nullable', 'required_if:kp_eligibility.residency_verification_method,other', 'string', 'max:255'],
        ], [
            'case_type_id.required' => 'Official Case Type is required before docketing.',
            'kp_eligibility.required' => 'KP eligibility screening must be completed before docketing.',
            'kp_eligibility.same_barangay.accepted' => 'KP eligibility requires confirming territorial jurisdiction and complainant residency.',
            'kp_eligibility.kp_matter.accepted' => 'KP eligibility requires confirming the dispute falls under Lupon jurisdiction.',
            'kp_eligibility.non_confidential.accepted' => 'Disputes involving VAWC, child abuse, or urgent police matters cannot be docketed under KP.',
            'kp_eligibility.residency_verification_method.required' => 'Please select how complainant residency was verified.',
            'kp_eligibility.residency_verification_method.in' => 'Selected residency verification method is invalid.',
            'kp_eligibility.residency_verification_other.required_if' => 'Please specify the residency verification method when "Other" is selected.',
        ]);

        $method = $validated['kp_eligibility']['residency_verification_method'];
        $eligibilityChecklist = [
            'same_barangay' => true,
            'kp_matter' => true,
            'non_confidential' => true,
            'residency_verification_method' => $method,
            'residency_verification_other' => $method === 'other'
                ? trim((string) ($validated['kp_eligibility']['residency_verification_other'] ?? ''))
                : null,
            'screened_by' => $request->user()->id,
            'screened_at' => now()->toIso8601String(),
        ];

        $docketedCase = DB::transaction(function () use ($case, $validated, $eligibilityChecklist, $request) {
            $locked = BarangayCase::where('id', $case->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new \DomainException('Case record not found.');
            }

            // Generate official numbers strictly at this moment
            $fy = $this->fiscalYearService->forNewRecord();
            $caseNumber = $this->numberingService->next('case', $fy);
            $blotterNumber = $this->numberingService->next('blotter', $fy);
            $caseType = CaseType::findOrFail($validated['case_type_id']);

            $oldStatus = $locked->status;
            $updatedTitle = "{$caseType->name}: ".preg_replace('/^[^:]+:\s*/', '', $locked->title);

            $locked->update([
                'case_number' => $caseNumber,
                'blotter_record_number' => $blotterNumber,
                'case_type_id' => $caseType->id,
                'purok_id' => $validated['purok_id'] ?? $locked->purok_id,
                'assigned_to' => $validated['assigned_to'] ?? $locked->assigned_to,
                'title' => substr($updatedTitle, 0, 150),
                'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
                'eligibility_checklist' => $eligibilityChecklist,
                'status' => CaseStatus::FILED,
                'filed_on' => now()->toDateString(),
            ]);

            // Update linked complaint intake if exists
            if ($locked->complaintIntake) {
                $locked->complaintIntake->update([
                    'status' => 'docketed',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                ]);
            }

            // Record status transition log
            CaseStatusLog::create([
                'case_id' => $locked->id,
                'user_id' => $request->user()->id,
                'from_status' => $oldStatus,
                'to_status' => CaseStatus::FILED,
                'note' => "Case officially docketed as {$caseNumber} (Blotter Ref: {$blotterNumber}).".(! empty($validated['message_to_complainant']) ? ' Note: '.$validated['message_to_complainant'] : ''),
                'created_at' => now(),
            ]);

            $this->audit->log(
                by: $request->user(),
                action: 'case.docketed',
                subject: $locked,
                old: ['status' => $oldStatus, 'case_number' => null],
                new: ['status' => CaseStatus::FILED, 'case_number' => $caseNumber, 'blotter_record_number' => $blotterNumber]
            );

            return $locked;
        });

        return redirect()->route('admin.cases.show', $docketedCase)
            ->with('success', "Barangay Case {$docketedCase->case_number} officially docketed (Blotter Ref: {$docketedCase->blotter_record_number}). Proceed to mediation.");
    }

    /**
     * Refer a case that is in 'for_docketing' status outside Lupon jurisdiction.
     */
    public function referDocketing(Request $request, BarangayCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'referral_target' => ['required', 'string', 'max:150'],
            'referral_reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $fullReason = "Referred to {$validated['referral_target']}: {$validated['referral_reason']}";

        $oldStatus = $case->status;
        $case->update([
            'status' => CaseStatus::REFERRED,
            'outcome_note' => $fullReason,
        ]);

        if ($case->complaintIntake) {
            $case->complaintIntake->update([
                'status' => 'referred',
                'outcome_reason' => $fullReason,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }

        CaseStatusLog::create([
            'case_id' => $case->id,
            'user_id' => $request->user()->id,
            'from_status' => $oldStatus,
            'to_status' => CaseStatus::REFERRED,
            'note' => $fullReason,
            'created_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'case.referred_from_docketing',
            subject: $case,
            old: ['status' => $oldStatus],
            new: ['status' => CaseStatus::REFERRED, 'outcome_note' => $fullReason]
        );

        return redirect()->route('admin.cases.show', $case)
            ->with('status', "Case formally referred to {$validated['referral_target']}.");
    }

    /**
     * Mark a case in 'for_docketing' status as not proceeding (exempt matter, outside jurisdiction, etc.).
     */
    public function notProceeding(Request $request, BarangayCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:150'],
            'explanation' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $fullReason = $validated['reason'].': '.$validated['explanation'];

        $oldStatus = $case->status;
        $case->update([
            'status' => CaseStatus::NOT_PROCEEDING,
            'outcome_note' => $fullReason,
        ]);

        if ($case->complaintIntake) {
            $case->complaintIntake->update([
                'status' => 'rejected',
                'outcome_reason' => $fullReason,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }

        CaseStatusLog::create([
            'case_id' => $case->id,
            'user_id' => $request->user()->id,
            'from_status' => $oldStatus,
            'to_status' => CaseStatus::NOT_PROCEEDING,
            'note' => $fullReason,
            'created_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'case.not_proceeding',
            subject: $case,
            old: ['status' => $oldStatus],
            new: ['status' => CaseStatus::NOT_PROCEEDING, 'outcome_note' => $fullReason]
        );

        return redirect()->route('admin.cases.show', $case)
            ->with('status', 'Case marked as not proceeding.');
    }

    /**
     * Show form for editing case particulars.
     */
    public function edit(BarangayCase $case): View
    {
        $this->fiscalYearGuard->assertWritable($case);

        if (! BarangayCase::visibleTo(request()->user())->where('id', $case->id)->exists()) {
            abort(404);
        }

        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->get();
        $puroks = Purok::query()->orderBy('name')->get();

        return view('admin.cases.edit', compact('case', 'caseTypes', 'puroks'));
    }

    /**
     * Update case particulars.
     */
    public function update(Request $request, BarangayCase $case): RedirectResponse
    {
        $this->fiscalYearGuard->assertWritable($case);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'case_type_id' => ['required', 'exists:case_types,id'],
            'incident_date' => ['nullable', 'date', 'before_or_equal:filed_on'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'purok_id' => ['nullable', 'exists:puroks,id'],
            'narrative' => ['required', 'string', 'min:20', 'max:5000'],
            'is_confidential' => ['nullable', 'boolean'],
        ]);

        $old = $case->only(['title', 'case_type_id', 'incident_date', 'incident_location', 'purok_id', 'narrative', 'is_confidential']);
        $case->update([
            'title' => $validated['title'],
            'case_type_id' => $validated['case_type_id'],
            'incident_date' => $validated['incident_date'] ?? null,
            'incident_location' => $validated['incident_location'] ?? null,
            'purok_id' => $validated['purok_id'] ?? null,
            'narrative' => $validated['narrative'],
            'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
        ]);

        $this->audit->log($request->user(), 'case.updated', $case, $old, $case->only(array_keys($old)));

        return redirect()->route('admin.cases.show', $case)->with('success', 'Case particulars updated successfully.');
    }

    /**
     * Transition case status.
     */
    public function status(Request $request, BarangayCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'to_status' => ['required', 'string', 'in:'.implode(',', CaseStatus::all())],
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->statusService->transition($case, $validated['to_status'], $validated['note'], $request->user());

        return redirect()->route('admin.cases.show', $case)->with('success', 'Case status transitioned successfully.');
    }

    /**
     * Assign mediator or clerk to case.
     */
    public function assign(Request $request, BarangayCase $case): RedirectResponse
    {
        $this->fiscalYearGuard->assertWritable($case);

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        $oldAssignee = $case->assignedTo?->name ?? 'Unassigned';
        $case->update(['assigned_to' => $validated['assigned_to']]);
        $newAssignee = $case->fresh()->assignedTo?->name ?? 'Unassigned';

        $this->audit->log($request->user(), 'case.assigned', $case, ['assigned_to' => $oldAssignee], ['assigned_to' => $newAssignee]);

        return redirect()->route('admin.cases.show', $case)->with('success', "Case assigned to {$newAssignee}.");
    }

    /**
     * Store internal staff note.
     */
    public function storeNote(Request $request, BarangayCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:3', 'max:3000'],
        ]);

        CaseNote::create([
            'case_id' => $case->id,
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        $this->audit->log($request->user(), 'case.note_added', $case, [], ['note_length' => strlen($validated['body'])]);

        return redirect()->route('admin.cases.show', $case)->with('success', 'Case note recorded.');
    }

    /**
     * Render printable case docket summary.
     */
    public function print(BarangayCase $case): View
    {
        if (! BarangayCase::visibleTo(request()->user())->where('id', $case->id)->exists()) {
            abort(404);
        }

        $case->load([
            'caseType',
            'fiscalYear',
            'purok',
            'complainants',
            'respondents',
            'witnesses',
            'statusLogs.user',
            'summons',
            'hearings',
        ]);

        return view('admin.cases.print', compact('case'));
    }

    /**
     * Update first meeting date to initiate statutory mediation clock.
     */
    public function updateFirstMeeting(Request $request, BarangayCase $case): RedirectResponse
    {
        $this->fiscalYearGuard->assertWritable($case);

        $validated = $request->validate([
            'first_meeting_on' => ['required', 'date'],
        ]);

        $old = ['first_meeting_on' => $case->first_meeting_on?->toDateString()];
        $case->update(['first_meeting_on' => $validated['first_meeting_on']]);

        $this->audit->log($request->user(), 'case.first_meeting_updated', $case, $old, ['first_meeting_on' => $validated['first_meeting_on']]);

        return redirect()->route('admin.cases.show', $case)
            ->with('success', 'First meeting date recorded. Statutory mediation clock initiated.');
    }

    /**
     * Hook to convert a problem report into a blotter case (Gated per Decision D-6).
     */
    public function convertFromReport(Request $request, Report $report): RedirectResponse
    {
        return redirect()->route('admin.complaints.create', [
            'source_report_id' => $report->id,
        ])->with('warning', 'Community reports cannot be converted directly into Barangay Cases (Decision D-6). Please endorse as a Complaint Intake first.');
    }
}
