<?php

namespace Tests\Feature;

use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportQueueTest extends TestCase
{
    use RefreshDatabase;

    private function staffWithReportsView(array $attributes = []): User
    {
        $staff = User::factory()->create(array_merge(['role' => 'staff'], $attributes));
        $staff->permissions()->sync([
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Resident Reports Queue', 'group' => 'reports'])->id,
        ]);

        return $staff;
    }

    public function test_queue_groups_lifecycle_statuses_and_filters_emergencies_independently(): void
    {
        $staff = $this->staffWithReportsView();
        $newReport = Report::factory()->create([
            'tracking_code' => 'BRG-NEW001',
            'status' => 'under_review',
        ]);
        $submittedReport = Report::factory()->create([
            'tracking_code' => 'BRG-SUBMIT1',
            'status' => 'submitted',
        ]);
        $routedReport = Report::factory()->create([
            'tracking_code' => 'BRG-ROUTED1',
            'status' => 'routed',
        ]);
        $emergencyActiveReport = Report::factory()->create([
            'tracking_code' => 'BRG-EMERG01',
            'status' => 'in_progress',
            'is_emergency' => true,
        ]);
        $resolvedReport = Report::factory()->create([
            'tracking_code' => 'BRG-RESOLVED',
            'status' => 'resolved',
        ]);
        $referredReport = Report::factory()->create([
            'tracking_code' => 'BRG-REFERRED',
            'status' => 'referred',
        ]);
        $mergedReport = Report::factory()->create([
            'tracking_code' => 'BRG-MERGED1',
            'status' => 'merged',
        ]);
        $noActionReport = Report::factory()->create([
            'tracking_code' => 'BRG-SCOPE001',
            'status' => 'no_action',
            'no_action_reason' => 'not_barangay_matter',
        ]);
        $legacyEmergencyReport = Report::factory()->create([
            'tracking_code' => 'BRG-LEGACY1',
            'status' => 'emergency_flagged',
            'is_emergency' => true,
        ]);

        $inProgressResponse = $this->actingAs($staff)
            ->get(route('admin.reports.index', ['stage' => 'in_progress']))
            ->assertOk()
            ->assertSee('All')
            ->assertSee('Needs review')
            ->assertSee('In progress')
            ->assertSee('Waiting on others')
            ->assertSee('Done')
            ->assertSee('My cases')
            ->assertSee('Overdue')
            ->assertSee('Emergency')
            ->assertSee('Next Action')
            ->assertSee('id="mobile-stage"', false)
            ->assertSee($routedReport->tracking_code)
            ->assertSee($emergencyActiveReport->tracking_code)
            ->assertDontSee($newReport->tracking_code)
            ->assertDontSee($resolvedReport->tracking_code)
            ->assertDontSee($mergedReport->tracking_code);

        $this->assertSame(2, $inProgressResponse->viewData('reports')->total());
        $this->assertSame(2, $inProgressResponse->viewData('stageCounts')->get('in_progress'));
        $this->assertSame(9, $inProgressResponse->viewData('stageCounts')->get('all'));
        $this->assertSame(2, $inProgressResponse->viewData('emergencyCount'));

        $needsReviewResponse = $this->get(route('admin.reports.index', ['stage' => 'needs_review']))
            ->assertOk()
            ->assertSee($newReport->tracking_code)
            ->assertSee($submittedReport->tracking_code)
            ->assertDontSee($routedReport->tracking_code);

        $this->assertSame(2, $needsReviewResponse->viewData('reports')->total());

        $doneResponse = $this->get(route('admin.reports.index', ['stage' => 'done']))
            ->assertOk()
            ->assertSee($resolvedReport->tracking_code)
            ->assertSee($mergedReport->tracking_code)
            ->assertSee($noActionReport->tracking_code)
            ->assertDontSee($routedReport->tracking_code)
            ->assertDontSee($referredReport->tracking_code);

        $this->assertSame(3, $doneResponse->viewData('reports')->total());

        $waitingResponse = $this->get(route('admin.reports.index', ['stage' => 'waiting']))
            ->assertOk()
            ->assertSee($referredReport->tracking_code)
            ->assertDontSee($routedReport->tracking_code);

        $this->assertSame(1, $waitingResponse->viewData('reports')->total());

        $emergencyResponse = $this->get(route('admin.reports.index', [
            'stage' => 'in_progress',
            'emergency' => '1',
        ]))->assertOk()
            ->assertSee($emergencyActiveReport->tracking_code)
            ->assertDontSee($routedReport->tracking_code)
            ->assertDontSee($legacyEmergencyReport->tracking_code);

        $this->assertSame(1, $emergencyResponse->viewData('reports')->total());

        $allEmergenciesResponse = $this->get(route('admin.reports.index', [
            'stage' => 'all',
            'emergency' => '1',
        ]))->assertOk()
            ->assertSee($emergencyActiveReport->tracking_code)
            ->assertSee($legacyEmergencyReport->tracking_code)
            ->assertDontSee($routedReport->tracking_code);

        $this->assertSame(2, $allEmergenciesResponse->viewData('reports')->total());

        $mergedResponse = $this->get(route('admin.reports.index', [
            'stage' => 'done',
            'status' => 'merged',
        ]))->assertOk()
            ->assertSee($mergedReport->tracking_code)
            ->assertDontSee($resolvedReport->tracking_code)
            ->assertDontSee($newReport->tracking_code);

        $this->assertSame(1, $mergedResponse->viewData('reports')->total());
    }

    public function test_queue_keeps_the_emergency_filter_visible_when_there_are_no_emergencies(): void
    {
        $staff = $this->staffWithReportsView();

        $response = $this->actingAs($staff)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Emergency')
            ->assertSee('aria-pressed="false"', false);

        $this->assertSame(0, $response->viewData('emergencyCount'));
    }

    public function test_workload_includes_referred_concerns_and_scopes_unassigned_counts_by_staff_office(): void
    {
        $officeA = PartnerAgency::create([
            'name' => 'Office A',
            'type' => 'internal',
            'is_internal' => true,
            'is_active' => true,
        ]);
        $officeB = PartnerAgency::create([
            'name' => 'Office B',
            'type' => 'internal',
            'is_internal' => true,
            'is_active' => true,
        ]);
        $staffA = $this->staffWithReportsView(['office_id' => $officeA->id, 'is_active' => true]);
        $otherStaff = $this->staffWithReportsView(['office_id' => $officeB->id, 'is_active' => true]);
        Report::factory()->create([
            'status' => 'referred',
            'assigned_to' => $staffA->id,
            'office_id' => $officeA->id,
        ]);
        Report::factory()->create([
            'status' => 'referred',
            'office_id' => $officeA->id,
        ]);
        Report::factory()->create([
            'status' => 'referred',
            'office_id' => $officeB->id,
        ]);
        Report::factory()->create([
            'status' => 'resolved',
            'assigned_to' => $staffA->id,
            'office_id' => $officeA->id,
        ]);
        $agency = PartnerAgency::create([
            'name' => 'External Agency',
            'type' => 'external',
            'is_external' => true,
            'is_active' => true,
        ]);
        Referral::create([
            'office_id' => $agency->id,
            'referral_text' => 'Scheduled follow-up for staff A.',
            'status' => 'sent',
            'follow_up_at' => now()->addDay(),
            'follow_up_owner_id' => $staffA->id,
        ]);
        Referral::create([
            'office_id' => $agency->id,
            'referral_text' => 'Closed follow-up should not be counted.',
            'status' => 'closed',
            'follow_up_at' => now()->subDay(),
            'follow_up_owner_id' => $staffA->id,
        ]);
        Referral::create([
            'office_id' => $agency->id,
            'referral_text' => 'Unassigned follow-up.',
            'status' => 'acknowledged',
            'follow_up_at' => now()->addDays(2),
        ]);
        Referral::create([
            'office_id' => $agency->id,
            'referral_text' => 'Scheduled follow-up for another staff member.',
            'status' => 'prepared',
            'follow_up_at' => now()->addDays(3),
            'follow_up_owner_id' => $otherStaff->id,
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $adminResponse = $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk();
        $adminWorkload = $adminResponse->viewData('workload');

        $this->assertSame(1, collect($adminWorkload['staff'])->firstWhere('id', $staffA->id)['count']);
        $this->assertSame(1, collect($adminWorkload['staff'])->firstWhere('id', $staffA->id)['referral_follow_ups']);
        $this->assertSame(1, collect($adminWorkload['staff'])->firstWhere('id', $otherStaff->id)['referral_follow_ups']);
        $this->assertSame(2, collect($adminWorkload['offices'])->firstWhere('id', $officeA->id)['count']);
        $this->assertSame(2, $adminWorkload['unassigned']);
        $this->assertSame(1, $adminWorkload['unassigned_referral_follow_ups']);
        $adminResponse->assertSee('referral follow-ups');

        $staffWorkload = $this->actingAs($staffA)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->viewData('workload');

        $this->assertSame(1, $staffWorkload['own']['count']);
        $this->assertSame(1, $staffWorkload['own']['referral_follow_ups']);
        $this->assertCount(1, $staffWorkload['offices']);
        $this->assertSame($officeA->id, $staffWorkload['offices'][0]['id']);
        $this->assertSame(2, $staffWorkload['offices'][0]['count']);
        $this->assertSame(1, $staffWorkload['unassigned']);
        $this->assertNull($staffWorkload['unassigned_referral_follow_ups']);
    }

    public function test_queue_attention_filter_returns_overdue_or_high_priority_open_reports_once(): void
    {
        $staff = $this->staffWithReportsView();
        $overlap = Report::factory()->create([
            'tracking_code' => 'BRG-ATTN001',
            'status' => 'in_progress',
            'urgency' => 'High',
            'due_at' => now()->subHour(),
        ]);
        $overdue = Report::factory()->create([
            'tracking_code' => 'BRG-ATTN002',
            'status' => 'routed',
            'urgency' => 'Low',
            'due_at' => now()->subHour(),
        ]);
        $highPriority = Report::factory()->create([
            'tracking_code' => 'BRG-ATTN003',
            'status' => 'under_review',
            'urgency' => 'Critical',
        ]);
        $submittedHigh = Report::factory()->create([
            'tracking_code' => 'BRG-ATTN004',
            'status' => 'submitted',
            'urgency' => 'High',
        ]);
        $closedHigh = Report::factory()->create([
            'tracking_code' => 'BRG-ATTN005',
            'status' => 'resolved',
            'urgency' => 'Critical',
            'due_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($staff)
            ->get(route('admin.reports.index', ['attention' => '1']))
            ->assertOk()
            ->assertSee($overlap->tracking_code)
            ->assertSee($overdue->tracking_code)
            ->assertSee($highPriority->tracking_code)
            ->assertDontSee($submittedHigh->tracking_code)
            ->assertDontSee($closedHigh->tracking_code);

        $this->assertSame(3, $response->viewData('reports')->total());
    }

    public function test_queue_awaiting_review_filter_matches_submitted_and_under_review_statuses(): void
    {
        $staff = $this->staffWithReportsView();
        $submitted = Report::factory()->create([
            'tracking_code' => 'BRG-REVIEW01',
            'status' => 'submitted',
        ]);
        $underReview = Report::factory()->create([
            'tracking_code' => 'BRG-REVIEW02',
            'status' => 'under_review',
        ]);
        $reopened = Report::factory()->create([
            'tracking_code' => 'BRG-REVIEW03',
            'status' => 'reopened',
        ]);

        $response = $this->actingAs($staff)
            ->get(route('admin.reports.index', ['awaiting_review' => '1']))
            ->assertOk()
            ->assertSee($submitted->tracking_code)
            ->assertSee($underReview->tracking_code)
            ->assertDontSee($reopened->tracking_code);

        $this->assertSame(2, $response->viewData('reports')->total());
    }

    public function test_compact_queue_rows_layout_and_priority_badges(): void
    {
        $staff = $this->staffWithReportsView([
            'name' => 'Hon. Eduardo V. Alvarez',
        ]);

        $criticalReport = Report::factory()->create([
            'tracking_code' => 'BRG-CRIT01',
            'status' => 'under_review',
            'urgency' => 'critical',
            'assigned_to' => $staff->id,
            'due_at' => now()->subHours(4),
        ]);

        $highReport = Report::factory()->create([
            'tracking_code' => 'BRG-HIGH01',
            'status' => 'submitted',
            'urgency' => 'high',
            'assigned_to' => null,
        ]);

        $mediumReport = Report::factory()->create([
            'tracking_code' => 'BRG-MED001',
            'status' => 'submitted',
            'urgency' => 'medium',
            'assigned_to' => null,
        ]);

        $lowReport = Report::factory()->create([
            'tracking_code' => 'BRG-LOW001',
            'status' => 'submitted',
            'urgency' => 'low',
            'assigned_to' => null,
        ]);

        $response = $this->actingAs($staff)
            ->get(route('admin.reports.index'))
            ->assertOk();

        // Row link target
        $response->assertSee(route('admin.reports.show', $criticalReport), false);
        $response->assertSee(route('admin.reports.show', $highReport), false);

        // Priority badges: rendered for High and Critical
        $response->assertSee('<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-700 uppercase tracking-wide shrink-0">Critical</span>', false);
        $response->assertSee('<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 uppercase tracking-wide shrink-0">High</span>', false);

        // Priority badges NOT shown for Medium or Low
        $response->assertDontSee('uppercase tracking-wide shrink-0">Medium</span>', false);
        $response->assertDontSee('uppercase tracking-wide shrink-0">Low</span>', false);

        // sr-only priority text on every row
        $response->assertSee('<span class="sr-only">Priority: Critical</span>', false);
        $response->assertSee('<span class="sr-only">Priority: High</span>', false);
        $response->assertSee('<span class="sr-only">Priority: Medium</span>', false);
        $response->assertSee('<span class="sr-only">Priority: Low</span>', false);

        // Row left stripe classes for Critical and High
        $response->assertSee('border-l-4 border-l-red-600', false);
        $response->assertSee('border-l-4 border-l-amber-500', false);

        // Initials fallback strips honorifics and limits to at most 2 characters ("Hon. Eduardo V. Alvarez" -> "EA", not "HEVA")
        $response->assertSee('>EA</span>', false);
        $response->assertDontSee('>HEVA</span>', false);

        // Unassigned avatar uses dash fallback
        $response->assertSee('>—</span>', false);

        // Kebab menu is present on each row with accessible toggle button
        $response->assertSee('aria-label="More actions for '.$criticalReport->tracking_code.'"', false);
        $response->assertSee('aria-label="More actions for '.$highReport->tracking_code.'"', false);

        // Overdue text rendered in Next Action cell
        $response->assertSee('title="Overdue"', false);
    }
}
