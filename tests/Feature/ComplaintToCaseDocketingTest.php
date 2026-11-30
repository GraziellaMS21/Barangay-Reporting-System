<?php

namespace Tests\Feature;

use App\Models\BarangayCase;
use App\Models\CaseParty;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintToCaseDocketingTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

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

        $this->staff = User::factory()->create(['role' => 'staff']);
        $permissions = Permission::whereIn('slug', ['dashboard.view', 'reports.view', 'cases.view', 'cases.create', 'cases.edit'])->get();
        $this->staff->permissions()->sync($permissions);

        $this->caseType = CaseType::first() ?? CaseType::create(['name' => 'Boundary Dispute', 'slug' => 'boundary-dispute', 'is_active' => true]);
        $this->purok = Purok::first() ?? Purok::create(['name' => 'Purok 1']);
    }

    /**
     * FC3.4.1: Docketing an eligible complaint intake creates an official case with two-way linkage.
     */
    public function test_docketing_complaint_creates_official_case_with_two_way_linkage(): void
    {
        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-DOCKET01',
            'source' => 'online_portal',
            'complainant_name' => 'Clara Del Rosario',
            'complainant_contact' => '0917-111-2222',
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Roberto Santos',
            'respondent_contact' => '0918-333-4444',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Severe fence boundary encroachment onto complainant residential garden.',
            'rights_and_relief' => 'Removal of encroaching fence and restoration of boundary markers.',
            'confidentiality_screen_passed' => true,
            'consent_at' => now(),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->assertNull($intake->complaint_number);

        $response = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Severe fence boundary encroachment onto complainant residential garden verified by ocular visit.',
            'why_how_happened' => 'Respondent constructed a concrete wall past the official surveyor boundary.',
            'rights_violated' => 'Property ownership rights under Civil Code.',
            'relief_requested' => 'Demolition of encroaching section and restoration of survey marker.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $response->assertRedirect();

        $freshIntake = $intake->fresh();
        $this->assertEquals('docketed', $freshIntake->status);
        $this->assertNotNull($freshIntake->case_id);
        $this->assertNotNull($freshIntake->complaint_number);
        $this->assertStringStartsWith('CMP-', $freshIntake->complaint_number);
        $this->assertEquals($this->staff->id, $freshIntake->reviewed_by);
        $this->assertNotNull($freshIntake->reviewed_at);

        // Verify BarangayCase creation
        $case = BarangayCase::find($freshIntake->case_id);
        $this->assertNotNull($case);
        $this->assertEquals('complaint_intake', $case->source);
        $this->assertMatchesRegularExpression('/^\d{2}-\d{3}-\d{4}$/', $case->case_number);
        $this->assertEquals('filed', $case->status);
        $this->assertEquals($this->caseType->id, $case->case_type_id);

        // Verify Parties & CaseParty
        $this->assertDatabaseHas('case_parties', [
            'case_id' => $case->id,
            'role' => 'complainant',
        ]);
        $this->assertDatabaseHas('case_parties', [
            'case_id' => $case->id,
            'role' => 'respondent',
        ]);

        $complainantParty = $case->parties()->wherePivot('role', 'complainant')->first();
        $this->assertNotNull($complainantParty);
        $this->assertEquals('Clara Del Rosario', $complainantParty->full_name);

        $respondentParty = $case->parties()->wherePivot('role', 'respondent')->first();
        $this->assertNotNull($respondentParty);
        $this->assertEquals('Roberto Santos', $respondentParty->full_name);

        // Verify Audit Log
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint_intake.docketed',
            'model' => 'App\Models\ComplaintIntake',
            'model_id' => $intake->id,
        ]);
    }

    /**
     * FC3.4.2: Docketing is idempotent; repeated calls do not create duplicate cases.
     */
    public function test_docketing_is_idempotent_and_prevents_duplicate_cases(): void
    {
        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-IDEM0001',
            'source' => 'online_portal',
            'complainant_name' => 'Maria Makiling',
            'complainant_contact' => '0917-000-1111',
            'complainant_address' => 'Upper Calarian',
            'respondent_name' => 'Bernardo Carpio',
            'respondent_address' => 'Upper Calarian',
            'what_happened' => 'Dispute over shared access easement.',
            'rights_and_relief' => 'Reopen blocked easement path.',
            'confidentiality_screen_passed' => true,
            'consent_at' => now(),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $payload = [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Dispute over shared access easement.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ];

        // 1st docketing attempt
        $res1 = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), $payload);
        $res1->assertRedirect();
        $this->assertEquals(1, BarangayCase::count());

        $case1Id = $intake->fresh()->case_id;

        // 2nd docketing attempt on already docketed complaint
        $res2 = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), $payload);
        $res2->assertRedirect(route('admin.cases.show', $case1Id));

        // Ensure no second case was created
        $this->assertEquals(1, BarangayCase::count());
    }

    /**
     * FC3.4.3: Docketing strictly requires all 4 affirmative KP eligibility criteria.
     */
    public function test_docketing_requires_all_four_affirmative_kp_eligibility_criteria(): void
    {
        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-ELIG0001',
            'source' => 'online_portal',
            'complainant_name' => 'Juan Sumulong',
            'complainant_contact' => '0917-555-4444',
            'complainant_address' => 'Lower Calarian',
            'respondent_name' => 'Pedro Paterno',
            'respondent_address' => 'Lower Calarian',
            'what_happened' => 'Boundary wall drainage issue.',
            'rights_and_relief' => 'Fix rainwater discharge.',
            'confidentiality_screen_passed' => true,
            'consent_at' => now(),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // Attempt without same_barangay
        $res = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), [
            'case_type_id' => $this->caseType->id,
            'what_happened' => 'Boundary wall drainage issue.',
            'kp_eligibility' => [
                // 'same_barangay' omitted
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $res->assertSessionHasErrors('kp_eligibility.same_barangay');
        $this->assertEquals(0, BarangayCase::count());
        $this->assertEquals('pending', $intake->fresh()->status);
    }

    /**
     * FC3.4.4: State guards prevent docketing rejected or referred complaints.
     */
    public function test_cannot_docket_rejected_or_referred_complaint(): void
    {
        $rejectedIntake = ComplaintIntake::create([
            'tracking_code' => 'TRK-NO-DOCK-REJ',
            'source' => 'online_portal',
            'complainant_name' => 'Rejected Complainant',
            'complainant_contact' => '0917-333-2222',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Respondent A',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Civil matter out of Lupon jurisdiction.',
            'rights_and_relief' => 'Court filing.',
            'status' => 'rejected',
            'outcome_reason' => 'out_of_jurisdiction: Matter not covered.',
            'consent_at' => now(),
            'submitted_at' => now(),
        ]);

        $res = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $rejectedIntake), [
            'case_type_id' => $this->caseType->id,
            'what_happened' => 'Attempting to docket rejected.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $res->assertSessionHas('error');
        $this->assertEquals(0, BarangayCase::count());
    }

    /**
     * FC3.4.5: Database unique constraint on complaint_intakes.case_id enforces one case per complaint.
     */
    public function test_database_unique_constraint_on_case_id_blocks_duplicate_links(): void
    {
        $case = BarangayCase::create([
            'case_number' => 'CASE-2026-00001',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'source' => 'complaint_intake',
            'title' => 'Test Case vs. Respondent',
            'narrative' => 'Dispute narrative.',
            'filed_on' => now()->toDateString(),
            'status' => 'filed',
            'encoded_by' => $this->staff->id,
        ]);

        $intake1 = ComplaintIntake::create([
            'tracking_code' => 'TRK-UNIQ0001',
            'source' => 'online_portal',
            'complainant_name' => 'First Complainant',
            'complainant_contact' => '0917-111-0001',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Respondent X',
            'respondent_address' => 'Calarian',
            'what_happened' => 'First complaint narrative.',
            'rights_and_relief' => 'First relief.',
            'status' => 'docketed',
            'case_id' => $case->id,
            'consent_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->assertNotNull($intake1->id);

        // Attempt to create a second complaint intake with the exact same case_id
        $this->expectException(QueryException::class);

        ComplaintIntake::create([
            'tracking_code' => 'TRK-UNIQ0002',
            'source' => 'online_portal',
            'complainant_name' => 'Second Complainant',
            'complainant_contact' => '0917-111-0002',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Respondent Y',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Second complaint narrative.',
            'rights_and_relief' => 'Second relief.',
            'status' => 'docketed',
            'case_id' => $case->id, // Duplicate foreign key triggers unique constraint
            'consent_at' => now(),
            'submitted_at' => now(),
        ]);
    }

    /**
     * FC3.4.6: Direct case create route is closed per D-6 and redirects to Complaints index.
     */
    public function test_direct_case_create_route_is_closed_and_redirects_to_complaints(): void
    {
        $response = $this->actingAs($this->staff)->get(route('admin.cases.create'));

        $response->assertRedirect(route('admin.complaints.index'));
        $response->assertSessionHas('warning');
    }

    /**
     * FC3.4.7: Direct case POST without an originating complaint intake is strictly forbidden per D-6.
     */
    public function test_direct_case_store_without_complaint_is_forbidden_and_redirects_to_complaints(): void
    {
        $response = $this->actingAs($this->staff)->post(route('admin.cases.store'), [
            'case_type_id' => $this->caseType->id,
            'filed_on' => now()->toDateString(),
            'narrative' => 'Attempting direct case creation without originating complaint intake.',
            'parties' => [
                ['role' => 'complainant', 'full_name' => 'Direct Complainant', 'residency_status' => 'resident'],
                ['role' => 'respondent', 'full_name' => 'Direct Respondent', 'residency_status' => 'resident'],
            ],
        ]);

        $response->assertRedirect(route('admin.complaints.index'));
        $response->assertSessionHas('error');
        $this->assertEquals(0, BarangayCase::count());
    }

    /**
     * FC3.4.8: Direct convert report to case route is closed per D-6 and redirects to complaints intake.
     */
    public function test_convert_report_to_case_redirects_to_complaints_intake_endorsement(): void
    {
        $category = Category::firstOrCreate(['name' => 'Disturbance', 'slug' => 'disturbance']);
        $report = Report::create([
            'tracking_code' => 'BRG-REPORT01',
            'description' => 'Loud disturbance report.',
            'category_id' => $category->id,
            'status' => 'under_review',
            'fiscal_year_id' => $this->fy->id,
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.reports.convert-to-case', $report));

        $response->assertRedirect(route('admin.complaints.create', ['source_report_id' => $report->id]));
        $response->assertSessionHas('warning');
    }

    /**
     * FC3.4.9: Docketing integrates PartyMatchingService to reuse existing matching parties.
     */
    public function test_docketing_uses_party_matching_service_to_deduplicate_parties(): void
    {
        // Pre-existing party in database
        $existingParty = Party::create([
            'full_name' => 'Guillermo Eleazar',
            'contact_number' => '0917-999-0000',
            'address_line' => 'Purok 1, Calarian',
            'residency_status' => 'resident',
        ]);

        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-MATCH0001',
            'source' => 'online_portal',
            'complainant_name' => 'Guillermo Eleazar', // Exact match
            'complainant_contact' => '0917-999-0000',
            'complainant_address' => 'Purok 1, Calarian',
            'respondent_name' => 'New Respondent Person',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Boundary altercation.',
            'rights_and_relief' => 'Fence removal.',
            'confidentiality_screen_passed' => true,
            'consent_at' => now(),
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.complaints.docket', $intake), [
            'case_type_id' => $this->caseType->id,
            'what_happened' => 'Boundary altercation verified.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
        ]);

        $response->assertRedirect();

        // Ensure PartyMatchingService reused existing party and did not create duplicate
        $matchingParties = Party::where('full_name', 'Guillermo Eleazar')->get();
        $this->assertCount(1, $matchingParties);
        $this->assertEquals($existingParty->id, $matchingParties->first()->id);
    }

    /**
     * FC3.4.10: Walk-in complaint creation under D-7 assigns official CMP- sequence.
     */
    public function test_walk_in_complaint_creation_is_preserved_under_d7(): void
    {
        $response = $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'complainant_name' => 'Walk-in Complainant',
            'complainant_contact' => '0917-444-5555',
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'purok_id' => $this->purok->id,
            'respondent_name' => 'Walk-in Respondent',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Direct walk-in report filed at the barangay hall counter.',
            'rights_violated' => 'Peace and order.',
            'relief_requested' => 'Barangay mediation.',
            'source' => 'walk_in',
        ]);

        $response->assertRedirect();

        $complaint = ComplaintIntake::where('complainant_name', 'Walk-in Complainant')->first();
        $this->assertNotNull($complaint);
        $this->assertEquals('walk_in', $complaint->source);
        $this->assertNotNull($complaint->complaint_number);
        $this->assertStringStartsWith('CMP-', $complaint->complaint_number);
        $this->assertEquals('pending', $complaint->status);
    }

    /**
     * FC3.4.11: Legacy case without originating complaint intake retains legacy marker without fake CMP.
     */
    public function test_legacy_cases_without_complaint_retain_legacy_marker(): void
    {
        $legacyCase = BarangayCase::create([
            'case_number' => 'CASE-2026-99999',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'source' => 'walk_in',
            'title' => 'Legacy Historical Dispute',
            'narrative' => 'Dispute recorded prior to modular separation.',
            'filed_on' => '2026-01-01',
            'status' => 'settled',
            'encoded_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->get(route('admin.cases.show', $legacyCase));

        $response->assertOk();
        $response->assertSee('No formal complaint linked (Legacy case record)');
        $response->assertDontSee('CMP-'.$legacyCase->id);
    }

    /**
     * FC3.4 D-6 bypass: POST /admin/cases with a rejected complaint's source_intake_id must
     * redirect to the complaints show screen and must NOT create any new BarangayCase.
     */
    public function test_case_store_with_rejected_complaint_redirects_and_creates_no_case(): void
    {
        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-REJECT01',
            'source' => 'online_portal',
            'complainant_name' => 'Rejectee Dela Cruz',
            'complainant_contact' => '0917-000-1111',
            'complainant_address' => 'Purok 1, Calarian',
            'respondent_name' => 'Opposing Party',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Dismissed complaint narrative.',
            'rights_and_relief' => 'No relief applicable.',
            'consent_at' => now(),
            'status' => 'rejected', // Already rejected — must not be docketed via any route
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.cases.store'), [
            'source_intake_id' => $intake->id,
            'case_type_id' => $this->caseType->id,
            'filed_on' => now()->toDateString(),
            'narrative' => 'Attempting to bypass D-6 with a rejected intake.',
        ]);

        // D-6: redirect to complaints show, no case created
        $response->assertRedirect(route('admin.complaints.show', $intake));
        $response->assertSessionHas('warning');
        $this->assertSame(0, BarangayCase::count());

        // Intake must remain rejected — not changed by this POST
        $this->assertSame('rejected', $intake->fresh()->status);
    }

    /**
     * FC3.4 D-6 bypass: POST /admin/cases with an already-docketed complaint's source_intake_id
     * must redirect and must NOT create any additional BarangayCase (idempotency guard).
     */
    public function test_case_store_with_docketed_complaint_redirects_and_creates_no_additional_case(): void
    {
        // Pre-existing case (simulating a case already docketed via the proper service)
        $existingCase = BarangayCase::create([
            'case_number' => 'CASE-2026-D6TEST',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'title' => 'Pre-existing docketed case',
            'narrative' => 'Properly created via CaseDocketingService.',
            'filed_on' => now()->toDateString(),
            'encoded_by' => $this->staff->id,
            'status' => 'filed',
        ]);

        $intake = ComplaintIntake::create([
            'tracking_code' => 'TRK-DOCKED01',
            'source' => 'online_portal',
            'complainant_name' => 'Already Docketed Party',
            'complainant_contact' => '0917-999-8888',
            'complainant_address' => 'Purok 1, Calarian',
            'respondent_name' => 'Respondent B',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => 'Complaint already processed.',
            'rights_and_relief' => 'Already resolved.',
            'consent_at' => now(),
            'status' => 'docketed',
            'case_id' => $existingCase->id,  // Already linked to a case
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.cases.store'), [
            'source_intake_id' => $intake->id,
            'case_type_id' => $this->caseType->id,
            'filed_on' => now()->toDateString(),
            'narrative' => 'Attempting to bypass D-6 with an already-docketed intake.',
        ]);

        // D-6: redirect to complaints show, no additional case created
        $response->assertRedirect(route('admin.complaints.show', $intake));
        $response->assertSessionHas('warning');
        $this->assertSame(1, BarangayCase::count()); // Only the original case; no new one
        $this->assertSame($existingCase->id, $intake->fresh()->case_id); // Linkage unchanged
    }
}
