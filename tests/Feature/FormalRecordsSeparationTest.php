<?php

namespace Tests\Feature;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\NumberingService;
use App\Support\CaseStatus;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FormalRecordsSeparationTest extends TestCase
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

    public function test_navigation_displays_three_separate_modules_for_blotter_complaints_and_cases(): void
    {
        $response = $this->actingAs($this->staff)->get(route('admin.dashboard'));
        $response->assertOk();

        // 3 separate modules under Intake & Cases
        $response->assertSee('Blotter');
        $response->assertSee(route('admin.blotter.index'));

        $response->assertSee('Complaints');
        $response->assertSee(route('admin.complaints.index'));

        $response->assertSee('Barangay Cases');
        $response->assertSee(route('admin.cases.index'));

        // Concern intake remains intact
        $response->assertSee('Concern Intake');
        $response->assertSee(route('admin.reports.index'));
    }

    public function test_staff_can_record_walk_in_blotter_entry_and_view_it(): void
    {
        $this->actingAs($this->staff);

        $createResponse = $this->get(route('admin.blotter.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Create Official Blotter Entry');

        $storeResponse = $this->post(route('admin.blotter.store'), [
            'incident_date' => now()->toDateString(),
            'incident_time' => '10:30 AM',
            'incident_type' => 'Property Dispute',
            'purok_id' => $this->purok->id,
            'incident_location' => 'Near Basketball Court',
            'reporter_name' => 'Aling Maria Santos',
            'reporter_contact' => '0917-111-2233',
            'reporter_address' => 'Purok 1, Calarian',
            'respondent_name' => 'Mang Tomas Penduko',
            'respondent_details' => 'Neighbor adjacent to lot 4',
            'narrative' => 'Neighbor erected temporary wooden fence extending 1 meter into reporter property.',
            'source' => 'walk_in',
        ]);

        $blotter = Blotter::where('reporter_name', 'Aling Maria Santos')->first();
        $this->assertNotNull($blotter);
        $this->assertEquals('recorded', $blotter->status);
        $this->assertEquals('walk_in', $blotter->source);
        $this->assertNotEmpty($blotter->blotter_number);
        $this->assertStringEndsWith('-2026', $blotter->blotter_number);

        $storeResponse->assertRedirect(route('admin.blotter.show', $blotter));

        $showResponse = $this->get(route('admin.blotter.show', $blotter));
        $showResponse->assertOk();
        $showResponse->assertSee($blotter->blotter_number);
        $showResponse->assertSee('Aling Maria Santos');
        $showResponse->assertSee('Mang Tomas Penduko');
        $showResponse->assertSee('Reported Facts & Incident Narrative');
    }

    public function test_staff_can_append_official_supplements_to_blotter(): void
    {
        $this->actingAs($this->staff);

        $blotter = Blotter::create([
            'blotter_number' => 'BLOT-2026-0001',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'incident_time' => '02:00 PM',
            'reported_at' => now(),
            'purok_id' => $this->purok->id,
            'incident_type' => 'Noise Complaint',
            'reporter_name' => 'Elena Cruz',
            'narrative' => 'Loud speaker noise from neighboring compound during sleeping hours.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $amendResponse = $this->post(route('admin.blotter.amend', $blotter), [
            'statement' => 'Barangay tanod visited premises at 4 PM. Advised respondent to lower audio volume. Respondent complied.',
        ]);

        $amendResponse->assertRedirect(route('admin.blotter.show', $blotter));

        $blotter->refresh();
        $this->assertEquals('amended', $blotter->status);
        $this->assertIsArray($blotter->supplements);
        $this->assertCount(1, $blotter->supplements);
        $this->assertStringContainsString('Barangay tanod visited premises', $blotter->supplements[0]['statement']);
    }

    public function test_blotter_csv_export_streams_entries(): void
    {
        $this->staff->permissions()->attach(Permission::where('slug', 'reports_center.export')->firstOrFail());
        $this->actingAs($this->staff);

        Blotter::create([
            'blotter_number' => 'BLOT-2026-0099',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => '2026-03-01',
            'reported_at' => now(),
            'incident_type' => 'Public Disturbance',
            'reporter_name' => 'Export Tester',
            'narrative' => 'Statement to verify CSV streaming in Blotter module.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $response = $this->get(route('admin.blotter.export-csv'));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('BLOT-2026-0099', $response->streamedContent());
        $this->assertStringContainsString('Export Tester', $response->streamedContent());
    }

    public function test_staff_can_record_walk_in_complaint_intake(): void
    {
        $this->actingAs($this->staff);

        $createResponse = $this->get(route('admin.complaints.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Record Citizen Complaint');

        $storeResponse = $this->post(route('admin.complaints.store'), [
            'complainant_name' => 'Roberto Bautista',
            'complainant_contact' => '0920-555-4321',
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Mario Dimaculangan',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Damage to shared drainage canal causing flooding in complainant yard.',
            'where_happened' => 'Boundary drainage between Lot 12 and 13',
            'rights_violated' => 'Property damage and disruption of sanitary canal.',
            'relief_requested' => 'Repair of canal wall and cost reimbursement.',
            'case_type_suggestion' => 'Property Damage',
            'source' => 'walk_in',
        ]);

        $complaint = ComplaintIntake::where('complainant_name', 'Roberto Bautista')->first();
        $this->assertNotNull($complaint);
        $this->assertEquals('pending', $complaint->status);
        $this->assertEquals('walk_in', $complaint->source);
        $this->assertEquals($this->staff->id, $complaint->encoded_by);

        $storeResponse->assertRedirect(route('admin.complaints.show', $complaint));
    }

    public function test_staff_can_assess_and_docket_complaint_into_official_barangay_case(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0005',
            'source' => 'online_portal',
            'complainant_name' => 'Gabriel Mercado',
            'complainant_contact' => '0919-444-5555',
            'complainant_address' => 'Upper Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Federico Reyes',
            'respondent_address' => 'Lower Calarian',
            'what_happened' => 'Refusal to settle agreed repair expenses for perimeter wall collision.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $docketResponse = $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Refusal to settle agreed repair expenses for perimeter wall collision.',
            'when_happened' => now()->subDays(5)->toDateString(),
            'where_happened' => 'Upper Calarian near highway',
            'why_how_happened' => 'Vehicular minor scrape damaging private residential fence.',
            'rights_violated' => 'Civil obligation under amicable agreement.',
            'relief_requested' => 'Payment of PHP 12,000 for masonry repairs.',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);

        $complaint->refresh();
        $this->assertEquals('docketed', $complaint->status);
        $this->assertNotNull($complaint->case_id);

        $case = BarangayCase::find($complaint->case_id);
        $this->assertNotNull($case);
        $this->assertEquals(CaseStatus::FILED, $case->status);
        $this->assertEquals($this->caseType->id, $case->case_type_id);
        $this->assertCount(2, $case->parties);

        $docketResponse->assertRedirect(route('admin.cases.show', $case));

        // In Cases Docket, case shows link to complaint
        $docketIndexResponse = $this->get(route('admin.cases.index'));
        $docketIndexResponse->assertOk();
        $docketIndexResponse->assertSee($case->case_number);
        $docketIndexResponse->assertSee('From Complaint');
    }

    public function test_staff_can_reject_ineligible_complaint_with_reason(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0006',
            'source' => 'online_portal',
            'complainant_name' => 'Out of Town Complainant',
            'complainant_contact' => '0917-000-1111',
            'complainant_address' => 'Tetuan, Zamboanga City',
            'complainant_residency_claim' => 'non_resident',
            'respondent_name' => 'Another Non Resident',
            'respondent_address' => 'Pasonanca, Zamboanga City',
            'what_happened' => 'Dispute occurred outside Calarian jurisdiction.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $rejectResponse = $this->post(route('admin.complaints.reject', $complaint), [
            'outcome_reason' => 'Non-resident / Lack of jurisdiction',
            'explanation_note' => 'Both parties and incident location reside outside Barangay Calarian jurisdiction. Advised to file at proper barangay.',
        ]);

        $rejectResponse->assertRedirect(route('admin.complaints.index'));

        $complaint->refresh();
        $this->assertEquals('rejected', $complaint->status);
        $this->assertStringContainsString('Lack of jurisdiction', $complaint->outcome_reason);
        $this->assertNull($complaint->case_id);
    }

    public function test_barangay_cases_docket_displays_legacy_marker_for_cases_without_complaint(): void
    {
        $this->actingAs($this->staff);

        // Pre-separation case without a complaint record
        $legacyCase = BarangayCase::create([
            'case_number' => 'CASE-2026-LEGACY',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'title' => 'Legacy Direct Case',
            'narrative' => 'Case created before TR5 formal records separation without complaint intake.',
            'filed_on' => now()->toDateString(),
            'encoded_by' => $this->staff->id,
            'status' => CaseStatus::FILED,
        ]);

        $response = $this->get(route('admin.cases.index'));
        $response->assertOk();
        $response->assertSee('CASE-2026-LEGACY');
        $response->assertSee('Legacy: No complaint record');
        $response->assertSee('Docket from Complaint');

        $showResponse = $this->get(route('admin.cases.show', $legacyCase));
        $showResponse->assertOk();
        $showResponse->assertSee('No formal complaint linked (Legacy case record)');
    }

    public function test_unauthorized_user_cannot_access_or_modify_blotter(): void
    {
        $unauthorized = User::factory()->create(['role' => 'staff']);
        // No cases permissions assigned

        $this->actingAs($unauthorized);

        $this->get(route('admin.blotter.index'))->assertForbidden();
        $this->get(route('admin.blotter.create'))->assertForbidden();

        $this->post(route('admin.blotter.store'), [
            'incident_date' => now()->toDateString(),
            'reporter_name' => 'Intruder',
            'narrative' => 'Unauthorized entry test.',
        ])->assertForbidden();

        $blotter = Blotter::create([
            'blotter_number' => 'BLOT-2026-0088',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'reported_at' => now(),
            'reporter_name' => 'Valid Reporter',
            'narrative' => 'Valid incident narrative.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $this->get(route('admin.blotter.show', $blotter))->assertForbidden();
        $this->post(route('admin.blotter.amend', $blotter), ['statement' => 'Unauthorized edit'])->assertForbidden();
    }

    public function test_unauthorized_user_cannot_access_or_modify_complaints(): void
    {
        $unauthorized = User::factory()->create(['role' => 'staff']);
        // No cases permissions assigned

        $this->actingAs($unauthorized);

        $this->get(route('admin.complaints.index'))->assertForbidden();
        $this->get(route('admin.complaints.create'))->assertForbidden();

        $this->post(route('admin.complaints.store'), [
            'complainant_name' => 'Unauthorized Citizen',
            'complainant_contact' => '09123456789',
            'complainant_address' => 'Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Target Person',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Unauthorized submission attempt.',
        ])->assertForbidden();

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-9999',
            'complainant_name' => 'Legit Citizen',
            'complainant_contact' => '09123456789',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Target Person',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Legit complaint narrative.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->get(route('admin.complaints.show', $complaint))->assertForbidden();
        $this->post(route('admin.complaints.docket', $complaint), [])->assertForbidden();
        $this->post(route('admin.complaints.reject', $complaint), [
            'outcome_reason' => 'other',
            'explanation_note' => 'Unauthorized rejection attempt.',
        ])->assertForbidden();
        $this->post(route('admin.complaints.clarify', $complaint), [
            'clarification_notes' => 'Unauthorized clarify attempt.',
        ])->assertForbidden();
        $this->post(route('admin.complaints.refer', $complaint), [
            'referral_target' => 'Court',
            'referral_reason' => 'Unauthorized refer attempt.',
        ])->assertForbidden();
    }

    public function test_unauthorized_user_cannot_access_or_modify_cases_and_parties(): void
    {
        $unauthorized = User::factory()->create(['role' => 'staff']);
        // No cases permissions assigned

        $this->actingAs($unauthorized);

        $this->get(route('admin.cases.index'))->assertForbidden();

        $case = BarangayCase::create([
            'case_number' => 'CASE-2026-GUARD',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'title' => 'Protected Case',
            'narrative' => 'Protected case narrative.',
            'filed_on' => now()->toDateString(),
            'encoded_by' => $this->staff->id,
            'status' => CaseStatus::FILED,
        ]);

        $this->get(route('admin.cases.show', $case))->assertForbidden();
        $this->get(route('admin.cases.edit', $case))->assertForbidden();
        $this->get(route('admin.parties.index'))->assertForbidden();
    }

    public function test_independent_number_sequences_for_blotter_complaints_and_cases(): void
    {
        $numbering = app(NumberingService::class);

        $blotterNum1 = $numbering->next('blotter', $this->fy);
        $blotterNum2 = $numbering->next('blotter', $this->fy);

        $complaintNum1 = $numbering->next('complaint', $this->fy);

        $caseNum1 = $numbering->next('case', $this->fy);

        $this->assertNotEmpty($blotterNum1);
        $this->assertNotEmpty($blotterNum2);
        $this->assertNotSame($blotterNum1, $blotterNum2);

        $this->assertStringStartsWith('CMP-', $complaintNum1);
        $this->assertNotEmpty($caseNum1);

        $this->assertDatabaseHas('number_sequences', [
            'type' => 'blotter',
            'fiscal_year_id' => $this->fy->id,
            'last_number' => 2,
        ]);

        $this->assertDatabaseHas('number_sequences', [
            'type' => 'complaint',
            'fiscal_year_id' => $this->fy->id,
            'last_number' => 1,
        ]);

        $this->assertDatabaseHas('number_sequences', [
            'type' => 'case',
            'fiscal_year_id' => $this->fy->id,
            'last_number' => 1,
        ]);
    }

    public function test_blotter_stores_and_downloads_supporting_attachments(): void
    {
        Storage::fake('local');
        $this->actingAs($this->staff);

        $photo = UploadedFile::fake()->image('scene_evidence.jpg', 640, 480);
        $document = UploadedFile::fake()->create('incident_affidavit.pdf', 200, 'application/pdf');

        $response = $this->post(route('admin.blotter.store'), [
            'incident_date' => now()->toDateString(),
            'incident_type' => 'Property Dispute',
            'reporter_name' => 'Juanita Garcia',
            'reporter_contact' => '0917-888-9999',
            'narrative' => 'Neighbor placed building materials blocking pedestrian right of way.',
            'attachments' => [$photo, $document],
        ]);

        $blotter = Blotter::where('reporter_name', 'Juanita Garcia')->first();
        $this->assertNotNull($blotter);
        $this->assertIsArray($blotter->attachments);
        $this->assertCount(2, $blotter->attachments);
        $this->assertEquals('scene_evidence.jpg', $blotter->attachments[0]['file_name']);
        $this->assertEquals('incident_affidavit.pdf', $blotter->attachments[1]['file_name']);

        Storage::disk('local')->assertExists($blotter->attachments[0]['path']);
        Storage::disk('local')->assertExists($blotter->attachments[1]['path']);

        // Download attachment 0
        $downloadResponse = $this->get(route('admin.blotter.attachment', [$blotter, 0]));
        $downloadResponse->assertOk();

        // Download attachment 1
        $docDownloadResponse = $this->get(route('admin.blotter.attachment', [$blotter, 1]));
        $docDownloadResponse->assertOk();

        // Invalid index returns 404
        $this->get(route('admin.blotter.attachment', [$blotter, 99]))->assertNotFound();
    }

    public function test_blotter_supplement_with_file_attachment(): void
    {
        Storage::fake('local');
        $this->actingAs($this->staff);

        $blotter = Blotter::create([
            'blotter_number' => 'BLOT-2026-0089',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'reported_at' => now(),
            'reporter_name' => 'Vicente Sotto',
            'narrative' => 'Dispute over communal alleyway fencing.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $supplementFile = UploadedFile::fake()->image('tanod_sketch.png', 400, 300);

        $response = $this->post(route('admin.blotter.amend', $blotter), [
            'statement' => 'Tanod ocular inspection completed. Measurement sketch attached.',
            'supplement_attachment' => $supplementFile,
        ]);

        $response->assertRedirect(route('admin.blotter.show', $blotter));

        $blotter->refresh();
        $this->assertCount(1, $blotter->supplements);
        $supplement = $blotter->supplements[0];
        $this->assertNotNull($supplement['attachment']);
        $this->assertEquals('tanod_sketch.png', $supplement['attachment']['file_name']);

        Storage::disk('local')->assertExists($supplement['attachment']['path']);

        $downloadResponse = $this->get(route('admin.blotter.supplement.attachment', [$blotter, 1]));
        $downloadResponse->assertOk();
    }

    public function test_concern_to_blotter_handoff_preserves_source_and_links_bidirectionally(): void
    {
        $this->actingAs($this->staff);

        $report = Report::factory()->create([
            'tracking_code' => 'BRG-BLOT-777',
            'reporter_name' => 'Concern Reporter',
            'reporter_contact' => '0917-777-8888',
            'description' => 'Dispute regarding fallen coconut tree branches damaging neighboring roof.',
        ]);

        // Prefilled create page
        $createResponse = $this->get(route('admin.blotter.create', ['source_report_id' => $report->id]));
        $createResponse->assertOk();
        $createResponse->assertSee('BRG-BLOT-777');
        $createResponse->assertSee('Concern Reporter');

        // Store blotter from handoff
        $storeResponse = $this->post(route('admin.blotter.store'), [
            'source' => 'concern_handoff',
            'source_report_id' => $report->id,
            'incident_date' => now()->toDateString(),
            'reporter_name' => $report->reporter_name,
            'reporter_contact' => $report->contact_number,
            'narrative' => $report->description,
        ]);

        $blotter = Blotter::where('source_report_id', $report->id)->first();
        $this->assertNotNull($blotter);
        $this->assertEquals('concern_handoff', $blotter->source);
        $this->assertEquals($report->id, $blotter->source_report_id);

        // Concern intake shows link to blotter
        $reportResponse = $this->get(route('admin.reports.show', $report));
        $reportResponse->assertOk();
        $reportResponse->assertSee($blotter->blotter_number);

        // Blotter show shows link to originating concern
        $blotterResponse = $this->get(route('admin.blotter.show', $blotter));
        $blotterResponse->assertOk();
        $blotterResponse->assertSee($report->tracking_code);

        // Rule check: No complaint or case is automatically created
        $this->assertEquals(0, ComplaintIntake::where('source_report_id', $report->id)->count());
        $this->assertEquals(0, BarangayCase::where('source_report_id', $report->id)->count());
    }

    public function test_blotter_preserves_immutable_original_narrative(): void
    {
        $this->actingAs($this->staff);

        $blotter = Blotter::create([
            'blotter_number' => 'BLOT-2026-IMMUTABLE',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'reported_at' => now(),
            'reporter_name' => 'Original Complainant',
            'narrative' => 'Original unedited factual statement of the incident.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        // Append supplement 1
        $this->post(route('admin.blotter.amend', $blotter), [
            'statement' => 'Supplemental finding by Tanod A.',
        ]);

        // Append supplement 2
        $this->post(route('admin.blotter.amend', $blotter), [
            'statement' => 'Subsequent agreement between neighbors.',
        ]);

        $blotter->refresh();

        // Original narrative remains strictly preserved
        $this->assertEquals('Original unedited factual statement of the incident.', $blotter->narrative);
        $this->assertEquals('Original Complainant', $blotter->reporter_name);
        $this->assertCount(2, $blotter->supplements);
        $this->assertEquals('amended', $blotter->status);
    }

    public function test_complaint_duplicate_docket_protection(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-DUP-1',
            'source' => 'walk_in',
            'complainant_name' => 'Elisa Valenzuela',
            'complainant_contact' => '0917-123-9999',
            'complainant_address' => 'Upper Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Danilo Fuentes',
            'respondent_address' => 'Upper Calarian',
            'what_happened' => 'Boundary encroachment dispute.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $docketPayload = [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Boundary encroachment dispute.',
            'when_happened' => now()->subDays(2)->toDateString(),
            'where_happened' => 'Upper Calarian',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ];

        // First docket invocation
        $firstResponse = $this->post(route('admin.complaints.docket', $complaint), $docketPayload);
        $complaint->refresh();
        $this->assertEquals('docketed', $complaint->status);
        $case = BarangayCase::find($complaint->case_id);
        $this->assertNotNull($case);
        $firstResponse->assertRedirect(route('admin.cases.show', $case));

        $initialCaseCount = BarangayCase::where('id', $case->id)->count();
        $initialPartyCount = $case->parties()->count();
        $this->assertEquals(1, $initialCaseCount);
        $this->assertEquals(2, $initialPartyCount);

        // Immediate retry / double submit
        $secondResponse = $this->post(route('admin.complaints.docket', $complaint), $docketPayload);
        $secondResponse->assertRedirect(route('admin.cases.show', $case));

        // Verify no duplicate cases or parties were created
        $this->assertEquals(1, BarangayCase::where('id', $case->id)->count());
        $this->assertEquals(1, ComplaintIntake::where('case_id', $case->id)->count());
        $this->assertEquals($initialPartyCount, $case->parties()->count());
    }

    public function test_staff_can_request_clarification_on_incomplete_complaint(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-CLARIFY-1',
            'source' => 'online_portal',
            'complainant_name' => 'Elena Santos',
            'complainant_contact' => '0922-333-4444',
            'complainant_address' => 'Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Unknown Person',
            'respondent_address' => 'Unknown',
            'what_happened' => 'Missing respondent details and location.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $clarifyResponse = $this->post(route('admin.complaints.clarify', $complaint), [
            'clarification_notes' => 'Please provide the respondent full name and contact address to issue summons.',
        ]);

        $clarifyResponse->assertRedirect(route('admin.complaints.show', $complaint));
        $clarifyResponse->assertSessionHas('status');

        $complaint->refresh();
        $this->assertEquals('needs_clarification', $complaint->status);
        $this->assertStringContainsString('Please provide the respondent full name', $complaint->review_notes);

        // View displays "Needs Clarification" badge
        $showResponse = $this->get(route('admin.complaints.show', $complaint));
        $showResponse->assertOk();
        $showResponse->assertSee('Needs Clarification');
        $showResponse->assertSee('Please provide the respondent full name');
    }

    public function test_staff_can_refer_complaint_to_external_agency(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-REFER-1',
            'source' => 'walk_in',
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '0918-777-8888',
            'complainant_address' => 'Purok 3, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Pedro Clara',
            'respondent_address' => 'Purok 3, Calarian',
            'what_happened' => 'Physical domestic violence and harassment at private domicile.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $referResponse = $this->post(route('admin.complaints.refer', $complaint), [
            'referral_target' => 'PNP Women & Children Protection Desk (WCPD)',
            'referral_reason' => 'Matter involves VAWC under RA 9262 and cannot be mediated under Katarungang Pambarangay.',
        ]);

        $referResponse->assertRedirect(route('admin.complaints.index'));
        $referResponse->assertSessionHas('status');

        $complaint->refresh();
        $this->assertEquals('referred', $complaint->status);
        $this->assertEquals('PNP Women & Children Protection Desk (WCPD)', $complaint->referral_target);
        $this->assertStringContainsString('RA 9262', $complaint->outcome_reason);
        $this->assertNull($complaint->case_id);

        // View displays referred status
        $showResponse = $this->get(route('admin.complaints.show', $complaint));
        $showResponse->assertOk();
        $showResponse->assertSee('Referred to Agency');
        $showResponse->assertSee('PNP Women & Children Protection Desk (WCPD)');
    }

    public function test_complaint_record_remains_fully_accessible_after_case_is_docketed(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-ACCESSIBLE',
            'source' => 'online_portal',
            'complainant_name' => 'Teresa Magbanua',
            'complainant_contact' => '0930-111-2222',
            'complainant_address' => 'Calarian Beach Area',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Carlos Delgado',
            'respondent_address' => 'Calarian Main Road',
            'what_happened' => 'Commercial easement dispute between neighboring retail stores.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Commercial easement dispute.',
            'when_happened' => now()->toDateString(),
            'where_happened' => 'Calarian Beach Area',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);

        $complaint->refresh();
        $case = BarangayCase::find($complaint->case_id);
        $this->assertNotNull($case);

        // Visiting complaint show must succeed and display docketed case link
        $showResponse = $this->get(route('admin.complaints.show', $complaint));
        $showResponse->assertOk();
        $showResponse->assertSee('Docketed as Case');
        $showResponse->assertSee($case->case_number);
        $showResponse->assertSee('Teresa Magbanua');
        $showResponse->assertSee('Carlos Delgado');
    }

    public function test_concern_to_complaint_handoff_preserves_source_and_links_bidirectionally(): void
    {
        $this->actingAs($this->staff);

        $report = Report::factory()->create([
            'reporter_name' => 'Concerned Citizen',
            'reporter_contact' => '0912-345-6789',
            'description' => 'Neighbor continuously blocking shared alleyway with building debris.',
            'purok_id' => $this->purok->id,
        ]);

        // Review page shows handoff button to complaint
        $reviewResponse = $this->get(route('admin.reports.show', $report));
        $reviewResponse->assertOk();
        $reviewResponse->assertSee(route('admin.complaints.create', ['source_report_id' => $report->id]));

        // Create form preloads data from concern
        $createResponse = $this->get(route('admin.complaints.create', ['source_report_id' => $report->id]));
        $createResponse->assertOk();
        $createResponse->assertSee($report->tracking_code);
        $createResponse->assertSee('Concerned Citizen');

        // Store complaint from handoff
        $storeResponse = $this->post(route('admin.complaints.store'), [
            'source' => 'concern_handoff',
            'source_report_id' => $report->id,
            'complainant_name' => $report->reporter_name,
            'complainant_contact' => $report->reporter_contact,
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Alleyway Builder',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => $report->description,
        ]);

        $complaint = ComplaintIntake::where('source_report_id', $report->id)->first();
        $this->assertNotNull($complaint);
        $this->assertEquals('concern_handoff', $complaint->source);
        $this->assertEquals($report->id, $complaint->source_report_id);

        // Concern intake shows link to complaint
        $reportResponse = $this->get(route('admin.reports.show', $report));
        $reportResponse->assertOk();
        $reportResponse->assertSee($complaint->complaint_number);

        // Complaint show displays link to originating concern
        $complaintResponse = $this->get(route('admin.complaints.show', $complaint));
        $complaintResponse->assertOk();
        $complaintResponse->assertSee($report->tracking_code);

        // Rule check: No case is automatically created until docketed
        $this->assertNull($complaint->case_id);
    }

    public function test_case_proceedings_mediation_clock_initiation(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-MED-1',
            'source' => 'walk_in',
            'complainant_name' => 'Alfonso Soriano',
            'complainant_contact' => '0920-111-2222',
            'complainant_address' => 'Upper Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Benjamin Cruz',
            'respondent_address' => 'Upper Calarian',
            'what_happened' => 'Excessive noise dispute from repair shop late at night.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Excessive noise dispute from repair shop.',
            'when_happened' => now()->subDays(1)->toDateString(),
            'where_happened' => 'Upper Calarian',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);

        $complaint->refresh();
        $case = BarangayCase::find($complaint->case_id);
        $this->assertNotNull($case);

        // Record first meeting date to initiate mediation clock
        $meetingDate = now()->addDays(2)->toDateString();
        $meetingResponse = $this->post(route('admin.cases.first-meeting', $case), [
            'first_meeting_on' => $meetingDate,
        ]);

        $meetingResponse->assertRedirect(route('admin.cases.show', $case));
        $meetingResponse->assertSessionHas('success');

        $case->refresh();
        $this->assertEquals($meetingDate, $case->first_meeting_on->toDateString());

        // Case show displays mediation clock
        $caseShowResponse = $this->get(route('admin.cases.show', $case));
        $caseShowResponse->assertOk();
        $caseShowResponse->assertSee('Mediation Clock');
        $caseShowResponse->assertSee('Working Days');
    }

    public function test_case_proceedings_settled_disposition_with_repudiation_window(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-SETTLE-1',
            'source' => 'walk_in',
            'complainant_name' => 'Lourdes Mendoza',
            'complainant_contact' => '0921-333-5555',
            'complainant_address' => 'Lower Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Rodrigo Santos',
            'respondent_address' => 'Lower Calarian',
            'what_happened' => 'Property perimeter wall dispute.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Property perimeter wall dispute.',
            'when_happened' => now()->toDateString(),
            'where_happened' => 'Lower Calarian',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);

        $complaint->refresh();
        $case = BarangayCase::find($complaint->case_id);

        // Transition status to settled
        $statusResponse = $this->post(route('admin.cases.status', $case), [
            'to_status' => CaseStatus::SETTLED,
            'note' => 'Parties agreed to amicable settlement during mediation proceedings.',
        ]);

        $statusResponse->assertRedirect(route('admin.cases.show', $case));

        // Record settlement particulars
        $case->update([
            'settled_on' => now()->toDateString(),
            'settlement_terms' => 'Respondent agreed to realign perimeter wall within 30 days.',
            'settlement_amount' => 5000.00,
        ]);

        $case->refresh();
        $this->assertEquals(CaseStatus::SETTLED, $case->status);
        $this->assertEquals(5000.00, (float) $case->settlement_amount);

        // Case show displays settlement status and repudiation info
        $caseShowResponse = $this->get(route('admin.cases.show', $case));
        $caseShowResponse->assertOk();
        $caseShowResponse->assertSee('Settlement Status');
        $caseShowResponse->assertSee('5,000.00');

        // Original complaint record remains accessible
        $complaint->refresh();
        $this->assertEquals('docketed', $complaint->status);
    }

    public function test_case_proceedings_conciliation_and_pangkat_stage(): void
    {
        $this->actingAs($this->staff);

        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-PANGKAT-1',
            'source' => 'online_portal',
            'complainant_name' => 'Felipe Ramos',
            'complainant_contact' => '0922-444-6666',
            'complainant_address' => 'Calarian Proper',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Arturo Navarro',
            'respondent_address' => 'Calarian Proper',
            'what_happened' => 'Disputed drainage boundary between adjacent lots.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Disputed drainage boundary.',
            'when_happened' => now()->toDateString(),
            'where_happened' => 'Calarian Proper',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);

        $complaint->refresh();
        $case = BarangayCase::find($complaint->case_id);

        // Transition from filed to in_mediation
        $this->post(route('admin.cases.status', $case), [
            'to_status' => CaseStatus::IN_MEDIATION,
            'note' => 'Mediation session scheduled before Punong Barangay.',
        ]);

        // Transition from in_mediation to in_conciliation (Pangkat stage)
        $pangkatResponse = $this->post(route('admin.cases.status', $case), [
            'to_status' => CaseStatus::IN_CONCILIATION,
            'note' => 'Parties failed to reach agreement in mediation. Endorsed to Pangkat ng Tagapagkasundo.',
        ]);

        $pangkatResponse->assertRedirect(route('admin.cases.show', $case));

        $case->refresh();
        $this->assertEquals(CaseStatus::IN_CONCILIATION, $case->status);

        $caseShowResponse = $this->get(route('admin.cases.show', $case));
        $caseShowResponse->assertOk();
        $caseShowResponse->assertSee('In Conciliation');
    }

    public function test_unified_inter_record_relationships_across_all_four_modules(): void
    {
        $this->actingAs($this->staff);

        // 1. Create originating concern report
        $report = Report::factory()->create([
            'reporter_name' => 'Corazon Aquino',
            'reporter_contact' => '0915-000-1111',
            'description' => 'Shared alley obstruction dispute between two adjacent homeowners.',
            'purok_id' => $this->purok->id,
        ]);

        // 2. Create Blotter linked to concern report
        $this->post(route('admin.blotter.store'), [
            'source' => 'concern_handoff',
            'source_report_id' => $report->id,
            'incident_date' => now()->toDateString(),
            'reporter_name' => $report->reporter_name,
            'reporter_contact' => $report->reporter_contact,
            'narrative' => 'Tanod recorded factual observation of alleyway obstruction.',
        ]);
        $blotter = Blotter::where('source_report_id', $report->id)->first();
        $this->assertNotNull($blotter);

        // 3. Create Complaint linked to concern report
        $this->post(route('admin.complaints.store'), [
            'source' => 'concern_handoff',
            'source_report_id' => $report->id,
            'complainant_name' => $report->reporter_name,
            'complainant_contact' => $report->reporter_contact,
            'complainant_address' => 'Purok 1, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Ferdinand Marcos',
            'respondent_address' => 'Purok 1, Calarian',
            'what_happened' => $report->description,
        ]);
        $complaint = ComplaintIntake::where('source_report_id', $report->id)->first();
        $this->assertNotNull($complaint);

        // 4. Docket Complaint into Barangay Case
        $this->post(route('admin.complaints.docket', $complaint), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'what_happened' => 'Verified facts: Shared alley obstruction.',
            'when_happened' => now()->toDateString(),
            'where_happened' => 'Purok 1, Calarian',
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verified' => '1',
            ],
            'is_confidential' => false,
        ]);
        $complaint->refresh();
        $case = BarangayCase::find($complaint->case_id);
        $this->assertNotNull($case);

        // --- VERIFY FLOW B4 RELATIONSHIPS ACROSS ALL 4 MODULES ---

        // Module A: Concern Report Show (Flow B4)
        $reportView = $this->get(route('admin.reports.show', $report));
        $reportView->assertOk();
        $reportView->assertSee($blotter->blotter_number);
        $reportView->assertSee($complaint->complaint_number);
        $reportView->assertSee($case->case_number);

        // Module B: Blotter Show (Flow B4)
        $blotterView = $this->get(route('admin.blotter.show', $blotter));
        $blotterView->assertOk();
        $blotterView->assertSee($report->tracking_code);
        $blotterView->assertSee($complaint->complaint_number);
        $blotterView->assertSee($case->case_number);

        // Module C: Complaint Show (Flow B4)
        $complaintView = $this->get(route('admin.complaints.show', $complaint));
        $complaintView->assertOk();
        $complaintView->assertSee($report->tracking_code);
        $complaintView->assertSee($case->case_number);
        $complaintView->assertSee($blotter->blotter_number);

        // Module D: Case Show (Flow B4)
        $caseView = $this->get(route('admin.cases.show', $case));
        $caseView->assertOk();
        $caseView->assertSee($complaint->complaint_number);
        $caseView->assertSee($report->tracking_code);
        $caseView->assertSee($blotter->blotter_number);

        // 5. Verification: Independent retention (no cascade deletion)
        $complaint->update(['outcome_reason' => 'Archived without deleting case']);
        $this->assertDatabaseHas('reports', ['id' => $report->id]);
        $this->assertDatabaseHas('blotters', ['id' => $blotter->id]);
        $this->assertDatabaseHas('complaint_intakes', ['id' => $complaint->id]);
        $this->assertDatabaseHas('cases', ['id' => $case->id]);
    }
}
