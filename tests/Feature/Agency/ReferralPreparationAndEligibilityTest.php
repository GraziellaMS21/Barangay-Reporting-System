<?php

namespace Tests\Feature\Agency;

use App\Models\Category;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralPreparationAndEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Category $category;
    private Office $externalOffice;
    private Office $inactiveAgency;
    private Office $internalOffice;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();

        $perms = [
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports']),
            Permission::firstOrCreate(['slug' => 'reports.review'], ['label' => 'Review Reports', 'group' => 'reports']),
            Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals']),
        ];
        $this->staff->permissions()->sync(collect($perms)->pluck('id'));

        $this->category = Category::create([
            'name' => 'National Road Defect',
            'slug' => 'national-road-defect',
            'is_active' => true,
        ]);

        $this->externalOffice = Office::create([
            'name' => 'Department of Public Works and Highways',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
            'contact_person' => 'Engr. Juan Dela Cruz',
            'contact_email' => 'dpwh@example.gov.ph',
            'contact_phone' => '09123456789',
            'address' => 'Tetuan Highway, Zamboanga City',
        ]);

        $this->inactiveAgency = Office::create([
            'name' => 'Defunct Environmental Task Force',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => false,
            'contact_person' => 'Former Officer',
            'contact_email' => 'taskforce@example.gov.ph',
        ]);

        $this->internalOffice = Office::create([
            'name' => 'Barangay Maintenance Crew',
            'type' => 'barangay',
            'is_internal' => true,
            'is_external' => false,
            'is_active' => true,
        ]);
    }

    public function test_agency_directory_tab_displays_eligibility_and_account_details(): void
    {
        // Create an agency portal account attached to the external office
        $agencyUser = User::factory()->create([
            'role' => 'agency',
            'office_id' => $this->externalOffice->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.referrals.index', ['tab' => 'offices']));

        $response->assertOk();
        $response->assertSee('Department of Public Works and Highways');
        $response->assertSee('Eligible');
        $response->assertSee('Defunct Environmental Task Force');
        $response->assertSee('Inactive');
        $response->assertSee('1 account'); // 1 receiving portal user
    }

    public function test_preparing_referral_via_save_review_validates_active_external_agency(): void
    {
        $report = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
        ]);

        // Attempting to refer to an inactive agency is rejected
        $response = $this->actingAs($this->staff)->patch(route('admin.reports.review', $report), [
            'intent' => 'referral',
            'category_id' => $this->category->id,
            'urgency' => 'Medium',
            'staff_description' => 'National road pothole inspected and verified.',
            'agency_office_id' => $this->inactiveAgency->id,
            'office_id' => $this->inactiveAgency->id,
            'authority_mode' => 'beyond',
        ]);

        $response->assertSessionHasErrors(['agency_office_id', 'office_id']);
        $this->assertDatabaseMissing('referrals', ['report_id' => $report->id]);
    }

    public function test_preparing_referral_via_save_review_rejects_internal_office(): void
    {
        $report = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($this->staff)->patch(route('admin.reports.review', $report), [
            'intent' => 'referral',
            'category_id' => $this->category->id,
            'urgency' => 'Medium',
            'staff_description' => 'Road defect beyond barangay mandate.',
            'agency_office_id' => $this->internalOffice->id,
            'office_id' => $this->internalOffice->id,
            'authority_mode' => 'beyond',
        ]);

        $response->assertSessionHasErrors(['review']);
        $this->assertDatabaseMissing('referrals', ['report_id' => $report->id]);
    }

    public function test_preparing_referral_via_save_review_succeeds_and_creates_referral_record(): void
    {
        $report = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
        ]);

        $customLetter = "TO: DPWH District Office\nWe officially endorse this road crater for prompt asphalt overlay.";
        $residentMsg = "We referred this concern to DPWH for heavy equipment dispatch.";

        $response = $this->actingAs($this->staff)->patch(route('admin.reports.review', $report), [
            'intent' => 'referral',
            'category_id' => $this->category->id,
            'urgency' => 'High',
            'staff_description' => 'Critical crater on highway lane.',
            'agency_office_id' => $this->externalOffice->id,
            'office_id' => $this->externalOffice->id,
            'authority_mode' => 'beyond',
            'referral_letter' => $customLetter,
            'resident_message' => $residentMsg,
            'follow_up_owner_id' => $this->staff->id,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $report->refresh();
        $this->assertSame('referred', $report->status);
        $this->assertSame($this->externalOffice->id, $report->office_id);

        $referral = Referral::where('report_id', $report->id)->first();
        $this->assertNotNull($referral);
        $this->assertSame('prepared', $referral->status);
        $this->assertSame($this->externalOffice->id, $referral->office_id);
        $this->assertSame($this->staff->id, $referral->follow_up_owner_id);
        $this->assertSame($customLetter, $referral->referral_text);
        $this->assertStringStartsWith('REF-', $referral->reference_no);

        // Flash message contains reference number and next action
        $successMsg = session('success');
        $this->assertStringContainsString($referral->reference_no, $successMsg);
        $this->assertStringContainsString('Next action', $successMsg);
    }

    public function test_refer_report_endpoint_validates_active_external_agency_and_prepares_referral(): void
    {
        $report = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
        ]);

        // Inactive agency rejected by referReport
        $badResponse = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $report), [
            'office_id' => $this->inactiveAgency->id,
            'note' => 'Please take over this case.',
        ]);
        $badResponse->assertSessionHasErrors(['office_id']);

        // Internal office rejected by referReport
        $internalResponse = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $report), [
            'office_id' => $this->internalOffice->id,
            'note' => 'Please take over this case.',
        ]);
        $internalResponse->assertSessionHasErrors(['office_id']);

        // Valid external active agency succeeds
        $goodResponse = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $report), [
            'office_id' => $this->externalOffice->id,
            'note' => 'Referred to DPWH for national highway repairs.',
            'referral_letter' => 'Custom letter text for DPWH endorsement.',
        ]);

        $goodResponse->assertSessionHasNoErrors();
        $report->refresh();
        $this->assertSame('referred', $report->status);

        $referral = Referral::where('report_id', $report->id)->first();
        $this->assertNotNull($referral);
        $this->assertSame('prepared', $referral->status);
        $this->assertSame('Custom letter text for DPWH endorsement.', $referral->referral_text);
    }

    public function test_refer_report_rejects_closed_and_emergency_reports(): void
    {
        $resolvedReport = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'resolved',
        ]);

        $res1 = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $resolvedReport), [
            'office_id' => $this->externalOffice->id,
            'note' => 'Cannot refer resolved concern.',
        ]);
        $res1->assertStatus(409);

        $emergencyReport = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'emergency_flagged',
            'is_emergency' => true,
        ]);

        $res2 = $this->actingAs($this->staff)->patch(route('admin.reports.refer', $emergencyReport), [
            'office_id' => $this->externalOffice->id,
            'note' => 'Cannot refer emergency concern.',
        ]);
        $res2->assertStatus(409);
    }

    public function test_printable_referral_endorsement_letter_renders_properly(): void
    {
        $report = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
        ]);

        $referral = Referral::create([
            'report_id' => $report->id,
            'office_id' => $this->externalOffice->id,
            'reference_no' => 'REF-2026-0042',
            'referral_text' => 'This is the verified endorsement letter text presented to DPWH.',
            'status' => 'prepared',
            'prepared_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)->get(route('admin.referrals.letter', $referral));

        $response->assertOk();
        $response->assertSee('REF-2026-0042');
        $response->assertSee('DEPARTMENT OF PUBLIC WORKS AND HIGHWAYS');
        $response->assertSee('Tetuan Highway, Zamboanga City');
        $response->assertSee($report->tracking_code);
        $response->assertSee('This is the verified endorsement letter text presented to DPWH.');
    }
}
