<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Office;
use App\Models\Report;
use App\Models\User;
use App\Services\PermissionService;
use App\Support\ReportStatus;
use App\Support\UserRole;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssignmentsWorkflowAndResolutionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tanod;

    private User $kagawad;

    private Office $office;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RequiredDataSeeder::class);

        $this->office = Office::create([
            'name' => 'Committee on Infrastructure',
            'type' => 'internal',
            'is_internal' => true,
            'is_active' => true,
        ]);

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Punong Barangay']);

        $this->tanod = User::factory()->create([
            'name' => 'Tanod Dispatcher',
            'role' => UserRole::STAFF,
            'is_active' => true,
        ]);
        app(PermissionService::class)->applyPreset($this->tanod, 'staff_full');

        $this->kagawad = User::factory()->create([
            'name' => 'Hon. Kagawad Infra',
            'role' => UserRole::STAFF,
            'office_id' => $this->office->id,
            'is_active' => true,
        ]);
        app(PermissionService::class)->applyPreset($this->kagawad, 'office_staff');

        $this->category = Category::create([
            'name' => 'Roads and Drainage',
            'slug' => 'roads-drainage',
            'is_active' => true,
        ]);
    }

    public function test_when_assignee_signs_in_sidebar_is_active_only_in_dashboard_tab(): void
    {
        // Sign in as Kagawad
        $this->post('/login', [
            'email' => $this->kagawad->email,
            'password' => 'password',
        ])->assertRedirect(route('assignments.dashboard'));

        $response = $this->actingAs($this->kagawad)->get(route('assignments.dashboard'));
        $response->assertOk();

        // Check sidebar navigation: Dashboard should be active
        $content = $response->getContent();
        $this->assertStringContainsString('class="active"', $content);

        // Extract all <a> tags with class 'active'
        preg_match_all('/<a[^>]+class="[^"]*active[^"]*"[^>]*>(.*?)<\/a>/s', $content, $matches);
        $this->assertNotEmpty($matches[0]);

        $activeLabels = array_map(fn ($m) => trim(strip_tags($m)), $matches[0]);
        // Only 'Dashboard' should be active
        $this->assertContains('Dashboard', $activeLabels);
        $this->assertNotContains('Reports', $activeLabels);
    }

    public function test_show_blade_has_acknowledge_bottom_margin_and_update_type_dropdown_plus_type(): void
    {
        $report = Report::factory()->create([
            'status' => 'routed',
            'office_id' => $this->office->id,
            'assigned_to' => $this->kagawad->id,
            'category_id' => $this->category->id,
        ]);

        DB::table('report_assignment_history')->insert([
            'report_id' => $report->id,
            'active_report_id' => $report->id,
            'assignee_id' => $this->kagawad->id,
            'sent_by' => $this->tanod->id,
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($this->kagawad)->get(route('assignments.show', $report));
        $response->assertOk();

        // Check Acknowledge form has bottom margin
        $response->assertSee('mb-4');
        $response->assertSee('Acknowledge assignment');

        // Acknowledge assignment
        $this->post(route('assignments.acknowledge', $report))->assertRedirect();

        // After acknowledgement, action panels (Post Update) are visible
        $acknowledgedView = $this->get(route('assignments.show', $report));
        $acknowledgedView->assertOk();

        // Check Update Type has select dropdown AND custom input
        $acknowledgedView->assertSee('update_type_select');
        $acknowledgedView->assertSee('custom_update_type_input');
        $acknowledgedView->assertSee('Other / Type custom update...');

        // Post a custom typed update
        $customUpdateText = 'Cleared drainage inlet and installed iron grill';
        $updateResp = $this->post(route('assignments.updates.store', $report), [
            'update_type' => $customUpdateText,
            'internal_note' => 'Field crew finished at 3 PM.',
        ]);
        $updateResp->assertSessionHasNoErrors();
        $updateResp->assertRedirect();

        // Verify status log has the custom update text
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $report->id,
            'user_id' => $this->kagawad->id,
            'update_type' => $customUpdateText,
            'internal_note' => 'Field crew finished at 3 PM.',
        ]);
    }

    public function test_kagawad_resolve_requires_assigner_tanod_or_admin_confirmation_while_resident_retains_feedback_and_reopen(): void
    {
        config(['reports.staff_resolution_requires_proof' => false]);

        $report = Report::factory()->create([
            'status' => 'in_progress',
            'office_id' => $this->office->id,
            'assigned_to' => $this->kagawad->id,
            'category_id' => $this->category->id,
            'reviewed_by' => $this->tanod->id,
        ]);

        DB::table('report_assignment_history')->insert([
            'report_id' => $report->id,
            'active_report_id' => $report->id,
            'assignee_id' => $this->kagawad->id,
            'sent_by' => $this->tanod->id,
            'sent_at' => now(),
            'acknowledged_at' => now(),
        ]);

        // 1. Kagawad marks as resolved
        $resolveResp = $this->actingAs($this->kagawad)->post(route('assignments.resolve', $report), [
            'note' => 'Repairs completed on drainage canal.',
            'no_photo_reason' => 'Completed late afternoon under heavy rain.',
        ]);
        $resolveResp->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->fresh()->status);

        // 2. An unrelated worker cannot verify and close
        $unrelatedStaff = User::factory()->create([
            'role' => UserRole::STAFF,
            'is_active' => true,
        ]);
        app(PermissionService::class)->applyPreset($unrelatedStaff, 'office_staff');

        $this->actingAs($unrelatedStaff)
            ->post(route('admin.reports.close', $report), ['verification_action' => 'close'])
            ->assertForbidden();

        // 3. Tanod who assigned the report CAN verify and close
        $closeResp = $this->actingAs($this->tanod)
            ->post(route('admin.reports.close', $report), [
                'verification_action' => 'close',
                'justification' => 'Tanod inspected and verified canal is cleared.',
            ]);
        $closeResp->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::RESOLVED, $report->fresh()->status);

        // 4. Resident portal tracking: Resident can give feedback (1-5 stars & comment)
        $this->actingAsGuest();
        // Give private access credential session
        $this->withSession(['resident_report_access_'.$report->tracking_code => true]);

        $residentView = $this->get(route('track.show', $report->tracking_code));
        $residentView->assertOk();
        $residentView->assertSee('confirm-fixed-form');
        $residentView->assertSee('reopen-case-form');

        // Resident confirms resolution and provides feedback
        $confirmResp = $this->post(route('track.confirm', $report->tracking_code), [
            'rating' => 5,
            'comment' => 'Great work by Tanod and Kagawad! The drainage is flowing smoothly.',
        ]);
        $confirmResp->assertRedirect(route('track.show', $report->tracking_code));

        $this->assertDatabaseHas('feedback', [
            'report_id' => $report->id,
            'rating' => 5,
            'comment' => 'Great work by Tanod and Kagawad! The drainage is flowing smoothly.',
        ]);
        $this->assertNotNull($report->fresh()->resolution_confirmed_at);

        // 5. Resident also has the freedom to reopen if the problem reoccurs
        $reopenResp = $this->post(route('track.reopen', $report->tracking_code), [
            'reason' => 'Heavy rain caused debris to clog the entrance again.',
        ]);
        $reopenResp->assertRedirect(route('track.show', $report->tracking_code));
        $this->assertSame(ReportStatus::REOPENED, $report->fresh()->status);
        $this->assertNull($report->fresh()->resolution_confirmed_at);
    }
}
