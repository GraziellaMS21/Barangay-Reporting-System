<?php

namespace Tests\Feature;

use App\Events\ResolutionProposed;
use App\Listeners\Notifications\SendResolutionProposed;
use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\ReportProofPhoto;
use App\Models\ResolutionProof;
use App\Models\User;
use App\Services\ReferralService;
use App\Services\ReportAssignmentService;
use App\Services\ReportStatusService;
use App\Support\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConcernManagementLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private Category $category;

    private Purok $purok;

    private PartnerAgency $internalOffice;

    private PartnerAgency $externalAgency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Barangay Captain']);

        $this->staff = User::factory()->staff()->create(['name' => 'Officer Santos']);
        $this->staff->permissions()->sync([
            Permission::firstOrCreate(['slug' => 'reports.view'], ['label' => 'View Resident Reports Queue', 'group' => 'reports'])->id,
            Permission::firstOrCreate(['slug' => 'reports.assign'], ['label' => 'Assign and reassign reports', 'group' => 'reports'])->id,
            Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage External Referrals', 'group' => 'referrals'])->id,
        ]);

        $this->purok = Purok::factory()->create(['name' => 'Purok 2']);
        $this->category = Category::create([
            'name' => 'Public Safety',
            'slug' => 'public-safety',
            'is_active' => true,
        ]);

        $this->internalOffice = PartnerAgency::create([
            'name' => 'Barangay Tanod Executive Office',
            'type' => 'barangay committee',
            'is_internal' => true,
            'is_external' => false,
            'is_active' => true,
        ]);

        $this->externalAgency = PartnerAgency::create([
            'name' => 'Zamboanga City Water District (ZCWD)',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
    }

    private function createReport(array $overrides = []): Report
    {
        return Report::factory()->create(array_merge([
            'purok_id' => $this->purok->id,
            'category_id' => $this->category->id,
            'status' => ReportStatus::SUBMITTED,
            'reporter_name' => 'Maria Clara',
            'reporter_email' => 'maria@example.test',
            'is_anonymous' => false,
        ], $overrides));
    }

    /**
     * TR4.2, TR4.3 & TR4.6 Happy Path Journey:
     * Intake -> Assign/Route -> In Progress -> Resolution Proof -> Propose -> Resident Confirm -> Resolved.
     */
    public function test_full_happy_path_concern_lifecycle(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Event::fake([ResolutionProposed::class]);

        $worker = User::factory()->staff()->create(['office_id' => $this->internalOffice->id]);
        $worker->permissions()->sync(Permission::where('slug', 'reports.view')->pluck('id'));
        $report = $this->createReport();

        // 1. Assign to staff and internal office, and accept internally (routed) (TR4.2)
        $assignmentService = app(ReportAssignmentService::class);
        $assignmentService->update(
            $report,
            $this->admin,
            [
                'assigned_to' => $worker->id,
                'office_id' => $this->internalOffice->id,
            ],
            'Assigned to duty officer for field investigation'
        );

        $statusService = app(ReportStatusService::class);
        $statusService->transition(
            $report,
            ReportStatus::ROUTED,
            'Accepted for internal barangay handling.',
            $this->staff
        );

        $report->refresh();
        $this->assertSame($worker->id, $report->assigned_to);
        $this->assertSame($this->internalOffice->id, $report->office_id);
        $this->assertSame(ReportStatus::ROUTED, $report->status);

        // 2. Transition to in_progress with a progress update (TR4.3)
        $this->actingAs($worker)->post(route('assignments.acknowledge', $report))->assertRedirect();
        $this->post(route('assignments.updates.store', $report), [
            'update_type' => 'work_started',
            'message' => 'Officers dispatched to site for inspection.',
        ])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(ReportStatus::IN_PROGRESS, $report->status);

        // 3. Propose resolution with proof photo (TR4.6)
        $proofPhoto = UploadedFile::fake()->image('repair_completed.jpg', 800, 600);
        $this->actingAs($worker)
            ->post(route('assignments.resolve', $report), [
                'note' => 'Repairs completed and validated by duty team.',
                'proof_photos' => [$proofPhoto],
            ])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->status);
        $this->assertTrue($report->proofPhotos()->exists());
        Event::assertDispatched(ResolutionProposed::class);

        // 4. Resident confirms resolution on /track (TR4.6)
        $this->post(route('track.confirm', $report->tracking_code), [
            'rating' => 5,
            'comment' => 'Thank you Barangay Calarian, problem solved quickly!',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $report->refresh();
        $this->assertSame(ReportStatus::RESOLVED, $report->status);
        $this->assertNotNull($report->resolution_confirmed_at);
    }

    /**
     * TR4.6 Dispute & Reopen Journey:
     * Awaiting confirmation -> Resident dispute (validates >= 10 chars) -> Reopened -> Resumed.
     */
    public function test_resident_dispute_and_reopen_lifecycle(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $report = $this->createReport(['status' => ReportStatus::AWAITING_CONFIRMATION]);
        ReportProofPhoto::create([
            'report_id' => $report->id,
            'user_id' => $this->staff->id,
            'path' => 'proofs/sample.jpg',
            'file_name' => 'sample.jpg',
            'file_size' => 1024,
            'mime_type' => 'image/jpeg',
        ]);

        // Dispute with less than 10 characters fails validation
        $this->post(route('track.reopen', $report->tracking_code), [
            'reason' => 'No fix',
        ])->assertSessionHasErrors('reason');

        $report->refresh();
        $this->assertSame(ReportStatus::AWAITING_CONFIRMATION, $report->status);

        // Dispute with >= 10 characters succeeds and transitions to reopened
        $this->post(route('track.reopen', $report->tracking_code), [
            'reason' => 'Streetlight is flickering and still turning off at night.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $report->refresh();
        $this->assertSame(ReportStatus::REOPENED, $report->status);
        $this->assertNull($report->resolution_confirmed_at);
    }

    /**
     * TR4.3 & BR-06 Clarification Request & Auto-Resumption:
     * In Progress -> Clarification requested (needs_info) -> Resident responds -> Auto-resumes to In Progress.
     */
    public function test_clarification_request_lifecycle_and_auto_resumption(): void
    {
        $report = $this->createReport(['status' => ReportStatus::IN_PROGRESS]);

        // Staff requests additional information
        $infoRequest = $report->infoRequests()->create([
            'requested_by' => $this->staff->id,
            'question' => 'Could you provide the exact pole number or house reference near the light?',
        ]);

        $statusService = app(ReportStatusService::class);
        $statusService->transition(
            $report,
            ReportStatus::NEEDS_INFO,
            'Clarification requested from resident: pole number needed.',
            $this->staff
        );

        $report->refresh();
        $this->assertSame(ReportStatus::NEEDS_INFO, $report->status);

        // Resident responds via tracking page
        $this->post(route('track.info-response', $report->tracking_code), [
            'response' => 'The pole number is CP-449 right in front of Lot 12.',
        ])->assertRedirect(route('track.show', $report->tracking_code));

        $report->refresh();
        $infoRequest->refresh();

        $this->assertNotNull($infoRequest->responded_at);
        $this->assertSame('The pole number is CP-449 right in front of Lot 12.', $infoRequest->response);
        // Automatic resumption back to previous operational state (IN_PROGRESS)
        $this->assertSame(ReportStatus::IN_PROGRESS, $report->status);
    }

    /**
     * TR4.6 & Flow S5 External Referral Resolution Gating:
     * Agency outcome 'resolved' transitions parent report to in_progress (NOT resolved),
     * requiring barangay staff to verify and attach proof before closure.
     */
    public function test_external_referral_closure_requires_barangay_proof_before_resolution(): void
    {
        $report = $this->createReport([
            'status' => ReportStatus::REFERRED,
            'office_id' => $this->externalAgency->id,
        ]);

        $referralService = app(ReferralService::class);
        $referral = Referral::create([
            'report_id' => $report->id,
            'office_id' => $this->externalAgency->id,
            'status' => 'sent',
            'sent_at' => now(),
            'reference_no' => 'REF-2026-9999',
            'prepared_by' => $this->staff->id,
            'referral_text' => 'Main pipe leakage reported.',
        ]);

        // Agency marks referral as resolved
        $referralService->close(
            $referral,
            $this->staff,
            'resolved',
            'ZCWD engineering repaired the main pipeline valve.'
        );

        $report->refresh();
        $referral->refresh();

        $this->assertSame('closed', $referral->status);
        $this->assertSame('resolved', $referral->outcome);

        // Gating guarantee: Parent concern is in_progress, NOT automatically resolved!
        $this->assertSame(ReportStatus::IN_PROGRESS, $report->status);
        $this->assertNull($report->resolved_at);
    }

    /**
     * TR4.6 Proof Photo Enforcement:
     * Proposing resolution without uploading or having an existing proof photo is rejected.
     */
    public function test_proof_photo_mandatory_for_resolution_proposal(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $report = $this->createReport(['status' => ReportStatus::IN_PROGRESS]);

        $this->actingAs($this->staff)
            ->post(route('admin.reports.resolve', $report), [
                'note' => 'Fixed the issue with no photo attached.',
                'proof_photos' => [],
            ])
            ->assertSessionHasErrors('proof_photos');

        $report->refresh();
        $this->assertSame(ReportStatus::IN_PROGRESS, $report->status);
    }

    /**
     * TR4.4 Staff Notes Privacy:
     * Internal notes added by staff are private and must not be exposed on the resident /track page.
     */
    public function test_internal_staff_notes_are_private_and_not_leaked_to_resident(): void
    {
        $report = $this->createReport(['status' => ReportStatus::IN_PROGRESS]);

        $secretNote = 'Confidential: Witness reported neighbor dispute involved family of Barangay Kagawad.';
        $this->actingAs($this->staff)
            ->post(route('admin.reports.internal-notes.store', $report), [
                'body' => $secretNote,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('internal_notes', [
            'report_id' => $report->id,
            'body' => $secretNote,
        ]);

        // Public /track page must not display the confidential note
        $this->get(route('track.show', $report->tracking_code))
            ->assertOk()
            ->assertDontSee($secretNote);
    }

    /**
     * TR4.5 Notification Deduplication:
     * Rapid retries of resolution proposed notification within 10 minutes do not send duplicate emails.
     */
    public function test_notification_deduplication_on_repeated_resolution_proposal(): void
    {
        Mail::fake();

        $report = $this->createReport(['status' => ReportStatus::AWAITING_CONFIRMATION]);
        $proof = ResolutionProof::create([
            'report_id' => $report->id,
            'user_id' => $this->staff->id,
            'note' => 'Cleaned drainage and unclogged grates.',
        ]);

        $listener = app(SendResolutionProposed::class);
        $event = new ResolutionProposed($report, $proof);

        // First trigger sends email and logs
        $listener->handle($event);
        Mail::assertSentCount(1);

        // Second immediate trigger within 10 minutes is deduplicated and suppressed
        $listener->handle($event);
        Mail::assertSentCount(1);
    }

    /**
     * TR4.5 Anonymous Report Privacy:
     * Anonymous reports suppress resident email dispatch.
     */
    public function test_anonymous_concern_suppresses_resident_email_notifications(): void
    {
        Mail::fake();

        $report = $this->createReport([
            'is_anonymous' => true,
            'reporter_email' => null,
            'status' => ReportStatus::AWAITING_CONFIRMATION,
        ]);
        $proof = ResolutionProof::create([
            'report_id' => $report->id,
            'user_id' => $this->staff->id,
            'note' => 'Completed anonymous concern.',
        ]);

        $listener = app(SendResolutionProposed::class);
        $event = new ResolutionProposed($report, $proof);

        $listener->handle($event);
        Mail::assertNothingSent();
    }
}
