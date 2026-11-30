<?php

namespace Tests\Feature\Resident;

use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Purok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResidentComplaintIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        FiscalYear::firstOrCreate(['year' => 2026], [
            'label' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);
    }

    public function test_complaint_intake_form_screen_loads_directly(): void
    {
        $response = $this->get(route('complaint.create'));

        $response->assertOk();
        $response->assertSee('File a Dispute Complaint');
        $response->assertSee('Katarungang Pambarangay Notice');
        $response->assertSee('Complainant Information');
        $response->assertSee('Submit Complaint Request');
    }

    public function test_guest_can_copy_a_concern_into_a_complaint_draft(): void
    {
        $purok = Purok::create(['name' => 'Purok 2', 'is_active' => true]);
        $category = Category::create(['name' => 'Neighborhood Dispute', 'slug' => 'neighborhood-dispute']);
        $description = 'A dispute about the shared entrance.';
        $draftUrl = route('complaint.create', ['from' => 'concern']);

        $this->post(route('complaint.draft'), [
            'description' => $description,
            'purok_id' => $purok->id,
            'landmark' => 'Community hall',
            'category_id' => $category->id,
        ])->assertRedirect($draftUrl)
            ->assertSessionHas('complaint_draft.incident_narrative', $description."\n\nLocation: Purok 2, Community hall")
            ->assertSessionHas('complaint_draft.case_type_suggestion', 'Neighborhood Dispute');

        $this->get($draftUrl)->assertOk()
            ->assertSee('We copied your details from your concern.')
            ->assertSee($description)
            ->assertSee('Location: Purok 2, Community hall');
        $this->get(route('complaint.create'))->assertOk()->assertDontSee($description);
        $this->get(route('reports.create'))->assertOk()->assertSee($description);
        $this->assertDatabaseCount('complaint_intakes', 0);
    }

    public function test_complaint_draft_rejects_extra_fields_and_invalid_references(): void
    {
        $this->postJson(route('complaint.draft'), [
            'description' => 'A dispute about the shared entrance.',
            'purok_name' => 'Untrusted location',
            'purok_id' => 999999,
            'category_id' => 999999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['draft', 'draft.purok_id', 'draft.category_id'])
            ->assertSessionMissing('complaint_draft');
    }

    public function test_honeypot_submission_redirects_without_creating_record(): void
    {
        $response = $this->post(route('complaint.store'), [
            'honeypot_website' => 'http://spam-bot.com',
            'complainant_name' => 'Spam Bot',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Purok 1',
            'respondent_name' => 'Target Person',
            'respondent_address' => 'Purok 2',
            'what_happened' => 'Spam content test narrative description.',
            'who_involved' => 'Spam Bot',
            'when_happened' => now()->subDay()->format('Y-m-d\TH:i'),
            'where_happened' => 'Calarian Street',
            'why_how_happened' => 'Testing bot submission failure.',
            'rights_violated' => 'None spam test violation.',
            'relief_requested' => 'None spam test relief.',
            'consent' => '1',
        ]);

        $response->assertRedirect(route('complaint.received'));
        $this->assertDatabaseCount('complaint_intakes', 0);
    }

    public function test_valid_complaint_intake_creates_pending_record_without_creating_parties(): void
    {
        $this->post(route('complaint.draft'), ['description' => 'A dispute about the shared entrance.'])
            ->assertSessionHas('complaint_draft');

        $response = $this->post(route('complaint.store'), [
            'complainant_name' => 'Maria Clara',
            'complainant_alias' => 'Clara',
            'complainant_age' => 28,
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Sitio Lower Calarian, Zamboanga City',
            'complainant_residency_claim' => 'resident',
            'respondent_name' => 'Crisostomo Ibarra',
            'respondent_alias' => 'Cris',
            'respondent_address' => 'Upper Calarian, near chapel',
            'respondent_contact' => '09187654321',
            'what_happened' => 'Disagreement regarding unpaid loan and boundary wall reconstruction.',
            'who_involved' => 'Maria Clara and Crisostomo Ibarra',
            'when_happened' => now()->subDays(2)->format('Y-m-d\TH:i'),
            'where_happened' => 'Sitio Lower Calarian boundary',
            'why_how_happened' => 'Boundary dispute after typhoons damaged fence line.',
            'rights_violated' => 'Property boundary encroached and refusal to settle loan.',
            'relief_requested' => 'Re-survey of boundary line and repayment agreement.',
            'case_type_suggestion' => 'Property / Boundary',
            'consent' => '1',
        ]);

        $response->assertRedirect(route('complaint.received'))->assertSessionMissing('complaint_draft');

        // Assert record created in complaint_intakes
        $this->assertDatabaseHas('complaint_intakes', [
            'complainant_name' => 'Maria Clara',
            'respondent_name' => 'Crisostomo Ibarra',
            'status' => 'pending',
            'confidentiality_screen_passed' => true,
        ]);

        $intake = ComplaintIntake::first();
        $this->assertNotNull($intake->consent_at);
        $this->assertNotNull($intake->submitted_at);

        // STRICT PII & RESPONDENT ISOLATION: Assert zero records created in canonical parties table
        $this->assertDatabaseCount('parties', 0);
    }

    public function test_complaint_submission_requires_ra10173_consent(): void
    {
        $response = $this->from(route('complaint.create'))->post(route('complaint.store'), [
            'complainant_name' => 'Maria Clara',
            'complainant_contact' => '09171234567',
            'complainant_address' => 'Sitio Lower Calarian',
            'respondent_name' => 'Crisostomo Ibarra',
            'respondent_address' => 'Upper Calarian',
            'what_happened' => 'Disagreement regarding boundary.',
            'who_involved' => 'Maria Clara and Crisostomo',
            'when_happened' => now()->subDay()->format('Y-m-d\TH:i'),
            'where_happened' => 'Sitio Lower Calarian',
            'why_how_happened' => 'Boundary conflict.',
            'rights_violated' => 'Property boundary encroachment.',
            'relief_requested' => 'Repair fence.',
            // Omit consent
        ]);

        $response->assertRedirect(route('complaint.create'));
        $response->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('complaint_intakes', 0);
    }

    public function test_complaint_received_screen_withholds_respondent_and_tracking_data(): void
    {
        $response = $this->get(route('complaint.received'));

        $response->assertOk();
        $response->assertSee('Complaint Request Received');
        $response->assertSee('In-Person Sworn Signing');
        $response->assertSee('Data Privacy Protection');
        // Ensure no tracking input or respondent leakage
        $response->assertDontSee('Respondent:');
        $response->assertDontSee('BRG-');
    }
}
