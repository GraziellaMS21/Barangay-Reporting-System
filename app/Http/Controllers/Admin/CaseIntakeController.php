<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\Purok;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Cases\CaseDocketingService;
use App\Services\FiscalYearService;
use App\Services\GeminiService;
use App\Services\NumberingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CaseIntakeController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected NumberingService $numberingService,
        protected GeminiService $gemini,
        protected CaseDocketingService $docketingService
    ) {}

    /**
     * Display full details of a pending citizen complaint intake with AI suggestions.
     */
    public function show(ComplaintIntake $intake): View
    {
        $caseTypes = CaseType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $puroks = Purok::query()->orderBy('name')->get();
        $staffUsers = User::query()->where('is_active', true)->orderBy('name')->get();

        $fy = $this->fiscalYearService->forNewRecord();
        $blotterPreview = $this->numberingService->preview('blotter', $fy);
        $caseNumberPreview = $this->numberingService->preview('case', $fy);

        return view('admin.cases.intakes.show', [
            'intake' => $intake,
            'caseTypes' => $caseTypes,
            'puroks' => $puroks,
            'staffUsers' => $staffUsers,
            'blotterPreview' => $blotterPreview,
            'caseNumberPreview' => $caseNumberPreview,
        ]);
    }

    /**
     * Re-trigger AI extraction for this complaint intake.
     */
    public function retryAi(Request $request, ComplaintIntake $intake): RedirectResponse
    {
        if ($intake->isParticularsReadOnly()) {
            return back()->with('error', 'This complaint is read-only.');
        }

        $this->gemini->analyzeComplaint($intake, $request->user(), retry: true);

        return back()->with('status', 'AI analysis was re-triggered for this complaint intake.');
    }

    /**
     * Docket the complaint intake as an official Katarungang Pambarangay case.
     */
    public function docket(Request $request, ComplaintIntake $intake): RedirectResponse
    {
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

        $case = $this->docketingService->docketComplaint($intake, $validated, $request->user());

        return redirect()->route('admin.cases.show', $case)
            ->with('success', "Case {$case->case_number} docketed. Next: print the complaint for signing.");

        return redirect()->route('admin.cases.show', $case)
            ->with('success', "Case {$case->case_number} docketed. Next: print the complaint for signing.");
    }

    /**
     * Reject or redirect a citizen complaint intake with a mandatory reason.
     */
    public function reject(Request $request, ComplaintIntake $intake): RedirectResponse
    {
        $validated = $request->validate([
            'outcome_reason' => ['required', 'string', 'max:50'],
            'explanation_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $fullReason = $validated['outcome_reason'].': '.$validated['explanation_note'];

        $oldStatus = $intake->status;
        $intake->update([
            'status' => 'rejected',
            'outcome_reason' => $fullReason,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->log(
            by: $request->user(),
            action: 'complaint_intake.rejected',
            subject: $intake,
            old: ['status' => $oldStatus],
            new: ['status' => 'rejected', 'reason' => $fullReason]
        );

        return redirect()->route('admin.cases.index', ['tab' => 'pending_intake'])
            ->with('status', 'Complaint intake request was successfully rejected.');
    }
}
