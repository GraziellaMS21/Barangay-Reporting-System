<?php

namespace Tests\Feature;

use App\Jobs\ScoreDuplicateCandidatesJob;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\StatusLog;
use App\Models\User;
use App\Services\DuplicateService;
use App\Services\ReportLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommunityConcernDuplicateWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Category $category;

    private Category $sensitiveCategory;

    private Purok $purok;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->admin->permissions()->sync([
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Reports', 'group' => 'reports'])->id,
            Permission::firstOrCreate(['slug' => 'reports.assign'], ['label' => 'Assign Reports', 'group' => 'reports'])->id,
            Permission::firstOrCreate(['slug' => 'dashboard.view'], ['label' => 'Dashboard', 'group' => 'dashboard'])->id,
        ]);

        $this->category = Category::query()->firstOrCreate(
            ['slug' => 'drainage-and-flooding'],
            [
                'name' => 'Drainage & Flooding',
                'is_active' => true,
                'is_sensitive' => false,
            ]
        );

        $this->sensitiveCategory = Category::query()->firstOrCreate(
            ['slug' => 'vawc'],
            [
                'name' => 'VAWC Desk',
                'is_active' => true,
                'is_sensitive' => true,
            ]
        );
        $this->sensitiveCategory->update(['is_sensitive' => true]);

        $this->purok = Purok::query()->firstOrCreate(
            ['slug' => 'purok-1'],
            [
                'name' => 'Purok 1',
                'latitude' => 6.9214,
                'longitude' => 122.0790,
            ]
        );
    }

    public function test_linking_as_duplicate_sets_primary_and_does_not_set_status_to_merged(): void
    {
        $primary = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'status' => 'under_review',
            'description' => 'Blocked canal causing road flood.',
        ]);

        $child = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'status' => 'submitted',
            'description' => 'Water overflowing from drain.',
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('admin.reports.duplicate', $child), [
                'candidate_id' => $primary->id,
                'primary_id' => $primary->id,
                'note' => 'Same canal overflow at Purok 1.',
            ]);

        $response->assertRedirect()->assertSessionHas('success');

        $child->refresh();
        $primary->refresh();

        // Child points to primary, but lifecycle status is preserved (NOT 'merged')
        $this->assertSame($primary->id, $child->primary_report_id);
        $this->assertSame('submitted', $child->status);
        $this->assertNotSame('merged', $child->status);
        $this->assertNull($primary->primary_report_id);

        // Confirmed ReportLink exists
        $this->assertDatabaseHas('report_links', [
            'concern_id' => $child->id,
            'primary_concern_id' => $primary->id,
            'relationship_type' => ReportLink::TYPE_DUPLICATE,
            'status' => ReportLink::STATUS_CONFIRMED,
        ]);

        // Status logs written on both
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $child->id,
            'user_id' => $this->admin->id,
            'visible_to_resident' => false,
        ]);
        $this->assertDatabaseHas('status_logs', [
            'report_id' => $primary->id,
            'user_id' => $this->admin->id,
            'visible_to_resident' => false,
        ]);

        // Audit log created
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'link_duplicate_report',
            'model' => Report::class,
            'model_id' => $child->id,
        ]);
    }

    public function test_unlinking_clears_primary_and_restores_report_to_standalone_queue(): void
    {
        $primary = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'under_review',
        ]);

        $child = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'under_review',
            'primary_report_id' => $primary->id,
        ]);

        ReportLink::create([
            'concern_id' => $child->id,
            'primary_concern_id' => $primary->id,
            'relationship_type' => ReportLink::TYPE_DUPLICATE,
            'status' => ReportLink::STATUS_CONFIRMED,
            'source' => ReportLink::SOURCE_STAFF,
            'decided_by' => $this->admin->id,
            'decided_at' => now(),
            'reason' => 'Initial duplicate link',
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('admin.reports.unmerge', $child), [
                'note' => 'Inspection showed this is a separate leaking main.',
            ]);

        $response->assertRedirect()->assertSessionHas('success');

        $child->refresh();
        $this->assertNull($child->primary_report_id);

        $this->assertDatabaseHas('report_links', [
            'concern_id' => $child->id,
            'primary_concern_id' => $primary->id,
            'relationship_type' => ReportLink::TYPE_DUPLICATE,
            'status' => ReportLink::STATUS_DISMISSED,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'unlink_duplicate_report',
            'model' => Report::class,
            'model_id' => $child->id,
        ]);
    }

    public function test_queue_hides_linked_reports_by_default_and_displays_plus_n_badge(): void
    {
        $primary = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'under_review',
            'tracking_code' => 'BRG-PRIM01',
        ]);

        $child1 = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'under_review',
            'primary_report_id' => $primary->id,
            'tracking_code' => 'BRG-CHLD01',
        ]);

        $child2 = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'under_review',
            'primary_report_id' => $primary->id,
            'tracking_code' => 'BRG-CHLD02',
        ]);

        // Default queue request: Primary is shown with +2 linked, children are hidden
        $response = $this->actingAs($this->admin)->get(route('admin.reports.index'));
        $response->assertOk();
        $response->assertSee('BRG-PRIM01');
        $response->assertSee('+2 linked');
        $response->assertDontSee('BRG-CHLD01');
        $response->assertDontSee('BRG-CHLD02');

        // Request with show_linked=1: children are visible and tagged with "Linked"
        $linkedQueueResponse = $this->actingAs($this->admin)->get(route('admin.reports.index', ['show_linked' => 1]));
        $linkedQueueResponse->assertOk();
        $linkedQueueResponse->assertSee('BRG-PRIM01');
        $linkedQueueResponse->assertSee('BRG-CHLD01');
        $linkedQueueResponse->assertSee('BRG-CHLD02');
        $linkedQueueResponse->assertSee('Linked');

        // Searching directly by a child's tracking code finds it
        $searchResponse = $this->actingAs($this->admin)->get(route('admin.reports.index', ['q' => 'BRG-CHLD01']));
        $searchResponse->assertOk();
        $searchResponse->assertSee('BRG-CHLD01');
    }

    public function test_review_page_displays_linked_banner_and_read_only_mode_for_child(): void
    {
        $primary = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'in_progress',
            'tracking_code' => 'BRG-PRM888',
        ]);

        $child = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
            'primary_report_id' => $primary->id,
            'tracking_code' => 'BRG-CHD999',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.reports.show', $child));
        $response->assertOk();
        $response->assertSee('Linked Child Concern');
        $response->assertSee('BRG-PRM888');
        $response->assertSee('Workflow Managed on Primary Concern');
        $response->assertSee('Promote to Primary');
        $response->assertSee('Unlink');
    }

    public function test_chain_prevention_repoints_children_to_new_root_primary(): void
    {
        $linkService = app(ReportLinkService::class);

        $reportA = Report::factory()->create(['category_id' => $this->category->id, 'created_at' => now()->subDays(5)]);
        $reportB = Report::factory()->create(['category_id' => $this->category->id, 'created_at' => now()->subDays(3)]);
        $reportC = Report::factory()->create(['category_id' => $this->category->id, 'created_at' => now()->subDays(1)]);

        // 1. Link B into A (A is primary, B is child)
        $linkService->linkAsDuplicate($reportB, $reportA, $this->admin, 'B is duplicate of A');
        $reportB->refresh();
        $this->assertSame($reportA->id, $reportB->primary_report_id);

        // 2. Later, link primary A under even older/more advanced report X
        $reportX = Report::factory()->create(['category_id' => $this->category->id, 'created_at' => now()->subDays(10)]);
        $linkService->linkAsDuplicate($reportA, $reportX, $this->admin, 'A is duplicate of X');

        $reportA->refresh();
        $reportB->refresh();

        // Chain prevention: A points to X, and B re-points directly to root X (no chains)
        $this->assertSame($reportX->id, $reportA->primary_report_id);
        $this->assertSame($reportX->id, $reportB->primary_report_id);
    }

    public function test_promote_to_primary_repoints_former_primary_and_siblings(): void
    {
        $linkService = app(ReportLinkService::class);

        $oldPrimary = Report::factory()->create(['category_id' => $this->category->id]);
        $child1 = Report::factory()->create(['category_id' => $this->category->id]);
        $child2 = Report::factory()->create(['category_id' => $this->category->id]);

        $linkService->linkAsDuplicate($child1, $oldPrimary, $this->admin, 'Link child1');
        $linkService->linkAsDuplicate($child2, $oldPrimary, $this->admin, 'Link child2');
        $child1->refresh();

        // Promote child1 to primary
        $linkService->promoteToPrimary($child1, $this->admin, 'Child 1 has higher quality photos and exact location');

        $child1->refresh();
        $oldPrimary->refresh();
        $child2->refresh();

        // child1 is now root primary
        $this->assertNull($child1->primary_report_id);
        // oldPrimary is linked under child1
        $this->assertSame($child1->id, $oldPrimary->primary_report_id);
        // sibling child2 now points to child1
        $this->assertSame($child1->id, $child2->primary_report_id);
    }

    public function test_resident_tracking_mirrors_primary_public_status_without_leaking_pii(): void
    {
        $primary = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'in_progress',
            'reporter_name' => 'Secret Primary Resident',
            'reporter_contact' => '09171112222',
            'description' => 'Original detailed description of street cave-in.',
        ]);

        $child = Report::factory()->create([
            'category_id' => $this->category->id,
            'status' => 'submitted',
            'primary_report_id' => $primary->id,
            'reporter_name' => 'Child Reporter Citizen',
            'reporter_contact' => '09183334444',
            'description' => 'Pothole in front of my gate.',
        ]);

        // Add an internal note status log to primary
        StatusLog::create([
            'report_id' => $primary->id,
            'from_status' => 'routed',
            'to_status' => 'in_progress',
            'note' => 'Internal sensitive notes: dispatched engineer John.',
            'visible_to_resident' => false,
            'user_id' => $this->admin->id,
        ]);

        // Add a public status log to primary
        StatusLog::create([
            'report_id' => $primary->id,
            'from_status' => 'routed',
            'to_status' => 'in_progress',
            'update_title' => 'Crews Dispatched',
            'note' => 'Road repair equipment has arrived on site.',
            'visible_to_resident' => true,
            'user_id' => $this->admin->id,
        ]);

        $response = $this->get(route('track.show', ['trackingCode' => $child->tracking_code, 'key' => $child->access_key]));
        $response->assertOk();

        // Shows mirrored public status and public update
        $response->assertSee('In Progress');
        $response->assertSee('Road repair equipment has arrived on site.');

        // NEVER reveals primary reporter's PII, tracking code, or internal notes
        $response->assertDontSee('Secret Primary Resident');
        $response->assertDontSee('09171112222');
        $response->assertDontSee('Internal sensitive notes');
        $response->assertDontSee($primary->tracking_code);
    }

    public function test_detection_skips_emergencies_and_sensitive_categories(): void
    {
        $duplicateService = app(DuplicateService::class);

        // 1. Candidate in sensitive category (e.g. VAWC)
        $sensitiveReport = Report::factory()->create([
            'category_id' => $this->sensitiveCategory->id,
            'purok_id' => $this->purok->id,
            'status' => 'submitted',
            'description' => 'Domestic disturbance report.',
        ]);
        Report::factory()->create([
            'category_id' => $this->sensitiveCategory->id,
            'purok_id' => $this->purok->id,
            'status' => 'under_review',
            'description' => 'Domestic disturbance nearby.',
        ]);

        $suggestionsSensitive = $duplicateService->findAndStoreDuplicateSuggestions($sensitiveReport);
        $this->assertEmpty($suggestionsSensitive);
        $this->assertDatabaseMissing('report_links', ['concern_id' => $sensitiveReport->id]);

        // 2. Candidate marked as emergency
        $emergencyReport = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'status' => 'emergency_flagged',
            'is_emergency' => true,
            'description' => 'Flash flood emergency life in danger.',
        ]);
        Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'status' => 'under_review',
            'description' => 'Heavy flood water.',
        ]);

        $suggestionsEmergency = $duplicateService->findAndStoreDuplicateSuggestions($emergencyReport);
        $this->assertEmpty($suggestionsEmergency);
        $this->assertDatabaseMissing('report_links', ['concern_id' => $emergencyReport->id]);
    }

    public function test_detection_runs_rules_and_dispatches_ai_scoring_job(): void
    {
        Queue::fake();

        $duplicateService = app(DuplicateService::class);

        $existing = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'lat' => 6.9214,
            'lng' => 122.0790,
            'landmark' => 'Near Camins Market',
            'status' => 'under_review',
            'description' => 'Clogged open drainage canal on Governor Camins overflowing with trash.',
            'created_at' => now()->subDays(2),
        ]);

        $newConcern = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'lat' => 6.9214,
            'lng' => 122.0790,
            'landmark' => 'Near Camins Market',
            'status' => 'submitted',
            'description' => 'Clogged open drainage canal on Governor Camins overflowing with garbage.',
            'created_at' => now(),
        ]);

        $suggestions = $duplicateService->findAndStoreDuplicateSuggestions($newConcern);

        $this->assertNotEmpty($suggestions);
        $this->assertDatabaseHas('report_links', [
            'concern_id' => $newConcern->id,
            'primary_concern_id' => $existing->id,
            'relationship_type' => ReportLink::TYPE_DUPLICATE,
            'status' => ReportLink::STATUS_SUGGESTED,
        ]);

        Queue::assertPushed(ScoreDuplicateCandidatesJob::class, function ($job) use ($newConcern) {
            return $job->reportId === $newConcern->id;
        });
    }

    public function test_dismissed_suggestion_is_never_recreated_on_detection_rerun(): void
    {
        $duplicateService = app(DuplicateService::class);
        $linkService = app(ReportLinkService::class);

        $existing = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'lat' => 6.9214,
            'lng' => 122.0790,
            'landmark' => 'Corner Streetlight',
            'status' => 'under_review',
            'description' => 'Street lamp broken at corner not lighting up.',
        ]);

        $newConcern = Report::factory()->create([
            'category_id' => $this->category->id,
            'purok_id' => $this->purok->id,
            'lat' => 6.9214,
            'lng' => 122.0790,
            'landmark' => 'Corner Streetlight',
            'status' => 'submitted',
            'description' => 'Street lamp broken at corner post defective.',
        ]);

        // First run creates suggestion
        $suggestions = $duplicateService->findAndStoreDuplicateSuggestions($newConcern);
        $this->assertCount(1, $suggestions);
        $link = $suggestions->first();

        // Staff dismisses the suggestion
        $linkService->dismissSuggestion($link, $this->admin, 'Different lamp post number.');
        $link->refresh();
        $this->assertSame(ReportLink::STATUS_DISMISSED, $link->status);

        // Re-run detection on newConcern
        $rerunSuggestions = $duplicateService->findAndStoreDuplicateSuggestions($newConcern);
        $this->assertEmpty($rerunSuggestions);

        // There remains only 1 link and it stays dismissed
        $this->assertSame(1, ReportLink::where('concern_id', $newConcern->id)->count());
        $this->assertSame(ReportLink::STATUS_DISMISSED, ReportLink::where('concern_id', $newConcern->id)->value('status'));
    }
}
