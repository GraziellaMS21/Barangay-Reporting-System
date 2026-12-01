<?php

namespace Tests\Feature\People;

use App\Models\BarangayCase;
use App\Models\CaseType;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Services\SignatoryResolver;
use App\Support\BarangayPosition;
use App\Support\CaseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PersonnelAndSignatoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['slug' => 'settings.manage', 'label' => 'Manage Settings', 'group' => 'settings'],
            ['slug' => 'users.manage', 'label' => 'Manage User Accounts', 'group' => 'users'],
            ['slug' => 'cases.view', 'label' => 'View Cases', 'group' => 'cases'],
            ['slug' => 'cases.create', 'label' => 'Create Cases', 'group' => 'cases'],
            ['slug' => 'cases.edit', 'label' => 'Edit Cases', 'group' => 'cases'],
            ['slug' => 'cases.summons', 'label' => 'Issue Summons', 'group' => 'cases'],
            ['slug' => 'dashboard.view', 'label' => 'View Dashboard', 'group' => 'dashboard'],
        ] as $perm) {
            Permission::firstOrCreate(['slug' => $perm['slug']], $perm);
        }
    }

    public function test_positions_and_personnel_routes_are_removed(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/positions')->assertNotFound();
        $this->get('/admin/personnel')->assertNotFound();
    }

    public function test_user_creation_with_position_signature_and_signatory_flag(): void
    {
        Storage::fake('private');
        $this->actingAsAdmin();

        $signatureFile = UploadedFile::fake()->image('sig.png', 200, 80);

        $this->post(route('admin.users.store'), [
            'name' => 'Kgd. Roberto Lim',
            'email' => 'roberto.lim@calarian.gov.ph',
            'role' => 'staff',
            'position' => BarangayPosition::LUPON_MEMBER,
            'contact_number' => '0917-555-1234',
            'term_start' => '2026-01-01',
            'is_signatory' => '1',
            'preset' => 'case_encoder',
            'signature' => $signatureFile,
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('generated_password');

        $user = User::where('email', 'roberto.lim@calarian.gov.ph')->firstOrFail();
        $this->assertSame(BarangayPosition::LUPON_MEMBER, $user->position);
        $this->assertTrue($user->is_signatory);
        $this->assertNotNull($user->signature_path);
        Storage::disk('private')->assertExists($user->signature_path);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasPermission('cases.create'));
        $this->assertFalse($user->hasPermission('cases.view_confidential'));
    }

    public function test_signatories_matrix_and_signatory_resolver_with_case_pangkat_chairman(): void
    {
        Storage::fake('private');
        $this->actingAsAdmin();

        $captain = User::factory()->create([
            'name' => 'Hon. Eduardo Alvarez',
            'role' => 'admin',
            'position' => BarangayPosition::PUNONG_BARANGAY,
            'term_start' => '2025-01-01',
            'is_signatory' => true,
            'is_active' => true,
        ]);

        $secretary = User::factory()->create([
            'name' => 'Maria Clara Delos Santos',
            'role' => 'admin',
            'position' => BarangayPosition::BARANGAY_SECRETARY,
            'term_start' => '2025-01-01',
            'is_signatory' => true,
            'is_active' => true,
        ]);

        $defaultChairman = User::factory()->create([
            'name' => 'Default Pangkat Chair',
            'role' => 'staff',
            'position' => BarangayPosition::LUPON_MEMBER,
            'term_start' => '2025-01-01',
            'is_signatory' => true,
            'is_active' => true,
        ]);

        $caseChairman = User::factory()->create([
            'name' => 'Case-Assigned Pangkat Chair',
            'role' => 'staff',
            'position' => BarangayPosition::LUPON_MEMBER,
            'term_start' => '2025-01-01',
            'is_signatory' => true,
            'is_active' => true,
        ]);

        // Update signatory matrix via controller (supports both pos: and user: selections)
        $this->post(route('admin.signatories.update'), [
            'assignments' => [
                'summons' => [
                    'prepared_by' => 'pos:'.BarangayPosition::BARANGAY_SECRETARY,
                    'noted_by' => '',
                    'approved_by' => 'user:'.$captain->id,
                ],
                'certificate_to_file_action' => [
                    'prepared_by' => 'user:'.$secretary->id,
                    'noted_by' => '',
                    'approved_by' => 'user:'.$defaultChairman->id,
                ],
            ],
            'confirm_all' => '1',
        ])->assertRedirect(route('admin.signatories.edit'));

        $this->assertEquals(4, SignatoryAssignment::where('is_confirmed', true)->count());

        $resolver = app(SignatoryResolver::class);

        // 1. Resolve summons signatories
        $summonsSigs = $resolver->forDocument('summons');
        $this->assertCount(2, $summonsSigs);
        $this->assertSame('Prepared by', $summonsSigs[0]['label']);
        $this->assertSame('Maria Clara Delos Santos', $summonsSigs[0]['name']);
        $this->assertSame('Approved by', $summonsSigs[1]['label']);
        $this->assertSame('Hon. Eduardo Alvarez', $summonsSigs[1]['name']);

        // 2. Resolve CFA with case-specific Pangkat Chairman
        $fy = FiscalYear::firstOrFail();
        $caseType = CaseType::create(['name' => 'Dispute', 'slug' => 'dispute']);
        $case = BarangayCase::create([
            'case_number' => '11-001-2026',
            'fiscal_year_id' => $fy->id,
            'case_type_id' => $caseType->id,
            'title' => 'Dispute Case',
            'narrative' => 'Test narrative for CFA signatory resolution.',
            'filed_on' => '2026-11-01',
            'encoded_by' => auth()->id(),
            'status' => CaseStatus::UNSETTLED,
            'pangkat_chairman_user_id' => $caseChairman->id,
        ]);

        $cfaSigs = $resolver->forDocument('certificate_to_file_action', null, $case);
        $this->assertCount(2, $cfaSigs);
        $this->assertSame('Case-Assigned Pangkat Chair', $cfaSigs[1]['name']);
    }
}
