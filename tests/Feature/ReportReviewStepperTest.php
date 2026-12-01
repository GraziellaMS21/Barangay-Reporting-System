<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportReviewStepperTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_step_is_based_on_persisted_report_state(): void
    {
        $this->actingAsAdmin();
        foreach ([
            ['submitted', null, 1], ['under_review', now(), 2], ['returned_to_staff', now(), 2],
            ['routed', now(), 3], ['in_progress', now(), 3], ['on_hold', now(), 3],
            ['awaiting_confirmation', now(), 3], ['resolved', now(), 3],
        ] as [$status, $reviewed, $step]) {
            $report = Report::factory()->create(['status' => $status, 'reviewed_at' => $reviewed]);
            $response = $this->get(route('admin.reports.show', [$report, 'step' => 1]))->assertOk()
                ->assertSee('data-default-step="'.$step.'"', false);
            if ($step !== 1) {
                $response->assertSee('Review completed')->assertDontSee('Continue to Route & Assign');
            }
            if ($status === 'resolved') {
                $response->assertDontSee('Edit info');
            }
        }
    }

    public function test_review_persists_then_locked_endpoints_reject_changes_and_rerouting_is_allowed_after_return(): void
    {
        $this->actingAsAdmin();
        $report = Report::factory()->create(['status' => 'submitted']);
        $payload = $this->payload($report);
        $office = PartnerAgency::create(['name' => 'Infrastructure', 'type' => 'internal', 'is_internal' => true, 'is_active' => true]);
        $this->patch(route('admin.reports.review', $report), $payload)->assertSessionHasNoErrors();
        $this->get(route('admin.reports.show', $report))->assertSee('data-default-step="2"', false);
        $this->patch(route('admin.reports.review', $report), $payload)->assertUnprocessable();
        $routing = [...$payload, 'intent' => 'route', 'office_id' => $office->id];
        $this->patch(route('admin.reports.review', $report), [...$routing, 'urgency' => 'High'])->assertUnprocessable();
        $this->patch(route('admin.reports.review', $report), $routing)->assertSessionHasNoErrors();
        $this->assertSame('routed', $report->fresh()->status);
        $this->patch(route('admin.reports.review', $report), $routing)->assertUnprocessable();
        $this->patch(route('admin.reports.route', $report), ['office_id' => $office->id])->assertUnprocessable();
        $this->post(route('admin.reports.return-to-staff', $report), ['reason' => 'Wrong committee.'])->assertSessionHasNoErrors();
        $this->get(route('admin.reports.show', $report))->assertSee('data-default-step="2"', false)->assertSee('No active assignee');
        $this->patch(route('admin.reports.review', $report), $routing)->assertSessionHasNoErrors();
        $this->assertSame('routed', $report->fresh()->status);
    }

    public function test_reasoned_edit_creates_one_private_entry_and_notifies_assignee(): void
    {
        $this->actingAsAdmin();
        $worker = User::factory()->create(['role' => 'staff']);
        $report = Report::factory()->create(['status' => 'routed', 'reviewed_at' => now(), 'assigned_to' => $worker->id, 'urgency' => 'Low']);
        $payload = $this->payload($report);
        $payload['urgency'] = 'High';
        $this->patch(route('admin.reports.review-info', $report), $payload)->assertSessionHasErrorsIn('reviewInfo', 'reason');
        $payload['reason'] = 'Increased safety risk.';
        $this->patch(route('admin.reports.review-info', $report), $payload)->assertSessionHas('success');
        $this->patch(route('admin.reports.review-info', $report), $payload)->assertSessionHas('success');
        $this->assertSame(1, $report->statusLogs()->count());
        $entry = $report->statusLogs()->firstOrFail();
        $this->assertFalse($entry->visible_to_resident);
        $this->assertEquals($worker->id, $entry->notify_user_id);
        $this->assertStringContainsString('Urgency: Low -> High', $entry->internal_note);
        $this->assertStringContainsString('Increased safety risk.', $entry->internal_note);
        $this->assertDatabaseHas('report_thread_messages', ['report_id' => $report->id, 'sender_role' => 'system']);
        $report->update(['status' => 'resolved']);
        $this->patch(route('admin.reports.review-info', $report), $payload)->assertUnprocessable();
    }

    private function payload(Report $report): array
    {
        return [
            'category_id' => $report->category_id ?? Category::create(['name' => 'Infrastructure concern', 'slug' => 'infrastructure-concern', 'is_active' => true])->id,
            'urgency' => 'Low', 'staff_description' => 'Reviewed concern description.',
            'purok_id' => $report->purok_id, 'landmark' => $report->landmark,
        ];
    }
}
