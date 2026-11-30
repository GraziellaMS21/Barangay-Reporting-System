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
use Illuminate\Support\Facades\DB;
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

    public function test_public_reference_cannot_load_tracking_details_or_mutate_a_report(): void
    {
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->get(route('track.show', $report->tracking_code))
            ->assertRedirect(route('track.index'));

        $this->get(route('track.show', $report->resident_access_token))
            ->assertRedirect(route('track.index'));

        $this->post(route('track.confirm', $report->tracking_code), [
            'rating' => 5,
            'comment' => 'Unauthorized confirmation attempt.',
        ])->assertNotFound();

        $this->post(route('track.info-response', $report->tracking_code), [
            'response' => 'Unauthorized clarification response.',
        ])->assertNotFound();

        $this->post(route('track.feedback', $report->tracking_code), [
            'rating' => 1,
            'comment' => 'Unauthorized feedback.',
        ])->assertNotFound();

        $this->post(route('track.reopen', $report->tracking_code), [
            'reason' => 'This should not authorize a resident state change.',
        ])->assertNotFound();

        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->fresh()->status);
    }

    public function test_private_access_key_opens_tracking_and_authorizes_resolution_confirmation(): void
    {
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->post(route('track.search'), ['tracking_code' => $report->resident_access_token])
            ->assertRedirect(route('track.show', $report->tracking_code));

        $this->get(route('track.show', $report->tracking_code))
            ->assertOk()
            ->assertSee($report->tracking_code)
            ->assertSee('Status History');

        $this->get(route('track.index'))->assertOk()
            ->assertSee('Recently opened in this session:')
            ->assertSee(route('track.show', $report->tracking_code))
            ->assertDontSee($report->resident_access_token);

        $this->post(route('track.confirm', $report->tracking_code), [
            'rating' => 5,
            'comment' => 'The repair is complete.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $this->assertSame(ReportStatus::RESOLVED, $report->fresh()->status);

        $this->post(route('track.feedback', $report->tracking_code), [
            'rating' => 4,
            'comment' => 'Follow-up feedback from the authorized resident.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $this->assertDatabaseHas('feedback', [
            'report_id' => $report->id,
            'rating' => 4,
            'comment' => 'Follow-up feedback from the authorized resident.',
        ]);
    }

    public function test_default_mode_allows_an_authorized_resident_to_dispute_resolution(): void
    {
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);
        $this->post(route('track.search'), ['tracking_code' => $report->resident_access_token]);
        $this->post(route('track.reopen', $report->tracking_code), ['reason' => 'The issue is still present.'])
            ->assertRedirect(route('track.show', $report->tracking_code));
        $this->assertSame(ReportStatus::REOPENED, $report->fresh()->status);
    }

    public function test_staff_verification_hides_and_rejects_resident_closure_actions(): void
    {
        app(SettingsService::class)->set('closure_mode', 'staff_verification');
        $report = $this->reportWithCredential(['status' => ReportStatus::AWAITING_CONFIRMATION]);

        $this->post(route('track.search'), ['tracking_code' => $report->resident_access_token]);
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

    public function test_anonymous_submission_receipt_provides_private_access_without_exposing_it_publicly(): void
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
        $this->assertSame(64, strlen((string) $report->resident_access_token));
        $this->assertSame(hash('sha256', $report->resident_access_token), $report->resident_access_token_hash);
        $this->assertNotSame(
            $report->resident_access_token,
            DB::table('reports')->where('id', $report->id)->value('resident_access_token')
        );

        $this->get(route('reports.success', $report->tracking_code))
            ->assertOk()
            ->assertSee($report->resident_access_token)
            ->assertSee(route('track.search'), false)
            ->assertDontSee(route('track.show', $report->resident_access_token), false);

        $this->post(route('track.search'), ['tracking_code' => $report->resident_access_token])
            ->assertRedirect(route('track.show', $report->tracking_code));
        $this->get(route('track.show', $report->tracking_code))->assertOk();

        $this->get(route('map.index'))->assertDontSee($report->tracking_code);
    }

    public function test_email_fragment_handoff_posts_the_key_without_putting_it_in_the_request_path(): void
    {
        $report = $this->reportWithCredential();

        $response = $this->get(route('track.index'))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('window.location.hash.slice(1)', false)
            ->assertSee('trackForm.requestSubmit()', false);

        $this->assertStringNotContainsString($report->resident_access_token, $response->getContent());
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
