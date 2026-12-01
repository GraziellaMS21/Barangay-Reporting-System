<?php

namespace Tests\Feature\Admin;

use App\Models\BarangayCase;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\FiscalYearService;
use Database\Seeders\RequiredDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FiscalYearRolloverTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected FiscalYear $fy2026;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fy2026 = FiscalYear::firstOrCreate(['year' => 2026], [
            'label' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
            'is_locked' => false,
        ]);

        app(RequiredDataSeeder::class)->run();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_resident_concern_succeeds_and_formal_records_return_actionable_redirect_when_no_active_fy_on_2027_01_01(): void
    {
        $purok = Purok::firstOrFail();
        $category = Category::firstOrFail();
        $agency = PartnerAgency::firstOrCreate(
            ['name' => 'City Engineering Office'],
            ['code' => 'city-engineering', 'is_active' => true]
        );
        $caseType = CaseType::firstOrFail();

        // Create a complaint & case while FY 2026 is still active so we can test docketing & summons after FY 2026 closes
        $complaint = ComplaintIntake::create([
            'fiscal_year_id' => $this->fy2026->id,
            'complaint_number' => 'CMP-2026-0001',
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171112222',
            'complainant_address' => 'Purok 1',
            'complainant_residency_claim' => 'resident',
            'purok_id' => $purok->id,
            'respondent_name' => 'Pedro Reyes',
            'respondent_address' => 'Purok 1',
            'what_happened' => 'Dispute over shared fence.',
            'status' => 'pending',
            'encoded_by' => $this->admin->id,
        ]);

        $case = BarangayCase::create([
            'fiscal_year_id' => $this->fy2026->id,
            'case_number' => 'CASE-2026-00001',
            'title' => 'Fence Dispute',
            'case_type_id' => $caseType->id,
            'purok_id' => $purok->id,
            'narrative' => 'Fence dispute narrative.',
            'filed_on' => '2026-12-01',
            'status' => 'filed',
            'encoded_by' => $this->admin->id,
        ]);

        // Advance clock to 2027-01-01 and close FY 2026 (no active FY)
        Carbon::setTestNow('2027-01-01 09:00:00');
        app(FiscalYearService::class)->close($this->fy2026, $this->admin, 'Year-end close');

        // 1. Resident concern submission must NOT fail
        $residentRes = $this->post(route('reports.store'), [
            'is_anonymous' => 1,
            'category_id' => $category->id,
            'purok_id' => $purok->id,
            'description' => 'Drainage canal clogged on New Year day.',
        ]);
        $residentRes->assertRedirect();
        $this->assertStringContainsString('/report/success/', (string) $residentRes->headers->get('Location'));

        $report = Report::latest('id')->firstOrFail();
        $this->assertNull($report->fiscal_year_id);

        // 2. Blotter store -> actionable redirect, never 500
        $this->actingAs($this->admin)
            ->post(route('admin.blotter.store'), [
                'incident_date' => '2027-01-01',
                'reporter_name' => 'Juan Dela Cruz',
                'narrative' => 'Verbal altercation at Purok 1.',
                'purok_id' => $purok->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('fiscal_year_error');

        // 3. Complaint store -> actionable redirect, never 500
        $this->actingAs($this->admin)
            ->post(route('admin.complaints.store'), [
                'complainant_name' => 'Juan Dela Cruz',
                'complainant_contact' => '09171112222',
                'complainant_address' => 'Purok 1',
                'complainant_residency_claim' => 'resident',
                'purok_id' => $purok->id,
                'respondent_name' => 'Pedro Reyes',
                'respondent_address' => 'Purok 1',
                'what_happened' => 'Dispute over shared fence.',
            ])
            ->assertRedirect()
            ->assertSessionHas('fiscal_year_error');

        // 4. Docket case -> actionable redirect, never 500
        $this->actingAs($this->admin)
            ->post(route('admin.complaints.docket', $complaint), [
                'case_type_id' => $caseType->id,
                'purok_id' => $purok->id,
                'what_happened' => 'Dispute over shared fence.',
                'kp_eligibility' => [
                    'same_barangay' => '1',
                    'kp_matter' => '1',
                    'non_confidential' => '1',
                    'residency_verified' => '1',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('fiscal_year_error');

        // 5. Refer concern -> actionable redirect, never 500
        $this->actingAs($this->admin)
            ->patch(route('admin.reports.refer', $report), [
                'partner_agency_id' => $agency->id,
                'note' => 'Requires city engineering.',
            ])
            ->assertRedirect()
            ->assertSessionHas('fiscal_year_error');

        // 6. Issue summons via CaseWorkflowController -> succeeds cleanly on existing case (no 500)
        $this->actingAs($this->admin)
            ->post(route('admin.cases.workflow.schedule-and-issue-summons', $case), [
                'scheduled_at' => '2027-01-05 10:00:00',
                'venue' => 'Barangay Hall',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('summons', ['case_id' => $case->id]);
    }

    public function test_rollover_warning_appears_30_days_before_end_and_one_click_opens_next_year(): void
    {
        // Outside 30-day window -> no warning
        Carbon::setTestNow('2026-11-15 09:00:00');
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Open fiscal year 2027');

        // Inside 30-day window -> warning + button appear
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Open fiscal year 2027');

        $this->actingAs($this->admin)
            ->get(route('admin.setup-guide.step', ['step' => 9]))
            ->assertOk()
            ->assertSee('Open fiscal year 2027');

        // Expired (2027-01-01) -> still warns without silently auto-activating 2027
        Carbon::setTestNow('2027-01-01 09:00:00');
        $this->assertNull(FiscalYear::where('year', 2027)->first());

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Open fiscal year 2027');

        // One-click open creates and activates FY 2027
        $this->actingAs($this->admin)
            ->post(route('admin.fiscal-years.open-next'), ['year' => 2027])
            ->assertRedirect();

        $fy2027 = FiscalYear::where('year', 2027)->first();
        $this->assertNotNull($fy2027);
        $this->assertSame('active', $fy2027->status);
        $this->assertSame('inactive', $this->fy2026->fresh()->status);
    }
}
