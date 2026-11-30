<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssignedReportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignments_and_staff_routes_are_scoped(): void
    {
        [$worker, $other, $report, $otherReport] = $this->assignments();
        $report->statusLogs()->create(['from_status' => 'submitted', 'to_status' => 'routed', 'notify_user_id' => $worker->id, 'internal_note' => 'Inspect the culvert.']);
        $report->statusLogs()->create(['from_status' => 'routed', 'to_status' => 'routed', 'visible_to_resident' => false, 'internal_note' => 'Private desk note.']);
        $report->update(['reporter_contact' => '09179999999']);

        $this->actingAs($worker)->get(route('assignments.index'))->assertOk()->assertSee('Assigned to me')->assertDontSee('Concern Intake')
            ->assertSee($report->tracking_code)->assertDontSee($otherReport->tracking_code);
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the culvert.')
            ->assertDontSee('Private desk note.')->assertDontSee('09179999999');
        $this->get(route('assignments.show', $otherReport))->assertNotFound();
        $this->get(route('assignments.photo', $otherReport))->assertNotFound();
        $this->post(route('assignments.updates.store', $otherReport))->assertNotFound();
        $this->get(route('admin.reports.index'))->assertForbidden();
        $this->get(route('admin.reports.show', $report))->assertForbidden();
        $this->patch(route('admin.reports.review-info', $report))->assertForbidden();
        $this->get(route('admin.search', ['q' => $report->tracking_code]))->assertForbidden();
        $this->post(route('admin.reports.close', $report), ['verification_action' => 'close'])->assertForbidden();
        $this->post(route('admin.reports.close', $report), ['verification_action' => 'rework'])->assertForbidden();
        $this->post(route('admin.reports.reopen', $report))->assertForbidden();
        $this->patch(route('admin.reports.assign', $report))->assertForbidden();
        $this->patch(route('admin.reports.refer', $report))->assertForbidden();
        $this->post(route('assignments.resolve', $report), ['resolution_action' => 'direct'])->assertForbidden();
        $this->actingAs($other)->get(route('assignments.show', $report))->assertNotFound();
        $this->actingAsAdmin()->get(route('admin.reports.index'))->assertOk();
        $this->get(route('assignments.index'))->assertForbidden();
    }

    public function test_assignee_can_update_propose_resolution_and_return_to_staff(): void
    {
        Storage::fake('public');
        [$worker, , $report] = $this->assignments();
        $this->actingAs($worker);
        $this->post(route('assignments.updates.store', $report), ['update_type' => 'referred_agency', 'message' => 'Send it out.'])
            ->assertSessionHasErrors('update_type');
        $this->post(route('assignments.updates.store', $report), [
            'update_type' => 'work_started', 'message' => 'Inspection is underway.', 'internal_note' => 'Need another shovel.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('status_logs', ['report_id' => $report->id, 'user_id' => $worker->id, 'note' => 'Inspection is underway.', 'internal_note' => 'Need another shovel.', 'on_behalf_of_id' => null]);
        $this->post(route('assignments.resolve', $report), ['note' => 'Drain cleared.'])->assertSessionHasErrors('proof_photos');
        $this->post(route('assignments.resolve', $report), [
            'note' => 'Drain cleared.', 'proof_photos' => [UploadedFile::fake()->image('proof.jpg')],
        ])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_confirmation', $report->fresh()->status);

        $otherAssignment = Report::factory()->create(['assigned_to' => $worker->id, 'office_id' => $worker->office_id, 'status' => 'routed']);
        $this->post(route('assignments.return', $otherAssignment))->assertSessionHasErrors('reason');
        $this->post(route('assignments.return', $otherAssignment), ['reason' => 'Wrong destination.'])->assertSessionHasNoErrors();
        $this->assertSame('returned_to_staff', $otherAssignment->fresh()->status);
    }

    public function test_demo_tanod_routes_to_health_chair_and_infrastructure_chair_cannot_see_it(): void
    {
        $this->seed([DatabaseSeeder::class, DemoDataSeeder::class]);
        $tanod = User::where('email', 'tanod.desk@calarian.gov.ph')->firstOrFail();
        $health = User::where('email', 'kagawad.health@calarian.gov.ph')->firstOrFail();
        $infrastructure = User::where('email', 'kagawad.infra@calarian.gov.ph')->firstOrFail();
        $peace = User::where('email', 'kagawad.peace@calarian.gov.ph')->firstOrFail();
        $report = Report::factory()->create([
            'status' => 'submitted',
            'category_id' => Category::where('slug', 'garbage')->value('id'),
        ]);

        $this->post('/login', ['email' => $tanod->email, 'password' => 'password123'])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.reports.index'))->assertOk();
        $this->patch(route('admin.reports.review', $report), [
            'intent' => 'route', 'category_id' => $report->category_id, 'staff_description' => 'Garbage collection needed.',
            'urgency' => 'Low', 'office_id' => $health->office_id, 'assigned_to' => $health->id,
            'authority_mode' => 'within', 'assignee_instruction' => 'Inspect the collection site.',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('routed', $report->fresh()->status);
        $this->post(route('logout'));
        $this->post('/login', ['email' => $health->email, 'password' => 'password123'])->assertRedirect(route('assignments.index'));
        $this->get(route('assignments.index'))->assertOk()->assertSee($report->tracking_code);
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the collection site.');
        $this->post(route('logout'));
        $this->post('/login', ['email' => $infrastructure->email, 'password' => 'password123'])->assertRedirect(route('assignments.index'));
        $this->get(route('assignments.index'))->assertOk()->assertDontSee($report->tracking_code);
        $this->get(route('assignments.show', $report))->assertNotFound();

        app(SettingsService::class)->set('closure_mode', 'staff_verification');
        config(['reports.staff_resolution_requires_proof' => false]);
        $this->actingAs($health)->post(route('assignments.resolve', $report), ['note' => 'Collection completed.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($tanod)->post(route('admin.reports.close', $report), [
            'verification_action' => 'rework', 'reason' => 'Inspect the remaining waste.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $report->fresh()->status);
        $this->actingAs($health)->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the remaining waste.');

        $this->actingAs($peace)->get(route('admin.reports.index'))->assertOk();
        $this->post(route('admin.reports.thread.store', $report), ['body' => 'Oversight message.'])->assertForbidden();
        $this->get(route('assignments.index'))->assertForbidden();
        foreach (['pangkat', 'bhw', 'maintenance'] as $account) {
            $this->actingAs(User::where('email', $account.'@calarian.gov.ph')->firstOrFail())
                ->get(route('assignments.index'))->assertOk();
        }
    }

    public function test_committee_visibility_is_read_only_and_staff_verification_does_not_close_on_proposal(): void
    {
        Storage::fake('public');
        [$worker, , $report, $otherReport] = $this->assignments();
        config(['reports.assignee_committee_visibility' => true]);
        app(SettingsService::class)->set('closure_mode', 'staff_verification');

        $this->actingAs($worker)->get(route('assignments.show', $otherReport))->assertOk()->assertDontSee('Post update');
        $this->post(route('assignments.return', $otherReport), ['reason' => 'Wrong destination.'])->assertForbidden();
        $this->post(route('assignments.resolve', $report), [
            'note' => 'Work completed.', 'proof_photos' => [UploadedFile::fake()->image('proof.jpg')],
        ])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_confirmation', $report->fresh()->status);
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('For Verification')->assertDontSee('Verify and close');
    }

    public function test_private_coordination_tracks_unread_and_follows_reassignment(): void
    {
        Storage::fake('local');
        [$worker, $other, $report] = $this->assignments();
        $this->actingAs($worker)->post(route('assignments.thread.store', $report), [
            'body' => 'Private question for intake.',
            'attachment' => UploadedFile::fake()->image('inspection.jpg'),
        ])->assertSessionHasNoErrors();
        $message = ReportThreadMessage::where('report_id', $report->id)->firstOrFail();
        $this->actingAs($other)->get(route('assignments.thread.photo', [$report, $message]))->assertNotFound();

        $this->actingAsAdmin()->get(route('admin.reports.index'))->assertOk()->assertSee('Waiting for staff reply');
        $this->get(route('admin.reports.show', $report))->assertOk()->assertSee('Private question for intake.');
        $this->post(route('admin.reports.thread.store', $report), ['body' => 'Private answer from intake.'])->assertSessionHasNoErrors();

        $this->actingAs($worker)->get(route('assignments.index'))->assertOk()->assertSee('1 unread');
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('Private answer from intake.');
        $this->get(route('assignments.index'))->assertOk()->assertDontSee('1 unread');

        $this->actingAsAdmin()->patch(route('admin.reports.assign', $report), ['assigned_to' => $other->id, 'assign_reason' => 'Changed field responsibility.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($worker)->get(route('assignments.show', $report))->assertNotFound();
        $this->get(route('assignments.thread.photo', [$report, $message]))->assertNotFound();
        $this->actingAs($other)->get(route('assignments.show', $report))->assertOk()
            ->assertSee('Private question for intake.')->assertSee('Concern reassigned to');
        $this->get(route('assignments.thread.photo', [$report, $message]))->assertOk();

        $token = Report::generateResidentAccessToken();
        $report->forceFill(['resident_access_token' => $token, 'resident_access_token_hash' => hash('sha256', $token)])->save();
        $this->post(route('logout'));
        $this->post(route('track.search'), ['tracking_code' => $token]);
        $this->get(route('track.show', $report->tracking_code))->assertOk()
            ->assertDontSee('Private question for intake.')->assertDontSee('Private answer from intake.');
    }

    private function assignments(): array
    {
        $office = Office::create(['name' => 'Sanitation', 'type' => 'internal', 'is_internal' => true]);
        $worker = User::factory()->create(['role' => 'staff', 'office_id' => $office->id]);
        $other = User::factory()->create(['role' => 'staff', 'office_id' => $office->id]);
        Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View concerns', 'group' => 'reports']);
        foreach ([$worker, $other] as $user) {
            app(PermissionService::class)->sync($user, ['reports.view']);
        }

        return [$worker, $other,
            Report::factory()->create(['assigned_to' => $worker->id, 'office_id' => $office->id, 'status' => 'routed']),
            Report::factory()->create(['assigned_to' => $other->id, 'office_id' => $office->id, 'status' => 'routed']),
        ];
    }
}
