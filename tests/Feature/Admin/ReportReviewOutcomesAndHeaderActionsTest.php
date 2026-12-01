<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\Report;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportReviewOutcomesAndHeaderActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_step_1_footer_displays_other_outcomes_dropdown_with_blotter_complaint_and_no_action(): void
    {
        $this->actingAsAdmin();

        $category = Category::create(['name' => 'Infrastructure', 'slug' => 'infrastructure', 'is_active' => true]);
        $purok = Purok::factory()->create();
        $report = Report::factory()->create([
            'status' => 'submitted',
            'category_id' => $category->id,
            'purok_id' => $purok->id,
        ]);

        $response = $this->get(route('admin.reports.show', $report))->assertOk();

        // Footer action bar has Other outcomes and its triage items
        $response->assertSee('Other outcomes');
        $response->assertSee('Record in Blotter');
        $response->assertSee('Endorse to Complaint Intake');
        $response->assertSee('Take No Action');
        $response->assertSee('Ask Reporter for More Info');

        // Header kebab menu does NOT contain triage-only items or duplicate Ask Reporter
        $content = $response->getContent();
        // In the header kebab menu, Record in Blotter and Endorse to Complaint Intake are removed
        $headerKebabPos = strpos($content, 'data-kebab-toggle aria-haspopup="true" aria-expanded="false" aria-label="More actions"');
        $this->assertNotFalse($headerKebabPos);
        $headerKebabMenu = substr($content, $headerKebabPos, 1200);

        $this->assertStringNotContainsString('Record in Blotter', $headerKebabMenu);
        $this->assertStringNotContainsString('Endorse to Complaint Intake', $headerKebabMenu);
        $this->assertStringNotContainsString('Take No Action', $headerKebabMenu);
        $this->assertStringNotContainsString('Ask Reporter for More Info', $headerKebabMenu);
    }

    public function test_complaint_intake_already_linked_replaces_endorse_with_view_intake_and_guards_duplicate(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $report = Report::factory()->create(['status' => 'submitted']);
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0001',
            'source' => 'concern_handoff',
            'source_report_id' => $report->id,
            'encoded_by' => $admin->id,
            'complainant_name' => 'Maria Santos',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Juan Dela Cruz',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Boundary dispute between neighbors.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $response = $this->get(route('admin.reports.show', $report))->assertOk();

        // Footer shows View Complaint instead of Endorse
        $response->assertSee('View Complaint: CMP-2026-0001');
        $response->assertDontSee('Endorse to Complaint Intake');

        // Navigating to create with source_report_id redirects to existing complaint
        $this->get(route('admin.complaints.create', ['source_report_id' => $report->id]))
            ->assertRedirect(route('admin.complaints.show', $complaint))
            ->assertSessionHas('warning');

        // Submitting duplicate complaint intake for same report is rejected
        $this->post(route('admin.complaints.store'), [
            'complainant_name' => 'Maria Santos',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Juan Dela Cruz',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Trying to submit duplicate intake.',
            'source_report_id' => $report->id,
        ])->assertSessionHasErrors('source_report_id');
    }

    public function test_blotter_and_complaint_endorsement_logs_timeline_entry(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $report = Report::factory()->create(['status' => 'submitted']);

        // Record a blotter entry
        $this->post(route('admin.blotter.store'), [
            'incident_date' => now()->toDateString(),
            'reporter_name' => 'Pedro Penduko',
            'narrative' => 'Incident reported during inspection.',
            'source_report_id' => $report->id,
        ])->assertSessionHasNoErrors();

        // Check timeline entry on report
        $blotterLog = StatusLog::where('report_id', $report->id)->latest('id')->first();
        $this->assertNotNull($blotterLog);
        $this->assertStringContainsString('Incident recorded in Barangay Blotter', $blotterLog->note);
    }

    public function test_header_menu_shows_ask_reporter_and_withdraw_routing_when_routed(): void
    {
        $this->actingAsAdmin();

        $office = PartnerAgency::create(['name' => 'Peace and Order', 'type' => 'internal', 'is_internal' => true, 'is_active' => true]);
        $worker = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $report = Report::factory()->create([
            'status' => 'routed',
            'office_id' => $office->id,
            'assigned_to' => $worker->id,
            'reviewed_at' => now(),
        ]);

        $response = $this->get(route('admin.reports.show', $report))->assertOk();

        // Header kebab contains Withdraw routing and Ask Reporter for More Info
        $content = $response->getContent();
        $headerKebabPos = strpos($content, 'data-kebab-toggle aria-haspopup="true" aria-expanded="false" aria-label="More actions"');
        $this->assertNotFalse($headerKebabPos);
        $headerKebabMenu = substr($content, $headerKebabPos, 3000);

        $this->assertStringContainsString('Withdraw routing', $headerKebabMenu);
        $this->assertStringContainsString('Ask Reporter for More Info', $headerKebabMenu);
    }

    public function test_withdraw_routing_resets_assignment_and_returns_to_under_review_with_timeline_entry(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $office = PartnerAgency::create(['name' => 'Public Works', 'type' => 'internal', 'is_internal' => true, 'is_active' => true]);
        $worker = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $report = Report::factory()->create([
            'status' => 'routed',
            'office_id' => $office->id,
            'assigned_to' => $worker->id,
            'reviewed_at' => now(),
        ]);

        $this->post(route('admin.reports.withdraw-routing', $report), [
            'reason' => 'Routed to wrong committee in error.',
        ])->assertRedirect()->assertSessionHas('success');

        $report->refresh();

        $this->assertSame('under_review', $report->status);
        $this->assertNull($report->assigned_to);
        $this->assertNull($report->office_id);
        $this->assertNull($report->reviewed_at);

        // Timeline entry check
        $log = StatusLog::where('report_id', $report->id)
            ->where('to_status', 'under_review')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Routing withdrawn: Routed to wrong committee in error.', $log->note);

        // AuditLog check
        $audit = AuditLog::where('model', Report::class)
            ->where('model_id', $report->id)
            ->where('action', 'routing_withdrawn')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->user_id);
    }

    public function test_withdraw_routing_state_guard_and_validation(): void
    {
        $this->actingAsAdmin();

        $submittedReport = Report::factory()->create(['status' => 'submitted']);

        // Fails with 422 if report is not in routed/in_progress/on_hold state
        $this->post(route('admin.reports.withdraw-routing', $submittedReport), [
            'reason' => 'Valid reason here',
        ])->assertStatus(422);

        $routedReport = Report::factory()->create([
            'status' => 'routed',
            'reviewed_at' => now(),
        ]);

        // Fails validation if reason is missing or too short
        $this->post(route('admin.reports.withdraw-routing', $routedReport), [
            'reason' => 'tiny',
        ])->assertSessionHasErrors('reason');
    }

    public function test_take_no_action_requires_reason_and_logs_timeline(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $report = Report::factory()->create(['status' => 'submitted']);

        // Without reason code or note, validation fails
        $this->patch(route('admin.reports.status', $report), [
            'status' => 'no_action',
        ])->assertSessionHasErrors(['no_action_reason', 'note']);

        // With valid reason code and note
        $this->patch(route('admin.reports.status', $report), [
            'status' => 'no_action',
            'no_action_reason' => 'invalid_report',
            'note' => 'Spam test report submitted by an automated script.',
        ])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame('no_action', $report->status);
        $this->assertSame('invalid_report', $report->no_action_reason);

        $log = StatusLog::where('report_id', $report->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('no_action', $log->to_status);
        $this->assertSame('invalid_report', $log->no_action_reason);
        $this->assertSame('Spam test report submitted by an automated script.', $log->note);
    }
}
