<?php

namespace Tests\Feature\Admin;

use App\Models\Blotter;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\Permission;
use App\Models\Report;
use App\Models\ReportAiResult;
use App\Models\ReportAudio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportDescriptionHandoffTest extends TestCase
{
    use RefreshDatabase;

    private function staffWithPermissions(array $slugs): User
    {
        $user = User::factory()->staff()->create();
        foreach ($slugs as $slug) {
            $perm = Permission::firstOrCreate(
                ['slug' => $slug],
                ['label' => $slug, 'group' => 'reports']
            );
            $user->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $user;
    }

    private function createReportWithAi(array $overrides = []): Report
    {
        $category = Category::firstOrCreate(
            ['slug' => 'drainage'],
            ['name' => 'Drainage', 'is_active' => true]
        );

        $report = Report::factory()->create($overrides + [
            'category_id' => $category->id,
            'description' => 'May barado nga kanal sa likod ng eskwelahan, bumabaha pag umulan.',
            'status' => 'under_review',
            'ai_status' => 'done',
        ]);

        ReportAiResult::create([
            'report_id' => $report->id,
            'model' => 'gemini-3.1-flash-lite',
            'suggested_category' => 'drainage',
            'suggested_urgency' => 'High',
            'summary' => 'Blocked drainage canal behind the school causing flooding during rain.',
            'confidence' => 0.91,
        ]);

        return $report->fresh('aiResult');
    }

    public function test_choosing_ai_persists_decision_and_prefills_blotter_without_mutating_original(): void
    {
        $staff = $this->staffWithPermissions(['reports.view', 'cases.create', 'cases.view']);
        $report = $this->createReportWithAi();
        $original = $report->description;
        $aiText = $report->aiResult->summary;

        $this->actingAs($staff)
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('data-description-save-url', false)
            ->assertSee('data-handoff-link', false);

        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => $aiText,
                'provenance' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provenance', 'ai')
            ->assertJsonPath('effective_description', $aiText);

        $report->refresh();
        $this->assertNull($report->reviewed_at);
        $this->assertSame($original, $report->description);
        $this->assertSame($aiText, $report->staff_description);
        $this->assertSame('ai', $report->description_provenance);
        $this->assertSame($staff->id, $report->description_decided_by);
        $this->assertNotNull($report->description_decided_at);
        $this->assertSame($aiText, $report->aiResult->summary);

        $this->actingAs($staff)
            ->get(route('admin.blotter.create', ['source_report_id' => $report->id]))
            ->assertOk()
            ->assertSee($aiText);

        $this->actingAs($staff)
            ->post(route('admin.blotter.store'), [
                'source_report_id' => $report->id,
                'incident_date' => now()->toDateString(),
                'reporter_name' => 'Juan Dela Cruz',
                'narrative' => $report->effectiveDescription(),
            ])
            ->assertRedirect();

        $blotter = Blotter::latest('id')->firstOrFail();
        $this->assertSame($aiText, $blotter->narrative);
        $this->assertStringNotContainsString('AI', $blotter->narrative);
        $this->assertSame($original, $report->fresh()->description);
        $this->assertSame($aiText, $report->aiResult->fresh()->summary);
    }

    public function test_choosing_ai_without_separate_review_save_carries_into_complaint_intake(): void
    {
        $staff = $this->staffWithPermissions(['reports.view', 'cases.create', 'cases.view']);
        $report = $this->createReportWithAi();
        $original = $report->description;
        $aiText = $report->aiResult->summary;

        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => $aiText,
                'provenance' => 'ai',
            ])
            ->assertOk();

        $this->actingAs($staff)
            ->get(route('admin.complaints.create', ['source_report_id' => $report->id]))
            ->assertOk()
            ->assertSee($aiText);

        $this->actingAs($staff)
            ->post(route('admin.complaints.store'), [
                'source_report_id' => $report->id,
                'complainant_name' => 'Juan Dela Cruz',
                'complainant_contact' => '09171234567',
                'complainant_address' => 'Purok 2, Calarian',
                'complainant_residency_claim' => 'resident',
                'respondent_name' => 'Pedro Santos',
                'respondent_address' => 'Purok 2, Calarian',
                'what_happened' => $report->fresh()->effectiveDescription(),
            ])
            ->assertRedirect();

        $complaint = ComplaintIntake::latest('id')->firstOrFail();
        $this->assertSame($aiText, $complaint->incident_narrative);
        $this->assertSame($aiText, $complaint->what_happened);
        $this->assertSame($original, $report->fresh()->description);
        $this->assertSame($aiText, $report->aiResult->fresh()->summary);

        // Duplicate complaint handoff remains blocked.
        $this->actingAs($staff)
            ->get(route('admin.complaints.create', ['source_report_id' => $report->id]))
            ->assertRedirect(route('admin.complaints.show', $complaint));
    }

    public function test_switching_back_to_original_and_staff_edited_text_follow_through_handoffs(): void
    {
        $staff = $this->staffWithPermissions(['reports.view', 'cases.create', 'cases.view']);
        $report = $this->createReportWithAi();
        $original = $report->description;
        $aiText = $report->aiResult->summary;
        $edited = 'Staff verified: blocked drainage canal near the school gate.';

        // Choose AI first
        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => $aiText,
                'provenance' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('provenance', 'ai');

        // Switch back to original
        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => $original,
                'provenance' => 'original',
            ])
            ->assertOk()
            ->assertJsonPath('provenance', 'original')
            ->assertJsonPath('effective_description', $original);

        $this->actingAs($staff)
            ->get(route('admin.blotter.create', ['source_report_id' => $report->id]))
            ->assertOk()
            ->assertSee($original);

        // Staff-edited text
        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => $edited,
                'provenance' => 'staff_edited',
            ])
            ->assertOk()
            ->assertJsonPath('provenance', 'staff_edited')
            ->assertJsonPath('effective_description', $edited);

        $this->actingAs($staff)
            ->get(route('admin.complaints.create', ['source_report_id' => $report->id]))
            ->assertOk()
            ->assertSee($edited);

        $this->assertSame($original, $report->fresh()->description);
        $this->assertSame($aiText, $report->aiResult->fresh()->summary);
    }

    public function test_authorization_and_unverified_audio_guards_are_preserved(): void
    {
        $report = $this->createReportWithAi();

        $resident = User::factory()->create(['role' => 'resident']);
        $this->actingAs($resident)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => 'Attempted resident edit',
                'provenance' => 'staff_edited',
            ])
            ->assertForbidden();

        $staffNoPerm = User::factory()->staff()->create();
        $this->actingAs($staffNoPerm)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => 'No reports.view permission',
                'provenance' => 'staff_edited',
            ])
            ->assertForbidden();

        $staff = $this->staffWithPermissions(['reports.view']);
        ReportAudio::create([
            'report_id' => $report->id,
            'token' => (string) Str::uuid(),
            'disk_path' => 'voice/test.webm',
            'mime' => 'audio/webm',
            'size_bytes' => 1024,
            'transcript_status' => ReportAudio::STATUS_NEEDS_VERIFICATION,
            'unverified_draft' => true,
        ]);

        $this->actingAs($staff)
            ->patchJson(route('admin.reports.review-description', $report), [
                'staff_description' => 'Cannot decide while audio is unverified',
                'provenance' => 'staff_edited',
            ])
            ->assertStatus(422);
    }
}
