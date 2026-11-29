<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlotterEntry;
use App\Models\BlotterSupplement;
use App\Models\FiscalYear;
use App\Models\Report;
use App\Services\NumberingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BlotterController extends Controller
{
    public function index()
    {
        $entries = BlotterEntry::with(['recordingOfficer', 'purok'])->latest()->paginate(25);

        return view('admin.blotter.index', compact('entries'));
    }

    public function create(Request $request)
    {
        $sourceReport = null;
        if ($request->filled('source_report_id')) {
            $sourceReport = Report::find($request->input('source_report_id'));
        }

        return view('admin.blotter.create', compact('sourceReport'));
    }

    public function store(Request $request, NumberingService $numbering)
    {
        $validated = $request->validate([
            'reporting_person' => ['nullable', 'string', 'max:255'],
            'persons_involved' => ['nullable', 'string', 'max:2000'],
            'description' => ['required', 'string', 'min:5'],
            'incident_location' => ['nullable', 'string', 'max:500'],
            'purok_id' => ['nullable', 'integer', 'exists:puroks,id'],
            'incident_datetime' => ['nullable', 'date'],
            'source' => ['required', 'string', 'in:walk_in,concern_handoff,referral,other'],
            'source_report_id' => ['nullable', 'integer', 'exists:reports,id'],
        ]);

        $fy = FiscalYear::orderByDesc('id')->first();
        abort_unless($fy, 422, 'No fiscal year configured.');

        $number = $numbering->next('blotter', $fy);

        $entry = BlotterEntry::create([
            'blotter_number' => $number,
            'fiscal_year_id' => $fy->id,
            'source' => $validated['source'],
            'source_report_id' => $validated['source_report_id'] ?? null,
            'incident_datetime' => $validated['incident_datetime'] ?? null,
            'reported_datetime' => now(),
            'reporting_person' => $validated['reporting_person'] ?? null,
            'persons_involved' => $validated['persons_involved'] ?? null,
            'description' => $validated['description'],
            'incident_location' => $validated['incident_location'] ?? null,
            'purok_id' => $validated['purok_id'] ?? null,
            'receiving_officer_id' => Auth::id(),
            'recording_officer_id' => Auth::id(),
            'status' => 'recorded',
        ]);

        return redirect()->route('admin.blotter.show', $entry)->with('success', 'Blotter entry created.');
    }

    public function show(BlotterEntry $blotter)
    {
        $blotter->load(['supplements.user', 'sourceReport', 'purok', 'receivingOfficer', 'recordingOfficer', 'relatedRecords']);

        return view('admin.blotter.show', compact('blotter'));
    }

    public function supplement(Request $request, BlotterEntry $blotter)
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:2000'],
            'action' => ['nullable', 'string', 'max:100'],
        ]);

        BlotterSupplement::create([
            'blotter_entry_id' => $blotter->id,
            'user_id' => Auth::id(),
            'note' => $validated['note'],
            'action' => $validated['action'] ?? null,
        ]);

        if ($blotter->status === 'recorded') {
            $blotter->update(['status' => 'supplemented']);
        }

        return back()->with('success', 'Supplement recorded.');
    }
}
