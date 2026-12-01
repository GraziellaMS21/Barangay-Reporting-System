<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\CaseType;
use App\Models\DocumentType;
use App\Models\FiscalYear;
use App\Models\Position;
use App\Models\Purok;
use App\Models\User;
use App\Support\BarangayPosition;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositionsAndDocumentTypesTest extends TestCase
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

    public function test_all_canonical_position_keys_resolve_through_table_backed_barangay_position(): void
    {
        $expected = [
            BarangayPosition::PUNONG_BARANGAY => 'Punong Barangay',
            BarangayPosition::BARANGAY_SECRETARY => 'Barangay Secretary',
            BarangayPosition::LUPON_MEMBER => 'Lupon Member',
            BarangayPosition::BARANGAY_TANOD => 'Barangay Tanod',
            BarangayPosition::KAGAWAD_PEACE_ORDER => 'Kagawad (Peace & Order)',
        ];

        $options = BarangayPosition::options();
        foreach ($expected as $key => $label) {
            $this->assertArrayHasKey($key, $options);
            $this->assertSame($label, BarangayPosition::label($key));
            $this->assertTrue(BarangayPosition::isValid($key));
        }
    }

    public function test_positions_crud_immutability_deactivation_and_delete_guards(): void
    {
        // System position cannot be deleted
        $systemPos = Position::where('key', BarangayPosition::BARANGAY_TANOD)->firstOrFail();
        $this->actingAs($this->admin)
            ->deleteJson(route('admin.positions.destroy', $systemPos))
            ->assertStatus(422);

        // Create custom position
        $createRes = $this->actingAs($this->admin)
            ->postJson(route('admin.positions.store'), [
                'label' => 'Barangay Treasurer',
                'key' => 'barangay_treasurer',
                'default_preset' => 'reports_analyst',
            ])
            ->assertCreated();

        $customId = $createRes->json('row.id');
        $customPos = Position::findOrFail($customId);
        $this->assertArrayHasKey('barangay_treasurer', BarangayPosition::options());

        // Rename label; key remains immutable
        $this->actingAs($this->admin)
            ->patchJson(route('admin.positions.update', $customPos), [
                'label' => 'Head Treasurer',
                'key' => 'attempted_rekey',
            ])
            ->assertOk();

        $customPos->refresh();
        $this->assertSame('Head Treasurer', $customPos->label);
        $this->assertSame('barangay_treasurer', $customPos->key);

        // Assign user to custom position -> delete blocked
        $holder = User::factory()->create([
            'role' => 'staff',
            'position' => 'barangay_treasurer',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.positions.destroy', $customPos))
            ->assertStatus(422);

        // Deactivate position -> blocks new assignments, warns in Team table, existing user keeps working
        $this->actingAs($this->admin)
            ->patchJson(route('admin.positions.toggle', $customPos))
            ->assertOk();

        $this->assertArrayNotHasKey('barangay_treasurer', BarangayPosition::options());
        $this->assertSame('Head Treasurer', BarangayPosition::label($holder->position));

        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 1]), [
                'name' => 'New Staff',
                'email' => 'newstaff@calarian.test',
                'password' => 'Password123!',
                'position' => 'barangay_treasurer',
            ])
            ->assertSessionHasErrors('position');

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 1]))
            ->assertOk()
            ->assertSee('Deactivated position');

        // Unreferenced custom position can be deleted
        $holder->update(['position' => null]);
        $this->actingAs($this->admin)
            ->deleteJson(route('admin.positions.destroy', $customPos))
            ->assertOk();
        $this->assertDatabaseMissing('positions', ['id' => $customPos->id]);
    }

    public function test_custom_document_type_appears_in_preview_signatories_and_prints_with_watermark_toggle(): void
    {
        // System document type cannot be deleted
        $systemDoc = DocumentType::where('key', 'summons')->firstOrFail();
        $this->actingAs($this->admin)
            ->deleteJson(route('admin.document-types.destroy', $systemDoc))
            ->assertStatus(422);

        // Create custom document type
        $this->actingAs($this->admin)
            ->postJson(route('admin.document-types.store'), [
                'name' => 'Barangay Notice of Inspection',
                'key' => 'inspection_notice',
                'roles' => ['prepared_by', 'approved_by'],
            ])
            ->assertCreated();

        // Appears in Step 2 preview and Signatories edit screen
        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 2]))
            ->assertOk()
            ->assertSee('Inspection Notice');

        $this->actingAs($this->admin)
            ->get(route('admin.signatories.edit'))
            ->assertOk()
            ->assertSee('Barangay Notice of Inspection');

        $caseType = CaseType::firstOrFail();
        $purok = Purok::firstOrFail();
        $case = BarangayCase::create([
            'fiscal_year_id' => FiscalYear::where('year', 2026)->value('id'),
            'case_number' => 'CASE-2026-00001',
            'title' => 'Inspection Matter',
            'case_type_id' => $caseType->id,
            'purok_id' => $purok->id,
            'narrative' => 'Inspection details.',
            'filed_on' => '2026-12-01',
            'status' => 'filed',
            'encoded_by' => $this->admin->id,
        ]);

        $doc = DocumentType::where('key', 'inspection_notice')->firstOrFail();

        // Before Step 2 confirmation -> DRAFT watermark present
        $this->actingAs($this->admin)
            ->get(route('admin.document-types.print', [$doc->key, $case->id]))
            ->assertOk()
            ->assertSee('Barangay Notice of Inspection')
            ->assertSee('CASE-2026-00001')
            ->assertSee('Draft - Pending Barangay Confirmation');

        // Confirm Step 2 Signatories with a Barangay Secretary -> DRAFT watermark disappears
        $sec = User::factory()->create([
            'role' => 'staff',
            'position' => BarangayPosition::BARANGAY_SECRETARY,
            'is_active' => true,
            'is_signatory' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.setup-guide.store', ['step' => 2]), [
                'punong_barangay_user_id' => $this->admin->id,
                'barangay_secretary_user_id' => $sec->id,
            ])
            ->assertRedirect(route('admin.setup-guide.step', ['step' => 3]));

        $this->actingAs($this->admin)
            ->get(route('admin.document-types.print', [$doc->key, $case->id]))
            ->assertOk()
            ->assertSee($sec->name)
            ->assertDontSee('Draft - Pending Barangay Confirmation');
    }
}
