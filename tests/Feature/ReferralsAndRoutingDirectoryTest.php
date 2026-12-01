<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\RoutingRule;
use App\Models\User;
use App\Services\PermissionService;
use App\Support\BarangayPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralsAndRoutingDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $ownerStaff;

    private Purok $purok;

    private Category $category;

    private PartnerAgency $externalAgency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Captain Admin']);
        $this->staff = User::factory()->staff()->create(['name' => 'Desk Staff']);
        Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Resident Reports Queue', 'group' => 'reports']);
        Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage External Referrals', 'group' => 'referrals']);
        Permission::firstOrCreate(['slug' => 'agencies.manage'], ['label' => 'Manage Partner Agencies', 'group' => 'agencies']);
        app(PermissionService::class)->sync($this->staff, [
            'reports.view',
            'referrals.manage',
            'agencies.manage',
        ]);
        $this->ownerStaff = User::factory()->staff()->create([
            'name' => 'Field Assignee',
            'position' => BarangayPosition::BARANGAY_TANOD,
        ]);
        $this->purok = Purok::factory()->create(['name' => 'Purok 2']);
        $this->category = Category::create([
            'name' => 'Drainage',
            'slug' => 'drainage',
            'risk_weight' => 2,
            'is_active' => true,
        ]);

        $this->externalAgency = PartnerAgency::create([
            'name' => 'City Engineering Office',
            'description' => 'Handles city road and major drainage works.',
            'contact_person' => 'Engr. Ana Reyes',
            'contact_phone' => '(062) 991-0001',
            'contact_email' => 'engineering@example.test',
            'is_active' => true,
        ]);
    }

    public function test_unified_referrals_and_routing_page_lists_both_internal_and_external_rows_and_filters_work(): void
    {
        $internalReport = Report::factory()->create([
            'tracking_code' => 'BRG-INT001',
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'assigned_to' => $this->ownerStaff->id,
            'status' => 'in_progress',
            'due_at' => now()->subDay(), // Overdue internal SLA
        ]);

        $externalReport = Report::factory()->create([
            'tracking_code' => 'BRG-EXT001',
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'status' => 'referred',
        ]);

        $referral = Referral::create([
            'report_id' => $externalReport->id,
            'partner_agency_id' => $this->externalAgency->id,
            'reference_no' => 'REF-2026-0101',
            'referral_text' => 'Please inspect the collapsed city culvert.',
            'status' => 'sent',
            'sent_at' => now()->subDays(2),
            'follow_up_at' => now()->addDays(5),
            'prepared_by' => $this->staff->id,
        ]);

        // Default follow_up_owner_id is set from prepared_by
        $this->assertSame($this->staff->id, $referral->fresh()->follow_up_owner_id);
        // No duplicate referral record created for internal report
        $this->assertDatabaseMissing('referrals', ['report_id' => $internalReport->id]);

        // 1. All tab shows both internal and external rows
        $this->actingAs($this->staff)
            ->get(route('admin.referrals.index'))
            ->assertOk()
            ->assertSee('Referrals and routing')
            ->assertSee('BRG-INT001')
            ->assertSee('Within barangay')
            ->assertSee('Field Assignee')
            ->assertSee('Overdue')
            ->assertSee('REF-2026-0101')
            ->assertSee('External')
            ->assertSee('City Engineering Office')
            ->assertSee('Desk Staff');

        // 2. Filter by type = internal
        $this->actingAs($this->staff)
            ->get(route('admin.referrals.index', ['type' => 'internal']))
            ->assertOk()
            ->assertSee('BRG-INT001')
            ->assertDontSee('REF-2026-0101');

        // 3. Filter by type = external
        $this->actingAs($this->staff)
            ->get(route('admin.referrals.index', ['type' => 'external']))
            ->assertOk()
            ->assertSee('REF-2026-0101')
            ->assertDontSee('BRG-INT001');

        // 4. Filter by partner_agency_id
        $this->actingAs($this->staff)
            ->get(route('admin.referrals.index', ['partner_agency_id' => $this->externalAgency->id]))
            ->assertOk()
            ->assertSee('REF-2026-0101')
            ->assertDontSee('BRG-INT001');
    }

    public function test_admin_can_add_edit_and_toggle_partner_agencies(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.agencies.partners.store'), [
                'name' => 'City Disaster Risk Reduction Office',
                'code' => 'CDRMMO',
                'description' => 'Handles city disaster response.',
                'contact_person' => 'Director Santos',
                'contact_phone' => '09171234567',
                'contact_email' => 'cdrrmo@example.test',
            ])
            ->assertRedirect();

        $created = PartnerAgency::query()->where('name', 'City Disaster Risk Reduction Office')->firstOrFail();
        $this->assertTrue($created->is_active);
        $this->assertSame('Handles city disaster response.', $created->description);

        $this->actingAs($this->admin)
            ->post(route('admin.agencies.partners.toggle', $created))
            ->assertRedirect();

        $this->assertFalse($created->fresh()->is_active);
    }

    public function test_staff_can_route_within_barangay_directly_to_staff_or_unassigned(): void
    {
        RoutingRule::create([
            'category_id' => $this->category->id,
            'default_assignee_id' => $this->ownerStaff->id,
            'within_authority' => true,
            'jurisdiction_note' => 'Handled within barangay authority.',
        ]);

        $newReport = Report::factory()->create([
            'tracking_code' => 'BRG-NEW01',
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'urgency' => 'Medium',
            'staff_description' => 'Reviewed drainage report.',
            'landmark' => null,
            'status' => 'submitted',
            'reviewed_at' => now(),
        ]);

        $this->actingAs($this->staff)
            ->get(route('admin.reports.show', $newReport))
            ->assertOk()
            ->assertSee('Urgency:')
            ->assertSee('Assigned Staff Member')
            ->assertSee('Field Assignee');

        // Staff can Confirm and route with "Unassigned" (assigned_to = '')
        $this->actingAs($this->staff)
            ->post(route('admin.reports.review', $newReport), [
                'intent' => 'route',
                'authority_mode' => 'within',
                'category_id' => $this->category->id,
                'urgency' => 'Medium',
                'staff_description' => 'Reviewed drainage report.',
                'purok_id' => $this->purok->id,
                'assigned_to' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $newReport->refresh();
        $this->assertSame('routed', $newReport->status);
        $this->assertNull($newReport->assigned_to);
    }

    public function test_referrals_and_routing_hub_displays_kpis_and_partner_agency_chips(): void
    {
        Report::factory()->create([
            'tracking_code' => 'BRG-INT99',
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'assigned_to' => $this->ownerStaff->id,
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.referrals.index'))
            ->assertOk()
            ->assertSee('Referrals &amp; Routing Directory', false)
            ->assertSee('Partner agencies')
            ->assertSee('Internal referrals')
            ->assertSee('External referrals')
            ->assertSee('Overdue')
            ->assertSee('City Engineering Office');
    }
}
