<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintEntryTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $pView = Permission::firstOrCreate(['slug' => 'cases.view'], ['name' => 'View cases', 'label' => 'View cases', 'group' => 'cases']);
        $pCreate = Permission::firstOrCreate(['slug' => 'cases.create'], ['name' => 'Create cases', 'label' => 'Create cases', 'group' => 'cases']);
        $this->staff = User::factory()->create(['role' => 'staff']);
        $this->staff->permissions()->attach([$pView->id, $pCreate->id]);
        FiscalYear::firstOrCreate(['year' => 2026], ['label' => 'FY2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    }

    public function test_staff_can_create_complaint(): void
    {
        $response = $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'source' => 'walk_in',
            'narrative' => 'Neighbor dispute over boundary.',
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('complaints', ['narrative' => 'Neighbor dispute over boundary.']);
    }

    public function test_endorse_creates_case(): void
    {
        $create = $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'source' => 'walk_in',
            'narrative' => 'Dispute over water line.',
        ]);
        $complaint = Complaint::first();
        $this->actingAs($this->staff)->post(route('admin.complaints.assess', $complaint), [
            'intake_status' => 'accepted',
        ]);
        $response = $this->actingAs($this->staff)->post(route('admin.complaints.endorse', $complaint));
        $response->assertRedirect();
        $complaint->refresh();
        $this->assertNotNull($complaint->case_id);
    }
}
