<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Purok;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSettingsRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staffWithoutPerm;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['slug' => 'settings.manage'], ['label' => 'Manage Settings', 'group' => 'settings']);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->staffWithoutPerm = User::factory()->create(['role' => 'staff', 'is_active' => true]);
    }

    public function test_unauthorized_staff_cannot_access_settings_pages(): void
    {
        $this->actingAs($this->staffWithoutPerm)
            ->get(route('admin.puroks.index'))
            ->assertForbidden();

        $this->actingAs($this->staffWithoutPerm)
            ->get(route('admin.settings.offices.index'))
            ->assertForbidden();

        $this->actingAs($this->staffWithoutPerm)
            ->get(route('admin.numbering.edit'))
            ->assertForbidden();
    }

    public function test_admin_can_access_all_tr6_settings_screens(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.puroks.index'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('admin.settings.offices.index'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('admin.settings.categories.index'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('admin.numbering.edit'))
            ->assertOk();
    }

    public function test_admin_settings_mutations_write_audit_log_entries(): void
    {
        $this->actingAs($this->admin);

        // 1. Purok creation audit
        $this->post(route('admin.puroks.store'), [
            'name' => 'Regression Test Purok',
        ])->assertRedirect(route('admin.puroks.index'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.created',
            'user_id' => $this->admin->id,
        ]);

        $purok = Purok::where('name', 'Regression Test Purok')->firstOrFail();

        // 2. Purok toggle active audit
        $this->patch(route('admin.puroks.toggle-active', $purok))
            ->assertRedirect(route('admin.puroks.index'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.toggled_active',
            'model_id' => $purok->id,
        ]);
    }

    public function test_deleting_unreferenced_purok_succeeds_and_is_audited(): void
    {
        $this->actingAs($this->admin);
        $purok = Purok::create(['name' => 'Ephemeral Purok']);

        $this->delete(route('admin.puroks.destroy', $purok))
            ->assertRedirect(route('admin.puroks.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('puroks', ['id' => $purok->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purok.deleted',
            'model_id' => $purok->id,
        ]);
    }
}
