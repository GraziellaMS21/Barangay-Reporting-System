<?php

namespace Tests\Feature\People;

use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\GeneratedReport;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Support\CaseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsCenterTest extends TestCase
{
    use RefreshDatabase;

    private FiscalYear $fy;

    private CaseType $caseType;

    private Purok $purok;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['slug' => 'reports_center.view', 'label' => 'View Reports Center', 'group' => 'reports_center'],
            ['slug' => 'reports_center.export', 'label' => 'Export Reports', 'group' => 'reports_center'],
            ['slug' => 'cases.view', 'label' => 'View Cases', 'group' => 'cases'],
            ['slug' => 'cases.view_confidential', 'label' => 'View Confidential Cases', 'group' => 'cases'],
            ['slug' => 'personnel.manage', 'label' => 'Manage Personnel & Positions', 'group' => 'personnel'],
            ['slug' => 'referrals.manage', 'label' => 'Manage External Referrals', 'group' => 'referrals'],
            ['slug' => 'audit.view', 'label' => 'View Audit Log', 'group' => 'audit'],
        ] as $perm) {
            Permission::firstOrCreate(['slug' => $perm['slug']], $perm);
        }

        $this->fy = FiscalYear::firstOrFail();
        $this->purok = Purok::factory()->create(['name' => 'Purok 1']);
        $this->category = Category::create([
            'name' => 'Sanitation',
            'slug' => 'sanitation',
            'is_active' => true,
        ]);
        $this->caseType = CaseType::create([
            'name' => 'Physical Injury',
            'slug' => 'physical_injury',
            'is_active' => true,
        ]);
    }

    public function test_reports_center_catalog_and_canonical_reports_render_and_respect_confidential_case_rules(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $analyst = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $analyst->permissions()->sync(
            Permission::whereIn('slug', [
                'reports_center.view',
                'reports_center.export',
                'cases.view',
                'personnel.manage',
                'referrals.manage',
            ])->pluck('id')
        );

        // 1 public case + 1 confidential case (encoded by admin)
        BarangayCase::create([
            'case_number' => '11-001-2026',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'title' => 'Public Dispute Case',
            'narrative' => 'Public case narrative text.',
            'filed_on' => '2026-11-10',
            'encoded_by' => $admin->id,
            'status' => CaseStatus::SETTLED,
            'is_confidential' => false,
        ]);

        BarangayCase::create([
            'case_number' => '11-002-2026',
            'fiscal_year_id' => $this->fy->id,
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok->id,
            'title' => 'Confidential VAWC Case',
            'narrative' => 'Confidential narrative text.',
            'filed_on' => '2026-11-12',
            'encoded_by' => $admin->id,
            'status' => CaseStatus::IN_MEDIATION,
            'is_confidential' => true,
        ]);

        Report::factory()->create([
            'fiscal_year_id' => $this->fy->id,
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'status' => 'resolved',
        ]);

        // Analyst without cases.view_confidential opens catalog
        $this->actingAs($analyst)
            ->get(route('admin.reports-center.index'))
            ->assertOk()
            ->assertSee('KP Accomplishment Report (DILG)')
            ->assertSee('Monthly Case Summary by Type (DILG)')
            ->assertSee('Concerns and Formal Records by Purok');

        // Case details and aggregates both respect confidential-case visibility.
        $this->actingAs($analyst)
            ->get(route('admin.reports-center.show', 'case_summary'))
            ->assertOk()
            ->assertSee('11-001-2026')
            ->assertDontSee('11-002-2026')
            ->assertSee('Total Cases (Visible)')
            ->assertSee('Visible Rows')
            ->assertSee('>1<', false);

        // Admin sees both rows in case_summary
        $this->actingAs($admin)
            ->get(route('admin.reports-center.show', 'case_summary'))
            ->assertOk()
            ->assertSee('11-001-2026')
            ->assertSee('11-002-2026')
            ->assertSee('>2<', false);

        // All canonical reports render for an appropriately authorized analyst.
        foreach ([
            'kp_accomplishment',
            'case_summary',
            'purok_category_matrix',
            'blotter_register',
            'complaint_intake_summary',
            'problem_reports_summary',
            'referral_register',
            'summons_log',
            'personnel_list',
            'year_over_year',
        ] as $reportKey) {
            $this->actingAs($analyst)
                ->get(route('admin.reports-center.show', $reportKey))
                ->assertOk();
        }
    }

    public function test_blotter_and_complaint_reports_keep_record_types_separate_and_omit_party_details(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $staff->permissions()->sync(
            Permission::whereIn('slug', ['reports_center.view', 'cases.view'])->pluck('id')
        );

        $recordingOfficer = User::factory()->create(['role' => 'staff', 'name' => 'Officer One']);
        $otherOfficer = User::factory()->create(['role' => 'staff', 'name' => 'Officer Two']);
        Blotter::create([
            'blotter_number' => 'BLOT-REPORT-001',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => '2026-11-12',
            'reported_at' => '2026-11-13 09:00:00',
            'purok_id' => $this->purok->id,
            'incident_type' => 'Noise complaint',
            'reporter_name' => 'Private Reporter Name',
            'respondent_name' => 'Private Respondent Name',
            'narrative' => 'Private blotter narrative.',
            'status' => 'recorded',
            'source' => 'concern_handoff',
            'recorded_by' => $recordingOfficer->id,
        ]);
        Blotter::create([
            'blotter_number' => 'BLOT-REPORT-002',
            'fiscal_year_id' => $this->fy->id,
            'incident_date' => '2026-11-14',
            'reported_at' => '2026-11-15 09:00:00',
            'purok_id' => $this->purok->id,
            'incident_type' => 'Noise complaint',
            'reporter_name' => 'Other Private Reporter',
            'narrative' => 'Other private blotter narrative.',
            'status' => 'recorded',
            'source' => 'manual',
            'recorded_by' => $otherOfficer->id,
        ]);

        ComplaintIntake::create([
            'complaint_number' => 'CMP-REPORT-001',
            'source' => 'walk_in',
            'complainant_name' => 'Private Complainant Name',
            'complainant_contact' => '09170000000',
            'complainant_address' => 'Private address',
            'respondent_name' => 'Private Respondent Name',
            'respondent_address' => 'Private respondent address',
            'what_happened' => 'Private complaint details.',
            'who_involved' => 'Private parties.',
            'when_happened' => '2026-11-12 09:00:00',
            'where_happened' => 'Private location.',
            'why_how_happened' => 'Private circumstances.',
            'rights_violated' => 'Private rights details.',
            'relief_requested' => 'Private requested relief.',
            'purok_id' => $this->purok->id,
            'status' => 'pending',
            'submitted_at' => '2026-11-13 10:00:00',
        ]);
        Report::factory()->create([
            'fiscal_year_id' => $this->fy->id,
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
        ]);

        $this->actingAs($staff)
            ->get(route('admin.reports-center.show', 'blotter_register'))
            ->assertOk()
            ->assertSee('BLOT-REPORT-001')
            ->assertSee('Incident Date')
            ->assertSee('Date recorded')
            ->assertDontSee('Private Reporter Name')
            ->assertDontSee('Private Respondent Name')
            ->assertDontSee('Private blotter narrative.');

        $this->get(route('admin.reports-center.show', [
            'key' => 'blotter_register',
            'recorded_by' => $recordingOfficer->id,
        ]))->assertOk()
            ->assertSee('BLOT-REPORT-001')
            ->assertDontSee('BLOT-REPORT-002');

        $this->get(route('admin.reports-center.show', [
            'key' => 'blotter_register',
            'date_basis' => 'incident',
            'date_from' => '2026-11-12',
            'date_to' => '2026-11-12',
        ]))->assertOk()->assertSee('BLOT-REPORT-001');

        $this->get(route('admin.reports-center.show', [
            'key' => 'blotter_register',
            'date_basis' => 'reported',
            'date_from' => '2026-11-12',
            'date_to' => '2026-11-12',
        ]))->assertOk()->assertDontSee('BLOT-REPORT-001');

        $this->get(route('admin.reports-center.show', 'complaint_intake_summary'))
            ->assertOk()
            ->assertSee('Complaint Intake Records')
            ->assertSee('1')
            ->assertDontSee('Private Complainant Name')
            ->assertDontSee('Private complaint details.');

        $this->get(route('admin.reports-center.show', 'purok_category_matrix'))
            ->assertOk()
            ->assertSee('Concern Submission Records')
            ->assertSee('Blotter Entries')
            ->assertSee('Complaint Intakes')
            ->assertSee('Barangay Cases')
            ->assertSee('Unknown / Unverified')
            ->assertDontSee('Combined Concerns');
    }

    public function test_sensitive_report_templates_require_their_record_permissions(): void
    {
        $viewer = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $viewer->permissions()->sync(
            Permission::where('slug', 'reports_center.view')->pluck('id')
        );

        $this->actingAs($viewer)
            ->get(route('admin.reports-center.show', 'blotter_register'))
            ->assertForbidden();

        $this->get(route('admin.reports-center.show', 'complaint_intake_summary'))
            ->assertForbidden();

        $this->get(route('admin.reports-center.show', 'personnel_list'))
            ->assertForbidden();

        $this->get(route('admin.reports-center.show', 'referral_register'))
            ->assertForbidden();

        $this->get(route('admin.reports-center.show', 'audit_activity'))
            ->assertForbidden();

        $exportViewer = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $exportViewer->permissions()->sync(
            Permission::whereIn('slug', ['reports_center.view', 'reports_center.export'])->pluck('id')
        );
        $this->actingAs($exportViewer)
            ->post(route('admin.reports-center.export', 'audit_activity'), [
                'format' => 'csv',
            ])->assertForbidden();

        $this->actingAs($viewer);
        $this->get(route('admin.reports-center.show', [
            'key' => 'purok_category_matrix',
            'print' => 1,
        ]))->assertForbidden();

        $this->post(route('admin.reports-center.export', 'purok_category_matrix'), [
            'format' => 'csv',
        ])->assertForbidden();
    }

    public function test_referral_report_aggregates_status_outcome_and_overdue_follow_up_records(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $staff->permissions()->sync(
            Permission::whereIn('slug', ['reports_center.view', 'referrals.manage'])->pluck('id')
        );
        $report = Report::factory()->create(['fiscal_year_id' => $this->fy->id]);
        $office = Office::create([
            'name' => 'External Health Office',
            'type' => 'city',
            'is_internal' => false,
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Prepared referral.',
            'status' => 'prepared',
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Sent referral.',
            'status' => 'sent',
            'sent_at' => now()->subDays(5),
            'follow_up_at' => now()->subDay(),
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Acknowledged referral.',
            'status' => 'acknowledged',
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Action taken referral.',
            'status' => 'action_taken',
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'Declined referral.',
            'status' => 'closed',
            'closed_at' => now(),
            'outcome' => 'declined',
        ]);
        Referral::create([
            'fiscal_year_id' => $this->fy->id,
            'report_id' => $report->id,
            'office_id' => $office->id,
            'referral_text' => 'No-response referral.',
            'status' => 'closed',
            'closed_at' => now(),
            'outcome' => 'no_response',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.reports-center.show', 'referral_register'))
            ->assertOk()
            ->assertSee('Prepared From')
            ->assertViewHas('summary', function (array $summary): bool {
                $this->assertSame(6, $summary['Total Referral Records']);
                $this->assertSame(1, $summary['Prepared (Not Sent)']);
                $this->assertSame(1, $summary['Sent']);
                $this->assertSame(1, $summary['Acknowledged']);
                $this->assertSame(1, $summary['Action Taken']);
                $this->assertSame(2, $summary['Closed']);
                $this->assertSame(1, $summary['Overdue Follow-ups']);
                $this->assertSame(1, $summary['Declined Outcomes']);
                $this->assertSame(1, $summary['No-response Outcomes']);

                return true;
            });

        $this->get(route('admin.reports-center.show', [
            'key' => 'referral_register',
            'status' => 'acknowledged',
        ]))
            ->assertOk()
            ->assertViewHas('summary', function (array $summary): bool {
                $this->assertSame(1, $summary['Total Referral Records']);
                $this->assertSame(1, $summary['Acknowledged']);
                $this->assertSame(0, $summary['Sent']);

                return true;
            });
    }

    public function test_audit_report_filters_by_event_date_and_omits_before_and_after_values(): void
    {
        $viewer = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $viewer->permissions()->sync(
            Permission::whereIn('slug', ['reports_center.view', 'reports_center.export', 'audit.view'])->pluck('id')
        );
        $actor = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $includedDate = now()->subDay();
        $includedAudit = $includedAudit = AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'report.generated',
            'model' => Report::class,
            'model_id' => 7301,
            'old_values' => ['private_value' => 'DO_NOT_EXPORT_PRIVATE_OLD'],
            'new_values' => ['private_value' => 'DO_NOT_EXPORT_PRIVATE_NEW'],
        ]);
        $includedAudit->created_at = $includedDate;
        $includedAudit->save();
        $excludedAudit = AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'report.downloaded',
            'model' => Report::class,
            'model_id' => 7302,
        ]);
        $excludedAudit->created_at = $includedDate->copy()->subDays(2);
        $excludedAudit->save();

        $filters = [
            'fiscal_year_id' => 'all',
            'date_from' => $includedDate->toDateString(),
            'date_to' => $includedDate->toDateString(),
        ];

        $this->actingAs($viewer)
            ->get(route('admin.reports-center.show', ['key' => 'audit_activity', ...$filters]))
            ->assertOk()
            ->assertSee($actor->name)
            ->assertSee('report.generated')
            ->assertSee('Report')
            ->assertSee((string) $includedAudit->model_id)
            ->assertDontSee('report.downloaded')
            ->assertDontSee('DO_NOT_EXPORT_PRIVATE_OLD')
            ->assertDontSee('DO_NOT_EXPORT_PRIVATE_NEW');

        $csvResponse = $this->post(route('admin.reports-center.export', 'audit_activity'), [
            ...$filters,
            'format' => 'csv',
        ]);

        $csvResponse->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertSee('report.generated');
        $this->assertStringNotContainsString('DO_NOT_EXPORT_PRIVATE_OLD', $csvResponse->getContent());
        $this->assertStringNotContainsString('DO_NOT_EXPORT_PRIVATE_NEW', $csvResponse->getContent());
    }

    public function test_year_over_year_report_marks_percentage_change_not_applicable_when_baseline_is_zero(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $previousYear = $this->fy->year - 1;
        $previousFiscalYear = FiscalYear::factory()->create([
            'year' => $previousYear,
            'label' => "FY {$previousYear}",
            'starts_on' => "{$previousYear}-01-01",
            'ends_on' => "{$previousYear}-12-31",
        ]);
        Report::factory()->create(['fiscal_year_id' => $this->fy->id]);

        $this->actingAs($admin)
            ->get(route('admin.reports-center.show', [
                'key' => 'year_over_year',
                'fiscal_year_id' => $this->fy->id,
                'compare_fiscal_year_id' => $previousFiscalYear->id,
            ]))
            ->assertOk()
            ->assertSee('N/A');
    }

    public function test_csv_export_includes_report_context_and_escapes_formula_like_values(): void
    {
        $formulaCategory = Category::create([
            'name' => '=2+2',
            'slug' => 'formula-like-category',
            'is_active' => true,
        ]);
        $report = Report::factory()->create([
            'fiscal_year_id' => $this->fy->id,
            'purok_id' => $this->purok->id,
            'category_id' => $formulaCategory->id,
            'status' => 'resolved',
        ]);
        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'category_id' => $formulaCategory->id,
            'purok_id' => $this->purok->id,
        ]);

        $response = $this->actingAsAdmin()->post(route('admin.reports-center.export', 'problem_reports_summary'), [
            'format' => 'csv',
        ]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertSee('Applied filters')
            ->assertSee('Generated at');
        $this->assertStringContainsString("'=2+2", $response->getContent());

        $xlsxResponse = $this->actingAsAdmin()->post(route('admin.reports-center.export', 'problem_reports_summary'), [
            'format' => 'xlsx',
        ]);
        $xlsxResponse->assertOk();
        $xlsx = new \ZipArchive;
        $this->assertSame(true, $xlsx->open($xlsxResponse->baseResponse->getFile()->getPathname()));
        $worksheet = $xlsx->getFromName('xl/worksheets/sheet1.xml');
        $xlsx->close();

        $this->assertIsString($worksheet);
        $this->assertStringNotContainsString('<f>', $worksheet);
        $this->assertStringContainsString("'=2+2", html_entity_decode($worksheet, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    public function test_reports_export_csv_xlsx_and_print_log_to_generated_reports_and_history(): void
    {
        $this->actingAsAdmin();

        // Print view
        $this->get(route('admin.reports-center.show', ['key' => 'kp_accomplishment', 'print' => 1]))
            ->assertOk()
            ->assertSee('KP Accomplishment Report (DILG)')
            ->assertSee('DRAFT');

        // CSV Export
        $this->post(route('admin.reports-center.export', 'kp_accomplishment'), [
            'format' => 'csv',
        ])->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // XLSX Export
        $this->post(route('admin.reports-center.export', 'kp_accomplishment'), [
            'format' => 'xlsx',
        ])->assertOk();

        $this->post(route('admin.reports-center.export', 'kp_accomplishment'), [
            'format' => 'pdf',
        ])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertEquals(4, GeneratedReport::count());

        $latest = GeneratedReport::latest('id')->firstOrFail();

        // History page and re-download
        $this->get(route('admin.reports-center.history'))
            ->assertOk()
            ->assertSee('KP Accomplishment Report (DILG)');

        $this->get(route('admin.reports-center.download', $latest))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'report.downloaded',
            'model_id' => $latest->id,
        ]);
    }
}
