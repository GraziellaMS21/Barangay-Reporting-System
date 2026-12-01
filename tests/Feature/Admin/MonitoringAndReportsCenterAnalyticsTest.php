<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\DuplicateSuggestion;
use App\Models\FiscalYear;
use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Support\CaseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringAndReportsCenterAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private FiscalYear $fiscalYear;

    private Purok $purok1;

    private Purok $purok2;

    private Category $category;

    private CaseType $caseType;

    private PartnerAgency $office;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['slug' => 'dashboard.view', 'label' => 'View Dashboard', 'group' => 'dashboard'],
            ['slug' => 'reports.view', 'label' => 'View Reports', 'group' => 'reports'],
            ['slug' => 'reports_center.view', 'label' => 'View Reports Center', 'group' => 'reports_center'],
            ['slug' => 'reports_center.export', 'label' => 'Export Reports', 'group' => 'reports_center'],
            ['slug' => 'cases.view', 'label' => 'View Cases', 'group' => 'cases'],
            ['slug' => 'referrals.manage', 'label' => 'Manage Referrals', 'group' => 'referrals'],
        ] as $p) {
            Permission::firstOrCreate(['slug' => $p['slug']], $p);
        }

        $this->fiscalYear = FiscalYear::firstOrCreate([
            'year' => 2026,
        ], [
            'label' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);

        $this->purok1 = Purok::factory()->create(['name' => 'Purok 1']);
        $this->purok2 = Purok::factory()->create(['name' => 'Purok 2']);
        $this->category = Category::create([
            'name' => 'Sanitation & Health',
            'slug' => 'sanitation-health',
            'is_active' => true,
        ]);
        $this->caseType = CaseType::create([
            'name' => 'Property Dispute',
            'slug' => 'property-dispute',
            'is_active' => true,
        ]);
        $this->office = PartnerAgency::create([
            'name' => 'City Health Office',
            'is_active' => true,
        ]);
    }

    public function test_fc6_1_dashboard_statistics_renders_separate_counts_and_metrics(): void
    {
        $admin = User::factory()->admin()->create();

        // Seed 1 open concern, 1 resolved concern
        $r1 = Report::factory()->create([
            'status' => 'submitted',
            'fiscal_year_id' => $this->fiscalYear->id,
            'category_id' => $this->category->id,
            'purok_id' => $this->purok1->id,
        ]);
        $r2 = Report::factory()->create([
            'status' => 'resolved',
            'fiscal_year_id' => $this->fiscalYear->id,
            'category_id' => $this->category->id,
            'purok_id' => $this->purok2->id,
            'created_at' => now()->subDays(2),
            'resolved_at' => now(),
        ]);

        DuplicateSuggestion::create([
            'report_id' => $r1->id,
            'candidate_id' => $r2->id,
            'score' => 0.85,
            'decision' => 'pending',
        ]);

        Referral::create([
            'report_id' => $r1->id,
            'partner_agency_id' => $this->office->id,
            'referral_text' => 'Please inspect this concern.',
            'status' => 'prepared',
        ]);

        // Seed formal records
        BarangayCase::create([
            'case_number' => '11-001-2026',
            'fiscal_year_id' => $this->fiscalYear->id,
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok1->id,
            'title' => 'Boundary Fence Dispute',
            'narrative' => 'Fence encroaching upon neighbor property.',
            'filed_on' => '2026-02-10',
            'encoded_by' => $admin->id,
            'status' => CaseStatus::FILED,
            'is_confidential' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Operational metrics')
            ->assertSee('Reports by category')
            ->assertSee('Needs attention')
            ->assertSee('Pending duplicates')
            ->assertSee('Referrals needing attention');
    }

    public function test_fc6_2_and_fc6_3_reports_center_renders_catalog_with_unconfirmed_labels(): void
    {
        $analyst = User::factory()->staff()->create();
        $analyst->permissions()->sync(Permission::whereIn('slug', [
            'dashboard.view',
            'reports_center.view',
            'reports_center.export',
            'cases.view',
        ])->pluck('id'));

        $response = $this->actingAs($analyst)->get(route('admin.reports-center.index'));

        $response->assertOk()
            ->assertSee('Official Reports & Statutory Compliance Exports')
            ->assertSee('KP Accomplishment Report (DILG)')
            ->assertSee('Monthly Case Summary by Type (DILG)')
            ->assertSee('Concerns and Formal Records by Purok')
            ->assertSee('DRAFT: Unconfirmed');
    }

    public function test_fc6_4_analytics_tab_renders_all_six_views_with_purok_unknown_explicitly(): void
    {
        $admin = User::factory()->admin()->create();

        // 1 concern in Purok 1, 1 concern with unknown location
        Report::factory()->create([
            'status' => 'in_progress',
            'category_id' => $this->category->id,
            'purok_id' => $this->purok1->id,
            'fiscal_year_id' => $this->fiscalYear->id,
            'assigned_to' => $admin->id,
            'created_at' => '2026-02-01 10:00:00',
        ]);
        Report::factory()->create([
            'status' => 'submitted',
            'category_id' => null, // unclassified
            'purok_id' => null, // unknown location
            'fiscal_year_id' => $this->fiscalYear->id,
            'created_at' => '2026-02-05 14:00:00',
        ]);

        // Formal records
        Blotter::create([
            'blotter_number' => 'BLT-2026-001',
            'fiscal_year_id' => $this->fiscalYear->id,
            'purok_id' => $this->purok1->id,
            'reporter_name' => 'Maria Santos',
            'incident_date' => '2026-02-02',
            'reported_at' => '2026-02-02',
            'incident_type' => 'Noise disturbance',
            'narrative' => 'Loud videoke past midnight.',
            'status' => 'recorded',
            'recorded_by' => $admin->id,
        ]);

        ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-001',
            'source' => 'walk_in',
            'purok_id' => $this->purok2->id,
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Pedro Penduko',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Damage to property',
            'who_involved' => 'Juan and Pedro',
            'when_happened' => '2026-02-03 08:00:00',
            'where_happened' => 'Purok 2',
            'why_how_happened' => 'Dispute over fence damage',
            'rights_violated' => 'Property ownership',
            'relief_requested' => 'Repair and settlement',
            'status' => 'accepted',
            'encoded_by' => $admin->id,
            'created_at' => '2026-02-03 09:00:00',
        ]);

        BarangayCase::create([
            'case_number' => '11-002-2026',
            'fiscal_year_id' => $this->fiscalYear->id,
            'case_type_id' => $this->caseType->id,
            'purok_id' => $this->purok1->id,
            'title' => 'Trespassing Case',
            'narrative' => 'Trespassing report.',
            'filed_on' => '2026-02-04',
            'encoded_by' => $admin->id,
            'status' => CaseStatus::SETTLED,
            'settled_on' => '2026-02-14',
            'is_confidential' => false,
        ]);

        Referral::create([
            'reference_no' => 'REF-2026-0001',
            'partner_agency_id' => $this->office->id,
            'referral_text' => 'Health inspection needed.',
            'status' => 'sent',
            'follow_up_at' => now()->subDay(), // overdue
            'created_at' => '2026-02-01',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports-center.analytics'));

        $response->assertOk()
            // Ensure official reports are removed from the analytics tab
            ->assertDontSee('Official Reports')
            ->assertDontSee('Official Report')
            ->assertDontSee('Official Register')
            // Disclaimers & provenance
            ->assertSee('Decision Support System')
            ->assertSee('Advisory Analytics')
            ->assertSee('Provisional GIS Data')
            // View 1: Volume over time
            ->assertSee('1. Intake Volume Over Time')
            // View 2: By Category & Status
            ->assertSee('2. Concerns by Category & Status')
            ->assertSee('Sanitation & Health')
            ->assertSee('Unclassified Concerns')
            // View 3: By Purok (with Unknown / Unverified explicitly)
            ->assertSee('3. Distribution by Purok')
            ->assertSee('Purok 1')
            ->assertSee('Purok 2')
            ->assertSee('Unknown / Unverified Location')
            // View 4: Resolution Performance
            ->assertSee('4. Resolution Performance')
            ->assertSee('Concern Closure Rate')
            // View 5: Referral Follow-up
            ->assertSee('5. External Referral Follow-up')
            ->assertSee('City Health Office')
            // View 6: Personnel Workload
            ->assertSee('6. Personnel Workload')
            ->assertSee($admin->name)
            ->assertSee('Unassigned queue');
    }

    public function test_fc6_4_analytics_export_csv_escapes_formulas_and_respects_permissions(): void
    {
        $admin = User::factory()->admin()->create();

        // Seed a category with formula injection attempt
        $vulnCat = Category::create([
            'name' => '=2+2-DangerousCmd',
            'slug' => 'vuln-cat',
            'is_active' => true,
        ]);
        Report::factory()->create([
            'category_id' => $vulnCat->id,
            'fiscal_year_id' => $this->fiscalYear->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports-center.analytics.export', [
            'format' => 'csv',
        ]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertSee('REPORTS & ANALYTICS — VISUAL ANALYTICS EXPORT', false)
            ->assertSee('1. VOLUME OVER TIME', false)
            ->assertSee('2. CONCERNS BY CATEGORY AND STATUS', false)
            ->assertSee('3. CONCERNS AND FORMAL RECORDS BY PUROK', false)
            ->assertSee('Unknown / Unverified Location', false)
            ->assertSee('4. RESOLUTION PERFORMANCE', false)
            ->assertSee('5. REFERRAL FOLLOW-UP', false)
            ->assertSee('6. PERSONNEL WORKLOAD', false);

        // Verify formula escaping
        $this->assertStringContainsString("'=2+2-DangerousCmd", $response->getContent());
    }

    public function test_fc6_4_analytics_print_view_renders_cleanly(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.reports-center.analytics.export', [
            'format' => 'print',
        ]));

        $response->assertOk()
            ->assertSee('ADVISORY VISUAL ANALYTICS REPORT')
            ->assertSee('Barangay Calarian — Analytics & Operational Summary')
            ->assertSee('1. Intake Volume Over Time')
            ->assertSee('2. Distribution by Purok')
            ->assertSee('3. Performance & Referrals Overview')
            ->assertSee('4. Personnel Workload');
    }

    public function test_fc6_access_control_denies_unauthorized_users(): void
    {
        $unauthorized = User::factory()->staff()->create();
        // Has no reports_center.view permission

        $this->actingAs($unauthorized)
            ->get(route('admin.reports-center.analytics'))
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get(route('admin.reports-center.analytics.export', ['format' => 'csv']))
            ->assertForbidden();
    }
}
