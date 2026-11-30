<?php

namespace Tests\Feature\Agency;

use App\Models\AgencyRegistration;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InSystemReferralWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Office $externalOfficeWithAccount;
    private User $agencyUser1;
    private User $agencyUser2;
    private Office $externalOfficeManual;
    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('private');

        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);

        $this->admin = User::factory()->admin()->create(['is_active' => true]);
        $this->staff = User::factory()->staff()->create(['is_active' => true]);

        $perms = [
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports']),
            Permission::firstOrCreate(['slug' => 'reports.review'], ['label' => 'Review Reports', 'group' => 'reports']),
            Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals']),
        ];
        $this->staff->permissions()->sync(collect($perms)->pluck('id'));

        $this->externalOfficeWithAccount = Office::create([
            'name' => 'City Health Office',
            'type' => 'external',
            'is_external' => true,
            'is_internal' => false,
            'is_active' => true,
        ]);

        $this->agencyUser1 = User::factory()->create([
            'name' => 'Agency Officer One',
            'email' => 'cho_officer1@agency.gov.ph',
            'role' => 'agency',
            'office_id' => $this->externalOfficeWithAccount->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $this->agencyUser1->id,
            'office_id' => $this->externalOfficeWithAccount->id,
            'status' => 'approved',
        ]);

        $this->agencyUser2 = User::factory()->create([
            'name' => 'Agency Officer Two',
            'email' => 'cho_officer2@agency.gov.ph',
            'role' => 'agency',
            'office_id' => $this->externalOfficeWithAccount->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $this->agencyUser2->id,
            'office_id' => $this->externalOfficeWithAccount->id,
            'status' => 'approved',
        ]);

        $this->externalOfficeManual = Office::create([
            'name' => 'DPWH District Office',
            'type' => 'external',
            'is_external' => true,
            'is_internal' => false,
            'is_active' => true,
        ]);

        $this->report = Report::factory()->create([
            'tracking_code' => 'REP-2026-CHO-001',
            'status' => 'under_review',
            'description' => 'Severe public health concern near drainage.',
            'reporter_name' => 'Juan Resident',
            'reporter_contact' => '09123456789',
        ]);
    }

    public function test_selecting_agency_with_account_dispatches_in_system_referral(): void
    {
        $response = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Please investigate the drainage health hazard.',
            'referral_letter' => 'Formal endorsement letter to CHO.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->report->refresh();
        $this->assertEquals('referred', $this->report->status);

        $referral = Referral::where('report_id', $this->report->id)->first();
        $this->assertNotNull($referral);
        $this->assertEquals('in_system', $referral->mode);
        $this->assertEquals('sent', $referral->status);
        $this->assertEquals('portal', $referral->sent_via);
        $this->assertNotNull($referral->sent_at);
        $this->assertNotNull($referral->follow_up_at);
        $this->assertEquals(1, count($referral->letter_versions));

        // Agency notifications logged
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $this->report->id,
            'notify_user_id' => $this->agencyUser1->id,
            'update_type' => 'referral_sent',
        ]);
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $this->report->id,
            'notify_user_id' => $this->agencyUser2->id,
            'update_type' => 'referral_sent',
        ]);
    }

    public function test_selecting_manual_or_unlisted_agency_sets_mode_manual_and_prepared(): void
    {
        $response = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeManual->id,
            'note' => 'Manual letter generated for DPWH.',
            'referral_letter' => 'Endorsement letter for DPWH.',
        ]);

        $response->assertRedirect();
        $referral = Referral::where('report_id', $this->report->id)->first();
        $this->assertNotNull($referral);
        $this->assertEquals('manual', $referral->mode);
        $this->assertEquals('prepared', $referral->status);
        $this->assertNull($referral->sent_at);
    }

    public function test_unlisted_agency_can_be_referred_and_saved_to_agency_list(): void
    {
        $response = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'agency_name' => 'Bureau of Fire Protection - Substation',
            'save_to_agency_list' => 1,
            'note' => 'Referred to BFP Substation.',
            'referral_letter' => 'To BFP Substation.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('offices', [
            'name' => 'Bureau of Fire Protection - Substation',
            'is_external' => true,
            'is_active' => true,
        ]);

        $referral = Referral::where('report_id', $this->report->id)->first();
        $this->assertNotNull($referral);
        $this->assertEquals('manual', $referral->mode);
        $this->assertEquals('Bureau of Fire Protection - Substation', $referral->agency_name);
    }

    public function test_agency_user_can_only_access_their_own_agency_referrals_and_cannot_see_reporter_identity(): void
    {
        // Refer to CHO
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health investigation requested.',
        ]);

        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();

        // CHO user can view
        $response = $this->actingAs($this->agencyUser1)->get(route('agency.referrals.show', $referral));
        $response->assertOk();
        // Confidential reporter identity hidden
        $response->assertDontSee('Juan Resident');
        $response->assertDontSee('09123456789');

        // Other agency user (create another agency)
        $otherOffice = Office::create([
            'name' => 'CENRO Zamboanga',
            'type' => 'external',
            'is_external' => true,
            'is_active' => true,
        ]);
        $otherAgencyUser = User::factory()->create([
            'role' => 'agency',
            'office_id' => $otherOffice->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::factory()->create([
            'user_id' => $otherAgencyUser->id,
            'office_id' => $otherOffice->id,
            'status' => 'approved',
        ]);

        // Attempt by other agency forbidden (403 or 404)
        $otherResponse = $this->actingAs($otherAgencyUser)->get(route('agency.referrals.show', $referral));
        $this->assertTrue(in_array($otherResponse->status(), [403, 404]));
    }

    public function test_first_agency_user_to_acknowledge_becomes_handler(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
        ]);

        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();

        $response = $this->actingAs($this->agencyUser1)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'acknowledge',
            'agency_reference_no' => 'CHO-REF-101',
        ]);
        $response->assertRedirect(route('agency.referrals.show', $referral));

        $referral->refresh();
        $this->assertEquals('acknowledged', $referral->status);
        $this->assertEquals($this->agencyUser1->id, $referral->handler_user_id);
        $this->assertNotNull($referral->acknowledged_at);
    }

    public function test_return_to_barangay_requires_reason_and_updates_status(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
        ]);
        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();

        // Missing reason blocked
        $badResponse = $this->actingAs($this->agencyUser1)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'return_to_barangay',
            'reason' => '',
        ]);
        $badResponse->assertSessionHasErrors(['reason']);

        // Valid return
        $goodResponse = $this->actingAs($this->agencyUser1)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'return_to_barangay',
            'reason' => 'This issue falls under National Water Resources Board, not CHO.',
        ]);
        $goodResponse->assertRedirect();

        $referral->refresh();
        $this->report->refresh();

        $this->assertEquals('returned_to_staff', $referral->status);
        $this->assertEquals('returned_to_staff', $this->report->status);
        $this->assertEquals('This issue falls under National Water Resources Board, not CHO.', $referral->returned_reason);
    }

    public function test_mark_resolved_requires_note_and_proof_photo(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
        ]);
        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();

        // Missing proof photo or note fails validation
        $response = $this->actingAs($this->agencyUser1)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'action_taken',
            'note' => '',
        ]);
        $response->assertSessionHasErrors(['note']);

        $photo = UploadedFile::fake()->image('treatment_done.jpg');
        $validResponse = $this->actingAs($this->agencyUser1)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'action_taken',
            'note' => 'Disinfection and drainage treatment completed.',
            'proof_photo' => $photo,
        ]);
        $validResponse->assertRedirect();

        $referral->refresh();
        $this->report->refresh();
        $this->assertEquals('action_taken', $referral->status);
        // Under default staff_verification closure mode, report transitions to in_progress awaiting barangay verification
        $this->assertEquals('in_progress', $this->report->status);
    }

    public function test_staff_can_switch_in_system_referral_to_manual_tracking(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
        ]);
        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();
        $this->assertEquals('in_system', $referral->mode);

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.switch-to-manual', $referral), [
            'reason' => 'Agency portal offline, switching to manual follow up.',
        ]);
        $response->assertRedirect();

        $referral->refresh();
        $this->assertEquals('manual', $referral->mode);
    }

    public function test_editing_endorsement_letter_stores_version_history(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
            'referral_letter' => 'Version 1 letter content.',
        ]);
        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();
        $this->assertEquals(1, count($referral->letter_versions));

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.update-letter', $referral), [
            'referral_text' => 'Version 2 updated letter content with amended details.',
            'reason' => 'Corrected Purok boundary in letter.',
        ]);
        $response->assertRedirect();

        $referral->refresh();
        $this->assertEquals('Version 2 updated letter content with amended details.', $referral->referral_text);
        $this->assertEquals(2, count($referral->letter_versions));
        $this->assertEquals('Corrected Purok boundary in letter.', $referral->letter_versions[1]['reason']);
    }

    public function test_staff_can_withdraw_referral(): void
    {
        $this->actingAs($this->staff)->patch(route('admin.reports.refer', $this->report), [
            'office_id' => $this->externalOfficeWithAccount->id,
            'note' => 'Health referral.',
        ]);
        $referral = Referral::where('report_id', $this->report->id)->firstOrFail();

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.withdraw', $referral), [
            'reason' => 'Referral issued to wrong agency, re-routing internally.',
        ]);
        $response->assertRedirect();

        $referral->refresh();
        $this->report->refresh();
        $this->assertEquals('closed', $referral->status);
        $this->assertEquals('returned_to_staff', $this->report->status);
    }

    public function test_deactivating_last_agency_user_makes_agency_manual_for_new_referrals(): void
    {
        $this->assertTrue($this->externalOfficeWithAccount->hasActiveAgencyAccount());

        // Deactivate both users
        $this->agencyUser1->update(['is_active' => false]);
        $this->agencyUser2->update(['is_active' => false]);

        $this->assertFalse($this->externalOfficeWithAccount->refresh()->hasActiveAgencyAccount());
        $this->assertFalse($this->externalOfficeWithAccount->has_account);
    }
}
