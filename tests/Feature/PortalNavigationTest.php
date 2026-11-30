<?php

namespace Tests\Feature;

use App\Models\BarangayCase;
use App\Models\Permission;
use App\Models\Report;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class PortalNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard.view', 'cases.view'] as $slug) {
            Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'portal']);
        }
    }

    public function test_demo_roles_land_in_the_correct_portal(): void
    {
        foreach ([
            'admin@calarian.gov.ph' => ['admin', 'admin.dashboard'],
            'secretary@calarian.gov.ph' => ['admin', 'admin.dashboard'],
            'staff@calarian.gov.ph' => ['staff', 'admin.dashboard'],
            'clerk@calarian.gov.ph' => ['staff', 'admin.dashboard'],
            'reviewer@calarian.gov.ph' => ['staff', 'admin.dashboard'],
            'cswdo@zamboanga.gov.ph' => ['agency', 'agency.referrals.index'],
        ] as $email => [$role, $destination]) {
            $user = User::factory()->create(['email' => $email, 'role' => $role]);
            if ($role === 'staff') {
                app(PermissionService::class)->sync($user, ['dashboard.view']);
            }

            $this->post('/login', ['email' => $email, 'password' => 'password'])
                ->assertRedirect(route($destination));
            if ($role === 'agency') {
                $this->get(route('admin.dashboard'))->assertForbidden();
            }
            $this->post(route('logout'))->assertRedirect(route('login'));
        }
    }

    public function test_staff_without_dashboard_access_falls_back_to_an_allowed_module(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        app(PermissionService::class)->sync($user, ['cases.view']);

        $this->withSession(['url.intended' => route('admin.reports.index')])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.blotter.index'));

        $this->get(route('admin.blotter.index'))->assertOk();
        $this->get(route('admin.reports.index'))->assertForbidden();
        $this->get(route('admin.blotter.export-csv'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
    }

    public function test_login_keeps_an_authorized_module_url_with_filters(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        app(PermissionService::class)->sync($user, ['dashboard.view', 'cases.view']);
        $intended = route('admin.blotter.index', ['search' => 'Drainage']);

        $this->withSession(['url.intended' => $intended])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($intended);
    }

    public function test_staff_navigation_matches_each_demo_preset(): void
    {
        $common = ['Dashboard', 'Blotter', 'Complaints', 'Barangay Cases', 'Case Parties', 'Resident site', 'Log out'];
        foreach ([
            'intake_desk_officer' => [...$common, 'Concern Intake', 'Referrals & Routing', 'Staff Map'],
            'case_encoder' => [...$common, 'Conciliation Hearings'],
            'case_reviewer' => [...$common, 'Concern Intake', 'Staff Map', 'Reports Center'],
        ] as $preset => $expected) {
            $slugs = config('permission_presets.presets.'.$preset.'.permissions');
            foreach ($slugs as $slug) {
                Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'portal']);
            }
            $user = User::factory()->create(['role' => 'staff']);
            app(PermissionService::class)->applyPreset($user, $preset);
            $this->actingAs($user);
            $html = Blade::render('<x-layout.sidebar :current-user="$user" :sections="$sections" />', [
                'user' => $user,
                'sections' => config('navigation.admin'),
            ]);
            preg_match_all('/<span class="nav-label">([^<]+)<\/span>/', $html, $matches);
            $this->assertEqualsCanonicalizing($expected, array_map('html_entity_decode', $matches[1]));
            if ($preset === 'intake_desk_officer') {
                $this->get(route('admin.users.index'))->assertForbidden();
                $this->get(route('admin.audit-log.index'))->assertForbidden();
                $case = BarangayCase::factory()->create();
                $this->post(route('admin.cases.workflow.schedule-and-issue-summons', $case))->assertForbidden();
                $this->post(route('admin.cases.escalations.store', $case))->assertForbidden();
            } elseif ($preset === 'case_encoder') {
                $this->get(route('admin.reports.index'))->assertForbidden();
                $this->get(route('admin.reports-center.index'))->assertForbidden();
            } else {
                $this->get(route('admin.blotter.create'))->assertForbidden();
                $this->patch(route('admin.reports.assign', Report::factory()->create()))->assertForbidden();
                $this->get(route('admin.reports.export'))->assertForbidden();
            }
        }
    }
}
