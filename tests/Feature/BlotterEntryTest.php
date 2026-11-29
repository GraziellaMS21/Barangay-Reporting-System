<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlotterEntryTest extends TestCase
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

    public function test_staff_can_create_blotter_entry(): void
    {
        $response = $this->actingAs($this->staff)->post(route('admin.blotter.store'), [
            'source' => 'walk_in',
            'description' => 'Loud videoke past midnight.',
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('blotter_entries', ['description' => 'Loud videoke past midnight.']);
    }

    public function test_unauthorized_cannot_create(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $response = $this->actingAs($user)->post(route('admin.blotter.store'), [
            'source' => 'walk_in',
            'description' => 'Test',
        ]);
        $response->assertStatus(403);
    }
}
