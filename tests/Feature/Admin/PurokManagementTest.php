<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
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
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Beta" because it is linked to existing reports.');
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
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Gamma" because it is linked to existing resident review reports.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_cases(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Delta']);
        BarangayCase::factory()->create(['purok_id' => $purok->id]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Delta" because it is linked to existing cases.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }

    public function test_purok_deletion_is_blocked_when_referenced_by_parties(): void
    {
        $purok = Purok::create(['name' => 'Test Purok Epsilon']);
        Party::factory()->create(['purok_id' => $purok->id]);

        $response = $this->from(route('admin.puroks.index'))
            ->delete(route('admin.puroks.destroy', $purok));

        $response->assertRedirect(route('admin.puroks.index'));
        $response->assertSessionHas('error', 'Cannot delete "Test Purok Epsilon" because it is linked to existing parties.');
        $this->assertDatabaseHas('puroks', ['id' => $purok->id]);
    }
}
