<?php

namespace Tests\Feature;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseClaim;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Purok;
use App\Models\RecordLink;
use App\Models\Referral;
use App\Models\User;
use App\Services\ComplaintDuplicateService;
use App\Services\RecordLinkService;
use App\Services\SharedReferralService;
use App\Support\CaseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintRelationshipAndReferralTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private FiscalYear $fiscalYear;

    private Purok $purok;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fiscalYear = FiscalYear::firstOrCreate(['year' => 2026], ['is_active' => true]);

        $this->purok = Purok::firstOrCreate(['name' => 'Purok 2'], [
            'slug' => 'purok-2',
            'latitude' => 6.9214,
            'longitude' => 122.0790,
        ]);

        $this->staff = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
        ]);

        $this->staff->permissions()->sync([
            Permission::firstOrCreate(['slug' => 'cases.view'], ['label' => 'View Cases', 'group' => 'cases'])->id,
            Permission::firstOrCreate(['slug' => 'cases.create'], ['label' => 'Create Cases', 'group' => 'cases'])->id,
            Permission::firstOrCreate(['slug' => 'cases.edit'], ['label' => 'Edit Cases', 'group' => 'cases'])->id,
            Permission::firstOrCreate(['slug' => 'referrals.manage'], ['label' => 'Manage Referrals', 'group' => 'referrals'])->id,
        ]);
    }

    public function test_duplicate_linking_closes_child_prevents_docketing_and_unlink_restores(): void
    {
        $primary = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0001',
            'tracking_code' => 'TRK-PRIMARY1',
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Pedro Penduko',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Boundary dispute regarding property wall encroaching on pathway.',
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        $duplicate = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0002',
            'tracking_code' => 'TRK-CHILD002',
            'complainant_name' => 'Juan Dela Cruz',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Pedro Penduko',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Boundary dispute regarding wall encroachment filed again.',
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        $this->assertTrue($duplicate->canBeDocketed());

        // Link as duplicate via controller
        $response = $this->actingAs($this->staff)
            ->post(route('admin.complaints.links.duplicate', $duplicate), [
                'target_id' => $primary->id,
                'reason' => 'Exact duplicate submitted twice by same resident.',
            ]);

        $response->assertRedirect();
        $duplicate->refresh();

        $this->assertEquals('closed_duplicate', $duplicate->status);
        $this->assertTrue($duplicate->isDuplicateChild());
        $this->assertFalse($duplicate->canBeDocketed());

        // Attempting to move to case must be rejected
        $moveResponse = $this->actingAs($this->staff)
            ->post(route('admin.complaints.move-to-case', $duplicate));
        $moveResponse->assertSessionHas('error');

        // Unlink duplicate
        $link = RecordLink::where('source_id', $duplicate->id)->where('relationship_type', 'duplicate')->first();
        $this->assertNotNull($link);

        $unlinkResponse = $this->actingAs($this->staff)
            ->post(route('admin.complaints.links.unlink', [$duplicate, $link]), [
                'reason' => 'Unlinked after verifying distinct issue.',
            ]);

        $unlinkResponse->assertRedirect();
        $duplicate->refresh();

        $this->assertEquals('pending', $duplicate->status);
        $this->assertFalse($duplicate->isDuplicateChild());
        $this->assertTrue($duplicate->canBeDocketed());
    }

    public function test_duplicate_chain_prevention_repoints_children_to_root_primary(): void
    {
        $grandparent = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0010',
            'tracking_code' => 'TRK-ROOT0010',
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '09181112233',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Crisostomo Ibarra',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Noise disturbance and loud music late at night.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $parent = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0011',
            'tracking_code' => 'TRK-MID0011',
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '09181112233',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Crisostomo Ibarra',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Second report about noise disturbance.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $child = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0012',
            'tracking_code' => 'TRK-LEAF0012',
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '09181112233',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Crisostomo Ibarra',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Third report about noise disturbance.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $service = app(RecordLinkService::class);

        // First link: parent is linked under grandparent
        $service->linkAsDuplicate($parent, $grandparent, $this->staff, 'Duplicate 1');

        // Second link: child is linked under parent. Chain prevention must link child directly to grandparent!
        $link = $service->linkAsDuplicate($child, $parent, $this->staff, 'Duplicate 2');

        $this->assertEquals($grandparent->id, $link->target_id);
        $this->assertEquals($grandparent->id, $link->primary_id);

        $child->refresh();
        $this->assertEquals($grandparent->id, $child->confirmedPrimary()?->id);
    }

    public function test_cross_complaint_detection_and_confirmation_keeps_both_active(): void
    {
        $complaintA = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0020',
            'tracking_code' => 'TRK-CROSS020',
            'complainant_name' => 'Roberto Santos',
            'complainant_contact' => '09192223344',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Fernando Gomez',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Physical altercation and altercation over parked motorcycle.',
            'when_happened' => now()->subDay(),
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now()->subDay(),
        ]);

        // Reversed roles
        $complaintB = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0021',
            'tracking_code' => 'TRK-CROSS021',
            'complainant_name' => 'Fernando Gomez',
            'complainant_contact' => '09195556677',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Roberto Santos',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'He assaulted me first during the dispute about motorcycle parking.',
            'when_happened' => now()->subDay(),
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        $detector = app(ComplaintDuplicateService::class);
        $matches = $detector->findMatches($complaintB);

        $this->assertTrue($matches->contains(function ($m) use ($complaintA) {
            return $m['candidate']->id === $complaintA->id && $m['relationship_type'] === 'cross_complaint';
        }));

        // Confirm cross-complaint via controller
        $response = $this->actingAs($this->staff)
            ->post(route('admin.complaints.links.cross-complaint', $complaintB), [
                'target_id' => $complaintA->id,
                'reason' => 'Confirmed mutual cross-complaint from the same altercation.',
            ]);

        $response->assertRedirect();
        $complaintA->refresh();
        $complaintB->refresh();

        // Both stay active!
        $this->assertEquals('pending', $complaintA->status);
        $this->assertEquals('pending', $complaintB->status);

        $confirmedLink = RecordLink::query()
            ->where('relationship_type', 'cross_complaint')
            ->where('status', 'confirmed')
            ->first();
        $this->assertNotNull($confirmedLink);
    }

    public function test_supplemental_addendum_appends_without_overwriting_original_narrative(): void
    {
        $primary = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0030',
            'tracking_code' => 'TRK-SUPP030',
            'complainant_name' => 'Elena Dalisay',
            'complainant_contact' => '09201234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Cardo Santos',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Original narrative: Neighbor burning toxic plastic trash in backyard.',
            'status' => 'pending',
            'submitted_at' => now()->subDays(2),
        ]);

        $supplement = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0031',
            'tracking_code' => 'TRK-SUPP031',
            'complainant_name' => 'Elena Dalisay',
            'complainant_contact' => '09201234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Cardo Santos',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'New evidence: Took photos of soot damaging my clean laundry this morning.',
            'relief_requested' => 'Clean-up costs for ruined laundry.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->staff)
            ->post(route('admin.complaints.links.supplemental', $supplement), [
                'target_id' => $primary->id,
                'reason' => 'Additional photos and damages submitted by complainant.',
            ]);

        $response->assertRedirect();
        $primary->refresh();
        $supplement->refresh();

        // Primary original narrative is preserved
        $this->assertEquals('Original narrative: Neighbor burning toxic plastic trash in backyard.', $primary->what_happened);

        // Supplements array contains new addendum
        $this->assertIsArray($primary->supplements);
        $this->assertCount(1, $primary->supplements);
        $this->assertEquals('New evidence: Took photos of soot damaging my clean laundry this morning.', $primary->supplements[0]['narrative']);

        // Supplement complaint is marked supplemental
        $this->assertEquals('supplemental', $supplement->status);
    }

    public function test_dismissed_suggestion_is_never_recreated_on_subsequent_runs(): void
    {
        $complaint1 = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0040',
            'tracking_code' => 'TRK-DISM040',
            'complainant_name' => 'Antonio Luna',
            'complainant_contact' => '09211234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Emilio Aguinaldo',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Heated argument during purok meeting.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $complaint2 = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0041',
            'tracking_code' => 'TRK-DISM041',
            'complainant_name' => 'Antonio Luna',
            'complainant_contact' => '09211234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Emilio Aguinaldo',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Another separate altercation at the market.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $detector = app(ComplaintDuplicateService::class);
        $matches = $detector->findMatches($complaint2);
        $this->assertNotEmpty($matches);

        // Find suggested link and dismiss it
        $link = RecordLink::where('source_id', $complaint2->id)->where('status', 'suggested')->firstOrFail();
        $this->actingAs($this->staff)->patch(route('admin.complaints.links.dismiss', [$complaint2, $link]), [
            'reason' => 'Different incident at market, not duplicate.',
        ]);

        $link->refresh();
        $this->assertEquals('dismissed', $link->status);

        // Re-run matching: candidate must be excluded and never suggested again
        $matchesSecondRun = $detector->findMatches($complaint2);
        $this->assertFalse($matchesSecondRun->contains('candidate.id', $complaint1->id));
    }

    public function test_pii_redaction_before_ai_scoring(): void
    {
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0050',
            'tracking_code' => 'TRK-PII0050',
            'complainant_name' => 'Jose Rizal',
            'complainant_contact' => '09179876543',
            'complainant_address' => 'Block 5 Lot 2 Calarian',
            'respondent_name' => 'Padre Damaso',
            'respondent_contact' => '09181234567',
            'respondent_address' => 'Convento San Diego',
            'what_happened' => 'Jose Rizal reported that Padre Damaso called on 09179876543 and sent an email to jrizal@test.com threatening damage to Block 5 Lot 2 Calarian.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $sanitized = ComplaintDuplicateService::redactPii($complaint->what_happened, $complaint);

        $this->assertStringNotContainsString('Jose Rizal', $sanitized);
        $this->assertStringNotContainsString('Padre Damaso', $sanitized);
        $this->assertStringNotContainsString('09179876543', $sanitized);
        $this->assertStringNotContainsString('jrizal@test.com', $sanitized);
        $this->assertStringNotContainsString('Block 5 Lot 2 Calarian', $sanitized);

        $this->assertStringContainsString('[REDACTED_NAME]', $sanitized);
        $this->assertStringContainsString('[REDACTED_PHONE]', $sanitized);
        $this->assertStringContainsString('[REDACTED_EMAIL]', $sanitized);
    }

    public function test_counterclaim_can_be_added_to_existing_case_and_barred_if_kp_ineligible(): void
    {
        // 1. Initial complaint moved to Barangay Case
        $primaryComplaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0060',
            'tracking_code' => 'TRK-CASE060',
            'complainant_name' => 'Andres Bonifacio',
            'complainant_contact' => '09151112222',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Gregorio De Jesus',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Dispute regarding unpaid equipment rent.',
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->staff)->post(route('admin.complaints.move-to-case', $primaryComplaint));
        $primaryComplaint->refresh();
        $case = $primaryComplaint->case;
        $this->assertNotNull($case);

        // Verify primary claim was created on the case
        $primaryClaim = CaseClaim::where('case_id', $case->id)->where('claim_type', 'primary')->first();
        $this->assertNotNull($primaryClaim);
        $this->assertEquals('Andres Bonifacio', $primaryClaim->complainant_name);

        // 2. Cross-complaint arrives
        $crossComplaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0061',
            'tracking_code' => 'TRK-CASE061',
            'complainant_name' => 'Gregorio De Jesus',
            'complainant_contact' => '09153334444',
            'complainant_address' => 'Purok 2, Calarian',
            'respondent_name' => 'Andres Bonifacio',
            'respondent_address' => 'Purok 2, Calarian',
            'what_happened' => 'Counter-demand for damages to my vehicle caused by negligence.',
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        // Link as cross-complaint
        app(RecordLinkService::class)->confirmCrossComplaint($crossComplaint, $primaryComplaint, $this->staff);

        // Add as Counterclaim to Case with KP Ineligibility (e.g. damages exceed KP scope)
        $response = $this->actingAs($this->staff)
            ->post(route('admin.complaints.move-to-case', $crossComplaint), [
                'cross_action' => 'add_as_counterclaim',
                'counterclaim_case_id' => $case->id,
                'kp_eligible' => 0,
                'kp_ineligibility_reason' => 'Damages claim exceeds statutory threshold for barangay conciliation.',
                'issue_bar_certificate' => 1,
            ]);

        $response->assertRedirect(route('admin.cases.show', $case));

        $counterclaim = CaseClaim::where('case_id', $case->id)->where('claim_type', 'counterclaim')->first();
        $this->assertNotNull($counterclaim);
        $this->assertEquals('barred', $counterclaim->status);
        $this->assertFalse($counterclaim->kp_eligible);
        $this->assertNotNull($counterclaim->certificate_to_bar_counterclaim_issued_at);
        $this->assertEquals($this->staff->id, $counterclaim->certificate_to_bar_counterclaim_issued_by);
    }

    public function test_separate_linked_case_creates_case_and_establishes_bidirectional_link(): void
    {
        $caseA = BarangayCase::create([
            'case_number' => 'BC-2026-0001',
            'fiscal_year_id' => $this->fiscalYear->id,
            'title' => 'Alpha vs. Beta',
            'narrative' => 'Dispute A',
            'filed_on' => now(),
            'status' => CaseStatus::FOR_DOCKETING,
            'encoded_by' => $this->staff->id,
        ]);

        $complaintB = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0070',
            'tracking_code' => 'TRK-SEP0070',
            'complainant_name' => 'Beta User',
            'complainant_contact' => '09161234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Alpha User',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Separate cross-allegations requiring independent case docketing.',
            'status' => 'pending',
            'purok_id' => $this->purok->id,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->staff)
            ->post(route('admin.complaints.move-to-case', $complaintB), [
                'cross_action' => 'separate_linked_case',
                'counterclaim_case_id' => $caseA->id,
            ]);

        $response->assertRedirect();
        $complaintB->refresh();
        $newCase = $complaintB->case;
        $this->assertNotNull($newCase);
        $this->assertNotEquals($caseA->id, $newCase->id);

        // Verify link exists between caseA and newCase
        $link = RecordLink::query()
            ->where(function ($q) use ($caseA, $newCase) {
                $q->where(function ($sub) use ($caseA, $newCase) {
                    $sub->where('source_id', $newCase->id)->where('target_id', $caseA->id);
                })->orWhere(function ($sub) use ($caseA, $newCase) {
                    $sub->where('source_id', $caseA->id)->where('target_id', $newCase->id);
                });
            })
            ->where('status', 'confirmed')
            ->first();

        $this->assertNotNull($link);
    }

    public function test_referral_warning_displayed_when_linked_record_already_referred(): void
    {
        $complaintA = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0080',
            'tracking_code' => 'TRK-REF0080',
            'complainant_name' => 'Corazon Aquino',
            'complainant_contact' => '09170001111',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Ferdinand Marcos',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Jurisdictional dispute requiring prosecutorial referral.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $complaintB = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0081',
            'tracking_code' => 'TRK-REF0081',
            'complainant_name' => 'Ferdinand Marcos',
            'complainant_contact' => '09170002222',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Corazon Aquino',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Counter-complaint regarding public assembly.',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        // Link A and B as related
        app(RecordLinkService::class)->markRelated($complaintA, $complaintB, $this->staff);

        // Refer Complaint A to City Prosecutor's Office
        app(SharedReferralService::class)->createReferral($complaintA, [
            'agency_name' => "City Prosecutor's Office",
            'referral_reason' => 'Offense exceeds barangay jurisdiction.',
        ], $this->staff);

        // Attempting to refer Complaint B to City Prosecutor's Office without confirm_override triggers warning
        $response = $this->actingAs($this->staff)
            ->from(route('admin.complaints.show', $complaintB))
            ->post(route('admin.complaints.refer', $complaintB), [
                'agency_name' => "City Prosecutor's Office",
                'referral_reason' => 'Referral of counter-dispute.',
            ]);

        $response->assertSessionHas('referral_warning');

        // With confirm_override = 1, referral proceeds
        $overrideResponse = $this->actingAs($this->staff)
            ->post(route('admin.complaints.refer', $complaintB), [
                'agency_name' => "City Prosecutor's Office",
                'referral_reason' => 'Referral of counter-dispute despite warning.',
                'confirm_override' => 1,
            ]);

        $overrideResponse->assertRedirect();
        $this->assertEquals('referred', $complaintB->fresh()->status);
    }

    public function test_blotter_referral_creates_referral_without_closing_or_modifying_blotter_status(): void
    {
        $blotter = Blotter::create([
            'blotter_number' => 'BLT-2026-0099',
            'fiscal_year_id' => $this->fiscalYear->id,
            'incident_date' => now()->toDateString(),
            'incident_location' => 'Zone 4 Calarian',
            'reporter_name' => 'Juan Tamad',
            'reporter_contact' => '09189998877',
            'reporter_address' => 'Zone 4 Calarian',
            'respondent_name' => 'Unknown Suspect',
            'narrative' => 'Stolen bicycle parked outside bakery.',
            'status' => 'recorded',
            'source' => 'walk_in',
            'recorded_by' => $this->staff->id,
        ]);

        $response = $this->actingAs($this->staff)
            ->post(route('admin.blotter.refer', $blotter), [
                'agency_name' => 'PNP Station 8 (Ayala/Calarian)',
                'referral_reason' => 'Theft offense endorsed to police station for criminal investigation.',
                'method' => 'formal_endorsement',
            ]);

        $response->assertRedirect();
        $blotter->refresh();

        // Blotter status MUST remain recorded (never closed)
        $this->assertEquals('recorded', $blotter->status);

        // Referral record created
        $referral = Referral::where('referralable_type', Blotter::class)
            ->where('referralable_id', $blotter->id)
            ->first();

        $this->assertNotNull($referral);
        $this->assertEquals('PNP Station 8 (Ayala/Calarian)', $referral->agency_name);
        $this->assertStringStartsWith('REF-BLT-', $referral->reference_no);
    }

    public function test_referral_status_returned_allows_reopening_complaint(): void
    {
        $complaint = ComplaintIntake::create([
            'complaint_number' => 'CMP-2026-0090',
            'tracking_code' => 'TRK-REOP090',
            'complainant_name' => 'Severino Reyes',
            'complainant_contact' => '09191234567',
            'complainant_address' => 'Purok 2',
            'respondent_name' => 'Aurelio Tolentino',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Referred to agency but returned for lack of documentation.',
            'status' => 'referred',
            'submitted_at' => now(),
        ]);

        $referral = Referral::create([
            'fiscal_year_id' => $this->fiscalYear->id,
            'referralable_type' => ComplaintIntake::class,
            'referralable_id' => $complaint->id,
            'reference_no' => 'REF-CMP-00090',
            'agency_name' => 'City Health Office',
            'referral_text' => 'Sanitation issue',
            'status' => 'sent',
            'prepared_by' => $this->staff->id,
        ]);

        // External agency returns referral with reopen_record flag
        $response = $this->actingAs($this->staff)
            ->patch(route('admin.referrals.update-status', $referral), [
                'status' => 'returned',
                'returned_reason' => 'Matter falls within barangay abatement authority.',
                'reopen_record' => 1,
            ]);

        $response->assertRedirect();
        $referral->refresh();
        $complaint->refresh();

        $this->assertEquals('returned', $referral->status);
        $this->assertEquals('declined', $referral->outcome);
        $this->assertEquals('pending', $complaint->status);
    }
}
