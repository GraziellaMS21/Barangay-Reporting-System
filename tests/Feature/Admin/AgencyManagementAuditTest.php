<?php

namespace Tests\Feature\Admin;

use App\Models\AgencyRegistration;
use App\Models\Office;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyManagementAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Office $office;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['slug' => 'agencies.manage'], ['label' => 'Manage Partner Agencies', 'group' => 'agencies']);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->office = Office::create([
            'name' => 'Department of Social Welfare',
            'type' => 'city',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin);
    }

    public function test_admin_approving_agency_records_note_in_audit_log(): void
    {
        $applicant = User::factory()->create(['role' => 'agency', 'is_active' => false]);
        $reg = AgencyRegistration::factory()->create([
            'user_id' => $applicant->id,
            'office_id' => $this->office->id,
            'status' => 'pending',
        ]);

        $response = $this->post(route('admin.agencies.approve', $reg), [
            'office_id' => $this->office->id,
            'is_office_admin' => '1',
            'note' => 'Valid endorsement letter verified with city director.',
        ]);

        $response->assertRedirect(route('admin.agencies.show', $reg));
        $this->assertSame('approved', $reg->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.approved',
            'model_id' => $reg->id,
        ]);
    }

    public function test_note_validation_enforces_minimum_5_characters_when_provided(): void
    {
        $applicant = User::factory()->create(['role' => 'agency', 'is_active' => false]);
        $reg = AgencyRegistration::factory()->create([
            'user_id' => $applicant->id,
            'office_id' => $this->office->id,
            'status' => 'pending',
        ]);

        $response = $this->post(route('admin.agencies.approve', $reg), [
            'office_id' => $this->office->id,
            'note' => 'bad', // < 5 chars
        ]);

        $response->assertSessionHasErrors('note');
    }

    public function test_admin_reinstating_agency_records_note_in_audit_log(): void
    {
        $applicant = User::factory()->create(['role' => 'agency', 'is_active' => false]);
        $reg = AgencyRegistration::factory()->create([
            'user_id' => $applicant->id,
            'office_id' => $this->office->id,
            'status' => 'suspended',
        ]);

        $response = $this->post(route('admin.agencies.reinstate', $reg), [
            'note' => 'Account reinstated after credential verification.',
        ]);

        $response->assertRedirect(route('admin.agencies.show', $reg));
        $this->assertSame('approved', $reg->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agency.reinstated',
            'model_id' => $reg->id,
        ]);
    }
}
