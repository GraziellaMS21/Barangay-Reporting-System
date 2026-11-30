<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Purok;
use App\Models\Report;
use App\Services\SettingsService;
use App\Support\ReportStatus;
use Database\Seeders\CategoryQuestionSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PurokSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResidentTrackingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PurokSeeder::class, CategorySeeder::class, CategoryQuestionSeeder::class]);
    }

    public function test_public_map_and_nearby_suggestions_do_not_disclose_tracking_credentials(): void
    {
        $report = $this->reportWithCredential([
            'lat' => 6.9214,
            'lng' => 122.0790,
        ]);

        $this->get(route('map.index'))
            ->assertOk()
            ->assertDontSee($report->tracking_code)
            ->assertDontSee($report->resident_access_token);

        $this->assertArrayNotHasKey('resident_access_token', $report->toArray());
        $this->assertArrayNotHasKey('resident_access_token_hash', $report->toArray());

        $this->getJson('/api/nearby-reports?lat=6.9214&lng=122.0790')
            ->assertOk()
            ->assertJsonMissingPath('0.tracking_code')
            ->assertJsonMissing(['tracking_code' => $report->tracking_code]);
    }

    public function test_invalid_tracking_code_redirects_to_track_index(): void
    {
        $this->get(route('track.show', 'BRG-NONEXISTENT'))
            ->assertRedirect(route('track.index'))
            ->assertSessionHasErrors('tracking_code');

        $this->post(route('track.search'), ['tracking_code' => 'BRG-NONEXISTENT'])
            ->assertRedirect(route('track.show', 'BRG-NONEXISTENT'));
    }

    public function test_tracking_code_opens_tracking_and_authorizes_resolution_confirmation(): void
    {
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->post(route('track.search'), ['tracking_code' => $report->tracking_code])
            ->assertRedirect(route('track.show', $report->tracking_code));

        $this->get(route('track.show', $report->tracking_code))
            ->assertOk()
            ->assertSee($report->tracking_code)
            ->assertSee('Status History');

        $this->get(route('track.index'))->assertOk()
            ->assertSee('Recently opened in this session:')
            ->assertSee(route('track.show', $report->tracking_code));

        $this->post(route('track.confirm', $report->tracking_code), [
            'rating' => 5,
            'comment' => 'The repair is complete.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $this->assertSame(ReportStatus::RESOLVED, $report->fresh()->status);

        $this->post(route('track.feedback', $report->tracking_code), [
            'rating' => 4,
            'comment' => 'Follow-up feedback from the resident.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $this->assertDatabaseHas('feedback', [
            'report_id' => $report->id,
            'rating' => 4,
            'comment' => 'Follow-up feedback from the resident.',
        ]);
    }

    public function test_default_mode_allows_resident_to_dispute_resolution(): void
    {
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);
        $this->post(route('track.reopen', $report->tracking_code), ['reason' => 'The issue is still present.'])
            ->assertRedirect(route('track.show', $report->tracking_code));
        $this->assertSame(ReportStatus::REOPENED, $report->fresh()->status);
    }

    public function test_staff_verification_hides_and_rejects_resident_closure_actions(): void
    {
        app(SettingsService::class)->set('closure_mode', 'staff_verification');
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->get(route('track.show', $report->tracking_code))
            ->assertOk()->assertDontSee('confirm-fixed-form')->assertDontSee('reopen-case-form');
        $this->post(route('track.confirm', $report->tracking_code))->assertForbidden();
        $this->post(route('track.reopen', $report->tracking_code), ['reason' => 'The issue is still present.'])->assertForbidden();
        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->fresh()->status);
    }

    public function test_staff_verification_can_return_for_rework_and_close(): void
    {
        app(SettingsService::class)->set('closure_mode', 'staff_verification');
        config(['reports.staff_resolution_requires_proof' => false]);
        $this->actingAsAdmin();
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->post(route('admin.reports.close', $report), ['verification_action' => 'rework'])
            ->assertSessionHasErrors('reason');
        $this->post(route('admin.reports.close', $report), ['verification_action' => 'rework', 'reason' => 'Repair needs a second inspection.'])
            ->assertRedirect();
        $this->assertSame(ReportStatus::IN_PROGRESS, $report->fresh()->status);
        $this->post(route('admin.reports.resolve', $report), ['note' => 'Repaired and inspected.'])
            ->assertRedirect();
        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->fresh()->status);
        $this->post(route('admin.reports.close', $report), ['verification_action' => 'close'])->assertRedirect();
        $this->assertSame(ReportStatus::RESOLVED, $report->fresh()->status);
    }

    public function test_submission_receipt_provides_tracking_code_and_authorizes_direct_tracking(): void
    {
        $category = Category::firstOrFail();

        $response = $this->post(route('reports.store'), [
            'report_type' => 'non_emergency',
            'category_id' => $category->id,
            'description' => 'A streetlight near the public basketball court is not working.',
            'purok_id' => Purok::firstOrFail()->id,
            'is_anonymous' => '1',
            'preferred_contact' => 'none',
            'consent' => '1',
            'has_consent_field' => '1',
        ]);

        $report = Report::latest('id')->firstOrFail();
        $response->assertRedirect(route('reports.success', $report->tracking_code));

        $this->get(route('reports.success', $report->tracking_code))
            ->assertOk()
            ->assertSee($report->tracking_code)
            ->assertSee(route('track.show', $report->tracking_code), false);

        $this->post(route('track.search'), ['tracking_code' => $report->tracking_code])
            ->assertRedirect(route('track.show', $report->tracking_code));
        $this->get(route('track.show', $report->tracking_code))->assertOk();

        $this->get(route('map.index'))->assertDontSee($report->tracking_code);
    }

    public function test_fragment_handoff_prefills_tracking_code(): void
    {
        $response = $this->get(route('track.index'))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('window.location.hash.slice(1)', false)
            ->assertSee('trackForm.requestSubmit()', false);
    }

    private function reportWithCredential(array $attributes = []): Report
    {
        $token = Report::generateResidentAccessToken();

        return Report::factory()->create(array_merge([
            'tracking_code' => 'BRG-'.strtoupper(substr(bin2hex(random_bytes(5)), 0, 6)),
            'resident_access_token_hash' => hash('sha256', $token),
            'resident_access_token' => $token,
        ], $attributes));
    }
}
