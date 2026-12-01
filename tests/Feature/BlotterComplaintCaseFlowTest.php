<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Support\CaseStatus;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlotterComplaintCaseFlowTest extends TestCase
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
     * Test 1: Blotter conversion fails if required fields are missing.
     */
    public function test_blotter_conversion_fails_with_missing_required_fields(): void
    {
        $blotter = Blotter::create([
            'blotter_number' => 'BLT-2026-0001',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'incident_time' => '14:30',
            'reported_at' => now(),
            'reporter_name' => 'Maria Santos',
            'reporter_contact' => null, // Missing contact
            'reporter_address' => null, // Missing address
            'respondent_name' => null, // Missing respondent
            'narrative' => 'Short', // Too short narrative
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.blotter.convert-to-complaint', $blotter), [
            'complainant_name' => 'Maria Santos',
            'complainant_contact' => '',
            'complainant_address' => '',
            'respondent_name' => '',
            'narrative' => 'Short',
        ]);

        $response->assertSessionHasErrors(['complainant_contact', 'complainant_address', 'respondent_name', 'narrative']);
        $this->assertDatabaseMissing('complaint_intakes', ['blotter_id' => $blotter->id]);
    }

    /**
     * Test 2: Blotter conversion succeeds with valid fields, copies parties/attachments, links records, and writes timeline.
     */
    public function test_blotter_conversion_succeeds_and_creates_linked_complaint(): void
    {
        $blotter = Blotter::create([
            'blotter_number' => 'BLT-2026-0002',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => '2026-05-10',
            'incident_time' => '10:00 AM',
            'reported_at' => now(),
            'purok_id' => $this->purok->id,
            'incident_location' => 'Main Street Purok 1',
            'incident_type' => 'Property Dispute',
            'reporter_name' => 'Juan Dela Cruz',
            'reporter_contact' => '09171234567',
            'reporter_address' => 'Purok 1, Barangay Calarian',
            'respondent_name' => 'Pedro Penduko',
            'respondent_details' => 'Neighbor across street',
            'narrative' => 'Dispute regarding boundary fence encroachment on northern perimeter.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
            'attachments' => [
                [
                    'path' => 'blotters/fence.jpg',
                    'file_name' => 'fence.jpg',
                    'size' => 1024,
                    'mime_type' => 'image/jpeg',
                ],
            ],
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.blotter.convert-to-complaint', $blotter), [
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1, Barangay Calarian',
            'respondent_name' => 'Pedro Penduko',
            'narrative' => 'Dispute regarding boundary fence encroachment on northern perimeter.',
        ]);

        $complaint = ComplaintIntake::where('blotter_id', $blotter->id)->first();
        $this->assertNotNull($complaint);
        $response->assertRedirect(route('admin.complaints.show', $complaint));

        // Verify two-way linkage
        $blotter->refresh();
        $this->assertEquals($complaint->id, $blotter->complaint_id);
        $this->assertEquals($blotter->id, $complaint->blotter_id);
        $this->assertEquals('blotter', $complaint->source);
        $this->assertEquals('Juan Dela Cruz', $complaint->complainant_name);
        $this->assertEquals('Pedro Penduko', $complaint->respondent_name);
        $this->assertCount(1, $complaint->attachments);

        // Verify audit logs / timeline entries
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'blotter.converted_to_complaint',
            'model' => Blotter::class,
            'model_id' => $blotter->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint_intake.created_from_blotter',
            'model' => ComplaintIntake::class,
            'model_id' => $complaint->id,
        ]);

        // Blotter show page shows the link
        $showResponse = $this->actingAs($this->staff)->get(route('admin.blotter.show', $blotter));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Recorded as complaint');
        $showResponse->assertSee($complaint->complaint_number);
    }

    /**
     * Test 3: Blotter cannot be converted twice if already linked.
     */
    public function test_blotter_conversion_blocked_if_already_linked(): void
    {
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0001',
            'tracking_code' => 'TRK-EXISTING1',
            'source' => 'blotter',
            'complainant_name' => 'Existing Complainant',
            'complainant_contact' => '09171112233',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Existing Respondent',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Existing dispute narrative.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $blotter = Blotter::create([
            'blotter_number' => 'BLT-2026-0003',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => now()->toDateString(),
            'reported_at' => now(),
            'reporter_name' => 'Existing Complainant',
            'narrative' => 'Narrative',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
            'complaint_id' => $complaint->id,
        ]);

        $response = $this->actingAs($this->staff)->post(route('admin.blotter.convert-to-complaint', $blotter), [
            'complainant_name' => 'Another Complainant',
            'complainant_contact' => '09170000000',
            'complainant_address' => 'Address',
            'respondent_name' => 'Respondent',
            'narrative' => 'Narrative text',
        ]);

        $response->assertRedirect(route('admin.complaints.show', $complaint));
        $this->assertEquals(1, ComplaintIntake::where('blotter_id', $blotter->id)->orWhere('id', $complaint->id)->count());
    }

    /**
     * Test 4: Complaint move-to-case enable/disable rules and creation in 'for_docketing' status.
     */
    public function test_complaint_move_to_case_enable_disable_rules_and_number_delay(): void
    {
        // 4a. Incomplete complaint missing respondent cannot be moved
        $incomplete = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0002',
            'tracking_code' => 'TRK-INCOMPLETE',
            'source' => 'online_portal',
            'complainant_name' => 'Elena Reyes',
            'complainant_contact' => '09181112222',
            'complainant_address' => 'Purok 2',
            'respondent_name' => '', // Missing respondent!
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Neighbor playing loud music late at night.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $failResponse = $this->actingAs($this->staff)->post(route('admin.complaints.move-to-case', $incomplete));
        $failResponse->assertSessionHas('error');
        $this->assertNull($incomplete->fresh()->case_id);

        // 4b. Complete complaint moves to case
        $complete = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0003',
            'tracking_code' => 'TRK-COMPLETE1',
            'source' => 'online_portal',
            'complainant_name' => 'Elena Reyes',
            'complainant_contact' => '09181112222',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Ramon Santos',
            'respondent_address' => 'Purok 2 across street',
            'what_happened' => 'Neighbor playing loud music late at night repeatedly.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $successResponse = $this->actingAs($this->staff)->post(route('admin.complaints.move-to-case', $complete));
        $complete->refresh();

        $this->assertEquals('moved_to_case', $complete->status);
        $this->assertNotNull($complete->case_id);

        $case = BarangayCase::find($complete->case_id);
        $this->assertNotNull($case);
        $successResponse->assertRedirect(route('admin.cases.show', $case));

        // Important: Docket numbers are NOT assigned yet!
        $this->assertEquals(CaseStatus::FOR_DOCKETING, $case->status);
        $this->assertNull($case->case_number);
        $this->assertNull($case->blotter_record_number);
    }

    /**
     * Test 5: Ask resident for more info (portal source) vs Log phone/in-person follow-up (walk-in source).
     */
    public function test_ask_resident_info_portal_vs_walkin_followup(): void
    {
        // Portal complaint: Clarification request
        $portalComplaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0004',
            'tracking_code' => 'TRK-PORTAL01',
            'source' => 'online_portal',
            'complainant_name' => 'Ana Gomez',
            'complainant_contact' => '09191113333',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Mario Lopez',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Boundary wall issue.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $clarifyResponse = $this->actingAs($this->staff)->post(route('admin.complaints.clarify', $portalComplaint), [
            'clarification_notes' => 'Please upload photo or title deed of boundary.',
        ]);

        $clarifyResponse->assertRedirect(route('admin.complaints.show', $portalComplaint));
        $portalComplaint->refresh();
        $this->assertEquals('needs_clarification', $portalComplaint->status);
        $this->assertDatabaseHas('complaint_clarifications', [
            'complaint_id' => $portalComplaint->id,
            'question' => 'Please upload photo or title deed of boundary.',
        ]);

        // Walk-in complaint: Phone/In-person follow-up logged in internal notes
        $walkinComplaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0005',
            'tracking_code' => 'TRK-WALKIN01',
            'source' => 'walk_in',
            'complainant_name' => 'Benito Cruz',
            'complainant_contact' => '09201114444',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Jose Rizal',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Noise disturbance complaint.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $followupResponse = $this->actingAs($this->staff)->post(route('admin.complaints.notes.store', $walkinComplaint), [
            'note_type' => 'phone_followup',
            'contacted_person' => 'Benito Cruz (Complainant)',
            'contact_date' => now()->toDateString(),
            'body' => 'Called complainant to confirm presence for initial conference.',
        ]);

        $followupResponse->assertRedirect();
        $this->assertDatabaseHas('complaint_notes', [
            'complaint_id' => $walkinComplaint->id,
            'note_type' => 'phone_followup',
            'contacted_person' => 'Benito Cruz (Complainant)',
            'body' => 'Called complainant to confirm presence for initial conference.',
        ]);
    }

    /**
     * Test 6: Internal notes are staff-only and never visible in resident tracking.
     */
    public function test_internal_notes_visibility_staff_only(): void
    {
        $report = Report::factory()->create([
            'tracking_code' => 'TRK-SECRETNOTE',
        ]);

        $complaint = ComplaintIntake::create([
            'originating_report_id' => $report->id,
            'complaint_number' => 'CMP-2026-0006',
            'tracking_code' => 'TRK-SECRETNOTE',
            'source' => 'online_portal',
            'complainant_name' => 'Private Citizen',
            'complainant_contact' => '09221115555',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Public Person',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Dispute details.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // Staff adds private note
        $this->actingAs($this->staff)->post(route('admin.complaints.notes.store', $complaint), [
            'body' => 'CONFIDENTIAL_STAFF_OBSERVATION_NOT_FOR_RESIDENT',
        ]);

        // Staff show page displays note
        $staffView = $this->actingAs($this->staff)->get(route('admin.complaints.show', $complaint));
        $staffView->assertSee('CONFIDENTIAL_STAFF_OBSERVATION_NOT_FOR_RESIDENT');

        // Resident tracking cannot see staff internal notes
        $residentView = $this->get(route('track.show', $complaint->tracking_code));
        $residentView->assertOk();
        $residentView->assertDontSee('CONFIDENTIAL_STAFF_OBSERVATION_NOT_FOR_RESIDENT');
    }

    /**
     * Test 7: Docketing on Barangay Case generates official case & blotter numbers only upon confirmation.
     */
    public function test_docketing_generates_numbers_only_on_confirm(): void
    {
        $case = BarangayCase::create([
            'case_number' => null, // Unassigned before docketing
            'blotter_record_number' => null,
            'fiscal_year_id' => $this->fy->id,
            'title' => 'Juan vs. Pedro',
            'narrative' => 'Factual account.',
            'filed_on' => now()->toDateString(),
            'status' => CaseStatus::FOR_DOCKETING,
            'encoded_by' => $this->staff->id,
        ]);

        $this->assertNull($case->case_number);
        $this->assertNull($case->blotter_record_number);

        // Confirm docketing with full eligibility checklist
        $response = $this->actingAs($this->staff)->post(route('admin.cases.docket', $case), [
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'assigned_to' => $this->staff->id,
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verification_method' => 'barangay_record',
            ],
        ]);

        $case->refresh();
        $this->assertEquals(CaseStatus::FILED, $case->status);
        $this->assertNotNull($case->case_number);
        $this->assertNotNull($case->blotter_record_number);
        $response->assertRedirect(route('admin.cases.show', $case));

        // Audit log records docketing
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.docketed',
            'model' => BarangayCase::class,
            'model_id' => $case->id,
        ]);
    }

    /**
     * Test 8: Read-only state after moving to case.
     */
    public function test_complaint_is_read_only_after_moving(): void
    {
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0007',
            'tracking_code' => 'TRK-READONLY',
            'source' => 'online_portal',
            'complainant_name' => 'Original Complainant',
            'complainant_contact' => '09251116666',
            'complainant_address' => 'Calarian',
            'respondent_name' => 'Original Respondent',
            'respondent_address' => 'Calarian',
            'what_happened' => 'Original narrative text.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // Move to case
        $this->actingAs($this->staff)->post(route('admin.complaints.move-to-case', $complaint));
        $complaint->refresh();
        $this->assertEquals('moved_to_case', $complaint->status);

        // Attempting to edit fields now returns an error
        $editResponse = $this->actingAs($this->staff)->put(route('admin.complaints.update-fields', $complaint), [
            'complainant_name' => 'Hacked Complainant Name',
            'respondent_name' => 'Original Respondent',
            'what_happened' => 'Altered narrative text.',
        ]);

        $editResponse->assertSessionHas('error');
        $this->assertEquals('Original Complainant', $complaint->fresh()->complainant_name);
    }
}
