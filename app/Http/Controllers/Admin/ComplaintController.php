<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarangayCase;
use App\Models\Complaint;
use App\Models\FiscalYear;
use App\Services\NumberingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ComplaintController extends Controller
{
    public function index()
    {
        $complaints = Complaint::with(['complainantParty', 'respondentParty'])->latest()->paginate(25);

        return view('admin.complaints.index', compact('complaints'));
    }

    public function create()
    {
        return view('admin.complaints.create');
    }

    public function store(Request $request, NumberingService $numbering)
    {
        $validated = $request->validate([
            'nature' => ['nullable', 'string', 'max:255'],
            'narrative' => ['required', 'string', 'min:5'],
            'incident_location' => ['nullable', 'string', 'max:500'],
            'purok_id' => ['nullable', 'integer', 'exists:puroks,id'],
            'incident_datetime' => ['nullable', 'date'],
            'source' => ['required', 'string', 'in:online_intake,walk_in,concern_handoff,referral'],
            'source_report_id' => ['nullable', 'integer', 'exists:reports,id'],
            'complaint_intake_id' => ['nullable', 'integer', 'exists:complaint_intakes,id'],
            'blotter_entry_id' => ['nullable', 'integer', 'exists:blotter_entries,id'],
        ]);

        $fy = FiscalYear::orderByDesc('id')->first();
        abort_unless($fy, 422, 'No fiscal year configured.');

        $complaint = Complaint::create([
            'complaint_number' => $numbering->next('complaint', $fy),
            'fiscal_year_id' => $fy->id,
            'source' => $validated['source'],
            'source_report_id' => $validated['source_report_id'] ?? null,
            'complaint_intake_id' => $validated['complaint_intake_id'] ?? null,
            'blotter_entry_id' => $validated['blotter_entry_id'] ?? null,
            'nature' => $validated['nature'] ?? null,
            'narrative' => $validated['narrative'],
            'incident_datetime' => $validated['incident_datetime'] ?? null,
            'incident_location' => $validated['incident_location'] ?? null,
            'purok_id' => $validated['purok_id'] ?? null,
            'intake_status' => 'draft',
            'assigned_intake_officer_id' => Auth::id(),
        ]);

        return redirect()->route('admin.complaints.show', $complaint)->with('success', 'Complaint created.');
    }

    public function show(Complaint $complaint)
    {
        $complaint->load(['complainantParty', 'respondentParty', 'blotterEntry', 'case', 'purok']);

        return view('admin.complaints.show', compact('complaint'));
    }

    public function assess(Request $request, Complaint $complaint)
    {
        $validated = $request->validate([
            'assessment_notes' => ['nullable', 'string', 'max:2000'],
            'intake_status' => ['required', 'string', 'in:under_assessment,accepted,referred,returned_for_correction,withdrawn,concluded'],
            'acceptance_decision' => ['nullable', 'string', 'max:50'],
            'acceptance_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $complaint->update([
            'intake_status' => $validated['intake_status'],
            'assessment_notes' => $validated['assessment_notes'] ?? $complaint->assessment_notes,
            'acceptance_decision' => $validated['acceptance_decision'] ?? $complaint->acceptance_decision,
            'acceptance_reason' => $validated['acceptance_reason'] ?? $complaint->acceptance_reason,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Assessment saved.');
    }

    public function endorse(Request $request, Complaint $complaint, NumberingService $numbering)
    {
        abort_unless($complaint->intake_status === 'accepted', 422, 'Only accepted complaints may be endorsed.');
        abort_unless($complaint->case_id === null, 422, 'This complaint already has a case.');

        $fy = $complaint->fiscalYear ?? FiscalYear::orderByDesc('id')->first();
        abort_unless($fy, 422, 'No fiscal year configured.');

        DB::transaction(function () use ($complaint, $fy, $numbering) {
            $case = BarangayCase::create([
                'case_number' => $numbering->next('case', $fy),
                'fiscal_year_id' => $fy->id,
                'case_type_id' => null,
                'source' => 'walk_in',
                'source_report_id' => $complaint->source_report_id,
                'title' => $complaint->nature ?: 'Complaint '.$complaint->complaint_number,
                'narrative' => $complaint->narrative ?: '',
                'filed_on' => now()->toDateString(),
                'status' => 'filed',
                'encoded_by' => Auth::id(),
                'record_type' => 'complaint',
            ]);

            $complaint->update([
                'case_id' => $case->id,
                'endorsed_by' => Auth::id(),
                'endorsed_at' => now(),
            ]);
        });

        return back()->with('success', 'Complaint endorsed; Barangay Case created.');
    }
}
