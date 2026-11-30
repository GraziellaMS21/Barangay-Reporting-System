<?php

namespace Database\Seeders;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Seeds blotters and complaints for the demo, called at the end of DemoDataSeeder.
 *
 * - Every demo case (CASE-YYYY-00001..4) gets its originating complaint via complaint_intakes.case_id.
 * - Numbers come from NumberingService, so they follow the configured Numbering Schemes.
 * - Idempotent: records are found by a natural key; a number is only drawn when a record is created.
 *
 * UNCONFIRMED (check ComplaintController): the complaint status strings below.
 * NOT POSSIBLE with the current schema: linking a blotter to a complaint or case (no column exists).
 */
class DemoComplaintBlotterSeeder extends Seeder
{
    private const ST_PENDING = 'pending';              // migration default
    private const ST_ACCEPTED = 'accepted';            // UNCONFIRMED
    private const ST_CLARIFY = 'needs_clarification';  // UNCONFIRMED
    private const ST_REFERRED = 'referred';            // ComplaintIntake::getReferralTargetAttribute

    public function run(): void
    {
        $numbering = app(NumberingService::class);
        $year = (int) now()->year;
        $fy = FiscalYear::where('year', $year)->firstOrFail();
        $frontDesk = User::where('email', 'tanod.desk@calarian.gov.ph')->firstOrFail();
        $secretary = User::where('email', 'secretary@calarian.gov.ph')->firstOrFail();
        $purokId = Purok::query()->orderBy('id')->value('id');

        // Two dedicated concerns for the "concern handoff" scenarios (none of the existing
        // demo concerns are interpersonal).
        $categoryId = Category::query()->orderBy('id')->value('id');
        $handoffBlotter = Report::firstOrCreate(
            ['tracking_code' => 'BRG-DEMO11'],
            [
                'description' => 'Two neighbors shouted threats at each other near the Purok 1 chapel; resident asks the barangay to record it.',
                'category_id' => $categoryId,
                'purok_id' => $purokId,
                'status' => 'submitted',
                'reporter_name' => 'Concerned Resident',
                'reporter_contact' => '09170000011',
            ]
        );
        $handoffComplaint = Report::firstOrCreate(
            ['tracking_code' => 'BRG-DEMO12'],
            [
                'description' => 'Resident wants to file a formal complaint against a neighbor whose livestock keep destroying her backyard garden.',
                'category_id' => $categoryId,
                'purok_id' => $purokId,
                'status' => 'submitted',
                'reporter_name' => 'Rosalinda Pineda',
                'reporter_contact' => '09170000012',
            ]
        );

        // ---- Blotters -------------------------------------------------------------------------
        $blotters = [
            [
                'key' => ['reporter_name' => 'Luzviminda O. Santos', 'incident_type' => 'lost_property'],
                'values' => [
                    'reporter_contact' => '0921-555-0501',
                    'reporter_address' => '55 Bougainvillea St., Purok 1',
                    'incident_date' => now()->subDays(2)->toDateString(),
                    'incident_location' => 'Normal Road, Calarian',
                    'narrative' => 'Resident reported loss of PhilHealth ID and UMID card while commuting along Normal Road. Logged for police/agency record purposes.',
                    'source' => 'walk_in',
                ],
            ],
            [
                'key' => ['reporter_name' => 'Maria Theresa Santos', 'incident_type' => 'noise'],
                'values' => [
                    'reporter_contact' => '0918-555-0201',
                    'reporter_address' => '45 Jasmin St., Purok 1',
                    'respondent_name' => 'Danilo R. Bautista',
                    'respondent_details' => '47 Jasmin St., Purok 1',
                    'incident_date' => now()->subDays(14)->toDateString(),
                    'incident_location' => 'Jasmin Street, Purok 1, Calarian',
                    'narrative' => 'Complainant reported loud videoke operating past 10:00 PM on weeknights.',
                    'source' => 'walk_in',
                ],
            ],
            [
                'key' => ['reporter_name' => 'Ferdinand A. Castro', 'incident_type' => 'physical_altercation'],
                'values' => [
                    'reporter_contact' => '0920-555-0401',
                    'reporter_address' => '12 Orchids Lane, Purok 1',
                    'respondent_name' => 'Alexander B. Ramos',
                    'respondent_details' => '15 Orchids Lane, Purok 1',
                    'incident_date' => now()->subDays(45)->toDateString(),
                    'incident_location' => 'Orchids Lane, Purok 1, Calarian',
                    'narrative' => 'Heated argument during a purok meeting led to a minor scuffle between the two parties.',
                    'source' => 'walk_in',
                ],
            ],
            [
                'key' => ['reporter_name' => 'Concerned Resident', 'incident_type' => 'verbal_dispute'],
                'values' => [
                    'reporter_contact' => '09170000011',
                    'incident_date' => now()->subDays(3)->toDateString(),
                    'incident_location' => 'Near the Purok 1 chapel, Calarian',
                    'narrative' => 'Recorded from a resident concern handed off from the concern queue: two neighbors exchanged threats.',
                    'source' => 'concern_handoff',
                    'source_report_id' => $handoffBlotter->id,
                ],
            ],
        ];

        foreach ($blotters as $row) {
            $this->firstOrNumber(
                Blotter::class,
                $row['key'],
                $row['values'] + [
                    'fiscal_year_id' => $fy->id,
                    'incident_time' => '20:30',
                    'reported_at' => $row['values']['incident_date'],
                    'purok_id' => $purokId,
                    'status' => 'recorded',
                    'recorded_by' => $frontDesk->id,
                ],
                fn () => $numbering->next('blotter', $fy),
                'blotter_number'
            );
        }

        // ---- Complaints -----------------------------------------------------------------------
        // Case-linked complaints reuse the parties DemoDataSeeder created for each case.
        $complaints = [
            [
                'case' => sprintf('CASE-%04d-00001', $year),
                'source' => 'online_portal', 'encoded_by' => null,
                'complainant' => ['Juan M. Dela Cruz', '0917-555-0101', '124 Sampaguita St., Purok 1'],
                'respondent' => ['Pedro S. Penduko', '126 Sampaguita St., Purok 1'],
                'narrative' => 'Respondent extended a hollow-block boundary fence about 0.5 meters into complainant\'s lot without a prior survey.',
                'relief' => 'Removal of the encroaching fence section and a joint survey.',
                'incident_days_ago' => 10, 'filed_days_ago' => 5,
            ],
            [
                'case' => sprintf('CASE-%04d-00002', $year),
                'source' => 'walk_in', 'encoded_by' => $frontDesk->id,
                'complainant' => ['Maria Theresa Santos', '0918-555-0201', '45 Jasmin St., Purok 1'],
                'respondent' => ['Danilo R. Bautista', '47 Jasmin St., Purok 1'],
                'narrative' => 'Respondent operates a commercial-grade videoke past 10:00 PM on weeknights, disrupting sleep in the neighborhood.',
                'relief' => 'Respondent stops videoke use after 9:00 PM.',
                'incident_days_ago' => 14, 'filed_days_ago' => 12,
            ],
            [
                'case' => sprintf('CASE-%04d-00003', $year),
                'source' => 'walk_in', 'encoded_by' => $frontDesk->id,
                'complainant' => ['Elena G. Mendoza', '0919-555-0301', '78 Rosas St., Purok 1'],
                'respondent' => ['Roberto K. Tan', '82 Rosas St., Purok 1'],
                'narrative' => 'Respondent has an unpaid balance of PHP 15,000 for sari-sari store merchandise taken on credit over four months.',
                'relief' => 'Payment of the PHP 15,000 balance.',
                'incident_days_ago' => 60, 'filed_days_ago' => 25,
            ],
            [
                'case' => sprintf('CASE-%04d-00004', $year),
                'source' => 'walk_in', 'encoded_by' => $frontDesk->id,
                'complainant' => ['Ferdinand A. Castro', '0920-555-0401', '12 Orchids Lane, Purok 1'],
                'respondent' => ['Alexander B. Ramos', '15 Orchids Lane, Purok 1'],
                'narrative' => 'Heated altercation during a purok meeting resulted in a minor physical confrontation.',
                'relief' => 'Settlement or, failing that, a Certification to File Action.',
                'incident_days_ago' => 45, 'filed_days_ago' => 40,
            ],
            [
                'case' => null, 'status' => self::ST_PENDING,
                'source' => 'concern_handoff', 'encoded_by' => $frontDesk->id,
                'source_report_id' => $handoffComplaint->id,
                'complainant' => ['Rosalinda Pineda', '09170000012', '30 Dahlia St., Purok 1'],
                'respondent' => ['Gregorio L. Manalo', '32 Dahlia St., Purok 1'],
                'narrative' => 'Respondent\'s livestock repeatedly enter complainant\'s backyard and destroy her garden.',
                'relief' => 'Respondent pens his livestock and pays for the damaged crops.',
                'incident_days_ago' => 6, 'filed_days_ago' => 3,
            ],
            [
                'case' => null, 'status' => self::ST_CLARIFY,
                'source' => 'walk_in', 'encoded_by' => $frontDesk->id,
                'complainant' => ['Liza Reyes', '0922-555-0601', '9 Santan St., Purok 1'],
                'respondent' => ['Mario Villanueva', '11 Santan St., Purok 1'],
                'narrative' => 'Complainant says respondent damaged her property but did not give the date or place.',
                'relief' => 'Payment for damages.',
                'reason' => 'Please provide the exact date and location of the incident and an estimate of the damage.',
                'incident_days_ago' => 20, 'filed_days_ago' => 4,
            ],
            [
                'case' => null, 'status' => self::ST_REFERRED,
                'source' => 'walk_in', 'encoded_by' => $frontDesk->id,
                'complainant' => ['Nora Gomez', '0923-555-0701', '21 Gumamela St., Purok 1'],
                'respondent' => ['Eddie Flores', '24 Gumamela St., Purok 1'],
                'narrative' => 'Complainant alleges respondent threatened her with a bladed weapon.',
                'relief' => 'Criminal prosecution of the respondent.',
                'reason' => 'Referred to City Prosecutor: the alleged offense carries a penalty beyond Lupon authority.',
                'incident_days_ago' => 8, 'filed_days_ago' => 4,
            ],
        ];

        foreach ($complaints as $row) {
            $case = $row['case'] ? BarangayCase::where('case_number', $row['case'])->first() : null;
            if ($row['case'] && ! $case) {
                $this->command?->warn("Case {$row['case']} not found; run DemoDataSeeder first. Skipping its complaint.");
                continue;
            }

            [$cName, $cContact, $cAddress] = $row['complainant'];
            [$rName, $rAddress] = $row['respondent'];
            $status = $row['status'] ?? self::ST_ACCEPTED;
            $decided = $status !== self::ST_PENDING;
            $submittedAt = now()->subDays($row['filed_days_ago'] + 1);

            $this->firstOrNumber(
                ComplaintIntake::class,
                ['complainant_name' => $cName, 'respondent_name' => $rName],
                [
                    'source' => $row['source'],
                    'source_report_id' => $row['source_report_id'] ?? null,
                    'encoded_by' => $row['encoded_by'],
                    'purok_id' => $purokId,
                    'complainant_contact' => $cContact,
                    'complainant_address' => $cAddress,
                    'complainant_residency_claim' => 'resident',
                    'respondent_address' => $rAddress,
                    'incident_narrative' => $row['narrative'],
                    'rights_and_relief' => $row['relief'],
                    'when_happened' => now()->subDays($row['incident_days_ago']),
                    'ai_status' => 'pending',
                    'confidentiality_screen_passed' => true,
                    'consent_at' => $submittedAt,
                    'status' => $status,
                    'reviewed_by' => $decided ? $secretary->id : null,
                    'reviewed_at' => $decided ? now()->subDays($row['filed_days_ago']) : null,
                    'outcome_reason' => $row['reason'] ?? null,
                    'case_id' => $case?->id,
                    'submitted_at' => $submittedAt,
                ],
                fn () => $numbering->next('complaint', $fy),
                'complaint_number'
            );
        }
    }

    /**
     * Update the record matching $key, or create it with a freshly issued number.
     * The number is only drawn on create, so re-seeding never burns sequence numbers.
     */
    private function firstOrNumber(string $model, array $key, array $values, \Closure $nextNumber, string $numberColumn): Model
    {
        $existing = $model::where($key)->first();

        if ($existing) {
            $existing->update($values);

            return $existing;
        }

        return $model::create($key + $values + [$numberColumn => $nextNumber()]);
    }
}