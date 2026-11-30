<?php

namespace Tests\Feature\Agency;

use App\Models\AgencyRegistration;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AgencyLifecycleEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private ReferralService $service;

    private User $staff;

    private Office $agencyA;

    private Office $agencyB;

    private User $agencyUserA;

    private User $agencyUserB;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->service = app(ReferralService::class);
        $this->staff = User::factory()->staff()->create();

        $this->agencyA = Office::create([
            'name' => 'City Social Welfare Agency',
            'type' => 'city',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->agencyB = Office::create([
            'name' => 'City Health Bureau',
            'type' => 'city',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->agencyUserA = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->agencyA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $this->agencyUserA->id,
            'office_id' => $this->agencyA->id,
            'status' => 'approved',
        ]);

        $this->agencyUserB = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->agencyB->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $this->agencyUserB->id,
            'office_id' => $this->agencyB->id,
            'status' => 'approved',
        ]);
    }

    public function test_full_referral_lifecycle_from_preparation_to_barangay_verification(): void
    {
        $report = Report::factory()->create([
            'status' => 'submitted',
            'reporter_email' => 'citizen@example.test',
        ]);

        // 1. Staff prepares referral
        $referral = $this->service->prepareReferral($report, $this->agencyA, $this->staff, 'Endorsement letter', mode: 'manual');
        $this->assertSame('prepared', $referral->status);
        $this->assertSame('referred', $report->fresh()->status);

        // 2. Staff marks sent
        $this->service->markSent($referral, $this->staff);
        $this->assertSame('sent', $referral->fresh()->status);

        // 3. Agency A acknowledges receipt via portal
        $this->actingAs($this->agencyUserA)
            ->post(route('agency.referrals.update', $referral), [
                'action_type' => 'acknowledge',
                'agency_reference_no' => 'CSW-2026-99',
            ])
            ->assertRedirect(route('agency.referrals.show', $referral));

        $this->assertSame('acknowledged', $referral->fresh()->status);
        $this->assertSame('CSW-2026-99', $referral->fresh()->agency_reference_no);

        // 4. Agency A adds an action taken update
        $this->actingAs($this->agencyUserA)
            ->post(route('agency.referrals.update', $referral), [
                'action_type' => 'action_taken',
                'note' => 'Field social worker conducted initial resident interview.',
            ])
            ->assertRedirect(route('agency.referrals.show', $referral));

        $this->assertSame('action_taken', $referral->fresh()->status);

        // 5. Agency A closes referral as resolved
        $this->actingAs($this->agencyUserA)
            ->post(route('agency.referrals.update', $referral), [
                'action_type' => 'close',
                'outcome' => 'resolved',
                'note' => 'Financial assistance released to recipient family.',
            ])
            ->assertRedirect(route('agency.referrals.show', $referral));

        $this->assertSame('closed', $referral->fresh()->status);
        $this->assertSame('resolved', $referral->fresh()->outcome);

        // Spec L1585, L1680: Parent report moves to in_progress for barangay staff verification, NOT auto-resolved!
        $this->assertSame('in_progress', $report->fresh()->status);
    }

    public function test_cross_agency_isolation_prevents_viewing_or_updating_other_office_referrals(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referralA = $this->service->prepareReferral($report, $this->agencyA, $this->staff);

        // Agency B attempts to view Agency A referral -> 403 Forbidden
        $this->actingAs($this->agencyUserB)
            ->get(route('agency.referrals.show', $referralA))
            ->assertForbidden();

        // Agency B attempts to update Agency A referral -> 403 Forbidden
        $this->actingAs($this->agencyUserB)
            ->post(route('agency.referrals.update', $referralA), [
                'action_type' => 'acknowledge',
            ])
            ->assertForbidden();
    }

    public function test_unapproved_agency_user_is_redirected_to_pending_screen(): void
    {
        $pendingUser = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->agencyA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $pendingUser->id,
            'office_id' => $this->agencyA->id,
            'status' => 'pending',
        ]);

        $this->actingAs($pendingUser)
            ->get(route('agency.referrals.index'))
            ->assertRedirect(route('agency.pending'));
    }

    public function test_deactivated_agency_user_is_blocked_with_forbidden(): void
    {
        $inactiveUser = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->agencyA->id,
            'is_active' => false,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($inactiveUser)
            ->get(route('agency.referrals.index'))
            ->assertForbidden();
    }

    public function test_declined_outcome_keeps_parent_report_referred_for_next_action(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referral = $this->service->prepareReferral($report, $this->agencyA, $this->staff);
        $referral->update(['status' => 'sent']);

        $this->actingAs($this->agencyUserA)
            ->post(route('agency.referrals.update', $referral), [
                'action_type' => 'close',
                'outcome' => 'declined',
                'note' => 'Report scope falls outside CSWDO municipal jurisdiction.',
            ])
            ->assertRedirect(route('agency.referrals.show', $referral));

        $this->assertSame('closed', $referral->fresh()->status);
        $this->assertSame('declined', $referral->fresh()->outcome);
        // Parent stays referred for staff to re-route or close
        $this->assertSame('referred', $report->fresh()->status);
    }
}
