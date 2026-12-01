<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\FiscalYear;
use App\Models\PartnerAgency;
use App\Models\RoutingRule;
use App\Models\User;
use App\Support\BarangayPosition;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgenciesAndRoutingSetupTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::firstOrCreate(['year' => 2026], [
            'label' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);

        app(RequiredDataSeeder::class)->run();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'position' => BarangayPosition::PUNONG_BARANGAY,
            'is_active' => true,
            'is_signatory' => true,
        ]);
    }

    public function test_fresh_install_has_zero_partner_agencies_and_all_internal_routing_rules(): void
    {
        $this->assertSame(0, PartnerAgency::count());
        $this->assertFalse(RoutingRule::where('within_authority', false)->exists());

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 3]))
            ->assertOk()
            ->assertSee('No partner agencies added yet');

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 4]))
            ->assertOk()
            ->assertSee('Add a partner agency in Step 3 first');
    }

    public function test_adding_agency_enables_external_routing_and_rejects_placeholders(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.setup-guide.agencies.store'), [
                'name' => 'City Engineering Office',
                'contact_phone' => '062-991-000x',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('contact_phone');

        $res = $this->actingAs($this->admin)
            ->postJson(route('admin.setup-guide.agencies.store'), [
                'name' => 'City Engineering Office',
                'contact_person' => 'Engr. Santos',
            ])
            ->assertCreated();

        $agencyId = $res->json('row.id');
        $agency = PartnerAgency::findOrFail($agencyId);

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 4]))
            ->assertOk()
            ->assertDontSee('Add a partner agency in Step 3 first')
            ->assertSee('City Engineering Office');

        // Deactivate agency while a rule points to it -> warning + blocks confirmation
        $rule = RoutingRule::firstOrFail();
        $rule->update(['within_authority' => false, 'partner_agency_id' => $agency->id]);
        $agency->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 4]))
            ->assertOk()
            ->assertSee('point to a deactivated or missing partner agency');

        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 4]), [
                'rules' => [
                    $rule->id => [
                        'within_authority' => '0',
                        'partner_agency_id' => $agency->id,
                    ],
                ],
            ])
            ->assertSessionHasErrors("rules.{$rule->id}.partner_agency_id");
    }

    public function test_new_category_propagates_to_resident_form_categories_routing_and_gemini_list(): void
    {
        // Seeded categories cannot be deleted
        $seeded = Category::where('slug', 'drainage')->firstOrFail();
        $this->actingAs($this->admin)
            ->deleteJson(route('admin.setup-guide.categories.destroy', $seeded))
            ->assertStatus(422);

        // Add custom category with manual_pick and custom risk_weight
        $res = $this->actingAs($this->admin)
            ->postJson(route('admin.setup-guide.categories.store'), [
                'name' => 'Stray Animals',
                'handling_mode' => 'internal',
                'default_assignee_id' => 'manual_pick',
                'risk_weight' => 30,
            ])
            ->assertCreated();

        $catId = $res->json('row.id');
        $cat = Category::findOrFail($catId);
        $this->assertSame(30, $cat->risk_weight);

        // Appears on resident report form, Categories page, and Routing Rules page
        $this->get(route('reports.create'))
            ->assertOk()
            ->assertSee('Stray Animals');

        $this->actingAs($this->admin)
            ->get(route('admin.settings.categories.index'))
            ->assertOk()
            ->assertSee('Stray Animals');

        $this->actingAs($this->admin)
            ->get(route('admin.settings.routing-rules.index'))
            ->assertOk()
            ->assertSee('Stray Animals');

        // Active categories list passed to Gemini includes it
        $activeNames = Category::query()->where('is_active', true)->pluck('name')->all();
        $this->assertContains('Stray Animals', $activeNames);
    }
}
