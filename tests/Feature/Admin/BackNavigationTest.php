<?php

namespace Tests\Feature\Admin;

use App\Models\ComplaintIntake;
use App\Models\Permission;
use App\Models\Report;
use App\Models\User;
use App\Support\BackNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BackNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $user = User::factory()->staff()->create();
        foreach (['reports.view', 'cases.view', 'cases.create', 'cases.edit'] as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'cases']);
            $user->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $user;
    }

    public function test_report_links_include_return_to_and_blotter_create_uses_dynamic_back_and_cancel(): void
    {
        $staff = $this->staff();
        $report = Report::factory()->create(['status' => 'under_review']);
        $reportPath = '/admin/reports/'.$report->id;

        $this->actingAs($staff)
            ->get($reportPath)
            ->assertOk()
            ->assertSee('returnTo='.urlencode($reportPath), false);

        $this->actingAs($staff)
            ->get(route('admin.blotter.create', ['source_report_id' => $report->id, 'returnTo' => $reportPath]))
            ->assertOk()
            ->assertSee('href="'.$reportPath.'"', false)
            ->assertSee('← Back to Concern Report');
    }

    public function test_registry_filters_and_pagination_are_preserved_on_back_and_cancel(): void
    {
        $staff = $this->staff();

        $blotterReturn = '/admin/blotter?status=recorded&page=2';
        $this->actingAs($staff)
            ->get($blotterReturn)
            ->assertOk()
            ->assertSee('returnTo='.urlencode($blotterReturn), false);

        $this->actingAs($staff)
            ->get(route('admin.blotter.create', ['returnTo' => $blotterReturn]))
            ->assertOk()
            ->assertSee('href="'.e($blotterReturn).'"', false)
            ->assertSee('← Back to Blotter Registry');

        $complaintReturn = '/admin/complaints?status=pending&search=drainage';
        $this->actingAs($staff)
            ->get($complaintReturn)
            ->assertOk()
            ->assertSee('returnTo='.urlencode($complaintReturn), false);

        $this->actingAs($staff)
            ->get(route('admin.complaints.create', ['returnTo' => $complaintReturn]))
            ->assertOk()
            ->assertSee('href="'.e($complaintReturn).'"', false)
            ->assertSee('← Back to Complaints Intake');
    }

    public function test_case_create_from_complaint_uses_complaint_return_target_and_label(): void
    {
        $staff = $this->staff();
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-9001',
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Pedro Santos',
            'respondent_address' => 'Purok 2',
            'incident_narrative' => 'Fence blocked the pathway.',
            'what_happened' => 'Fence blocked the pathway.',
            'source' => 'walk_in',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $complaintPath = '/admin/complaints/'.$complaint->id;

        $report = Report::factory()->create(['status' => 'under_review']);
        $reportPath = '/admin/reports/'.$report->id;

        // Decision D-6 redirect from /admin/cases/create?source_report_id=... preserves returnTo
        $this->actingAs($staff)
            ->get(route('admin.cases.create', ['source_report_id' => $report->id, 'returnTo' => $reportPath]))
            ->assertRedirect(route('admin.complaints.create', ['source_report_id' => $report->id, 'returnTo' => $reportPath]));

        // Rendering the cases.create view directly resolves returnTo for breadcrumb & Cancel
        $casesRequest = Request::create('/admin/cases/create', 'GET', ['returnTo' => $complaintPath]);
        $backNav = BackNavigation::resolve($casesRequest, route('admin.cases.index'), '← Back to Cases');
        $this->assertSame($complaintPath, $backNav['url']);
        $this->assertSame('← Back to Complaint', $backNav['label']);
    }

    public function test_direct_visit_and_malicious_or_loop_return_to_fall_back_to_defaults(): void
    {
        $staff = $this->staff();

        // Direct visit with no returnTo and no Referer
        $this->actingAs($staff)
            ->get(route('admin.blotter.create'))
            ->assertOk()
            ->assertSee('href="'.route('admin.blotter.index').'"', false)
            ->assertSee('← Back to Blotter Registry');

        $this->actingAs($staff)
            ->get(route('admin.complaints.create'))
            ->assertOk()
            ->assertSee('href="'.route('admin.complaints.index').'"', false)
            ->assertSee('← Back to Complaints Intake');

        // Malicious or self-loop returnTo targets are rejected
        foreach (['https://evil.com', '//evil.com', 'javascript:alert(1)', '/\\evil.com', '/admin/blotter/create'] as $bad) {
            $this->assertNull(BackNavigation::sanitizeInternalPath($bad, '/admin/blotter/create'));

            $this->actingAs($staff)
                ->get(route('admin.blotter.create', ['returnTo' => $bad]))
                ->assertOk()
                ->assertSee('href="'.route('admin.blotter.index').'"', false)
                ->assertDontSee('evil.com');
        }
    }

    public function test_same_origin_referer_is_used_when_return_to_is_omitted_and_external_referer_is_ignored(): void
    {
        $staff = $this->staff();
        $report = Report::factory()->create(['status' => 'under_review']);
        $sameOriginReferer = url('/admin/reports/'.$report->id);

        $this->actingAs($staff)
            ->withHeader('Referer', $sameOriginReferer)
            ->get(route('admin.complaints.create', ['source_report_id' => $report->id]))
            ->assertOk()
            ->assertSee('href="/admin/reports/'.$report->id.'"', false)
            ->assertSee('← Back to Concern Report');

        $this->actingAs($staff)
            ->withHeader('Referer', 'https://external.example.com/phishing')
            ->get(route('admin.complaints.create'))
            ->assertOk()
            ->assertSee('href="'.route('admin.complaints.index').'"', false)
            ->assertDontSee('external.example.com');
    }
}
