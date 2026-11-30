<?php

namespace Tests\Feature\Agency;

use App\Models\AgencyRegistration;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralTransmissionAndInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Office $officeA;
    private Office $officeB;
    private User $agencyUserA;
    private User $agencyUserB;
    private ReferralService $referralService;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->referralService = app(ReferralService::class);

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();

        $p1 = Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals']);
        $p2 = Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports']);
        $this->staff->permissions()->sync([$p1->id, $p2->id]);

        $this->officeA = Office::create([
            'name' => 'City Health Office',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->officeB = Office::create([
            'name' => 'Department of Social Welfare and Development',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->agencyUserA = User::factory()->create([
            'name' => 'Officer Health',
            'role' => 'agency',
            'office_id' => $this->officeA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::create([
            'user_id' => $this->agencyUserA->id,
            'office_id' => $this->officeA->id,
            'agency_name_claimed' => $this->officeA->name,
            'position_title' => 'Liaison Officer',
            'contact_number' => '09171234567',
            'id_document_path' => 'documents/id.jpg',
            'status' => 'approved',
            'is_office_admin' => true,
        ]);

        $this->agencyUserB = User::factory()->create([
            'name' => 'Officer DSWD',
            'role' => 'agency',
            'office_id' => $this->officeB->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::create([
            'user_id' => $this->agencyUserB->id,
            'office_id' => $this->officeB->id,
            'agency_name_claimed' => $this->officeB->name,
            'position_title' => 'Liaison Officer',
            'contact_number' => '09171234567',
            'id_document_path' => 'documents/id.jpg',
            'status' => 'approved',
            'is_office_admin' => true,
        ]);
    }

    public function test_barangay_staff_can_transmit_prepared_referral_to_agency_portal(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff, mode: 'manual');

        $this->assertSame('prepared', $referral->status);
        $this->assertNull($referral->sent_at);

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.send', $referral));

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $referral->refresh();
        $this->assertSame('sent', $referral->status);
        $this->assertSame('portal', $referral->sent_via);
        $this->assertNotNull($referral->sent_at);
        $this->assertNotNull($referral->follow_up_at);

        // Audit log created
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'referral.sent_to_portal',
            'model_id' => $referral->id,
        ]);
    }

    public function test_barangay_staff_can_mark_referral_sent_with_custom_channel_and_followup(): void
    {
        $report = Report::factory()->create(['status' => 'submitted']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);

        $customSentAt = '2026-12-01 09:30:00';
        $customFollowUp = '2026-12-05 17:00:00';

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.mark-sent', $referral), [
            'sent_at' => $customSentAt,
            'sent_via' => 'hand_delivered',
            'follow_up_at' => $customFollowUp,
        ]);

        $response->assertSessionHasNoErrors();
        $referral->refresh();

        $this->assertSame('sent', $referral->status);
        $this->assertSame('hand_delivered', $referral->sent_via);
        $this->assertSame('2026-12-01 09:30:00', $referral->sent_at->toDateTimeString());
        $this->assertSame('2026-12-05 17:00:00', $referral->follow_up_at->toDateTimeString());
    }

    public function test_agency_inbox_lists_only_assigned_office_referrals(): void
    {
        $reportA = Report::factory()->create(['status' => 'referred']);
        $referralA = $this->referralService->prepareReferral($reportA, $this->officeA, $this->staff);
        $this->referralService->markSent($referralA, $this->staff, now()->toDateTimeString(), 'portal');

        $reportB = Report::factory()->create(['status' => 'referred']);
        $referralB = $this->referralService->prepareReferral($reportB, $this->officeB, $this->staff);
        $this->referralService->markSent($referralB, $this->staff, now()->toDateTimeString(), 'portal');

        // Agency A views inbox
        $responseA = $this->actingAs($this->agencyUserA)->get(route('agency.referrals.index'));
        $responseA->assertOk();
        $responseA->assertSee($referralA->reference_no);
        $responseA->assertDontSee($referralB->reference_no);

        // Agency B views inbox
        $responseB = $this->actingAs($this->agencyUserB)->get(route('agency.referrals.index'));
        $responseB->assertOk();
        $responseB->assertSee($referralB->reference_no);
        $responseB->assertDontSee($referralA->reference_no);
    }

    public function test_cross_agency_access_is_forbidden_preventing_idor(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referralA = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referralA, $this->staff, now()->toDateTimeString(), 'portal');

        // Agency User B tries to view Referral A
        $viewRes = $this->actingAs($this->agencyUserB)->get(route('agency.referrals.show', $referralA));
        $viewRes->assertStatus(403);

        // Agency User B tries to acknowledge Referral A
        $updateRes = $this->actingAs($this->agencyUserB)->post(route('agency.referrals.update', $referralA), [
            'action_type' => 'acknowledge',
        ]);
        $updateRes->assertStatus(403);

        // Agency User B tries to message on Referral A
        $msgRes = $this->actingAs($this->agencyUserB)->post(route('agency.referrals.message', $referralA), [
            'body' => 'Intruder message',
        ]);
        $msgRes->assertStatus(403);
    }

    public function test_deactivated_agency_office_is_gated_with_403(): void
    {
        $this->officeA->update(['is_active' => false]);

        $response = $this->actingAs($this->agencyUserA)->get(route('agency.referrals.index'));
        $response->assertStatus(403);
    }

    public function test_agency_can_acknowledge_receipt_with_agency_reference_number(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $response = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'acknowledge',
            'agency_reference_no' => 'CHO-CASE-2026-99',
        ]);

        $response->assertRedirect(route('agency.referrals.show', $referral));
        $referral->refresh();

        $this->assertSame('acknowledged', $referral->status);
        $this->assertSame('CHO-CASE-2026-99', $referral->agency_reference_no);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.acknowledged_referral',
            'model_id' => $referral->id,
        ]);
    }

    public function test_agency_can_decline_referral_with_required_reason(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        // Decline without reason is rejected
        $badResponse = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'decline',
            'note' => '',
        ]);
        $badResponse->assertSessionHasErrors(['note']);

        // Decline with short reason is rejected
        $shortResponse = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'decline',
            'note' => 'No',
        ]);
        $shortResponse->assertSessionHasErrors(['note']);

        // Decline with valid explanation succeeds
        $goodResponse = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'decline',
            'note' => 'This jurisdiction falls under the Provincial Health Board instead.',
        ]);

        $goodResponse->assertRedirect(route('agency.referrals.show', $referral));
        $referral->refresh();

        $this->assertSame('closed', $referral->status);
        $this->assertSame('declined', $referral->outcome);

        // Parent report remains open for staff follow-up
        $report->refresh();
        $this->assertFalse(in_array($report->status, ['resolved', 'closed']));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.declined_referral',
            'model_id' => $referral->id,
        ]);
    }
}
