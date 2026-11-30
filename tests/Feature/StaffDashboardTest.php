<?php

namespace Tests\Feature;

use App\Models\AgencyRegistration;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Report;
use App\Models\User;
use App\Services\PermissionService;
use App\Support\DashboardType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $preset, array $attributes = []): User
    {
        foreach (config('permission_presets.presets.'.$preset.'.permissions') as $slug) {
            Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'dashboard']);
        }
        $user = User::factory()->create(['role' => 'staff', ...$attributes]);
        app(PermissionService::class)->applyPreset($user, $preset);

        return $user;
    }

    public function test_staff_presets_open_different_dashboards_after_login(): void
    {
        foreach ([
            ['staff', 'intake_desk_officer', DashboardType::Intake, 'Log phone report', 'Upcoming hearings'],
            ['clerk', 'case_encoder', DashboardType::Lupon, 'Upcoming hearings', 'New concerns'],
            ['reviewer', 'case_reviewer', DashboardType::Oversight, 'Confidential cases', 'New walk-in Blotter'],
        ] as [$account, $preset, $type, $expected, $absent]) {
            $user = $this->staff($preset, ['email' => $account.'@calarian.gov.ph']);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('admin.dashboard'));
            $this->get(route('admin.dashboard'))->assertOk()
                ->assertViewIs('admin.staff-dashboard')->assertSee($type->value)
                ->assertSee($expected)->assertDontSee($absent);
            $this->post(route('logout'));
        }
    }

    public function test_office_dashboard_uses_only_the_users_office_even_with_a_different_filter(): void
    {
        $office = Office::create(['name' => 'Infrastructure', 'type' => 'internal', 'is_internal' => true]);
        $other = Office::create(['name' => 'Sanitation', 'type' => 'internal', 'is_internal' => true]);
        $user = $this->staff('office_staff', ['office_id' => $office->id, 'email' => 'infrastructure@calarian.gov.ph']);
        $sanitation = $this->staff('office_staff', ['office_id' => $other->id, 'email' => 'sanitation@calarian.gov.ph']);
        Report::factory()->create(['office_id' => $office->id, 'assigned_to' => $user->id, 'tracking_code' => 'OFFICE-OWN']);
        Report::factory()->create(['office_id' => $other->id, 'assigned_to' => $user->id, 'tracking_code' => 'OFFICE-OTHER']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard', ['office_id' => $other->id]))->assertOk()
            ->assertSee(DashboardType::Office->value)->assertSee('OFFICE-OWN')->assertDontSee('OFFICE-OTHER');
        $this->post(route('logout'));
        $this->post('/login', ['email' => $sanitation->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee(DashboardType::Office->value)->assertSee('OFFICE-OTHER')->assertDontSee('OFFICE-OWN');
    }

    public function test_captain_and_secretary_land_on_full_admin_dashboard(): void
    {
        foreach (['admin', 'secretary'] as $account) {
            $user = User::factory()->admin()->create(['email' => $account.'@calarian.gov.ph']);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('admin.dashboard'));
            $this->get(route('admin.dashboard'))->assertOk()->assertViewIs('admin.dashboard');
            $this->post(route('logout'));
        }
    }

    public function test_agency_accounts_land_in_the_referral_inbox(): void
    {
        foreach (['cswdo', 'engineering', 'health'] as $account) {
            $office = Office::create(['name' => $account, 'type' => 'city', 'is_internal' => false]);
            $user = User::factory()->create(['role' => 'agency', 'office_id' => $office->id, 'email' => $account.'@zamboanga.gov.ph']);
            AgencyRegistration::factory()->create(['user_id' => $user->id, 'office_id' => $office->id, 'status' => 'approved']);
            $this->withSession(['url.intended' => route('admin.dashboard')])
                ->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('agency.referrals.index'));
            $this->get(route('agency.referrals.index'))->assertOk();
            $this->get(route('admin.dashboard'))->assertForbidden();
            $this->post(route('logout'));
        }
    }
}
