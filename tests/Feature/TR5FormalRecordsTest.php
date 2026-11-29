<?php

namespace Tests\Feature;

use App\Models\BlotterEntry;
use App\Models\Complaint;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TR5FormalRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $pView = Permission::firstOrCreate(['slug' => 'cases.view'], ['name' => 'View cases', 'label' => 'View cases', 'group' => 'cases']);
        $pCreate = Permission::firstOrCreate(['slug' => 'cases.create'], ['name' => 'Create cases', 'label' => 'Create cases', 'group' => 'cases']);
        $this->staff = User::factory()->create(['role' => 'staff']);
        $this->staff->permissions()->attach([$pView->id, $pCreate->id]);
        $this->other = User::factory()->create(['role' => 'staff']);
        FiscalYear::firstOrCreate(['year' => 2026], ['label' => 'FY2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'active']);
    }

    public function test_blotter_linked_to_complaint(): void
    {
        $blotter = $this->actingAs($this->staff)->post(route('admin.blotter.store'), [
            'source' => 'walk_in',
            'description' => 'Incident for blotter.',
        ])->assertRedirect();
        $blotterEntry = BlotterEntry::first();

        $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'source' => 'walk_in',
            'narrative' => 'Complaint linked to blotter.',
            'blotter_entry_id' => $blotterEntry->id,
        ])->assertRedirect();

        $complaint = Complaint::first();
        $this->assertSame($blotterEntry->id, $complaint->blotter_entry_id);
    }

    public function test_complaint_accepted_and_converted(): void
    {
        $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'source' => 'walk_in',
            'narrative' => 'Dispute to convert.',
        ])->assertRedirect();
        $complaint = Complaint::first();
        $this->actingAs($this->staff)->post(route('admin.complaints.assess', $complaint), [
            'intake_status' => 'accepted',
        ])->assertRedirect();
        $this->actingAs($this->staff)->post(route('admin.complaints.endorse', $complaint))->assertRedirect();
        $complaint->refresh();
        $this->assertNotNull($complaint->case_id);
        $this->assertDatabaseHas('cases', ['id' => $complaint->case_id]);
    }

    public function test_complaint_referred_no_case_created(): void
    {
        $this->actingAs($this->staff)->post(route('admin.complaints.store'), [
            'source' => 'walk_in',
            'narrative' => 'Referred complaint.',
        ])->assertRedirect();
        $complaint = Complaint::first();
        $this->actingAs($this->staff)->post(route('admin.complaints.assess', $complaint), [
            'intake_status' => 'referred',
        ])->assertRedirect();
        $complaint->refresh();
        $this->assertNull($complaint->case_id);
        $this->assertSame('referred', $complaint->intake_status);
    }

    public function test_concern_endorsed_without_auto_creation(): void
    {
        // Direct case create route redirects to complaint intake; no case auto-created.
        $response = $this->actingAs($this->staff)->get(route('admin.cases.create'));
        $response->assertRedirect(route('admin.complaints.create'));
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_permission_separation(): void
    {
        $response = $this->actingAs($this->other)->post(route('admin.blotter.store'), [
            'source' => 'walk_in',
            'description' => 'Unauthorized blotter.',
        ]);
        $response->assertStatus(403);
    }
}
