<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\ComplaintIntake;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Personnel;
use App\Models\Position;
use App\Models\Report;
use App\Models\User;
use App\Services\PermissionService;
use App\Support\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserAccountSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['slug' => 'users.manage'], ['label' => 'Manage Users', 'group' => 'users']);
        Permission::firstOrCreate(['slug' => 'personnel.manage'], ['label' => 'Manage Personnel', 'group' => 'personnel']);
        Permission::firstOrCreate(['slug' => 'cases.view'], ['label' => 'View Cases', 'group' => 'cases']);
        Permission::firstOrCreate(['slug' => 'cases.create'], ['label' => 'Create Cases', 'group' => 'cases']);
        Permission::firstOrCreate(['slug' => 'cases.edit'], ['label' => 'Edit Cases', 'group' => 'cases']);
        Permission::firstOrCreate(['slug' => 'cases.summons'], ['label' => 'Issue Summons', 'group' => 'cases']);
        Permission::firstOrCreate(['slug' => 'dashboard.view'], ['label' => 'View Dashboard', 'group' => 'dashboard']);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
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

    public function test_deactivating_user_with_pending_complaint_intake_review_warns(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        ComplaintIntake::create([
            'complainant_name' => 'Maria Santos',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Juan Dela Cruz',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Boundary altercation',
            'who_involved' => 'Complainant and respondent',
            'when_happened' => now(),
            'where_happened' => 'Barangay Road',
            'why_how_happened' => 'Dispute over boundary markers',
            'rights_violated' => 'Property peace',
            'relief_requested' => 'Mediation',
            'reviewed_by' => $staff->id,
            'status' => 'pending',
        ]);

        // Attempt deactivation without confirm_reassignment
        $response = $this->post(route('admin.users.deactivate', $staff), [
            'note' => 'Deactivating staff member.',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('warning');
        $this->assertStringContainsString('pending complaint review', session('warning'));
        $this->assertTrue($staff->fresh()->is_active);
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

    public function test_cannot_deactivate_self(): void
    {
        $response = $this->post(route('admin.users.deactivate', $this->admin), [
            'confirm_reassignment' => '1',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_cannot_deactivate_or_demote_the_last_active_administrator(): void
    {
        // Sole admin in system
        $response = $this->put(route('admin.users.update', $this->admin), [
            'name' => $this->admin->name,
            'email' => $this->admin->email,
            'role' => UserRole::STAFF,
            'preset' => 'staff_full',
        ]);

        $response->assertSessionHasErrors(['role']);
        $this->assertEquals(UserRole::ADMIN, $this->admin->fresh()->role);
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

    public function test_blotter_officer_preset_can_be_applied_and_grants_least_privilege_access(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        app(PermissionService::class)->applyPreset($user, 'blotter_officer');

        $this->assertTrue($user->hasPermission('cases.view'));
        $this->assertTrue($user->hasPermission('cases.create'));
        $this->assertTrue($user->hasPermission('cases.edit'));
        $this->assertTrue($user->hasPermission('dashboard.view'));

        // Does NOT have summons or escalate permissions
        $this->assertFalse($user->hasPermission('cases.summons'));
        $this->assertFalse($user->hasPermission('cases.escalate'));
        $this->assertFalse($user->hasPermission('settings.manage'));
    }

    public function test_unauthorized_user_cannot_access_user_or_personnel_management(): void
    {
        $this->actingAs($this->staff);

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.users.create'))->assertForbidden();
        $this->get(route('admin.personnel.index'))->assertForbidden();
        $this->get(route('admin.personnel.create'))->assertForbidden();
    }
}
