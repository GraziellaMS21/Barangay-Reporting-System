<?php

namespace Tests\Feature\Agency;

use App\Mail\ReferralUpdateMail;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\ReferralUpdate;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReferralLifecycleSafetyTest extends TestCase
{
    use RefreshDatabase;

    private ReferralService $service;

    private User $staff;

    private Office $agency;

    protected function setUp(): void
    {
        parent::setUp();
        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->service = app(ReferralService::class);
        $this->staff = User::factory()->staff()->create();
        $this->agency = Office::create([
            'name' => 'City Health Office',
            'type' => 'city',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
    }

    public function test_duplicate_referral_sent_within_ten_minutes_is_suppressed(): void
    {
        Mail::fake();

        $report = Report::factory()->create([
            'reporter_email' => 'resident@example.test',
            'is_anonymous' => false,
            'status' => 'submitted',
        ]);

        $referral = $this->service->prepareReferral($report, $this->agency, $this->staff);

        // Initial markSent
        $this->service->markSent($referral, $this->staff);
        Mail::assertSent(ReferralUpdateMail::class, 1);

        // Advance 5 minutes (within 10-minute window) -> duplicate suppressed
        $this->travel(5)->minutes();
        $this->service->markSent($referral, $this->staff);
        Mail::assertSent(ReferralUpdateMail::class, 1);

        // Advance 6 more minutes (total 11 minutes, beyond 10-minute window) -> sent
        $this->travel(6)->minutes();
        $this->service->markSent($referral, $this->staff);
        Mail::assertSent(ReferralUpdateMail::class, 2);
    }

    public function test_two_agency_updates_thirty_minutes_apart_both_send(): void
    {
        Mail::fake();

        $report = Report::factory()->create([
            'reporter_email' => 'resident@example.test',
            'is_anonymous' => false,
            'status' => 'submitted',
        ]);

        $referral = $this->service->prepareReferral($report, $this->agency, $this->staff);
        $this->service->markSent($referral, $this->staff);
        Mail::assertSent(ReferralUpdateMail::class, 1);

        // First update at T=0
        $this->service->logUpdate(
            $referral,
            $this->staff,
            'First field inspection report logged.',
            'portal',
            null,
            null,
            null,
            null,
            true
        );
        Mail::assertSent(ReferralUpdateMail::class, 2);

        // Advance time by 30 minutes
        $this->travel(30)->minutes();

        // Second update at T+30 minutes: both send because referral_update is not deduped
        $this->service->logUpdate(
            $referral,
            $this->staff,
            'Second inspection: clearing operations initiated.',
            'portal',
            null,
            null,
            null,
            null,
            true
        );
        Mail::assertSent(ReferralUpdateMail::class, 3);
    }

    public function test_mail_failure_does_not_corrupt_referral_state(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP Connection Timeout'));

        $report = Report::factory()->create([
            'reporter_email' => 'resident@example.test',
            'is_anonymous' => false,
            'status' => 'submitted',
        ]);

        $referral = $this->service->prepareReferral($report, $this->agency, $this->staff);

        // markSent should not throw exception despite mail failure
        $updated = $this->service->markSent($referral, $this->staff);

        $this->assertSame('sent', $updated->status);
        $this->assertNotNull($updated->sent_at);
        $this->assertDatabaseHas('notification_logs', [
            'report_id' => $report->id,
            'status' => 'failed',
        ]);
    }

    public function test_resident_visible_timeline_filters_out_internal_agency_updates(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referral = $this->service->prepareReferral($report, $this->agency, $this->staff);

        ReferralUpdate::create([
            'referral_id' => $referral->id,
            'user_id' => $this->staff->id,
            'note' => 'Public notice: Road inspection scheduled.',
            'channel' => 'other',
            'visible_to_resident' => true,
            'occurred_at' => now(),
        ]);

        ReferralUpdate::create([
            'referral_id' => $referral->id,
            'user_id' => $this->staff->id,
            'note' => 'Internal note: Contractor budget review pending.',
            'channel' => 'other',
            'visible_to_resident' => false,
            'occurred_at' => now(),
        ]);

        $publicUpdates = $this->service->getResidentVisibleTimeline($referral);

        $this->assertCount(1, $publicUpdates);
        $this->assertSame('Public notice: Road inspection scheduled.', $publicUpdates->first()->note);
    }

    public function test_check_overdue_console_command_runs_successfully(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referral = $this->service->prepareReferral($report, $this->agency, $this->staff);
        $referral->update([
            'status' => 'sent',
            'follow_up_at' => now()->subDay(),
        ]);

        $this->artisan('referrals:check-overdue')
            ->expectsOutput('Found 1 referral(s) due or overdue for follow-up.')
            ->assertExitCode(0);
    }
}
