<?php

namespace Tests\Feature\Agency;

use App\Models\BarangayCase;
use App\Models\EscalationDestination;
use App\Models\Office;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyWorkflowInventoryDefectsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $agencyUser;

    private Office $externalOffice;

    private ReferralService $referralService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RequiredDataSeeder::class);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->externalOffice = Office::where('is_external', true)->where('is_active', true)->first()
            ?? Office::create(['name' => 'City Social Welfare Office', 'type' => 'welfare', 'is_internal' => false, 'is_active' => true]);

        $this->agencyUser = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->externalOffice->id,
            'is_active' => true,
        ]);

        $this->referralService = app(ReferralService::class);
    }

    public function test_closing_case_only_referral_does_not_crash_on_null_parent_report(): void
    {
        $case = BarangayCase::factory()->create();
        $destination = EscalationDestination::create([
            'name' => 'City Prosecutor Office',
            'office_id' => $this->externalOffice->id,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Create referral from escalated case without source report
        $referral = $this->referralService->createFromCase($case, $destination, $this->admin);
        $referral->update(['report_id' => null]);

        $this->assertNull($referral->fresh()->report_id);
        $this->assertNotNull($referral->fresh()->case_id);

        // Close as resolved by agency user
        $closedReferral = $this->referralService->close($referral, $this->agencyUser, 'resolved', 'Prosecutor accepted case endorsement.');

        $this->assertEquals('closed', $closedReferral->status);
        $this->assertEquals('resolved', $closedReferral->outcome);
        $this->actingAsAgency($this->externalOffice)->get(route('agency.referrals.show', $closedReferral))
            ->assertOk()->assertSee($case->case_number)->assertSee('Referral Delivery & Resolution Pipeline')
            ->assertDontSee('aria-controls="referral-mark_resolved"', false);
        $this->assertDatabaseHas('referrals', [
            'id' => $referral->id,
            'status' => 'closed',
            'outcome' => 'resolved',
        ]);
    }

    public function test_agency_cannot_access_or_update_referral_assigned_to_different_office(): void
    {
        $otherOffice = Office::create([
            'name' => 'Department of Environment and Natural Resources',
            'type' => 'environment',
            'is_internal' => false,
            'is_active' => true,
        ]);

        $report = Report::factory()->create();
        $otherReferral = $this->referralService->prepareReferral($report, $otherOffice, $this->admin);

        $this->actingAsAgency($this->externalOffice);

        // Agency cannot view
        $response = $this->get(route('agency.referrals.show', $otherReferral));
        $response->assertForbidden();

        // Agency cannot update
        $updateResponse = $this->post(route('agency.referrals.update', $otherReferral), [
            'action_type' => 'acknowledge',
        ]);
        $updateResponse->assertForbidden();

        // Agency cannot send message
        $msgResponse = $this->post(route('agency.referrals.message', $otherReferral), [
            'body' => 'Sneaky message attempt',
        ]);
        $msgResponse->assertForbidden();
    }

    public function test_resolving_referral_synchronizes_parent_report_to_in_progress_for_barangay_verification(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->externalOffice, $this->admin);
        $this->referralService->markSent($referral, $this->admin, now()->toDateTimeString(), 'email');

        // Agency closes referral with resolved outcome
        $this->actingAsAgency($this->externalOffice);
        $response = $this->post(route('agency.referrals.update', $referral), [
            'action_type' => 'close',
            'outcome' => 'resolved',
            'note' => 'Field team addressed the community hazard.',
        ]);

        $response->assertRedirect(route('agency.referrals.show', $referral));
        $referral->refresh();
        $report->refresh();

        $this->assertEquals('closed', $referral->status);
        $this->assertEquals('resolved', $referral->outcome);

        // Important distinction: Report moves to 'in_progress' for barangay verification, NOT automatically resolved
        $this->assertEquals('in_progress', $report->status);
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $report->id,
            'to_status' => 'in_progress',
        ]);
    }
}
