<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\User;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintWorkflowTest extends TestCase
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

    public function test_online_complaint_requires_full_name_contact_number_and_address(): void
    {
        $response = $this->from(route('complaint.create'))->post(route('complaint.store'), [
            // Missing complainant_name, complainant_contact, complainant_address
            'respondent_name' => 'Juan Dela Cruz',
            'respondent_address' => 'Upper Calarian',
            'what_happened' => 'Boundary dispute with neighbor regarding fence extension.',
            'rights_and_relief' => 'Remove fence encroachment and respect boundary lines.',
            'consent' => '1',
        ]);

        $response->assertRedirect(route('complaint.create'));
        $response->assertSessionHasErrors(['complainant_name', 'complainant_contact', 'complainant_address']);
        $this->assertDatabaseCount('complaint_intakes', 0);
    }

    public function test_online_complaint_issues_random_unpredictable_tracking_reference_and_remains_pending(): void
    {
        $response = $this->post(route('complaint.store'), [
            'complainant_name' => 'Ana Marie Residente',
            'complainant_contact' => '0917-555-1234',
            'complainant_address' => 'Block 4, Lot 12, Calarian',
            'respondent_name' => 'Pedro Penduko',
            'respondent_address' => 'Block 4, Lot 14, Calarian',
            'what_happened' => 'Continuous excessive late-night noise and videoke disturbance.',
            'rights_and_relief' => 'Stop videoke after 10 PM in accordance with barangay peace ordinance.',
            'consent' => '1',
        ]);

        $response->assertRedirect(route('complaint.received'));
        $response->assertSessionHas('tracking_code');

        $intake = ComplaintIntake::first();
        $this->assertNotNull($intake);
        $this->assertNotNull($intake->tracking_code);
        $this->assertStringStartsWith('TRK-', $intake->tracking_code);
        $this->assertEquals(12, strlen($intake->tracking_code)); // TRK- + 8 chars
        $this->assertNull($intake->complaint_number); // Official CMP- reserved for staff docketing
        $this->assertEquals('pending', $intake->status);
        $this->assertEquals('online_portal', $intake->source);

        // Strict isolation: no records in canonical parties table
        $this->assertDatabaseCount('parties', 0);
    }

    public function test_resident_can_submit_multiple_legitimate_complaints_without_daily_cap(): void
    {
        // Resident files 3 legitimate separate complaints in succession
        for ($i = 1; $i <= 3; $i++) {
            $response = $this->post(route('complaint.store'), [
                'complainant_name' => 'Conrado Cruz',
                'complainant_contact' => '0918-123-4567',
                'complainant_address' => 'Purok 2, Calarian',
                'respondent_name' => "Respondent Number {$i}",
                'respondent_address' => 'Purok 2, Calarian',
                'what_happened' => "Distinct complaint incident #{$i} regarding property encroachment.",
                'rights_and_relief' => 'Cease unlawful property encroachment and restore boundary markers.',
                'consent' => '1',
            ]);

            $response->assertRedirect(route('complaint.received'));
            $response->assertSessionHas('tracking_code');
        }

        $this->assertDatabaseCount('complaint_intakes', 3);
        $codes = ComplaintIntake::pluck('tracking_code')->all();
        $this->assertCount(3, array_unique($codes), 'Each complaint received a unique tracking reference.');
    }

    public function test_walk_in_complaint_by_staff_functions_without_online_constraints(): void
    {
        $response = $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'complainant_name' => 'Walk-in Complainant',
            'complainant_contact' => '0920-999-8877',
            'complainant_address' => 'Purok 3, Calarian Hall',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Walk-in Respondent',
            'respondent_address' => 'Purok 3, Calarian',
            'what_happened' => 'Personal verbal confrontation at barangay outpost during evening hours.',
            'rights_violated' => 'Public disturbance and verbal harassment.',
            'relief_requested' => 'Barangay mediation and apology.',
            'purok_id' => $this->purok->id,
            'source' => 'walk_in',
        ]);

        $response->assertSessionHasNoErrors();

        $intake = ComplaintIntake::where('complainant_name', 'Walk-in Complainant')->first();
        $this->assertNotNull($intake);
        $this->assertEquals('walk_in', $intake->source);
        $this->assertNotNull($intake->complaint_number);
        $this->assertStringStartsWith('CMP-', $intake->complaint_number);

        $response->assertRedirect(route('admin.complaints.show', $intake));
    }

    public function test_repeat_activity_flags_calculate_with_normalized_phone_and_exact_normalized_respondent_name(): void
    {
        // 1. Complaint A: Filed 10 days ago with +63 917 111 2233
        $intakeA = ComplaintIntake::create([
            'source' => 'online_portal',
            'complainant_name' => 'Roberto Carlos',
            'complainant_contact' => '+63 917 111 2233',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Pedro S. Penduko',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Initial incident complaint.',
            'status' => 'pending',
        ]);
        $intakeA->created_at = now()->subDays(10);
        $intakeA->saveQuietly();

        // 2. Complaint B: Filed 20 days ago with different contact but SAME respondent 'pedro s. penduko'
        $intakeB = ComplaintIntake::create([
            'source' => 'walk_in',
            'complainant_name' => 'Maria Makiling',
            'complainant_contact' => '0999-000-1122',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'pedro s. penduko',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Second incident against same respondent.',
            'status' => 'pending',
        ]);
        $intakeB->created_at = now()->subDays(20);
        $intakeB->saveQuietly();

        // 3. Complaint C: Filed 45 days ago (outside 30-day window) with same contact
        $intakeC = ComplaintIntake::create([
            'source' => 'online_portal',
            'complainant_name' => 'Roberto Carlos',
            'complainant_contact' => '0917-111-2233',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Other Respondent',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Old complaint 45 days ago.',
            'status' => 'pending',
        ]);
        $intakeC->created_at = now()->subDays(45);
        $intakeC->saveQuietly();

        // 4. Current Complaint: Filed today by Roberto Carlos using format '0917 111 2233' against 'Pedro S. Penduko'
        $currentIntake = ComplaintIntake::create([
            'source' => 'online_portal',
            'tracking_code' => 'TRK-TESTREPEAT',
            'complainant_name' => 'Roberto Carlos',
            'complainant_contact' => '0917 111 2233',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Pedro S. Penduko',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Recent confrontation regarding ongoing fence dispute.',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->staff)->get(route('admin.complaints.show', $currentIntake));
        $response->assertOk();

        // Passed view variables check
        $response->assertViewHas('contactRepeatCount', 1); // Matches $intakeA only (excludes self and excludes $intakeC >30d)
        $response->assertViewHas('respondentRepeatCount', 2); // Matches $intakeA and $intakeB

        // Assert advisory flags are displayed in the UI
        $response->assertSee('Repeat-Activity Assessment Flags (Past 30 Days)');
        $response->assertSee('1 other complaint(s) from this contact number');
        $response->assertSee('2 other complaint(s) naming this respondent');
        $response->assertSee('Advisory flag only — verify facts, do not auto-reject');

        // Status remains pending, NOT auto-rejected
        $this->assertEquals('pending', $currentIntake->fresh()->status);
    }

    public function test_decisions_reject_duplicate_and_clarification_require_non_empty_reasons_and_are_logged_to_audit(): void
    {
        $intake = ComplaintIntake::create([
            'source' => 'online_portal',
            'tracking_code' => 'TRK-REASONTEST',
            'complainant_name' => 'Test Complainant',
            'complainant_contact' => '0917-000-0000',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Test Respondent',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Dispute requiring assessment.',
            'status' => 'pending',
            'created_at' => now(),
        ]);

        // 1. Rejection / Duplicate fails if explanation_note is empty or less than 5 characters
        $failResponse = $this->actingAs($this->staff)->post(route('admin.complaints.reject', $intake), [
            'outcome_reason' => 'Duplicate intake of existing complaint or case',
            'explanation_note' => 'dup', // Too short (< 5 chars)
        ]);
        $failResponse->assertSessionHasErrors('explanation_note');
        $this->assertEquals('pending', $intake->fresh()->status);

        // 2. Valid Rejection / Duplicate succeeds with explanation note and logs to audit
        $successResponse = $this->actingAs($this->staff)->post(route('admin.complaints.reject', $intake), [
            'outcome_reason' => 'Duplicate intake of existing complaint or case',
            'explanation_note' => 'Exact duplicate of pending intake reference TRK-ABC12345.',
        ]);
        $successResponse->assertRedirect(route('admin.complaints.index'));

        $freshIntake = $intake->fresh();
        $this->assertEquals('rejected', $freshIntake->status);
        $this->assertStringContainsString('Duplicate intake of existing complaint or case', $freshIntake->outcome_reason);
        $this->assertStringContainsString('Exact duplicate of pending intake', $freshIntake->outcome_reason);

        // Verify audit log entry
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint_intake.rejected',
            'user_id' => $this->staff->id,
            'model' => ComplaintIntake::class,
            'model_id' => $intake->id,
        ]);
    }

    public function test_docketed_complaint_cannot_be_rejected_clarified_or_referred(): void
    {
        $docketedIntake = ComplaintIntake::create([
            'source' => 'walk_in',
            'complaint_number' => 'CMP-2026-0009',
            'complainant_name' => 'Docketed Complainant',
            'complainant_contact' => '0917-123-9999',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Docketed Respondent',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Case already docketed in Lupon register.',
            'status' => 'docketed',
            'created_at' => now(),
        ]);

        // Attempting to reject an already docketed complaint is blocked
        $rejectAttempt = $this->actingAs($this->staff)->post(route('admin.complaints.reject', $docketedIntake), [
            'outcome_reason' => 'Other official reason',
            'explanation_note' => 'Trying to reject an already docketed record.',
        ]);
        $rejectAttempt->assertSessionHas('error');
        $this->assertEquals('docketed', $docketedIntake->fresh()->status);

        // Attempting to request clarification on a docketed complaint is blocked
        $clarifyAttempt = $this->actingAs($this->staff)->post(route('admin.complaints.clarify', $docketedIntake), [
            'clarification_notes' => 'Trying to request clarification after docketing.',
        ]);
        $clarifyAttempt->assertSessionHas('error');
        $this->assertEquals('docketed', $docketedIntake->fresh()->status);

        // Attempting to refer a docketed complaint is blocked
        $referAttempt = $this->actingAs($this->staff)->post(route('admin.complaints.refer', $docketedIntake), [
            'referral_target' => 'PNP Calarian',
            'referral_reason' => 'Trying to refer after docketing.',
        ]);
        $referAttempt->assertSessionHas('error');
        $this->assertEquals('docketed', $docketedIntake->fresh()->status);
    }
}
