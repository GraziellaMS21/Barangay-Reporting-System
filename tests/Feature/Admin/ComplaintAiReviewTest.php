<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\Permission;
use App\Models\User;
use App\Services\FiscalYearService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComplaintAiReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'test-model']);
        Http::preventStrayRequests();
    }

    public function test_walk_in_and_blotter_analysis_are_advisory_private_and_idempotent(): void
    {
        $staff = $this->staff(['cases.view', 'cases.edit']);
        $this->actingAs($staff);
        Http::fake(['*' => Http::response($this->response([
            'summary' => '<b>A fence blocked the community drainage channel.</b>',
            'persons_involved' => 'The neighbor who erected the fence',
            'incident_datetime' => '2026-02-05T14:00',
            'incident_location' => 'the public canal',
            'desired_remedy' => 'remove the fence',
            'confidence' => 0.92,
            'presence' => ['summary' => true, 'persons_involved' => true, 'incident_datetime' => true, 'incident_location' => true, 'desired_remedy' => true],
            'status' => 'docketed',
            'jurisdiction' => 'approved',
        ]))]);

        foreach (['walk_in', 'blotter'] as $source) {
            $complaint = $this->complaint(['source' => $source]);
            $show = route('admin.complaints.show', $complaint);
            $analyze = route('admin.complaints.analyze-ai', $complaint);

            $this->get($show)->assertOk()->assertSee('Analyze with AI')->assertSee('0 of 0 reviewed');
            $this->postJson($analyze)->assertOk()->assertJsonPath('status', 'ready')
                ->assertJsonPath('suggestions.when_happened', '2026-02-05T14:00')
                ->assertJsonPath('suggestions.what_happened', 'A fence blocked the community drainage channel.');
            $resultId = $complaint->refresh()->ai_analysis_metadata['result_id'];
            $this->postJson($analyze)->assertOk()->assertJsonPath('result_id', $resultId);

            $this->assertSame('pending', $complaint->status);
            $this->assertNull($complaint->case_id);
            $this->assertNull($complaint->reviewed_at);
            $this->assertNull($complaint->when_happened);
            $this->assertNull($complaint->where_happened);
            $this->assertSame($complaint->incident_narrative, $complaint->what_happened);
            $this->assertSame('test-model', $complaint->ai_analysis_metadata['model']);
            $this->assertNotNull($complaint->ai_analysis_metadata['completed_at']);
            $this->assertArrayNotHasKey('jurisdiction', $complaint->ai_suggestions);
            $this->assertArrayNotHasKey('status', $complaint->ai_suggestions);
            $this->assertTrue($complaint->ai_suggestions['presence']['incident_datetime']);
            $this->assertDatabaseHas('audit_logs', [
                'model' => ComplaintIntake::class, 'model_id' => $complaint->id,
                'action' => 'complaint_intake.ai_analysis_requested', 'user_id' => $staff->id,
            ]);
            $this->get($show)->assertOk()->assertSee('AI ready')->assertSee('Confidence 92%')
                ->assertSee('0 of 5 reviewed')->assertSee('Use original')->assertSee('Use AI suggestion')
                ->assertSee('Accept AI suggestion')->assertSee('Accept all AI suggestions');
        }

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            $texts = array_column($request['contents'][0]['parts'], 'text');
            $body = implode("\n", $texts);
            $this->assertCount(2, $texts);
            foreach (['Amelia Reyes', 'Amelia', 'Carlo Mendoza', 'Carlo', '09171234567', '0917-123-4567', '50 Daisy Street', '45 Iris Road', 'private@example.test', 'Unsent category'] as $private) {
                $this->assertStringNotContainsString($private, $body);
            }
            $this->assertStringContainsString('2026-02-05 14:00', $body);
            $this->assertStringContainsString('remove the fence', $body);

            return true;
        });
    }

    public function test_failed_and_malformed_results_allow_manual_review_and_retry_with_partial_output(): void
    {
        $staff = $this->staff(['cases.view', 'cases.edit']);
        $complaint = $this->complaint();
        Http::fake(['*' => Http::sequence()
            ->pushStatus(503)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'broken json']]]]]])
            ->push($this->response([
                'summary' => 'A fence blocked the canal.',
                'incident_datetime' => '2026-02-06T14:00',
                'incident_location' => 'Unmentioned street',
                'desired_remedy' => 'Demand compensation',
                'confidence' => 3,
                'presence' => ['summary' => true, 'persons_involved' => false],
            ]))]);

        $this->actingAs($staff)->postJson(route('admin.complaints.analyze-ai', $complaint))
            ->assertOk()->assertJsonPath('status', 'failed');
        $this->get(route('admin.complaints.show', $complaint))->assertOk()
            ->assertSee('AI failed')->assertSee('Retry')->assertSee('Save Complaint Particulars');
        $this->postJson(route('admin.complaints.retry-ai', $complaint))->assertOk()->assertJsonPath('status', 'failed');
        $this->assertSame(2, AuditLog::where('model', ComplaintIntake::class)->where('model_id', $complaint->id)
            ->where('action', 'complaint_intake.ai_analysis_failed')->count());
        $this->assertNotEmpty($complaint->refresh()->ai_analysis_metadata['failure_reason']);

        $this->postJson(route('admin.complaints.retry-ai', $complaint))->assertOk()
            ->assertJsonPath('status', 'ready')->assertJsonCount(1, 'suggestions')
            ->assertJsonPath('suggestions.what_happened', 'A fence blocked the canal.')->assertJsonPath('confidence', null);
        $this->get(route('admin.complaints.show', $complaint))->assertSee('0 of 1 reviewed');
        $this->assertNull($complaint->refresh()->ai_analysis_metadata['failure_reason']);
        $this->assertSame($complaint->incident_narrative, $complaint->what_happened);
    }

    public function test_draft_choices_are_audited_with_final_sources_only_when_particulars_are_saved(): void
    {
        $staff = $this->staff(['cases.view', 'cases.edit']);
        $complaint = $this->complaint(['where_happened' => 'Original landmark', 'who_involved' => 'A resident witness']);
        $summary = 'A fence obstructed water flow at the public canal.';
        Http::fake(['*' => Http::response($this->response([
            'summary' => $summary, 'persons_involved' => 'A bystander', 'incident_location' => 'the public canal',
            'desired_remedy' => 'remove the fence', 'confidence' => 0.82,
        ]))]);
        $this->actingAs($staff)->postJson(route('admin.complaints.analyze-ai', $complaint))->assertOk();

        $record = $complaint->refresh();
        $version = $record->ai_analysis_metadata['result_id'];
        $original = $record->incident_narrative;
        $relief = $record->rights_and_relief;
        $actions = json_encode([
            ['action' => 'use_ai', 'before' => ['what_happened' => $original], 'after' => ['what_happened' => $summary], 'result_id' => $version],
            ['action' => 'accept_ai', 'before' => ['who_involved' => 'A resident witness'], 'after' => ['who_involved' => 'A bystander'], 'result_id' => $version],
            ['action' => 'use_original', 'before' => ['who_involved' => 'A bystander'], 'after' => ['who_involved' => 'A resident witness'], 'result_id' => $version],
            ['action' => 'accept_all', 'before' => ['where_happened' => 'Original landmark', 'relief_requested' => ''], 'after' => ['where_happened' => 'the public canal', 'relief_requested' => 'remove the fence'], 'result_id' => $version],
        ], JSON_THROW_ON_ERROR);

        $this->assertSame($original, $record->what_happened);
        $this->assertNull($record->original_particulars);
        $this->assertNull($record->ai_review_decisions);
        $this->assertSame(1, AuditLog::where('model', ComplaintIntake::class)->where('model_id', $record->id)->count());

        $payload = [
            'complainant_name' => $record->complainant_name,
            'respondent_name' => $record->respondent_name,
            'what_happened' => $summary,
            'who_involved' => 'A resident witness',
            'where_happened' => 'the public canal',
            'relief_requested' => 'Ask for a written agreement to remove the fence.',
            'ai_actions' => $actions,
        ];
        $save = route('admin.complaints.update-fields', $record);
        $this->putJson($save, [...$payload, 'what_happened' => ''])->assertUnprocessable();
        $this->assertDatabaseMissing('audit_logs', ['model_id' => $record->id, 'action' => 'complaint_intake.ai_accept_all']);
        $this->put($save, $payload)->assertRedirect()->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame($original, $record->incident_narrative);
        $this->assertSame($relief, $record->rights_and_relief);
        $this->assertSame('Original landmark', $record->original_particulars['where_happened']);
        $this->assertSame($summary, $record->what_happened);
        $this->assertSame('the public canal', $record->where_happened);
        $this->assertSame('A resident witness', $record->who_involved);
        $this->assertSame($payload['relief_requested'], $record->relief_requested);
        $this->assertSame('ai_suggestion', $record->ai_review_decisions['what_happened']['source']);
        $this->assertSame('original', $record->ai_review_decisions['who_involved']['source']);
        $this->assertSame('edited', $record->ai_review_decisions['relief_requested']['source']);
        $this->assertSame($staff->id, $record->ai_review_decisions['what_happened']['user_id']);
        $this->assertNotEmpty($record->ai_review_decisions['what_happened']['recorded_at']);

        $entries = AuditLog::where('model', ComplaintIntake::class)->where('model_id', $record->id)->get()->keyBy('action');
        foreach (['ai_use_ai', 'ai_accept_ai', 'ai_use_original', 'ai_accept_all', 'updated'] as $action) {
            $entry = $entries['complaint_intake.'.$action];
            $this->assertSame($staff->id, $entry->user_id);
            $this->assertNotEmpty($entry->role);
            $this->assertNotNull($entry->created_at);
            $this->assertNotEmpty($entry->old_values);
            $this->assertNotEmpty($entry->new_values);
        }
        $this->assertSame($original, $entries['complaint_intake.updated']->old_values['what_happened']);
        $this->assertSame($summary, $entries['complaint_intake.updated']->new_values['what_happened']);
        $this->assertSame('edited', $entries['complaint_intake.updated']->new_values['field_sources']['relief_requested']);
        $this->get(route('admin.complaints.show', $record))->assertOk()->assertSee('AI suggestions outdated')
            ->assertSee($original)->assertSee('Draft changes')->assertSee('Saved values and sources');
    }

    public function test_draft_reanalysis_leaves_saved_particulars_unchanged_and_short_inputs_are_blocked(): void
    {
        $complaint = $this->complaint(['what_happened' => 'Short', 'incident_narrative' => 'Short']);
        $staff = $this->staff(['cases.view', 'cases.edit']);
        $this->actingAs($staff);
        Http::fake(['*' => Http::response($this->response(['summary' => 'A blockage was observed at the canal.', 'confidence' => 0.6]))]);
        $this->get(route('admin.complaints.show', $complaint))->assertOk()->assertSee('Add at least 10 characters');
        $this->postJson(route('admin.complaints.analyze-ai', $complaint))->assertUnprocessable();
        Http::assertNothingSent();

        $draft = 'Staff reported a blockage at the public canal.';
        $this->postJson(route('admin.complaints.analyze-ai', $complaint), ['narrative' => $draft])
            ->assertOk()->assertJsonPath('stale', false);
        $this->getJson(route('admin.complaints.ai-status', $complaint))->assertOk()->assertJsonPath('stale', true);
        $this->assertSame('Short', $complaint->refresh()->what_happened);
    }

    public function test_view_only_staff_and_closed_complaints_cannot_run_ai_or_save(): void
    {
        $complaint = $this->complaint();
        Http::fake();
        $this->actingAs($this->staff(['cases.view']))->get(route('admin.complaints.show', $complaint))
            ->assertOk()->assertDontSee('>Analyze with AI</span>', false)
            ->assertDontSee('>Accept AI suggestion</button>', false)->assertDontSee('Save Complaint Particulars');
        $this->postJson(route('admin.complaints.analyze-ai', $complaint))->assertForbidden();
        $this->postJson(route('admin.complaints.retry-ai', $complaint))->assertForbidden();
        $this->putJson(route('admin.complaints.update-fields', $complaint))->assertForbidden();
        $this->actingAs($this->staff(['reports.view']))
            ->getJson(route('admin.complaints.ai-status', $complaint))->assertForbidden();

        $complaint->update(['status' => 'referred']);
        $this->actingAs($this->staff(['cases.view', 'cases.edit']))
            ->postJson(route('admin.complaints.analyze-ai', $complaint))->assertUnprocessable();
        $this->postJson(route('admin.complaints.retry-ai', $complaint))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_created_walk_in_and_blotter_complaints_start_idle_and_run_on_demand_analysis(): void
    {
        $staff = $this->staff(['cases.view', 'cases.create', 'cases.edit']);
        $this->actingAs($staff);

        $this->post(route('admin.complaints.store'), [
            'complainant_name' => 'Amelia Reyes',
            'complainant_contact' => '09171234567',
            'complainant_address' => '50 Daisy Street',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Carlo Mendoza',
            'respondent_address' => '45 Iris Road',
            'what_happened' => 'A fence blocked the community drainage channel during heavy rain.',
        ])->assertRedirect();

        $walkIn = ComplaintIntake::latest('id')->firstOrFail();
        $this->assertSame('pending', $walkIn->ai_status);
        $this->get(route('admin.complaints.show', $walkIn))->assertOk()
            ->assertSee('Not started')
            ->assertSee('Analyze with AI');

        $blotter = Blotter::create([
            'blotter_number' => 'BLT-2026-0999',
            'fiscal_year_id' => app(FiscalYearService::class)->forNewRecord()->id,
            'incident_date' => now()->toDateString(),
            'reported_at' => now(),
            'incident_location' => 'Public Canal',
            'incident_type' => 'Dispute',
            'reporter_name' => 'Amelia Reyes',
            'reporter_contact' => '09171234567',
            'reporter_address' => '50 Daisy Street',
            'respondent_name' => 'Carlo Mendoza',
            'narrative' => 'A fence blocked the community drainage channel during heavy rain.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $staff->id,
        ]);

        $this->post(route('admin.blotter.convert-to-complaint', $blotter), [
            'complainant_name' => 'Amelia Reyes',
            'complainant_contact' => '09171234567',
            'complainant_address' => '50 Daisy Street',
            'respondent_name' => 'Carlo Mendoza',
            'narrative' => 'A fence blocked the community drainage channel during heavy rain.',
        ])->assertRedirect();

        $fromBlotter = ComplaintIntake::latest('id')->firstOrFail();
        $this->assertSame('pending', $fromBlotter->ai_status);
        $this->get(route('admin.complaints.show', $fromBlotter))->assertOk()
            ->assertSee('Not started')
            ->assertSee('Analyze with AI');

        Http::fake(['*' => Http::response($this->response([
            'summary' => 'A fence blocked the community drainage channel.',
            'confidence' => 0.88,
            'presence' => ['summary' => true],
        ]))]);

        $this->postJson(route('admin.complaints.analyze-ai', $walkIn))->assertOk()->assertJsonPath('status', 'ready');
        $this->postJson(route('admin.complaints.analyze-ai', $fromBlotter))->assertOk()->assertJsonPath('status', 'ready');
    }

    private function staff(array $permissions): User
    {
        $staff = User::factory()->staff()->create();
        foreach ($permissions as $slug) {
            $staff->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'cases']));
        }

        return $staff;
    }

    private function complaint(array $overrides = []): ComplaintIntake
    {
        $text = 'On 2026-02-05 14:00, neighbor Carlo Mendoza built a fence at the public canal. Amelia Reyes of 50 Daisy Street called 0917-123-4567.';

        return ComplaintIntake::create($overrides + [
            'complainant_name' => 'Amelia Reyes',
            'complainant_address' => '50 Daisy Street',
            'complainant_contact' => '09171234567',
            'respondent_name' => 'Carlo Mendoza',
            'respondent_address' => '45 Iris Road',
            'respondent_contact' => 'private@example.test',
            'incident_narrative' => $text,
            'what_happened' => $text,
            'rights_and_relief' => 'I want Carlo to remove the fence.',
            'case_type_suggestion' => 'Unsent category',
            'source' => 'walk_in',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
    }

    private function response(array $fields): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($fields, JSON_THROW_ON_ERROR)]]]]]];
    }
}
