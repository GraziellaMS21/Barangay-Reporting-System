<?php

use App\Models\BarangayCase;
use App\Models\BlotterEntry;
use App\Models\Complaint;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Copy blotter-type cases to blotter_entries (keep originals).
        foreach (BarangayCase::where('record_type', 'blotter')->get() as $c) {
            if (BlotterEntry::where('blotter_number', $c->case_number)->exists()) {
                continue;
            }
            $fy = $c->fiscal_year_id ? FiscalYear::find($c->fiscal_year_id) : FiscalYear::orderByDesc('id')->first();
            BlotterEntry::create([
                'blotter_number' => $c->case_number,
                'fiscal_year_id' => $fy?->id ?? FiscalYear::orderByDesc('id')->first()->id,
                'source' => 'concern_handoff',
                'source_report_id' => $c->source_report_id,
                'incident_datetime' => $c->incident_date,
                'reported_datetime' => $c->filed_on ?? now(),
                'reporting_person' => null,
                'persons_involved' => null,
                'description' => $c->narrative ?: ($c->title ?: 'Legacy blotter entry'),
                'incident_location' => $c->incident_location,
                'purok_id' => $c->purok_id,
                'receiving_officer_id' => $c->encoded_by ?? DB::table('users')->value('id'),
                'recording_officer_id' => $c->encoded_by ?? DB::table('users')->value('id'),
                'status' => 'recorded',
            ]);
        }

        // Copy complaint_intakes to complaints (keep originals).
        foreach (ComplaintIntake::all() as $intake) {
            if ($intake->case_id && Complaint::where('case_id', $intake->case_id)->exists()) {
                continue;
            }
            $fy = FiscalYear::orderByDesc('id')->first();
            abort_unless($fy, 422, 'No fiscal year configured.');
            Complaint::create([
                'complaint_number' => 'CMP-LEGACY-'.$intake->id,
                'fiscal_year_id' => $fy->id,
                'source' => 'online_intake',
                'source_report_id' => null,
                'complaint_intake_id' => $intake->id,
                'blotter_entry_id' => null,
                'complainant_party_id' => null,
                'respondent_party_id' => null,
                'nature' => $intake->nature_of_dispute ?? null,
                'narrative' => $intake->details ?? ($intake->statement ?? 'Legacy complaint intake'),
                'incident_datetime' => null,
                'incident_location' => null,
                'purok_id' => null,
                'intake_status' => 'under_assessment',
                'assigned_intake_officer_id' => null,
            ]);
        }
    }

    public function down(): void
    {
        // No-op: keep copied data.
    }
};
