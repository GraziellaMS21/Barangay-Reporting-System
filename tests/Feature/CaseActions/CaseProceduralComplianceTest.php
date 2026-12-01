<?php

namespace Tests\Feature\CaseActions;

use App\Models\BarangayCase;
use App\Models\CaseParty;
use App\Models\CaseType;
use App\Models\Hearing;
use App\Models\Party;
use App\Models\Summons;
use App\Models\User;
use App\Services\OverdueService;
use App\Support\CaseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CaseProceduralComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create();
    }

    public function test_kp_eligibility_screening_is_persisted_on_docketing_and_standalone_route_is_removed(): void
    {
        $this->assertFalse(Route::has('admin.cases.eligibility'));

        $caseType = CaseType::factory()->create();
        $otherUser = User::factory()->create(['name' => 'Spoofed User']);

        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::FOR_DOCKETING,
            'case_number' => null,
            'blotter_record_number' => null,
            'eligibility_checklist' => null,
        ]);

        $response = $this->actingAs($this->user)->post(route('admin.cases.docket', $case), [
            'case_type_id' => $caseType->id,
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
                'residency_verification_method' => 'other',
                'residency_verification_other' => 'Purok Leader Certification',
                'screened_by' => $otherUser->id,
                'screened_at' => '1999-01-01T00:00:00Z',
            ],
        ]);

        $response->assertRedirect(route('admin.cases.show', $case));

        $case->refresh();
        $this->assertEquals(CaseStatus::FILED, $case->status);
        $this->assertNotNull($case->eligibility_checklist);
        $this->assertTrue($case->eligibility_checklist['same_barangay']);
        $this->assertTrue($case->eligibility_checklist['kp_matter']);
        $this->assertTrue($case->eligibility_checklist['non_confidential']);
        $this->assertEquals('other', $case->eligibility_checklist['residency_verification_method']);
        $this->assertEquals('Purok Leader Certification', $case->eligibility_checklist['residency_verification_other']);
        $this->assertEquals($this->user->id, $case->eligibility_checklist['screened_by']);
        $this->assertNotEquals('1999-01-01T00:00:00Z', $case->eligibility_checklist['screened_at']);

        $viewResponse = $this->actingAs($this->user)->get(route('admin.cases.show', $case));
        $viewResponse->assertOk()
            ->assertSeeText('KP Screening Record')
            ->assertSeeText('Eligible')
            ->assertSeeText('Other: Purok Leader Certification')
            ->assertSeeText($this->user->name)
            ->assertDontSeeText('Save Screening Checklist');
    }

    public function test_docketing_validates_kp_criteria_residency_method_and_case_type(): void
    {
        $caseType = CaseType::factory()->create();
        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::FOR_DOCKETING,
            'case_number' => null,
            'blotter_record_number' => null,
        ]);

        $res = $this->actingAs($this->user)->post(route('admin.cases.docket', $case), [
            'kp_eligibility' => [
                'same_barangay' => '1',
                'residency_verification_method' => 'other',
            ],
        ]);

        $res->assertSessionHasErrors([
            'case_type_id',
            'kp_eligibility.kp_matter',
            'kp_eligibility.non_confidential',
            'kp_eligibility.residency_verification_other',
        ]);

        $resMissingMethod = $this->actingAs($this->user)->post(route('admin.cases.docket', $case), [
            'case_type_id' => $caseType->id,
            'kp_eligibility' => [
                'same_barangay' => '1',
                'kp_matter' => '1',
                'non_confidential' => '1',
            ],
        ]);

        $resMissingMethod->assertSessionHasErrors(['kp_eligibility.residency_verification_method']);
    }

    public function test_legacy_deleted_screener_and_unscreened_cases_render_gracefully(): void
    {
        $legacyCase = BarangayCase::factory()->create([
            'status' => CaseStatus::FILED,
            'eligibility_checklist' => [
                'same_barangay' => true,
                'kp_matter' => true,
                'non_confidential' => true,
                'residency_verified' => true,
            ],
        ]);

        $this->actingAs($this->user)->get(route('admin.cases.show', $legacyCase))
            ->assertOk()
            ->assertSeeText('Screened (legacy record)');

        $deletedScreenerCase = BarangayCase::factory()->create([
            'status' => CaseStatus::FILED,
            'eligibility_checklist' => [
                'same_barangay' => true,
                'kp_matter' => true,
                'non_confidential' => true,
                'residency_verification_method' => 'valid_id',
                'screened_by' => 999999,
                'screened_at' => now()->toIso8601String(),
            ],
        ]);

        $this->actingAs($this->user)->get(route('admin.cases.show', $deletedScreenerCase))
            ->assertOk()
            ->assertSeeText('Eligible')
            ->assertSeeText('Unknown user');

        $unscreenedDocketedCase = BarangayCase::factory()->create([
            'status' => CaseStatus::FILED,
            'eligibility_checklist' => null,
        ]);

        $this->actingAs($this->user)->get(route('admin.cases.show', $unscreenedDocketedCase))
            ->assertOk()
            ->assertSeeText('Not Recorded');
    }

    public function test_future_hearing_date_does_not_lock_mediation_primary_action(): void
    {
        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::IN_MEDIATION,
            'complaint_printed_at' => now()->subDays(2),
            'complaint_signed_received_at' => now()->subDays(2),
        ]);

        $hearing = Hearing::create([
            'case_id' => $case->id,
            'sequence_no' => 1,
            'scheduled_at' => now()->addDays(2)->setTime(9, 0),
            'venue' => 'Barangay Calarian Hall',
            'status' => 'scheduled',
        ]);

        $party = Party::create(['full_name' => 'Respondent Test']);
        $respondentCaseParty = CaseParty::create([
            'case_id' => $case->id,
            'party_id' => $party->id,
            'role' => 'respondent',
        ]);

        Summons::create([
            'case_id' => $case->id,
            'hearing_id' => $hearing->id,
            'respondent_case_party_id' => $respondentCaseParty->id,
            'sequence_no' => 1,
            'issued_on' => now()->toDateString(),
            'issued_by' => $this->user->id,
            'served_on' => now()->toDateString(),
            'service_result' => 'received',
            'service_method' => 'personal',
        ]);

        $this->actingAs($this->user)->get(route('admin.cases.show', $case))
            ->assertOk()
            ->assertSeeText('2 days until hearing')
            ->assertSeeText('Record Hearing Outcome');
    }

    public function test_statutory_15_working_day_clock_starts_from_first_meeting_on(): void
    {
        // Case filed 20 days ago
        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::IN_MEDIATION,
            'filed_on' => now()->subDays(20),
            'first_meeting_on' => now()->subDays(2)->toDateString(),
        ]);

        $overdueService = app(OverdueService::class);
        $result = $overdueService->forCase($case);

        // Even though filed 20 days ago, mediation started 2 days ago via first_meeting_on
        $this->assertFalse($result['is_overdue']);
        $this->assertLessThanOrEqual(3, $result['day']);
        $this->assertEquals('mediation 15 working days', $result['rule']);

        // Can update first_meeting_on via dedicated route
        $response = $this->actingAs($this->user)->post(route('admin.cases.first-meeting', $case), [
            'first_meeting_on' => now()->subDays(1)->toDateString(),
        ]);
        $response->assertRedirect(route('admin.cases.show', $case));
        $this->assertEquals(now()->subDays(1)->toDateString(), $case->fresh()->first_meeting_on->toDateString());
    }

    public function test_hearing_outcome_records_attendance_and_bars_respondent_counterclaim(): void
    {
        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::IN_MEDIATION,
            'first_meeting_on' => null,
        ]);
        $hearing = Hearing::factory()->create([
            'case_id' => $case->id,
            'scheduled_at' => now()->subHours(2),
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)->post(route('admin.cases.hearings.outcome', [$case, $hearing]), [
            'status' => 'held',
            'complainant_attendance' => 'appeared',
            'respondent_attendance' => 'failed_to_appear',
            'outcome_note' => 'Respondent failed to appear without justification despite valid summons.',
        ]);

        $response->assertRedirect(route('admin.cases.show', ['case' => $case, 'tab' => 'hearings']));

        $hearing->refresh();
        $this->assertEquals('held', $hearing->status);
        $this->assertEquals('appeared', $hearing->complainant_attendance);
        $this->assertEquals('failed_to_appear', $hearing->respondent_attendance);
        $this->assertTrue($hearing->respondent_barred_counterclaim);

        // Auto-recorded first_meeting_on because complainant appeared and hearing was held
        $this->assertNotNull($case->fresh()->first_meeting_on);

        // Check show view displays barred counterclaim notice
        $showResponse = $this->actingAs($this->user)->get(route('admin.cases.show', ['case' => $case, 'tab' => 'hearings']));
        $showResponse->assertOk()
            ->assertSeeText('Respondent Counterclaim Barred (Sec. 412(b))');
    }

    public function test_escalation_view_displays_warning_when_pangkat_not_constituted(): void
    {
        $case = BarangayCase::factory()->create([
            'status' => CaseStatus::UNSETTLED,
            'endorsed_to_pangkat_on' => null,
            'pangkat_chairman_user_id' => null,
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.cases.escalations.create', $case));

        $response->assertOk()
            ->assertSeeText('Procedural Warning: Pangkat Conciliation Not Recorded')
            ->assertSeeText('Under RA 7160 Sec. 410(b)');
    }
}
