<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DuplicateSuggestion;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private function staffWithDashboardView(array $additionalPermissions = []): User
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $permissions = ['dashboard.view', ...$additionalPermissions];
        $staff->permissions()->sync([
            ...array_map(
                fn (string $slug): int => Permission::firstOrCreate(
                    ['slug' => $slug],
                    ['label' => $slug, 'group' => 'dashboard']
                )->id,
                $permissions
            ),
        ]);

        return $staff;
    }

    public function test_dashboard_shows_metrics_charts_and_pending_items_in_tables(): void
    {
        $this->freezeTime();
        $staff = $this->staffWithDashboardView(['reports.view', 'referrals.manage']);
        $priorityReport = Report::factory()->create([
            'status' => 'in_progress',
            'urgency' => 'High',
            'priority_score' => 80,
        ]);
        Report::factory()->create([
            'status' => 'resolved',
            'created_at' => now()->subHours(6),
            'resolved_at' => now(),
        ]);
        Report::factory()->create([
            'status' => 'resolved',
            'created_at' => now()->subHours(12),
            'resolved_at' => now(),
        ]);
        $unreviewedReport = Report::factory()->create(['status' => 'submitted']);
        $candidateReport = Report::factory()->create(['status' => 'under_review']);
        $emergencyReport = Report::factory()->create(['status' => 'emergency_flagged']);
        $office = Office::create([
            'name' => 'City Engineering',
            'type' => 'city',
            'is_internal' => false,
        ]);
        DuplicateSuggestion::create([
            'report_id' => $unreviewedReport->id,
            'candidate_id' => $candidateReport->id,
            'score' => 0.85,
            'decision' => 'pending',
        ]);
        Referral::create([
            'report_id' => $priorityReport->id,
            'office_id' => $office->id,
            'referral_text' => 'Please assess this concern.',
            'status' => 'prepared',
        ]);

        $response = $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('data-dashboard-tabs', false)
            ->assertSee('Operational metrics')
            ->assertSee('Reports by category')
            ->assertSee('Needs attention')
            ->assertSee($priorityReport->tracking_code)
            ->assertDontSee($unreviewedReport->tracking_code)
            ->assertSee('Pending duplicates')
            ->assertSee('Referrals needing attention')
            ->assertSee($office->name)
            ->assertSee('9 h avg resolution')
            ->assertSee('emergency report')
            ->assertSee(route('admin.reports.index', ['attention' => '1']), false)
            ->assertSee('View chart data as a table')
            ->assertSee('role="link"', false)
            ->assertSee('tabindex="0"', false)
            ->assertSee('onkeydown="if(event.key===\'Enter\'', false);

        $this->assertSame(2, substr_count($response->getContent(), 'data-table-cards'));
    }

    public function test_dashboard_only_access_exposes_aggregate_metrics_not_report_or_referral_records(): void
    {
        $staff = $this->staffWithDashboardView();
        $report = Report::factory()->create([
            'tracking_code' => 'BRG-PRIVATE1',
            'description' => 'Private report details must not appear.',
            'status' => 'in_progress',
            'urgency' => 'High',
        ]);
        $office = Office::create([
            'name' => 'Private Referral Office',
            'type' => 'city',
            'is_internal' => false,
        ]);
        Referral::create([
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Private referral details.',
            'status' => 'prepared',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Needs attention')
            ->assertDontSee($report->tracking_code)
            ->assertDontSee('Private report details must not appear.')
            ->assertDontSee('Referrals needing attention')
            ->assertDontSee(route('admin.reports.index', ['attention' => '1']), false)
            ->assertViewHas('needsAttentionReports', fn ($reports): bool => $reports->isEmpty())
            ->assertViewHas('pendingReferrals', fn ($referrals): bool => $referrals->isEmpty())
            ->assertViewHas('caseMetrics', fn (?array $metrics): bool => $metrics === null);
    }

    public function test_dashboard_counts_overlapping_needs_attention_conditions_once(): void
    {
        $this->freezeTime();
        $staff = $this->staffWithDashboardView();
        Report::factory()->create([
            'status' => 'in_progress',
            'urgency' => 'High',
            'due_at' => now()->subHour(),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', function (array $counts): bool {
                $this->assertSame(1, $counts['overdue']);
                $this->assertSame(1, $counts['high_or_critical']);
                $this->assertSame(1, $counts['needs_attention'] ?? null);

                return true;
            });
    }

    public function test_dashboard_shows_no_average_resolution_when_no_reports_are_resolved(): void
    {
        $staff = $this->staffWithDashboardView();
        Report::factory()->create(['status' => 'submitted']);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('averageResolutionHours', function (?float $averageHours): bool {
                $this->assertSame(null, $averageHours);

                return true;
            });
    }

    public function test_dashboard_average_resolution_excludes_negative_durations(): void
    {
        $this->freezeTime();
        $staff = $this->staffWithDashboardView();
        Report::factory()->create([
            'status' => 'resolved',
            'created_at' => now()->subHours(6),
            'resolved_at' => now(),
        ]);
        Report::factory()->create([
            'status' => 'resolved',
            'created_at' => now(),
            'resolved_at' => now()->subHours(12),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('averageResolutionHours', function (?float $averageHours): bool {
                $this->assertSame(6.0, $averageHours);

                return true;
            });
    }

    public function test_dashboard_sends_only_aggregate_counts_to_gemini(): void
    {
        $staff = $this->staffWithDashboardView();
        Report::factory()->create([
            'reporter_name' => 'Private Demo Name',
            'reporter_contact' => '09171234567',
            'reporter_email' => 'private@example.test',
            'description' => 'Private description for dashboard test.',
        ]);
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'gemini-test',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => '{"insights":["Review incoming reports promptly."]}']],
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Review incoming reports promptly.');

        $payload = null;
        Http::assertSent(function (Request $request) use (&$payload): bool {
            $payload = $request->data();

            return true;
        });

        $requestBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Private Demo Name', $requestBody);
        $this->assertStringNotContainsString('09171234567', $requestBody);
        $this->assertStringNotContainsString('private@example.test', $requestBody);
        $this->assertStringNotContainsString('Private description for dashboard test.', $requestBody);
    }

    public function test_dashboard_shows_friendly_insights_fallback_when_gemini_is_not_configured(): void
    {
        $staff = $this->staffWithDashboardView();
        config(['services.gemini.key' => '']);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Insights are temporarily unavailable.');
    }

    public function test_dashboard_charts_show_empty_states_when_there_are_no_reports(): void
    {
        $staff = $this->staffWithDashboardView();

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Reports by category')
            ->assertSee('Reports by status')
            ->assertSee('Submission trend by week')
            ->assertSee('Reports by purok')
            ->assertSee('Urgency breakdown')
            ->assertSee('No reports yet.');
    }

    public function test_dashboard_chart_data_excludes_emergency_reports_from_category_and_urgency(): void
    {
        $staff = $this->staffWithDashboardView();
        $category = Category::create([
            'name' => 'Drainage',
            'slug' => 'drainage',
            'risk_weight' => 1,
            'is_active' => true,
        ]);
        $purok = Purok::factory()->create(['name' => 'Purok 4']);
        Report::factory()->create([
            'category_id' => $category->id,
            'purok_id' => $purok->id,
            'status' => 'submitted',
            'urgency' => 'High',
        ]);
        Report::factory()->create([
            'category_id' => $category->id,
            'purok_id' => $purok->id,
            'status' => 'emergency_flagged',
            'urgency' => 'Critical',
            'is_emergency' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('chartData', function (array $chartData): bool {
                $this->assertSame(['Drainage'], $chartData['category']['labels']);
                $this->assertSame([1], $chartData['category']['counts']);
                $this->assertSame(1, $chartData['status']['counts'][array_search(
                    'Emergency Flagged',
                    $chartData['status']['labels'],
                    true
                )]);
                $this->assertSame(['Low', 'Medium', 'High', 'Critical'], $chartData['urgency']['labels']);
                $this->assertSame([0, 0, 1, 0], $chartData['urgency']['counts']);
                $this->assertSame(['Purok 4'], $chartData['purok']['labels']);
                $this->assertSame([2], $chartData['purok']['counts']);
                $this->assertSame(2, array_sum($chartData['trend']['counts']));

                return true;
            });
    }

    public function test_dashboard_applies_date_status_and_dimension_filters_to_its_metrics(): void
    {
        $this->freezeTime();
        $staff = $this->staffWithDashboardView(['reports.view']);
        $category = Category::create([
            'name' => 'Drainage',
            'slug' => 'drainage',
            'risk_weight' => 1,
            'is_active' => true,
        ]);
        $office = Office::create([
            'name' => 'Public Works',
            'type' => 'barangay',
            'is_internal' => true,
        ]);

        Report::factory()->create([
            'status' => 'resolved',
            'category_id' => $category->id,
            'office_id' => $office->id,
            'is_emergency' => false,
            'created_at' => now()->subDays(3),
            'resolved_at' => now(),
        ]);
        Report::factory()->create([
            'status' => 'submitted',
            'category_id' => $category->id,
            'office_id' => $office->id,
            'is_emergency' => false,
            'created_at' => now()->subDays(2),
        ]);
        Report::factory()->create([
            'status' => 'resolved',
            'category_id' => $category->id,
            'office_id' => $office->id,
            'is_emergency' => false,
            'created_at' => now()->subDays(20),
            'resolved_at' => now(),
        ]);
        Report::factory()->create([
            'status' => 'emergency_flagged',
            'category_id' => $category->id,
            'office_id' => $office->id,
            'is_emergency' => true,
            'created_at' => now()->subDays(1),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard', [
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'status' => 'resolved',
                'current_category_id' => $category->id,
                'office_id' => $office->id,
                'emergency' => '0',
            ]))
            ->assertOk()
            ->assertViewHas('counts', function (array $counts): bool {
                $this->assertSame(2, $counts['submitted']);
                $this->assertSame(1, $counts['resolved']);

                return true;
            })
            ->assertViewHas('chartData', function (array $chartData): bool {
                $this->assertSame(['Drainage'], $chartData['category']['labels']);
                $this->assertSame([1], $chartData['category']['counts']);
                $this->assertSame(1, array_sum($chartData['trend']['counts']));

                return true;
            })
            ->assertViewHas('averageResolutionHours', 72.0);
    }

    public function test_invalid_dashboard_date_range_is_reported_in_the_filter_panel(): void
    {
        $staff = $this->staffWithDashboardView();

        $this->actingAs($staff)
            ->followingRedirects()
            ->get(route('admin.dashboard', [
                'date_from' => '2026-02-01',
                'date_to' => '2026-01-31',
            ]))
            ->assertOk()
            ->assertSee('Some report filters were not applied')
            ->assertSee('date to field must be a date after or equal to date from');
    }
}
