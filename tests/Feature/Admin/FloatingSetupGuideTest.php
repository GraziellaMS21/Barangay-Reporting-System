<?php

namespace Tests\Feature\Admin;

use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Setting;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Support\BarangayPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FloatingSetupGuideTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staffWithoutPerm;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::firstOrCreate(['year' => 2026], [
            'label' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->staffWithoutPerm = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
        ]);
    }

    public function test_setup_wizard_page_renders_with_resident_hall_background_classes(): void
    {
        $this->withoutSetup();

        $response = $this->get(route('setup.step', ['step' => 1]));
        $response->assertOk();
        $response->assertSee('public-site-background', false);
        $response->assertSee('page-wrap', false);
        $response->assertSee('Setup Wizard');
        $response->assertSee('Step 1: System Verification');
    }

    public function test_floating_setup_guide_widget_renders_for_admin_with_pending_items(): void
    {
        Setting::create([
            'key' => 'test.floating_placeholder',
            'value' => 'Placeholder test',
            'is_confirmed' => false,
        ]);

        SignatoryAssignment::create([
            'document_type' => 'summons',
            'role_label' => 'Prepared by',
            'position' => BarangayPosition::BARANGAY_SECRETARY,
            'is_confirmed' => false,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $response->assertOk();
        $response->assertSee('id="floating-setup-guide"', false);
        $response->assertSee('id="setup-guide-toggle-btn"', false);
        $response->assertSee('id="setup-guide-panel"', false);
        $response->assertSee('Setup &amp; Confirmations', false);
        $response->assertSee('Continue setup');
        $response->assertSee(route('admin.setup-guide.index'));
        $response->assertSee(route('admin.pending.index'));
    }

    public function test_floating_setup_guide_is_hidden_for_staff_without_settings_manage_permission(): void
    {
        Setting::create([
            'key' => 'test.floating_placeholder',
            'value' => 'Placeholder test',
            'is_confirmed' => false,
        ]);

        $perm = Permission::firstOrCreate(['slug' => 'dashboard.view'], [
            'label' => 'dashboard.view',
            'group' => 'dashboard',
        ]);
        $this->staffWithoutPerm->permissions()->attach($perm);

        $response = $this->actingAs($this->staffWithoutPerm)->get(route('admin.dashboard'));
        $response->assertOk();
        $response->assertDontSee('id="floating-setup-guide"', false);
    }

    public function test_floating_setup_guide_shows_all_confirmed_state_when_zero_pending(): void
    {
        Setting::query()->update(['is_confirmed' => true]);
        SignatoryAssignment::query()->update(['is_confirmed' => true]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $response->assertOk();
        $response->assertSee('id="floating-setup-guide"', false);
        $response->assertSee('Setup Complete (All Confirmed)');
    }
}
