<?php

namespace Tests\Feature\Agency;

use App\Mail\ReferralUpdateMail;
use App\Models\AgencyRegistration;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\ReferralUpdate;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReferralFollowUpAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Office $office;
    private User $agencyUser;
    private ReferralService $referralService;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->referralService = app(ReferralService::class);

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();

        $perms = [
            Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals']),
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports']),
        ];
        $this->staff->permissions()->sync(collect($perms)->pluck('id'));

        $this->office = Office::create([
            'name' => 'Department of Social Welfare and Development',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->agencyUser = User::factory()->create([
            'name' => 'Officer DSWD',
            'role' => 'agency',
            'office_id' => $this->office->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::create([
            'user_id' => $this->agencyUser->id,
            'office_id' => $this->office->id,
            'agency_name_claimed' => $this->office->name,
            'position_title' => 'Social Welfare Officer',
            'contact_number' => '09171112233',
            'id_document_path' => 'documents/id.jpg',
            'status' => 'approved',
            'is_office_admin' => true,
        ]);
    }

    public function test_due_and_overdue_followup_tracking_and_kpi_metrics(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->office, $this->staff);

        // Mark sent with follow-up set 3 days in the past (overdue)
        $pastDate = now()->subDays(3);
        $referral->update([
            'status' => 'sent',
            'sent_at' => now()->subDays(6),
            'follow_up_at' => $pastDate,
        ]);

        $this->assertTrue($referral->isOverdue());

        // Admin referrals index displays overdue count
        $response = $this->actingAs($this->admin)->get(route('admin.referrals.index'));
        $response->assertOk();
        $response->assertSee('Past follow-up or SLA due date');
        $response->assertSee('Overdue');
        $response->assertSee('ref-row-overdue');
    }

    public function test_closed_referral_and_updates_remain_permanently_visible_in_parent_concern_history(): void
    {
        $report = Report::factory()->create([
            'status' => 'submitted',
            'reporter_email' => 'resident@example.test',
        ]);

        // Referral 1: Prepared, sent, touchpoint logged, closed as declined
        $referral1 = $this->referralService->prepareReferral($report, $this->office, $this->staff, 'First Referral Letter');
        $this->referralService->markSent($referral1, $this->staff, now()->toDateTimeString(), 'portal');

        $this->referralService->logUpdate(
            $referral1,
            $this->agencyUser,
            'Site inspection completed by social worker.',
            'portal',
            null,
            null,
            null,
            'action_taken',
            true
        );

        $this->referralService->close($referral1, $this->agencyUser, 'declined', 'Not eligible for current fiscal assistance program.');

        $this->assertSame('closed', $referral1->fresh()->status);
        $this->assertSame('declined', $referral1->fresh()->outcome);

        // Staff views parent report: closed referral updates are permanently visible in history
        $response = $this->actingAs($this->staff)->get(route('admin.reports.show', $report));
        $response->assertOk();
        $response->assertSee($referral1->reference_no);
        $response->assertSee('Site inspection completed by social worker.');

        // Reopening / Preparing a new referral to another agency preserves referral1 in parent history
        $office2 = Office::create([
            'name' => 'City Charity Foundation',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $referral2 = $this->referralService->prepareReferral($report, $office2, $this->staff, 'Second Referral Letter');
        $this->assertSame(2, $report->fresh()->referrals()->count());
        $this->assertDatabaseHas('referrals', ['id' => $referral1->id, 'status' => 'closed']);
        $this->assertDatabaseHas('referrals', ['id' => $referral2->id, 'status' => 'prepared']);
    }

    public function test_resident_timeline_filters_out_internal_updates_while_staff_views_all(): void
    {
        $report = Report::factory()->create([
            'status' => 'submitted',
            'reporter_email' => 'citizen@example.test',
            'is_anonymous' => false,
        ]);

        $referral = $this->referralService->prepareReferral($report, $this->office, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        // Public update
        $this->referralService->logUpdate(
            $referral,
            $this->agencyUser,
            'Relief goods truck dispatched to your purok.',
            'portal',
            null,
            null,
            null,
            'action_taken',
            true
        );

        // Internal update
        $this->referralService->logUpdate(
            $referral,
            $this->agencyUser,
            'Internal budget code CSW-098 verified by finance.',
            'portal',
            null,
            null,
            null,
            null,
            false
        );

        // Staff views report: sees both
        $staffView = $this->actingAs($this->staff)->get(route('admin.reports.show', $report));
        $staffView->assertOk();
        $staffView->assertSee('Relief goods truck dispatched to your purok.');
        $staffView->assertSee('Internal budget code CSW-098 verified by finance.');

        // Resident public tracking: sees public note, DOES NOT see internal note
        $residentView = $this->withSession(['resident_report_access.'.$report->id => true])
            ->get(route('track.show', ['trackingCode' => $report->tracking_code]));
        $residentView->assertOk();
        $residentView->assertSee('Relief goods truck dispatched to your purok.');
        $residentView->assertDontSee('Internal budget code CSW-098 verified by finance.');
    }

    public function test_notification_failure_does_not_corrupt_or_rollback_referral_state(): void
    {
        // Force Mail to throw an exception to simulate network/mail server failure
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP Connection Timeout'));

        $report = Report::factory()->create([
            'status' => 'submitted',
            'reporter_email' => 'citizen@example.test',
            'is_anonymous' => false,
        ]);

        $referral = $this->referralService->prepareReferral($report, $this->office, $this->staff);

        // markSent should succeed despite mail failure
        $sentReferral = $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $this->assertSame('sent', $sentReferral->status);
        $this->assertNotNull($sentReferral->sent_at);
        $this->assertNotNull($sentReferral->follow_up_at);
        $this->assertDatabaseHas('referrals', [
            'id' => $referral->id,
            'status' => 'sent',
        ]);
    }

    public function test_duplicate_referral_notification_suppression_on_rapid_retry(): void
    {
        Mail::fake();

        $report = Report::factory()->create([
            'status' => 'submitted',
            'reporter_email' => 'citizen@example.test',
            'is_anonymous' => false,
        ]);

        $referral = $this->referralService->prepareReferral($report, $this->office, $this->staff);

        // First markSent sends notification
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');
        Mail::assertSent(ReferralUpdateMail::class, 1);

        // Retry markSent within 5 minutes (suppressed duplicate)
        $this->travel(4)->minutes();
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');
        Mail::assertSent(ReferralUpdateMail::class, 1);

        // After 12 minutes (outside suppression window), notification sends
        $this->travel(12)->minutes();
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');
        Mail::assertSent(ReferralUpdateMail::class, 2);
    }
}
