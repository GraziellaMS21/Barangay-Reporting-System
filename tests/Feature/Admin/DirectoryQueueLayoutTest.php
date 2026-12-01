<?php

namespace Tests\Feature\Admin;

use App\Models\AgencyRegistration;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Hearing;
use App\Models\PartnerAgency;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectoryQueueLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_directories_preserve_filters_on_pagination_and_show_a_shared_empty_state(): void
    {
        $admin = User::factory()->admin()->create();
        $year = FiscalYear::factory()->create(['status' => 'active']);
        $case = BarangayCase::factory()->create();
        $office = PartnerAgency::create(['name' => 'Fixture agency', 'is_active' => true]);
        Hearing::factory()->count(21)->create([
            'case_id' => $case->id, 'scheduled_at' => now()->addDay(), 'venue' => 'QueueFixture Hall',
        ]);
        User::factory()->staff()->count(26)->create(['name' => 'QueueFixture Member']);
        AgencyRegistration::factory()->count(21)->create([
            'partner_agency_id' => $office->id, 'agency_name_claimed' => 'QueueFixture Agency', 'status' => 'approved',
        ]);
        foreach (range(1, 21) as $number) {
            Blotter::create([
                'blotter_number' => 'QueueFixture-B-'.$number, 'fiscal_year_id' => $year->id,
                'incident_date' => today(), 'reported_at' => now(), 'reporter_name' => 'Registry reporter',
                'narrative' => 'Registry entry.', 'status' => 'recorded', 'source' => 'walk_in', 'recorded_by' => $admin->id,
            ]);
            ComplaintIntake::create([
                'tracking_code' => 'QueueFixture-C-'.$number, 'source' => 'walk_in', 'status' => 'pending',
                'complainant_name' => 'Complainant', 'complainant_contact' => '09170000000',
                'complainant_address' => 'Calarian', 'respondent_name' => 'Respondent', 'respondent_address' => 'Calarian',
                'what_happened' => 'Complaint narrative.', 'submitted_at' => now(),
            ]);
            Referral::create([
                'reference_no' => 'QueueFixture-R-'.$number, 'partner_agency_id' => $office->id, 'case_id' => $case->id,
                'fiscal_year_id' => $year->id, 'referral_text' => 'Queue fixture referral.', 'status' => 'sent', 'sent_at' => now(),
            ]);
        }

        $this->actingAs($admin);
        foreach ([
            ['admin.blotter.index', 'search', ['status' => 'recorded', 'fiscal_year_id' => $year->id]],
            ['admin.complaints.index', 'search', ['status' => 'pending']],
            ['admin.hearings.index', 'q', ['filter' => 'upcoming']],
            ['admin.referrals.index', 'search', ['status' => 'sent', 'type' => 'external']],
            ['admin.users.index', 'q', ['role' => 'staff']],
            ['admin.agencies.index', 'q', ['status' => 'approved']],
        ] as [$route, $key, $filters]) {
            $query = $filters + [$key => 'QueueFixture'];
            $secondPage = route($route, $query + ['page' => 2]);
            $this->get(route($route, $query))->assertOk()
                ->assertSee('queue-unified-card', false)
                ->assertSee('queue-compact-toolbar', false)
                ->assertSee($secondPage);
            $this->get($secondPage)->assertOk()->assertDontSee('match your filters.');
            $this->get(route($route, $filters + [$key => 'NoMatchingQueueRecords']))->assertOk()
                ->assertSee('match your filters.');
        }
    }
}
