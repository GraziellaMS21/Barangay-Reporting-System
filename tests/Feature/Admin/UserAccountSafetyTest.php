<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\Permission;
use App\Models\Personnel;
use App\Models\Position;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAccountSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['slug' => 'users.manage'], ['label' => 'Manage Users', 'group' => 'users']);
        Permission::firstOrCreate(['slug' => 'personnel.manage'], ['label' => 'Manage Personnel', 'group' => 'personnel']);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_deactivating_user_with_active_assignments_warns_and_requires_confirmation(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        Report::factory()->create(['assigned_to' => $staff->id, 'status' => 'in_progress']);

        // Without confirmation flag -> returns warning redirect
        $response = $this->post(route('admin.users.deactivate', $staff), [
            'note' => 'Deactivating staff member.',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('warning');
        $this->assertTrue($staff->fresh()->is_active);

        // With confirm_reassignment=1 -> deactivation succeeds
        $confirmResponse = $this->post(route('admin.users.deactivate', $staff), [
            'note' => 'Deactivating staff member with confirmed reassignment.',
            'confirm_reassignment' => '1',
        ]);

        $confirmResponse->assertRedirect(route('admin.users.index'));
        $confirmResponse->assertSessionHas('success');
        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_deactivating_user_revokes_active_sessions(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        DB::table('sessions')->insert([
            'id' => 'test-session-token-123',
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'payload-data',
            'last_activity' => time(),
        ]);

        $this->assertDatabaseHas('sessions', ['user_id' => $staff->id]);

        $this->post(route('admin.users.deactivate', $staff), [
            'confirm_reassignment' => '1',
        ]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
    }

    public function test_deactivating_personnel_with_active_assignments_warns_and_requires_confirmation(): void
    {
        $position = Position::create(['name' => 'Barangay Tanod', 'code' => 'tanod', 'is_active' => true]);
        $staffUser = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $personnel = Personnel::factory()->create([
            'user_id' => $staffUser->id,
            'position_id' => $position->id,
            'is_active' => true,
        ]);

        BarangayCase::factory()->create(['assigned_to' => $staffUser->id, 'status' => 'hearing_scheduled']);

        // Attempt deactivation without confirm_reassignment
        $response = $this->post(route('admin.personnel.deactivate', $personnel), [
            'note' => 'Official term completed.',
        ]);

        $response->assertRedirect(route('admin.personnel.index'));
        $response->assertSessionHas('warning');
        $this->assertTrue($personnel->fresh()->is_active);

        // With confirm_reassignment
        $confirmResponse = $this->post(route('admin.personnel.deactivate', $personnel), [
            'note' => 'Official term completed with handoff confirmed.',
            'confirm_reassignment' => '1',
        ]);

        $confirmResponse->assertRedirect(route('admin.personnel.index'));
        $confirmResponse->assertSessionHas('success');
    }
}
