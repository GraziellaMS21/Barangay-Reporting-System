<?php

namespace Tests\Feature;

use App\Models\Blotter;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\ConcernInfoRequest;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConcernInfoRequestTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $user = User::factory()->staff()->create();
        foreach (['reports.view', 'cases.view', 'cases.create', 'cases.edit'] as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['label' => $slug, 'group' => 'reports']);
            $user->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $user;
    }

    public function test_blotter_info_link_generation_resident_submission_single_use_and_conversion(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $purok = Purok::create(['name' => 'Purok 3', 'slug' => 'purok-3']);
        $category = Category::firstOrCreate(['slug' => 'flooding'], ['name' => 'Flooding', 'is_active' => true]);

        $report = Report::factory()->create([
            'tracking_code' => 'BRG-INFO01',
            'category_id' => $category->id,
            'purok_id' => $purok->id,
            'reporter_name' => 'Juan Dela Cruz',
            'reporter_contact' => '09171234567',
            'landmark' => 'Near Chapel',
            'description' => 'Water overflowed from the canal.',
            'status' => 'under_review',
        ]);

        // Unauthenticated / resident cannot generate links
        $this->postJson(route('admin.reports.info-links.store', $report), ['form_type' => 'blotter'])
            ->assertUnauthorized();

        $res = $this->actingAs($staff)
            ->postJson(route('admin.reports.info-links.store', $report), ['form_type' => 'blotter'])
            ->assertCreated();

        $url = $res->json('url');
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);

        $infoLink = ConcernInfoRequest::firstOrFail();
        $this->assertSame(ConcernInfoRequest::hashToken($token), $infoLink->token_hash);
        $this->assertNotSame($token, $infoLink->token_hash);
        $this->assertSame('pending', $infoLink->status);

        // Resident opens form without logging in
        auth()->logout();
        $this->get($url)
            ->assertOk()
            ->assertSee('BRG-INFO01')
            ->assertSee('Juan Dela Cruz')
            ->assertSee('Water overflowed from the canal.')
            ->assertSee('Data Privacy Notice (RA 10173)')
            ->assertSee('not a formal complaint');

        // Resident submits form with attachment
        $file = UploadedFile::fake()->image('canal.jpg', 400, 300);
        $this->post($url, [
            'reporter_name' => 'Juan M. Dela Cruz',
            'reporter_contact' => '09171234567',
            'reporter_address' => 'Purok 3, Calarian',
            'incident_date' => now()->toDateString(),
            'incident_time' => '3:00 PM',
            'purok_id' => $purok->id,
            'incident_location' => 'Near San Jose Chapel',
            'incident_type' => 'Flooding',
            'respondent_name' => 'Pedro Santos',
            'respondent_details' => 'Purok 3 neighbor',
            'narrative' => 'Drainage canal was blocked by debris causing flooding.',
            'attachments' => [$file],
        ])->assertOk()->assertSee('Thank you! Your response has been received.');

        // No blotter auto-created yet
        $this->assertSame(0, Blotter::count());
        $infoLink->refresh();
        $this->assertSame('submitted', $infoLink->status);
        $this->assertCount(1, $infoLink->attachments);

        // Single-use: reopening or resubmitting fails gracefully and exposes no data
        $this->get($url)
            ->assertOk()
            ->assertSee('This link is unavailable.')
            ->assertDontSee('Pedro Santos')
            ->assertDontSee('Drainage canal was blocked by debris');

        $this->post($url, ['reporter_name' => 'Retry', 'incident_date' => now()->toDateString(), 'narrative' => 'Retry attempt text here'])
            ->assertStatus(410);

        // Admin sees Resident response panel and prefills Create Blotter
        $this->actingAs($staff)
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Resident response')
            ->assertSee('Drainage canal was blocked by debris causing flooding.')
            ->assertSee('Create Blotter Entry');

        $this->actingAs($staff)
            ->get(route('admin.blotter.create', ['source_report_id' => $report->id, 'info_request_id' => $infoLink->id]))
            ->assertOk()
            ->assertSee('Juan M. Dela Cruz')
            ->assertSee('Near San Jose Chapel')
            ->assertSee('Pedro Santos')
            ->assertSee('Drainage canal was blocked by debris causing flooding.');

        $this->actingAs($staff)
            ->post(route('admin.blotter.store'), [
                'source_report_id' => $report->id,
                'info_request_id' => $infoLink->id,
                'incident_date' => now()->toDateString(),
                'incident_time' => '3:00 PM',
                'purok_id' => $purok->id,
                'incident_location' => 'Near San Jose Chapel',
                'incident_type' => 'Flooding',
                'reporter_name' => 'Juan M. Dela Cruz',
                'reporter_contact' => '09171234567',
                'reporter_address' => 'Purok 3, Calarian',
                'respondent_name' => 'Pedro Santos',
                'respondent_details' => 'Purok 3 neighbor',
                'narrative' => 'Drainage canal was blocked by debris causing flooding.',
            ])
            ->assertRedirect();

        $blotter = Blotter::firstOrFail();
        $this->assertCount(1, $blotter->attachments);
        $this->assertSame('converted', $infoLink->fresh()->status);
        $this->assertSame($blotter->id, $infoLink->fresh()->converted_blotter_id);
    }

    public function test_complaint_info_link_submission_and_conversion_and_invalid_expired_cancelled_links(): void
    {
        $staff = $this->staff();
        $report = Report::factory()->create(['tracking_code' => 'BRG-INFO02', 'status' => 'under_review']);

        // Invalid token shows generic unavailable page
        $this->get('/respond/not-a-valid-token')
            ->assertOk()
            ->assertSee('This link is unavailable.');

        // Generate, then regenerate (cancels previous)
        $first = $this->actingAs($staff)
            ->postJson(route('admin.reports.info-links.store', $report), ['form_type' => 'complaint'])
            ->assertCreated();
        $firstUrl = $first->json('url');

        $second = $this->actingAs($staff)
            ->postJson(route('admin.reports.info-links.store', $report), ['form_type' => 'complaint'])
            ->assertCreated();
        $secondUrl = $second->json('url');

        auth()->logout();
        $this->get($firstUrl)->assertOk()->assertSee('This link is unavailable.');

        // Resident submits complaint form
        $this->get($secondUrl)->assertOk()->assertSee('BRG-INFO02')->assertSee('Katarungang Pambarangay');
        $this->post($secondUrl, [
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '09181112222',
            'complainant_address' => 'Purok 4, Calarian',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Padre Damaso',
            'respondent_address' => 'Purok 5, Calarian',
            'what_happened' => 'Respondent blocked the shared pathway with concrete blocks.',
            'where_happened' => 'Purok 4 Alley',
            'rights_violated' => 'Right of way',
            'relief_requested' => 'Removal of concrete blocks',
        ])->assertOk()->assertSee('Thank you! Your response has been received.');

        $infoLink = ConcernInfoRequest::where('status', 'submitted')->firstOrFail();

        $this->actingAs($staff)
            ->get(route('admin.complaints.create', ['source_report_id' => $report->id, 'info_request_id' => $infoLink->id]))
            ->assertOk()
            ->assertSee('Maria Clara')
            ->assertSee('Padre Damaso')
            ->assertSee('Removal of concrete blocks');

        $this->actingAs($staff)
            ->post(route('admin.complaints.store'), [
                'source_report_id' => $report->id,
                'info_request_id' => $infoLink->id,
                'complainant_name' => 'Maria Clara',
                'complainant_contact' => '09181112222',
                'complainant_address' => 'Purok 4, Calarian',
                'complainant_residency_claim' => 'resident',
                'respondent_name' => 'Padre Damaso',
                'respondent_address' => 'Purok 5, Calarian',
                'what_happened' => 'Respondent blocked the shared pathway with concrete blocks.',
                'where_happened' => 'Purok 4 Alley',
                'rights_violated' => 'Right of way',
                'relief_requested' => 'Removal of concrete blocks',
            ])
            ->assertRedirect();

        $complaint = ComplaintIntake::firstOrFail();
        $this->assertSame('converted', $infoLink->fresh()->status);
        $this->assertSame($complaint->id, $infoLink->fresh()->converted_complaint_id);

        // Expired token check
        [$plainExpired, $hashExpired] = ConcernInfoRequest::generateTokenPair();
        ConcernInfoRequest::create([
            'report_id' => $report->id,
            'form_type' => 'blotter',
            'token_hash' => $hashExpired,
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
            'created_by' => $staff->id,
        ]);
        auth()->logout();
        $this->get(route('respond.show', ['token' => $plainExpired]))
            ->assertOk()
            ->assertSee('This link is unavailable.');
    }
}
