<?php

namespace Tests\Feature;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Hearing;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\Summons;
use App\Models\User;
use App\Support\CaseStatus;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormalRecordsEndToEndLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected User $unprivilegedUser;

    protected FiscalYear $fy;

    protected CaseType $caseType;

    protected Purok $purok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RequiredDataSeeder::class);

        $this->fy = FiscalYear::firstOrCreate(
            ['year' => 2026],
            ['label' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'active']
        );

        $this->caseType = CaseType::first() ?? CaseType::create([
            'name' => 'Boundary Dispute',
            'slug' => 'boundary-dispute',
            'is_active' => true,
        ]);

        $this->purok = Purok::first() ?? Purok::create(['name' => 'Purok 1']);

        // Authorized staff with all case-related permissions
        $this->staff = User::factory()->staff()->create([
            'is_active' => true,
        ]);
        $permissions = Permission::query()->pluck('id');
        $this->staff->permissions()->sync($permissions);

        // Unprivileged staff with only dashboard view
        $this->unprivilegedUser = User::factory()->staff()->create([
            'is_active' => true,
        ]);
        $dashPerm = Permission::where('slug', 'dashboard.view')->first();
        if ($dashPerm) {
            $this->unprivilegedUser->permissions()->sync([$dashPerm->id]);
        }
    }

    /**
     * FC3.5.1: Full end-to-end Katarungang Pambarangay dispute lifecycle.
     * Walk-in complaint creation (D-7) -> Staff review & docketing (D-6)
     * -> Sworn signing -> Mediation hearing & summons -> Summons service
     * -> Hearing outcome (amicable settlement) -> Signed settlement (10-day repudiation window)
     * -> Repudiation window expiry & court transmittal -> Complete audit trail.
     */
    public function test_end_to_end_dispute_lifecycle_from_complaint_to_settlement_and_court_transmittal(): void
    {
        // 1. Staff creates walk-in complaint with official CMP- sequence (D-7)
        $complaintRes = $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'complainant_name' => 'Danilo Manalo',
            'complainant_contact' => '0917-555-1234',
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'purok_id' => $this->purok->id,
            'respondent_name' => 'Rolando Cortez',
            'respondent_contact' => '0918-555-5678',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Concrete perimeter wall encroached 1.5 meters into complainant property boundary.',
            'rights_violated' => 'Property boundary and peaceful possession.',
            'relief_requested' => 'Demolition of encroachment and restoration of boundary marker.',
            'source' => 'walk_in',
        ]);
        $complaintRes->assertRedirect();

        $intake = ComplaintIntake::where('complainant_name', 'Danilo Manalo')->firstOrFail();
        $this->assertEquals('walk_in', $intake->source);
        $this->assertNotNull($intake->complaint_number);
        $this->assertStringStartsWith('CMP-', $intake->complaint_number);
        $this->assertEquals('pending', $intake->status);

        // 2. Staff review & docketing under D-6 with 4 affirmative eligibility checks
        $docketRes = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), [
            'case_type_id' => $this->caseType->id,
            'what_happened' => 'Encroachment verified upon ocular assessment by barangay desk officer.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $intake->refresh();
        $this->assertEquals('docketed', $intake->status);
        $this->assertNotNull($intake->case_id);

        $case = BarangayCase::findOrFail($intake->case_id);
        $this->assertMatchesRegularExpression('/^CASE-\d{4}-\d{5}$/', $case->case_number);
        $this->assertEquals(CaseStatus::FILED, $case->status);
        $docketRes->assertRedirect(route('admin.cases.show', $case));

        // Two-way link verification
        $this->assertEquals($case->id, $intake->fresh()->case_id);
        $this->assertEquals($intake->id, $case->fresh()->complaintIntake->id);

        // 3. Milestone 1: Mark signed complaint received (in-person sworn signing)
        $signRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.mark-signed-complaint', $case), [
            'signed_at' => now()->toDateString(),
            'received_by' => 'Punong Barangay',
            'notes' => 'Complainant verified identification and executed KP Form No. 1.',
        ]);
        $signRes->assertRedirect(route('admin.cases.show', $case));
        $case->refresh();
        $this->assertNotNull($case->complaint_signed_received_at);
        $this->assertEquals('Punong Barangay', $case->complaint_signed_received_by);

        // 4. Milestone 2: Schedule mediation hearing and issue summons #1
        $hearingDate = now()->addDays(3)->setTime(9, 30)->format('Y-m-d\TH:i');
        $schedRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.schedule-and-issue-summons', $case), [
            'scheduled_at' => $hearingDate,
            'venue' => 'Barangay Calarian Hall - Session Hall',
            'notes' => 'Initial mediation proceeding before the Punong Barangay.',
            'notify_channels' => 1,
        ]);
        $schedRes->assertRedirect(route('admin.cases.show', $case));

        $case->refresh();
        $this->assertEquals(CaseStatus::IN_MEDIATION, $case->status);

        $hearing = Hearing::where('case_id', $case->id)->firstOrFail();
        $summons = Summons::where('case_id', $case->id)->firstOrFail();
        $this->assertEquals($hearing->id, $summons->hearing_id);

        // 5. Milestone 3: Record summons service
        $serveRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.record-summons-service', $case), [
            'summons_id' => $summons->id,
            'served_at' => now()->toDateString(),
            'service_method' => 'personal',
            'served_by' => 'Tanod Juan',
        ]);
        $serveRes->assertRedirect(route('admin.cases.show', $case));
        $summons->refresh();
        $this->assertNotNull($summons->served_on);
        $this->assertEquals('received', $summons->service_result);
        $this->assertEquals('personal', $summons->service_method);
        $this->assertEquals('personal', $case->fresh()->summons_service_status);

        // 6. Milestone 4: Record hearing outcome (amicable settlement reached)
        $outcomeRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.record-hearing-outcome', $case), [
            'hearing_id' => $hearing->id,
            'outcome' => 'settled',
            'complainant_present' => 1,
            'respondent_present' => 1,
            'notes' => 'Both parties mutually agreed on property boundary correction.',
        ]);
        $outcomeRes->assertRedirect(route('admin.cases.show', $case));
        $case->refresh();
        $this->assertEquals(CaseStatus::SETTLED, $case->status);

        // 7. Milestone 5: Mark signed settlement & verify statutory 10-day repudiation window
        $settleRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.mark-signed-settlement', $case), [
            '_workflow_modal' => 'modal-mark-signed-settlement',
            'settled_on' => now()->toDateString(),
            'terms' => 'Respondent agreed to adjust fence line by 1.5 meters within 20 days and pay PHP 2,500 restitution.',
            'settlement_amount' => 2500,
        ]);
        $settleRes->assertRedirect(route('admin.cases.show', $case));

        $case->refresh();
        $this->assertNotNull($case->settled_on);
        $this->assertNotNull($case->repudiation_ends_at);
        $this->assertEquals(2500.00, (float) $case->settlement_amount);

        // Verify case show view displays repudiation window active
        $repudiationView = $this->actingAs($this->staff)->get(route('admin.cases.show', $case));
        $repudiationView->assertOk();
        $repudiationView->assertSee('Signed · 10-Day Repudiation Window');

        // 8. Milestone 6: Fast forward past 10-day window and mark transmitted to court
        $case->update([
            'settled_on' => now()->subDays(12)->toDateString(),
            'repudiation_ends_at' => now()->subDays(2),
        ]);

        $transmitRes = $this->actingAs($this->staff)->post(route('admin.cases.workflow.mark-court-transmitted', $case), [
            'transmitted_at' => now()->toDateString(),
        ]);
        $transmitRes->assertRedirect(route('admin.cases.show', $case));

        $completedView = $this->actingAs($this->staff)->get(route('admin.cases.show', $case));
        $completedView->assertOk();
        $completedView->assertSee('Completed · Final & Executory');
        $completedView->assertSee('Final · Transmitted to MTC');

        // 9. Comprehensive audit trail assertions across all lifecycle milestones
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint_intake.created',
            'model_id' => $intake->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint_intake.docketed',
            'model_id' => $intake->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.signed_complaint_received',
            'model_id' => $case->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.hearing_and_summons_issued',
            'model_id' => $case->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.summons_service_recorded',
            'model_id' => $case->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.hearing_outcome_recorded',
            'model_id' => $case->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.settlement_signed_received',
            'model_id' => $case->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.transmitted_to_court',
            'model_id' => $case->id,
        ]);
    }

    /**
     * FC3.2.1: Concern report to blotter handoff pre-fills data and maintains blotter independence.
     * Verifies that recording a blotter entry from a community report does NOT create a case.
     */
    public function test_concern_to_blotter_handoff_prefill_and_blotter_independence_from_cases(): void
    {
        $category = Category::firstOrCreate(['name' => 'Disturbance', 'slug' => 'disturbance']);
        $report = Report::create([
            'tracking_code' => 'BRG-COMM0001',
            'description' => 'Unregulated construction activity blocking drainage canal near block 5.',
            'category_id' => $category->id,
            'status' => 'under_review',
            'fiscal_year_id' => $this->fy->id,
        ]);

        // Access blotter create with source_report_id
        $createRes = $this->actingAs($this->staff)->get(route('admin.blotter.create', ['source_report_id' => $report->id]));
        $createRes->assertOk();
        $createRes->assertSee('Create Official Blotter Entry');
        $createRes->assertSee($report->tracking_code);

        $initialCaseCount = BarangayCase::count();

        // Submit blotter entry linked to community report
        $storeRes = $this->actingAs($this->staff)->post(route('admin.blotter.store'), [
            'source_report_id' => $report->id,
            'source' => 'concern_handoff',
            'incident_date' => now()->toDateString(),
            'incident_time' => '11:00 AM',
            'purok_id' => $this->purok->id,
            'incident_location' => 'Block 5 Drainage Canal',
            'incident_type' => 'Obstruction / Public Disturbance',
            'reporter_name' => 'Concerned Resident',
            'reporter_contact' => '0919-888-7777',
            'reporter_address' => 'Purok 1, Calarian',
            'respondent_name' => 'Subcontractor Crew',
            'respondent_details' => 'Construction team working on private commercial garage',
            'narrative' => 'Dumping aggregate materials on community open drainage.',
        ]);

        $blotter = Blotter::where('source_report_id', $report->id)->firstOrFail();
        $this->assertEquals('concern_handoff', $blotter->source);
        $this->assertEquals('recorded', $blotter->status);
        $this->assertNotEmpty($blotter->blotter_number);
        $this->assertMatchesRegularExpression('/^BLOT-2026-\d{4}$/', $blotter->blotter_number);
        $storeRes->assertRedirect(route('admin.blotter.show', $blotter));

        // FC3.2 INDEPENDENCE: Assert NO BarangayCase was automatically created
        $this->assertEquals($initialCaseCount, BarangayCase::count());

        // Append official supplement
        $amendRes = $this->actingAs($this->staff)->post(route('admin.blotter.amend', $blotter), [
            'statement' => 'Barangay Kagawad conducted site inspection and issued stop-work notice pending permit verification.',
        ]);
        $amendRes->assertRedirect(route('admin.blotter.show', $blotter));

        $blotter->refresh();
        $this->assertEquals('amended', $blotter->status);
        $this->assertCount(1, $blotter->supplements);
        $this->assertEquals('Barangay Kagawad conducted site inspection and issued stop-work notice pending permit verification.', $blotter->supplements[0]['statement']);

        // Show page renders source report link
        $showRes = $this->actingAs($this->staff)->get(route('admin.blotter.show', $blotter));
        $showRes->assertOk();
        $showRes->assertSee($report->tracking_code);
        $showRes->assertSee(route('admin.reports.show', $report));

        // Verify blotter audit trail
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'blotter.created',
            'model_id' => $blotter->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'blotter.amended',
            'model_id' => $blotter->id,
        ]);
    }

    /**
     * FC3.5.2: Explicit inter-record links without historical fabrication.
     * Cases linked to complaint display official link.
     * Legacy cases display logic-based marker and NEVER fabricate CMP-$id.
     * Blotters without report display clean state without phantom links.
     */
    public function test_explicit_inter_record_links_without_fabricated_historical_data(): void
    {
        // 1. Complaint-linked case
        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-EXPL0001',
            'source' => 'walk_in',
            'complaint_number' => 'CMP-2026-0042',
            'complainant_name' => 'Ferdinand Marcos',
            'complainant_contact' => '0917-000-1111',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Jose Ramos',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Verbal confrontation regarding boundary ditch.',
            'rights_and_relief' => 'Mediation.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), [
            'case_type_id' => $this->caseType->id,
            'what_happened' => 'Verbal confrontation verified.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $intake->refresh();
        $case = BarangayCase::find($intake->case_id);
        $this->assertNotNull($case);

        $caseView = $this->actingAs($this->staff)->get(route('admin.cases.show', $case));
        $caseView->assertOk();
        $caseView->assertSee('CMP-2026-0042');
        $caseView->assertSee(route('admin.complaints.show', $intake));

        // 2. Legacy Case without originating complaint intake
        $legacyCase = BarangayCase::create([
            'case_number' => 'CASE-2026-77777',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'source' => 'walk_in',
            'title' => 'Historical Unlinked Dispute',
            'narrative' => 'Dispute recorded prior to modular system separation.',
            'filed_on' => '2026-01-15',
            'status' => 'closed',
            'encoded_by' => $this->staff->id,
        ]);

        $legacyView = $this->actingAs($this->staff)->get(route('admin.cases.show', $legacyCase));
        $legacyView->assertOk();
        $legacyView->assertSee('No formal complaint linked (Legacy case record)');
        // Ensure no fabricated CMP- fallback is rendered anywhere
        $legacyView->assertDontSee('CMP-'.$legacyCase->id);

        // 3. Standalone Blotter without community report
        $standaloneBlotter = Blotter::create([
            'blotter_number' => 'BLOT-2026-0055',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'incident_time' => '03:00 PM',
            'reported_at' => now(),
            'purok_id' => $this->purok->id,
            'incident_type' => 'Lost Item',
            'reporter_name' => 'Visitor Juan',
            'narrative' => 'Lost wallet containing national ID near convenience store.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $blotterView = $this->actingAs($this->staff)->get(route('admin.blotter.show', $standaloneBlotter));
        $blotterView->assertOk();
        $blotterView->assertSee('BLOT-2026-0055');
        $blotterView->assertSee('No related complaints, cases, or reports linked to this blotter entry.');
        $blotterView->assertDontSee('CMP-'.$standaloneBlotter->id);
    }

    /**
     * FC3.1.3 & FC3.5.3: Route guards & authorization on restricted documents, settlements, escalations and party directory.
     * Users without permission receive 403 Forbidden.
     * Authorized users receive 200 OK.
     */
    public function test_route_guards_and_permissions_on_printables_escalation_and_party_history(): void
    {
        $case = BarangayCase::factory()->create([
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'status' => CaseStatus::SETTLED,
            'settled_on' => now()->toDateString(),
            'settlement_terms' => 'Parties settled amicably.',
        ]);

        $party = Party::create([
            'full_name' => 'Test Guarded Party',
            'contact_number' => '0917-222-3333',
            'address_line' => 'Calarian',
            'residency_status' => 'resident',
        ]);

        // Unprivileged user accesses protected routes -> 403 Forbidden
        $this->actingAs($this->unprivilegedUser);

        // Printables require cases.view
        $this->get(route('admin.cases.printables.summons', $case))->assertForbidden();
        $this->get(route('admin.cases.printables.settlement', $case))->assertForbidden();

        // Escalation requires cases.escalate
        $this->get(route('admin.cases.escalations.create', $case))->assertForbidden();
        $this->get(route('admin.cases.escalations.cfa', $case))->assertForbidden();

        // Parties directory requires cases.view
        $this->get(route('admin.parties.index'))->assertForbidden();
        $this->get(route('admin.parties.show', $party))->assertForbidden();

        // Party edit/merge requires cases.edit
        $this->get(route('admin.parties.edit', $party))->assertForbidden();
        $this->post(route('admin.parties.merge.store', $party), [])->assertForbidden();

        // Authorized staff accesses protected routes -> 200 OK
        $this->actingAs($this->staff);

        $this->get(route('admin.cases.printables.summons', $case))->assertOk();
        $this->get(route('admin.cases.printables.settlement', $case))->assertOk();
        $this->get(route('admin.cases.escalations.create', $case))->assertOk();
        $this->get(route('admin.parties.index'))->assertOk();
        $this->get(route('admin.parties.show', $party))->assertOk();
        $this->get(route('admin.parties.edit', $party))->assertOk();
    }
}
