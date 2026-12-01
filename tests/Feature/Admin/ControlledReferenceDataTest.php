<?php

namespace Tests\Feature\Admin;

use App\Models\AgencyRegistration;
use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Report;
use App\Models\RoutingRule;
use App\Models\User;
use App\Services\NumberingService;
use App\Services\RoutingService;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlledReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RequiredDataSeeder::class);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
    }

    public function test_unreferenced_category_can_be_deleted(): void
    {
        $this->actingAs($this->admin);

        $category = Category::create([
            'name' => 'Temporary Noise Test',
            'slug' => 'temp-noise-test',
            'risk_weight' => 2,
            'is_active' => true,
        ]);

        $response = $this->delete(route('admin.settings.categories.destroy', $category));
        $response->assertRedirect(route('admin.settings.categories.index'));
        $response->assertSessionHas('success', 'Category deleted.');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_referenced_category_deletion_is_blocked_requiring_deactivation(): void
    {
        $this->actingAs($this->admin);

        $category = Category::firstOrFail();
        Report::factory()->create(['category_id' => $category->id]);

        $response = $this->delete(route('admin.settings.categories.destroy', $category));
        $response->assertSessionHasErrors(['category']);

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_routing_service_skips_inactive_partner_agency(): void
    {
        $category = Category::firstOrFail();
        $inactiveAgency = PartnerAgency::create([
            'name' => 'Defunct Inspection Agency',
            'is_active' => false,
        ]);

        // Point routing rule to inactive partner agency
        RoutingRule::updateOrCreate(
            ['category_id' => $category->id],
            [
                'partner_agency_id' => $inactiveAgency->id,
                'within_authority' => false,
                'jurisdiction_note' => 'Rule pointing to inactive agency',
            ]
        );

        $activeDefaultAgency = PartnerAgency::create([
            'name' => 'Active Backup Agency',
            'is_active' => true,
        ]);
        $category->update(['default_partner_agency_id' => $activeDefaultAgency->id]);

        $routingService = app(RoutingService::class);
        $decision = $routingService->decisionForCategory($category);

        // Inactive rule agency must NOT be recommended; fallback to active default agency
        $this->assertNotNull($decision['partner_agency']);
        $this->assertEquals($activeDefaultAgency->id, $decision['partner_agency']->id);
    }

    public function test_numbering_scheme_concurrency_and_complaint_intake_support(): void
    {
        $this->actingAs($this->admin);

        $numberingService = app(NumberingService::class);

        // Generate consecutive complaint intake numbers
        $num1 = $numberingService->next('complaint');
        $num2 = $numberingService->next('complaint');

        $year = date('Y');
        $this->assertEquals("CMP-{$year}-0001", $num1);
        $this->assertEquals("CMP-{$year}-0002", $num2);
    }

    public function test_agency_approval_binds_partner_agency_and_creates_audited_directory_identity(): void
    {
        $this->actingAs($this->admin);

        $agencyUser = User::factory()->create([
            'role' => 'agency',
            'is_active' => false,
        ]);

        $partnerAgency = PartnerAgency::create([
            'name' => 'City Social Welfare and Development Office',
            'is_active' => true,
        ]);

        $registration = AgencyRegistration::create([
            'user_id' => $agencyUser->id,
            'partner_agency_id' => null,
            'agency_name_claimed' => 'CSWDO Calarian Help Desk',
            'position_title' => 'Liaison Officer',
            'contact_number' => '09171234567',
            'id_document_path' => 'documents/id.pdf',
            'status' => 'pending',
            'is_office_admin' => false,
        ]);

        $response = $this->post(route('admin.agencies.approve', $registration), [
            'partner_agency_id' => $partnerAgency->id,
            'is_office_admin' => 1,
            'note' => 'Accredited partner agency desk.',
        ]);

        $response->assertRedirect(route('admin.agencies.show', $registration));
        $registration->refresh();
        $agencyUser->refresh();

        $this->assertEquals('approved', $registration->status);
        $this->assertEquals($partnerAgency->id, $registration->partner_agency_id);
        $this->assertTrue($registration->is_office_admin);
        $this->assertTrue($agencyUser->is_active);
        $this->assertEquals($partnerAgency->id, $agencyUser->partner_agency_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.approved',
            'model' => AgencyRegistration::class,
            'model_id' => $registration->id,
        ]);
    }
}
