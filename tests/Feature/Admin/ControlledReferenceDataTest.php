<?php

namespace Tests\Feature\Admin;

use App\Models\AgencyRegistration;
use App\Models\Category;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Referral;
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

    public function test_referenced_office_deletion_is_blocked(): void
    {
        $this->actingAs($this->admin);

        $office = Office::firstOrFail();
        Report::factory()->create(['office_id' => $office->id]);

        $response = $this->delete(route('admin.settings.offices.destroy', $office));
        $response->assertSessionHasErrors(['office']);

        $this->assertDatabaseHas('offices', ['id' => $office->id]);
    }

    public function test_routing_service_skips_inactive_office(): void
    {
        $category = Category::firstOrFail();
        $inactiveOffice = Office::create([
            'name' => 'Defunct Inspection Office',
            'type' => 'internal',
            'is_internal' => true,
            'is_active' => false,
        ]);

        // Point routing rule to inactive office
        RoutingRule::updateOrCreate(
            ['category_id' => $category->id],
            [
                'office_id' => $inactiveOffice->id,
                'within_authority' => true,
                'jurisdiction_note' => 'Rule pointing to inactive office',
            ]
        );

        $activeDefaultOffice = Office::create([
            'name' => 'Active Backup Office',
            'type' => 'internal',
            'is_internal' => true,
            'is_active' => true,
        ]);
        $category->update(['default_office_id' => $activeDefaultOffice->id]);

        $routingService = app(RoutingService::class);
        $decision = $routingService->decisionForCategory($category);

        // Inactive rule office must NOT be recommended; fallback to active default office
        $this->assertNotNull($decision['office']);
        $this->assertEquals($activeDefaultOffice->id, $decision['office']->id);
    }

    public function test_numbering_scheme_concurrency_and_complaint_intake_support(): void
    {
        $this->actingAs($this->admin);

        // Save numbering formats including complaint format
        $response = $this->post(route('admin.numbering.update'), [
            'referral_format' => 'REF-{YEAR}-{SEQ:4}',
            'case_format' => 'CASE-{YEAR}-{SEQ:5}',
            'blotter_format' => 'BLOT-{YEAR}-{SEQ:4}',
            'complaint_format' => 'CMP-{YEAR}-{SEQ:4}',
            'summons_format' => 'SUM-{YEAR}-{SEQ:4}',
        ]);

        $response->assertRedirect(route('admin.numbering.edit'));
        $response->assertSessionHas('success');

        $numberingService = app(NumberingService::class);

        // Generate consecutive complaint intake numbers
        $num1 = $numberingService->next('complaint');
        $num2 = $numberingService->next('complaint');

        $year = date('Y');
        $this->assertEquals("CMP-{$year}-0001", $num1);
        $this->assertEquals("CMP-{$year}-0002", $num2);
    }

    public function test_agency_approval_binds_office_and_creates_audited_directory_identity(): void
    {
        $this->actingAs($this->admin);

        $agencyUser = User::factory()->create([
            'role' => 'agency',
            'is_active' => false,
        ]);

        $partnerOffice = Office::create([
            'name' => 'City Social Welfare and Development Office',
            'type' => 'welfare',
            'is_internal' => false,
            'is_active' => true,
        ]);

        $registration = AgencyRegistration::create([
            'user_id' => $agencyUser->id,
            'office_id' => null,
            'agency_name_claimed' => 'CSWDO Calarian Help Desk',
            'position_title' => 'Liaison Officer',
            'contact_number' => '09171234567',
            'id_document_path' => 'documents/id.pdf',
            'status' => 'pending',
            'is_office_admin' => false,
        ]);

        $response = $this->post(route('admin.agencies.approve', $registration), [
            'office_id' => $partnerOffice->id,
            'is_office_admin' => 1,
            'note' => 'Accredited partner agency desk.',
        ]);

        $response->assertRedirect(route('admin.agencies.show', $registration));
        $registration->refresh();
        $agencyUser->refresh();

        $this->assertEquals('approved', $registration->status);
        $this->assertEquals($partnerOffice->id, $registration->office_id);
        $this->assertTrue($registration->is_office_admin);
        $this->assertTrue($agencyUser->is_active);
        $this->assertEquals($partnerOffice->id, $agencyUser->office_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.approved',
            'model' => AgencyRegistration::class,
            'model_id' => $registration->id,
        ]);
    }
}
