<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Party;
use App\Models\Purok;
use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurokManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsAdmin();
    }

    public function test_unreferenced_purok_can_be_deleted(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Alpha']);

        $response = $this->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('success', 'Purok / Zone "Test Purok Alpha" removed.');
        $this->assertDatabaseMissing('puroks', ['id' => $purok->id]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.deleted',
            'model' => Purok::class,
            'model_id' => $purok->id,
        ]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_reports(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Beta']);
        Report::factory()->create(['purok_id' => $purok->id]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Beta" because it is linked to existing reports. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_resident_purok_id(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Gamma']);
        Report::factory()->create([
            'purok_id' => null,
            'resident_purok_id' => $purok->id,
        ]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Gamma" because it is linked to existing resident review reports. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_cases(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Delta']);
        BarangayCase::factory()->create(['purok_id' => $purok->id]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Delta" because it is linked to existing cases. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_parties(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Epsilon']);
        Party::factory()->create(['purok_id' => $purok->id]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Epsilon" because it is linked to existing parties. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_active_purok_can_be_deactivated(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Zeta', 'is_active' => true]);

        $response = $this->from(route('admin.puroks.index'))
            ->patch(route('admin.puroks.toggle-active', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('success', 'Purok / Zone "Test Purok Zeta" deactivated.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id, 'is_active' => false]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.toggled_active',
            'model' => Purok::class,
            'model_id' => $purok->id,
        ]);
    }

    public function test_inactive_purok_can_be_activated(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Eta', 'is_active' => false]);

        $response = $this->from(route('admin.puroks.index'))
            ->patch(route('admin.puroks.toggle-active', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('success', 'Purok / Zone "Test Purok Eta" activated.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id, 'is_active' => true]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.toggled_active',
            'model' => Purok::class,
            'model_id' => $purok->id,
        ]);
    }

    public function test_purok_index_shows_active_and_inactive_badges(): void
    {
        $active = Purok::create(['name' => 'Purok Active Badge', 'is_active' => true]);
        $inactive = Purok::create(['name' => 'Purok Inactive Badge', 'is_active' => false]);

        $response = $this->get(route('admin.puroks.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Purok Active Badge', 'Active']);
        $response->assertSeeInOrder(['Purok Inactive Badge', 'Inactive']);
    }

    public function test_purok_index_shows_provisional_boundary_label(): void
    {
        // Pattern copied from tests/Unit/BoundaryServiceTest.php::syntheticSquarePolygon().
        // boundary_geometry is cast as 'array' in Purok model (Purok.php:20), so pass a plain
        // PHP array — no json_encode needed; Eloquent handles serialisation.
        $purok = Purok::create([
            'name' => 'Purok With Boundary',
            'is_active' => true,
            'boundary_geometry' => [
                'type' => 'Polygon',
                'coordinates' => [[
                    [122.0, 6.9],
                    [122.1, 6.9],
                    [122.1, 7.0],
                    [122.0, 7.0],
                    [122.0, 6.9],
                ]],
            ],
        ]);

        $response = $this->get(route('admin.puroks.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Purok With Boundary', 'Provisional']);
    }

    public function test_purok_can_be_created_with_custom_canonical_code(): void
    {
        $response = $this->post(route('admin.puroks.store'), [
            'name' => 'Purok 12 - Sunrise',
            'code' => 'purok-12-sunrise',
        ]);

        $response->assertRedirect(route('admin.puroks.index'));
        $this->assertDatabaseHas('puroks', [
            'name' => 'Purok 12 - Sunrise',
            'code' => 'purok-12-sunrise',
        ]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_blotters(): void
    {
        $fy = FiscalYear::firstOrCreate(
            ['year' => 2026],
            ['label' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'active']
        );

        $purok = Purok::create(['name' => 'Purok With Blotter']);
        Blotter::create([
            'blotter_number' => 'BLOT-2026-TEST-P',
            'fiscal_year_id' => $fy->id,
            'incident_date' => now()->toDateString(),
            'reporter_name' => 'Test Reporter',
            'narrative' => 'Factual observation in purok.',
            'purok_id' => $purok->id,
            'status' => 'recorded',
            'recorded_by' => auth()->id(),
        ]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Purok With Blotter" because it is linked to existing blotters. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_complaints(): void
    {
        $purok = Purok::create(['name' => 'Purok With Complaint']);
        ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-TEST-P',
            'source' => 'walk_in',
            'complainant_name' => 'Citizen A',
            'complainant_contact' => '0912-333-4444',
            'complainant_address' => 'Purok With Complaint',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Citizen B',
            'respondent_address' => 'Purok With Complaint',
            'what_happened' => 'Boundary grievance.',
            'purok_id' => $purok->id,
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Purok With Complaint" because it is linked to existing complaint intakes. Consider deactivating it instead.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_index_displays_canonical_code_and_last_updated(): void
    {
        $purok = Purok::create([
            'name' => 'Purok San Jose',
            'code' => 'purok-san-jose',
            'is_active' => true,
        ]);

        $response = $this->get(route('admin.puroks.index'));
        $response->assertOk();
        $response->assertSee('purok-san-jose');
        $response->assertSee('Purok San Jose');
        $response->assertSee(now()->format('M d, Y'));
    }
}
