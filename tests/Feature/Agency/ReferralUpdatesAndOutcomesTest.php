<?php

namespace Tests\Feature\Agency;

use App\Models\AgencyRegistration;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\ReferralAttachment;
use App\Models\ReferralUpdate;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReferralUpdatesAndOutcomesTest extends TestCase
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
        Storage::fake('private');

        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->referralService = app(ReferralService::class);

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();

        $p1 = Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals']);
        $p2 = Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports']);
        $this->staff->permissions()->sync([$p1->id, $p2->id]);

        $this->officeA = Office::create([
            'name' => 'City Veterinary Office',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->officeB = Office::create([
            'name' => 'Zamboanga City Water District',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);

        $this->agencyUserA = User::factory()->create([
            'name' => 'Dr. Vet Officer',
            'role' => 'agency',
            'office_id' => $this->officeA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::create([
            'user_id' => $this->agencyUserA->id,
            'office_id' => $this->officeA->id,
            'agency_name_claimed' => $this->officeA->name,
            'position_title' => 'Senior Veterinarian',
            'contact_number' => '09171234567',
            'id_document_path' => 'documents/id.jpg',
            'status' => 'approved',
            'is_office_admin' => true,
        ]);

        $this->agencyUserB = User::factory()->create([
            'name' => 'Engr. Water District',
            'role' => 'agency',
            'office_id' => $this->officeB->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        AgencyRegistration::create([
            'user_id' => $this->agencyUserB->id,
            'office_id' => $this->officeB->id,
            'agency_name_claimed' => $this->officeB->name,
            'position_title' => 'Field Engineer',
            'contact_number' => '09179876543',
            'id_document_path' => 'documents/id2.jpg',
            'status' => 'approved',
            'is_office_admin' => true,
        ]);
    }

    public function test_agency_can_post_action_taken_with_resident_visibility_toggled(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        // Post action taken with visible_to_resident = true
        $resPublic = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'action_taken',
            'note' => 'Vaccination team dispatched to Purok 3; 14 animals treated.',
            'visible_to_resident' => '1',
        ]);
        $resPublic->assertRedirect(route('agency.referrals.show', $referral));

        $update1 = ReferralUpdate::where('referral_id', $referral->id)->latest('id')->first();
        $this->assertNotNull($update1);
        $this->assertTrue($update1->visible_to_resident);
        $this->assertSame('Vaccination team dispatched to Purok 3; 14 animals treated.', $update1->note);

        // Post internal action taken with visible_to_resident = false
        $resInternal = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'action_taken',
            'note' => 'Internal laboratory toxicology samples pending confirmation.',
            'visible_to_resident' => '0',
        ]);
        $resInternal->assertRedirect(route('agency.referrals.show', $referral));

        $update2 = ReferralUpdate::where('referral_id', $referral->id)->latest('id')->first();
        $this->assertNotNull($update2);
        $this->assertFalse($update2->visible_to_resident);
        $this->assertSame('Internal laboratory toxicology samples pending confirmation.', $update2->note);

        // Verify history is append-only: both updates exist
        $this->assertSame(2, $referral->updates()->count());
    }

    public function test_agency_message_to_barangay_staff_is_internal_only(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $response = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.message', $referral), [
            'body' => 'Please provide the contact number of the complainant for site coordination.',
        ]);

        $response->assertRedirect(route('agency.referrals.show', $referral));

        $msgUpdate = ReferralUpdate::where('referral_id', $referral->id)->latest('id')->first();
        $this->assertNotNull($msgUpdate);
        $this->assertFalse($msgUpdate->visible_to_resident);
        $this->assertSame('portal', $msgUpdate->channel);
    }

    public function test_document_attachment_upload_and_download_scoping(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $file = UploadedFile::fake()->create('inspection_report.pdf', 500, 'application/pdf');

        // Agency A uploads attachment
        $uploadRes = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.attachments.upload', $referral), [
            'label' => 'Official Inspection Report',
            'file' => $file,
        ]);
        $uploadRes->assertSessionHasNoErrors();

        $attachment = ReferralAttachment::where('referral_id', $referral->id)->first();
        $this->assertNotNull($attachment);
        $this->assertSame('Official Inspection Report', $attachment->label);
        Storage::disk('private')->assertExists($attachment->path);

        // Agency A can download
        $downloadResA = $this->actingAs($this->agencyUserA)->get(route('agency.referrals.attachments.download', [$referral, $attachment]));
        $downloadResA->assertOk();

        // Foreign Agency B is blocked with 403 Forbidden
        $downloadResB = $this->actingAs($this->agencyUserB)->get(route('agency.referrals.attachments.download', [$referral, $attachment]));
        $downloadResB->assertForbidden();

        // Barangay staff can download
        $staffDownloadRes = $this->actingAs($this->staff)->get(route('admin.referrals.attachments.download', [$referral, $attachment]));
        $staffDownloadRes->assertOk();
    }

    public function test_agency_resolved_outcome_transitions_parent_report_to_in_progress_for_verification(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        // Agency closes as resolved
        $response = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'close',
            'outcome' => 'resolved',
            'note' => 'Main pipe leak welded and pressure restored to normal.',
        ]);

        $response->assertRedirect(route('agency.referrals.show', $referral));

        $referral->refresh();
        $this->assertSame('closed', $referral->status);
        $this->assertSame('resolved', $referral->outcome);

        // Parent report moves to in_progress (NOT resolved) for barangay on-site verification and photo proof
        $report->refresh();
        $this->assertSame('in_progress', $report->status);
        $this->assertStringContainsString('awaiting barangay verification', $report->statusLogs()->reorder('id', 'desc')->first()->note);
    }

    public function test_agency_declined_outcome_preserves_parent_report_and_referral_record(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $response = $this->actingAs($this->agencyUserA)->post(route('agency.referrals.update', $referral), [
            'action_type' => 'close',
            'outcome' => 'declined',
            'note' => 'Location is outside City Veterinary coverage area.',
        ]);

        $response->assertRedirect(route('agency.referrals.show', $referral));

        $referral->refresh();
        $this->assertSame('closed', $referral->status);
        $this->assertSame('declined', $referral->outcome);

        // Parent report stays open in referred status for barangay re-triage
        $report->refresh();
        $this->assertSame('referred', $report->status);
        $this->assertDatabaseHas('referrals', ['id' => $referral->id]);
    }

    public function test_barangay_staff_can_close_referral_with_no_response(): void
    {
        $report = Report::factory()->create(['status' => 'referred']);
        $referral = $this->referralService->prepareReferral($report, $this->officeA, $this->staff);
        $this->referralService->markSent($referral, $this->staff, now()->toDateTimeString(), 'portal');

        $response = $this->actingAs($this->staff)->post(route('admin.referrals.close', $referral), [
            'outcome' => 'no_response',
            'note' => '3 follow-up attempts unreturned after 14 days. Reclaiming for barangay local resolution.',
        ]);

        $response->assertSessionHasNoErrors();

        $referral->refresh();
        $this->assertSame('closed', $referral->status);
        $this->assertSame('no_response', $referral->outcome);

        // Report stays open; referral is preserved
        $report->refresh();
        $this->assertSame('referred', $report->status);
        $this->assertDatabaseHas('referrals', ['id' => $referral->id]);
    }
}
