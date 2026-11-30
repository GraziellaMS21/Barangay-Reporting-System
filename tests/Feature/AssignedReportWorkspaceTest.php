<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InfoRequest;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssignedReportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_an_eligible_assignee_and_handles_an_empty_workspace(): void
    {
        $url = route('assignments.dashboard');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAsAdmin()->get($url)->assertForbidden();
        $this->actingAsAgency()->get($url)->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();

        [$worker, , $report] = $this->assignments();
        $report->update(['assigned_to' => null]);
        $this->actingAs($worker)->get($url)->assertOk()
            ->assertSee('No open assignments need attention.')
            ->assertSee('No data for this chart yet.')
            ->assertViewHas('metrics', fn (array $metrics) => array_column($metrics, 1) === [0, 0, 0, 0, '0%', '—', 0, 0]);
    }

    public function test_dashboard_counts_only_my_reports_and_places_overdue_work_first(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));
        config(['reports.assignee_committee_visibility' => true]);
        [$worker, , $overdue, $otherReport] = $this->assignments();
        $overdue->update(['due_at' => now()->addDay(), 'updated_at' => now()->subDay()]);
        $overdue->statusLogs()->create([
            'from_status' => 'routed', 'to_status' => 'routed', 'expected_completion_date' => now()->subDay()->toDateString(),
        ]);
        $otherReport->update(['due_at' => now()->subDay()]);
        $pending = Report::factory()->create(['assigned_to' => $worker->id, 'office_id' => $worker->office_id, 'status' => 'in_progress']);
        $finished = Report::factory()->create([
            'assigned_to' => $worker->id, 'office_id' => $worker->office_id, 'status' => 'resolved', 'resolved_at' => now(),
        ]);
        foreach ([$overdue, $finished, $otherReport] as $report) {
            DB::table('report_assignment_history')->insert([
                'report_id' => $report->id,
                'active_report_id' => $report->id,
                'assignee_id' => $report->assigned_to,
                'sent_at' => now()->subDays(2),
            ]);
        }

        $this->actingAs($worker)->get(route('assignments.dashboard'))->assertOk()
            ->assertSeeInOrder(['Needs attention', $overdue->tracking_code, $pending->tracking_code])
            ->assertDontSee($otherReport->tracking_code)
            ->assertViewHas('metrics', fn (array $metrics) => array_column($metrics, 1) === [3, 1, 2, 1, '33.3%', '2 days', 2, 2])
            ->assertViewHas('charts', fn (array $charts) => array_sum($charts[0][2]['counts']) === 3
                && $charts[1][2]['counts'][5] === 2 && $charts[1][2]['comparison'][5] === 1
                && array_sum($charts[2][2]['counts']) === 3);
    }

    public function test_backfill_preserves_known_dispatch_and_leaves_unknown_dates_null(): void
    {
        [$worker, , $report, $otherReport] = $this->assignments();
        $sent = $report->statusLogs()->create([
            'from_status' => 'under_review', 'to_status' => 'routed', 'notify_user_id' => $worker->id,
        ]);
        $migration = require database_path('migrations/2026_12_09_000002_create_report_assignment_history.php');
        $migration->backfill();

        $this->assertDatabaseHas('report_assignment_history', [
            'active_report_id' => $report->id, 'sent_at' => $sent->created_at->toDateTimeString(), 'acknowledged_at' => null,
        ]);
        $this->assertDatabaseHas('report_assignment_history', [
            'active_report_id' => $otherReport->id, 'sent_at' => null, 'acknowledged_at' => null,
        ]);
    }

    public function test_assignments_and_staff_routes_are_scoped(): void
    {
        [$worker, $other, $report, $otherReport] = $this->assignments();
        $report->statusLogs()->create(['from_status' => 'submitted', 'to_status' => 'routed', 'notify_user_id' => $worker->id, 'internal_note' => 'Inspect the culvert.']);
        $report->statusLogs()->create(['from_status' => 'routed', 'to_status' => 'routed', 'visible_to_resident' => false, 'internal_note' => 'Private desk note.']);
        $report->update([
            'reporter_contact' => '09179999999',
            'description' => 'Water crossed the culvert.',
            'staff_description' => 'Water crossed the culvert near the footbridge.',
            'photo_path' => 'test/culvert.jpg',
            'lat' => 6.917341,
            'lng' => 122.094689,
        ]);

        config(['reports.assignee_committee_visibility' => true]);
        $this->actingAs($worker)->get(route('assignments.index'))->assertOk()->assertSee('Reports')->assertDontSee('Concern Intake')
            ->assertSee($report->tracking_code)->assertDontSee($otherReport->tracking_code);
        $this->get(route('assignments.index', ['q' => $report->tracking_code]))
            ->assertOk()->assertSee('View concern')->assertSee($report->tracking_code);
        $this->get(route('assignments.index', ['q' => $otherReport->tracking_code]))
            ->assertOk()->assertSee('No reports match your filters.')->assertDontSee('View concern');
        Report::factory()->count(16)->create([
            'assigned_to' => $worker->id, 'office_id' => $worker->office_id, 'status' => 'routed',
            'description' => 'Scoped pagination sample.',
        ]);
        $resolved = Report::factory()->create([
            'assigned_to' => $worker->id, 'office_id' => $worker->office_id,
            'status' => 'resolved', 'description' => 'Scoped pagination sample.',
        ]);
        $this->get(route('assignments.index', ['status' => 'routed', 'q' => 'pagination']))
            ->assertOk()->assertSee('data-table-queue', false)
            ->assertSee('status=routed&amp;q=pagination&amp;page=2', false)
            ->assertDontSee($otherReport->tracking_code)->assertDontSee($resolved->tracking_code);
        config(['reports.assignee_committee_visibility' => false]);
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the culvert.')
            ->assertSeeInOrder(['id="tab-evidence"', 'Assigned Category', 'Urgency Level', 'Original description', 'Reviewed description', 'Photo &amp; Location', 'id="tab-timeline"', 'Committee / Kagawad Action Workspace'], false)
            ->assertSee('id="report-location-map"', false)
            ->assertSee(route('assignments.photo', $report))
            ->assertDontSee(route('admin.reports.photo', $report))
            ->assertDontSee('Private desk note.')->assertDontSee('09179999999');
        $this->get(route('assignments.show', $otherReport))->assertNotFound();
        $this->get(route('assignments.photo', $otherReport))->assertNotFound();
        $this->post(route('assignments.updates.store', $otherReport))->assertForbidden();
        $this->post(route('assignments.acknowledge', $otherReport))->assertForbidden();
        $this->post(route('assignments.resolve', $otherReport))->assertForbidden();
        $this->post(route('assignments.return', $otherReport))->assertForbidden();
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
        $this->post(route('admin.reports.updates.store', $report), ['update_type' => 'work_started'])->assertForbidden();
        $this->post(route('admin.reports.resolve', $report))->assertForbidden();
        $this->post(route('admin.reports.return-to-staff', $report))->assertForbidden();
    }

    public function test_assignee_can_update_propose_resolution_and_return_to_staff(): void
    {
        Storage::fake('public');
        [$worker, , $report] = $this->assignments();
        $this->actingAs($worker);
        $this->post(route('assignments.acknowledge', $report))->assertRedirect();
        $this->post(route('assignments.acknowledge', $report))->assertRedirect();
        $this->assertDatabaseHas('report_assignment_history', ['active_report_id' => $report->id, 'acknowledged_by' => $worker->id, 'sent_at' => null]);
        $this->assertSame(1, $report->statusLogs()->where('update_type', 'assignment_acknowledged')->where('visible_to_resident', false)->count());
        $this->post(route('assignments.updates.store', $report), ['update_type' => 'referred_agency', 'message' => 'Send it out.'])
            ->assertSessionHasErrors('update_type');
        $this->post(route('assignments.updates.store', $report), [
            'update_type' => 'work_started', 'message' => 'Inspection is underway.', 'internal_note' => 'Need another shovel.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('status_logs', ['report_id' => $report->id, 'user_id' => $worker->id, 'note' => 'Inspection is underway.', 'internal_note' => 'Need another shovel.', 'on_behalf_of_id' => null]);
        $this->post(route('assignments.resolve', $report), ['note' => 'Drain cleared.'])->assertSessionHasErrors('no_photo_reason');
        $this->post(route('assignments.resolve', $report), ['note' => 'Drain cleared.', 'no_photo_reason' => 'Camera was unavailable.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('awaiting_confirmation', $report->fresh()->status);
        $this->assertDatabaseMissing('report_assignment_history', ['active_report_id' => $report->id, 'in_progress_at' => null]);
        $this->assertDatabaseMissing('report_assignment_history', ['active_report_id' => $report->id, 'resolved_at' => null]);

        $otherAssignment = Report::factory()->create(['assigned_to' => $worker->id, 'office_id' => $worker->office_id, 'status' => 'routed']);
        $this->post(route('assignments.return', $otherAssignment))->assertSessionHasErrors('reason');
        $this->post(route('assignments.return', $otherAssignment), ['reason' => 'Wrong destination.'])->assertSessionHasNoErrors();
        $this->assertSame('returned_to_staff', $otherAssignment->fresh()->status);
        $this->assertDatabaseHas('report_assignment_history', [
            'report_id' => $otherAssignment->id, 'active_report_id' => null, 'end_reason' => 'Wrong destination.',
        ]);
        $this->get(route('admin.reports.assignment-monitor', $otherAssignment))->assertForbidden();
        $this->actingAsAdmin()->get(route('admin.reports.assignment-monitor', $otherAssignment))->assertOk()
            ->assertSee('Returned to staff')->assertSee('Wrong destination.');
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
        $this->post('/login', ['email' => $health->email, 'password' => 'password123'])->assertRedirect(route('assignments.dashboard'));
        $this->get(route('assignments.index'))->assertOk()->assertSee($report->tracking_code);
        $this->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the collection site.');
        $this->post(route('logout'));
        $this->post('/login', ['email' => $infrastructure->email, 'password' => 'password123'])->assertRedirect(route('assignments.dashboard'));
        $this->get(route('assignments.index'))->assertOk()->assertDontSee($report->tracking_code);
        $this->get(route('assignments.show', $report))->assertNotFound();

        app(SettingsService::class)->set('closure_mode', 'staff_verification');
        config(['reports.staff_resolution_requires_proof' => false]);
        $monitor = route('admin.reports.assignment-monitor', $report);
        $this->actingAs($tanod)->get(route('admin.reports.show', $report))->assertOk()
            ->assertSee('Assignment Delivery & Resolution Pipeline')->assertSee('aria-current="step"', false)
            ->assertDontSee('Log Progress Update')->assertDontSee('Reason for returning to staff');
        $this->actingAs($health)->post(route('assignments.updates.store', $report), ['update_type' => 'work_started'])->assertUnprocessable();
        $this->actingAs($health)->post(route('assignments.acknowledge', $report))->assertRedirect();
        $this->actingAs($tanod)->get($monitor)->assertOk()->assertSee('Assignment acknowledged.')->assertSee($health->name);
        $this->actingAs($health)->post(route('assignments.updates.store', $report), [
            'update_type' => 'work_started', 'message' => 'Collection has started.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($tanod)->get($monitor)->assertOk()->assertSee('Collection has started.')->assertSee('Visible to resident');
        $this->actingAs($health)->post(route('assignments.resolve', $report), [
            'note' => 'Collection completed.', 'no_photo_reason' => 'Camera was unavailable.',
        ])
            ->assertSessionHasNoErrors();
        $this->actingAs($tanod)->get($monitor)->assertOk()->assertSee('Verify & close')->assertSee('Camera was unavailable.');
        $this->actingAs($tanod)->post(route('admin.reports.close', $report), [
            'verification_action' => 'rework', 'reason' => 'Inspect the remaining waste.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $report->fresh()->status);
        $this->actingAs($health)->get(route('assignments.show', $report))->assertOk()->assertSee('Inspect the remaining waste.');
        $this->post(route('assignments.resolve', $report), [
            'note' => 'Remaining waste removed.', 'no_photo_reason' => 'Camera was unavailable.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($tanod)->post(route('admin.reports.close', $report), ['verification_action' => 'close'])
            ->assertSessionHasNoErrors();
        $this->assertSame('resolved', $report->fresh()->status);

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
            'note' => 'Work completed.',
            'no_photo_reason' => 'Camera was unavailable.',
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
        $this->post(route('assignments.acknowledge', $report))->assertRedirect();

        $this->actingAsAdmin()->patch(route('admin.reports.assign', $report), ['assigned_to' => $other->id, 'assign_reason' => 'Changed field responsibility.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($worker)->get(route('assignments.show', $report))->assertNotFound();
        $this->post(route('assignments.acknowledge', $report))->assertForbidden();
        $this->assertDatabaseHas('report_assignment_history', [
            'report_id' => $report->id, 'assignee_id' => $worker->id, 'active_report_id' => null, 'end_reason' => 'Changed field responsibility.',
        ]);
        $this->assertDatabaseHas('report_assignment_history', [
            'active_report_id' => $report->id, 'assignee_id' => $other->id, 'acknowledged_at' => null, 'in_progress_at' => null, 'resolved_at' => null,
        ]);
        $this->get(route('assignments.thread.photo', [$report, $message]))->assertNotFound();
        $this->actingAs($other)->get(route('assignments.show', $report))->assertOk()
            ->assertSee('Private question for intake.')->assertSee('Concern reassigned to');
        $this->get(route('assignments.thread.photo', [$report, $message]))->assertOk();

        $this->post(route('logout'));
        $this->post(route('track.search'), ['tracking_code' => $report->tracking_code]);
        $this->get(route('track.show', $report->tracking_code))->assertOk()
            ->assertDontSee('Private question for intake.')->assertDontSee('Private answer from intake.');
    }

    public function test_assigned_worker_can_ask_reporter_for_more_info_with_user_scoped_thread(): void
    {
        [$worker, $other, $report] = $this->assignments();
        $admin = User::factory()->create(['role' => 'admin']);

        // Admin asks an earlier question
        InfoRequest::create([
            'report_id' => $report->id,
            'requested_by' => $admin->id,
            'question' => 'Admin question: What is the nearest landmark?',
            'response' => 'Beside the blue chapel.',
            'responded_at' => now()->subHours(2),
        ]);

        // Worker accesses the assigned workspace
        $this->actingAs($worker);
        $this->get(route('assignments.show', $report))
            ->assertOk()
            ->assertSee('Ask Reporter for More Info')
            ->assertSee('data-chat-user-scope="'.$worker->id.'"', false);

        // Worker submits an info request via assignments route
        $this->postJson(route('assignments.info-requests.store', $report), [
            'question' => 'Worker question: Are the workers on site already?',
            'user_id' => $worker->id,
        ])->assertCreated()
            ->assertJsonPath('messages.0.sender', 'staff')
            ->assertJsonPath('messages.0.text', 'Worker question: Are the workers on site already?');

        $workerRequest = InfoRequest::where('requested_by', $worker->id)->latest('id')->firstOrFail();
        $workerRequest->update([
            'response' => 'Yes, they arrived 10 minutes ago.',
            'responded_at' => now(),
        ]);

        // Worker fetches user-scoped thread
        $threadResponse = $this->getJson(route('assignments.info-requests.index', ['report' => $report, 'user_id' => $worker->id]))
            ->assertOk();

        // Worker thread only contains worker's question and resident reply, hiding admin question
        $messages = collect($threadResponse->json('messages'));
        $this->assertTrue($messages->contains('text', 'Worker question: Are the workers on site already?'));
        $this->assertTrue($messages->contains('text', 'Yes, they arrived 10 minutes ago.'));
        $this->assertFalse($messages->contains('text', 'Admin question: What is the nearest landmark?'));
        $this->assertFalse($messages->contains('text', 'Beside the blue chapel.'));
    }

    public function test_internal_notes_are_not_shown_in_timelines(): void
    {
        [$worker, $other, $report] = $this->assignments();
        $admin = User::factory()->create(['role' => 'admin']);

        // Staff saves internal note
        $secretBody = 'Private note: Check with council before road dig.';
        $report->internalNotes()->create([
            'user_id' => $worker->id,
            'body' => $secretBody,
        ]);

        // Worker logs a status update with internal note
        $report->statusLogs()->create([
            'from_status' => 'routed',
            'to_status' => 'in_progress',
            'user_id' => $worker->id,
            'note' => 'Starting drainage clearing.',
            'internal_note' => 'Private contractor note.',
            'visible_to_resident' => true,
        ]);

        // In assignments workspace: the timeline does NOT show the internal notes
        $this->actingAs($worker);
        $assignedView = $this->get(route('assignments.show', $report))->assertOk();
        $assignedView->assertSee('Starting drainage clearing.');
        $assignedView->assertDontSee('Private contractor note.');

        // In admin review triage: activity timeline does NOT show internal note
        $this->actingAs($admin);
        $adminView = $this->get(route('admin.reports.show', $report))->assertOk();
        $adminView->assertSee('Starting drainage clearing.');
        $adminView->assertDontSee('Private contractor note.');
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
