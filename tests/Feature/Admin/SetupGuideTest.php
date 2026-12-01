<?php

namespace Tests\Feature\Admin;

use App\Models\CaseType;
use App\Models\Category;
use App\Models\EscalationDestination;
use App\Models\FiscalYear;
use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Services\SetupGuideService;
use App\Support\BarangayPosition;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SetupGuideTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $staffWithPerm;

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

        app(RequiredDataSeeder::class)->run();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'position' => BarangayPosition::PUNONG_BARANGAY,
            'is_active' => true,
            'is_signatory' => true,
        ]);

        $settingsPerm = Permission::where('slug', 'settings.manage')->firstOrFail();

        $this->staffWithPerm = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
        ]);
        $this->staffWithPerm->permissions()->attach($settingsPerm);

        $this->staffWithoutPerm = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
        ]);
    }

    public function test_non_admin_and_staff_without_settings_manage_are_blocked(): void
    {
        $this->get(route('admin.setup-guide.index'))->assertRedirect(route('login'));

        $this->actingAs($this->staffWithoutPerm)
            ->get(route('admin.setup-guide.step', ['step' => 1]))
            ->assertForbidden();

        $this->actingAs($this->staffWithPerm)
            ->get(route('admin.setup-guide.step', ['step' => 1]))
            ->assertOk();
    }

    public function test_all_nine_setup_guide_steps_render(): void
    {
        for ($step = 1; $step <= 9; $step++) {
            $this->actingAs($this->admin)
                ->get(route('admin.setup-guide.step', ['step' => $step]))
                ->assertOk()
                ->assertSee('What this unlocks')
                ->assertSee('If you skip this');
        }

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 1]))
            ->assertOk()
            ->assertSee('Allowed Permissions')
            ->assertSee('name="permissions[]"', false);
    }

    public function test_step1_accepts_explicit_permission_checkboxes(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 1]), [
                'name' => 'Custom Clerk',
                'email' => 'clerk@calarian.test',
                'password' => 'Password123!',
                'position' => BarangayPosition::BARANGAY_SECRETARY,
                'permissions' => ['reports.view', 'cases.view'],
            ])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 2]));

        $clerk = User::where('email', 'clerk@calarian.test')->firstOrFail();
        $this->assertTrue($clerk->hasPermission('reports.view'));
        $this->assertTrue($clerk->hasPermission('cases.view'));
        $this->assertFalse($clerk->hasPermission('settings.manage'));
    }

    public function test_required_steps_cannot_be_skipped_and_optional_steps_leave_items_pending(): void
    {
        $guide = app(SetupGuideService::class);
        $this->assertSame('not_started', $guide->steps()[7]['status']);

        foreach ([1, 2, 4] as $requiredStep) {
            $this->actingAs($this->admin)
                ->post(route('admin.setup-guide.skip', ['step' => $requiredStep]))
                ->assertSessionHasErrors('skip');
        }

        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.skip', ['step' => 7]))
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 8]));

        $this->assertSame('skipped', $guide->steps()[7]['status']);
        $this->assertFalse($guide->steps()[7]['done']);
        $this->assertFalse(
            (bool) Setting::where('key', 'calendar.holidays')->value('is_confirmed')
        );
    }

    public function test_saving_each_step_confirms_only_its_records_and_derives_done_and_readiness(): void
    {
        $guide = app(SetupGuideService::class);
        $this->assertFalse($guide->readiness()['reports']['ready']);
        $this->assertFalse($guide->readiness()['documents']['ready']);
        $this->assertFalse($guide->readiness()['cases']['ready']);

        // Step 1: Create Barangay Secretary
        $presetKey = array_key_first(config('permission_presets.presets', []));
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 1]), [
                'name' => 'Sec Maria',
                'email' => 'sec@calarian.test',
                'password' => 'Password123!',
                'position' => BarangayPosition::BARANGAY_SECRETARY,
                'preset' => $presetKey,
            ])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 2]));

        $sec = User::where('email', 'sec@calarian.test')->firstOrFail();
        $this->assertSame('configured', $guide->steps()[1]['status']);
        $this->assertFalse($guide->steps()[2]['done']);
        $this->assertFalse($guide->readiness()['reports']['ready']);

        // Step 2: Assign & confirm signatories (only signatory_assignments become confirmed)
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 2]), [
                'punong_barangay_user_id' => $this->admin->id,
                'barangay_secretary_user_id' => $sec->id,
            ])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 3]));

        $this->assertSame('configured', $guide->steps()[2]['status']);
        $this->assertEquals(0, SignatoryAssignment::where('is_confirmed', false)->count());
        $this->assertTrue(CaseType::where('is_confirmed', false)->exists());

        // Confirm barangay profile settings (as /setup Step 3 does) -> documents ready
        Setting::whereIn('key', ['barangay.name', 'barangay.hall_address'])->update(['is_confirmed' => true]);
        $this->assertTrue($guide->readiness()['documents']['ready']);

        // Step 3: Partner Agencies (skip or save -> moves to Step 4 Routing)
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.skip', ['step' => 3]))
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 4]));
        $this->assertSame('skipped', $guide->steps()[3]['status']);

        // Step 4: Confirm routing rules -> reports ready
        $rulesPayload = [];
        foreach (RoutingRule::all() as $rule) {
            $rulesPayload[$rule->id] = [
                'within_authority' => $rule->within_authority ? '1' : '0',
                'default_assignee_id' => $rule->within_authority ? $sec->id : '',
                'partner_agency_id' => $rule->within_authority ? '' : $rule->partner_agency_id,
            ];
        }
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 4]), ['rules' => $rulesPayload])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 5]));

        $this->assertSame('configured', $guide->steps()[4]['status']);
        $this->assertTrue($guide->readiness()['reports']['ready']);
        $this->assertFalse($guide->readiness()['cases']['ready']);

        // Step 7: Confirm calendar.holidays only
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 7]))
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 8]));

        $this->assertSame('configured', $guide->steps()[7]['status']);
        $this->assertTrue($guide->isCalendarDone());
        $this->assertTrue(CaseType::where('is_confirmed', false)->exists());

        // Step 8: Confirm KP items -> cases ready
        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 8]), ['confirm_kp_items' => '1'])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 9]));

        $this->assertSame('configured', $guide->steps()[8]['status']);
        $this->assertTrue($guide->readiness()['cases']['ready']);
        $this->assertEquals(0, CaseType::where('is_confirmed', false)->count());
        $this->assertEquals(0, EscalationDestination::where('is_confirmed', false)->count());
        $this->assertEquals(0, ReportTemplate::where('is_confirmed', false)->count());
    }

    public function test_step1_foundation_fixes_are_enforced(): void
    {
        // 1. priority.* and voice.* seeded as confirmed & excluded from pending register
        $this->assertFalse(Setting::where('key', 'like', 'priority.%')->where('is_confirmed', false)->exists());
        $this->assertFalse(Setting::where('key', 'like', 'voice.%')->where('is_confirmed', false)->exists());
        $this->actingAs($this->admin)
            ->get(route('admin.pending.index'))
            ->assertOk()
            ->assertDontSee('priority.')
            ->assertDontSee('voice.')
            ->assertDontSee('case_field_configs');

        // 2. /setup Step 3 marks barangay.* as is_confirmed = true
        Setting::updateOrCreate(['key' => 'system.setup_completed'], ['value' => 'false', 'is_confirmed' => false]);
        Setting::updateOrCreate(['key' => 'system.setup_token'], ['value' => 'TOKEN-1234', 'is_confirmed' => true]);
        Cache::forget('setting.system.setup_completed');
        Cache::forget('setting.system.setup_token');

        $this->post('/setup/1', ['setup_token' => 'TOKEN-1234'])->assertRedirect('/setup/2');
        $this->post('/setup/3', [
            'barangay_name' => 'Barangay Calarian',
            'city' => 'Zamboanga City',
            'province' => 'Zamboanga del Sur',
            'region' => 'Region IX',
            'hall_address' => 'Calarian Hall',
            'contact_number' => '09171234567',
            'email' => 'info@calarian.gov.ph',
        ])->assertRedirect('/setup/4');

        $this->assertTrue((bool) Setting::where('key', 'barangay.name')->value('is_confirmed'));

        // Restore setup completed for remaining checks
        Setting::where('key', 'system.setup_completed')->update(['value' => 'true', 'is_confirmed' => true]);
        Cache::forget('setting.system.setup_completed');

        // 3. Resident emergency contacts hide N/A, staff view shows Number missing
        $this->get(route('reports.create'))
            ->assertOk()
            ->assertSee('911')
            ->assertDontSee('Police Station');

        $this->actingAs($this->admin)
            ->get(route('admin.settings.emergency-contacts.index'))
            ->assertOk()
            ->assertSee('Number missing');

        // 4. Referral letter draft watermark depends on signatory & barangay confirmation
        $purok = Purok::firstOrFail();
        $category = Category::firstOrFail();
        $agency = PartnerAgency::firstOrCreate(
            ['name' => 'City Engineering Office'],
            ['code' => 'city-engineering', 'is_active' => true]
        );
        $report = Report::create([
            'tracking_code' => 'BRG-TEST1',
            'description' => 'Test drainage issue in Purok 1',
            'category_id' => $category->id,
            'purok_id' => $purok->id,
            'status' => 'referred',
        ]);
        $referral = Referral::create([
            'report_id' => $report->id,
            'partner_agency_id' => $agency->id,
            'reference_no' => 'REF-2026-0001',
            'referral_text' => 'Please inspect.',
            'status' => 'draft',
            'created_by' => $this->admin->id,
        ]);

        // Unconfirmed signatories -> shows DRAFT watermark
        $this->actingAs($this->admin)
            ->get(route('admin.referrals.letter', $referral))
            ->assertOk()
            ->assertSee('Draft - Pending Barangay Confirmation');

        // Confirm signatories -> watermark disappears
        User::factory()->create([
            'role' => 'staff',
            'position' => BarangayPosition::BARANGAY_SECRETARY,
            'is_active' => true,
            'is_signatory' => true,
        ]);
        SignatoryAssignment::query()->update(['is_confirmed' => true]);

        $this->actingAs($this->admin)
            ->get(route('admin.referrals.letter', $referral))
            ->assertOk()
            ->assertDontSee('Draft - Pending Barangay Confirmation');
    }
}
