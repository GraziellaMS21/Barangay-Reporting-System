<?php

namespace App\Services\Cases;

use App\Models\BarangayCase;
use App\Models\CaseParty;
use App\Models\CaseType;
use App\Models\ComplaintIntake;
use App\Models\Party;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FiscalYearService;
use App\Services\NumberingService;
use App\Support\CaseStatus;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaseDocketingService
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected NumberingService $numberingService,
        protected PartyMatchingService $partyMatchingService
    ) {}

    /**
     * Atomically docket an eligible complaint intake into an official Katarungang Pambarangay case.
     * Enforces Decision D-6: Every new Barangay Case originates strictly from an eligible Complaint Intake.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException|DomainException
     */
    public function docketComplaint(ComplaintIntake $complaint, array $validated, User $actor): BarangayCase
    {
        // 1. Idempotency check: If already docketed with a case, return the existing case
        if ($complaint->status === 'docketed' && $complaint->case_id) {
            $existingCase = BarangayCase::find($complaint->case_id);
            if ($existingCase) {
                return $existingCase;
            }
        }

        // 2. Status check: Only pending or needs_clarification can be docketed
        if (! in_array($complaint->status, ['pending', 'needs_clarification'])) {
            throw new DomainException("Cannot docket an intake with status '{$complaint->status}'. Only pending or clarified complaints can be docketed.");
        }

        // 3. Affirmative KP Eligibility Criteria Verification
        $kpEligibility = $validated['kp_eligibility'] ?? [];
        $requiredCriteria = [
            'same_barangay' => 'KP eligibility requires confirming both parties reside in Barangay Calarian or adjacent areas.',
            'kp_matter' => 'KP eligibility requires confirming the dispute falls under Lupon jurisdiction.',
            'non_confidential' => 'Disputes involving VAWC or child protection cannot be docketed under KP.',
            'residency_verified' => 'Please confirm complainant residency verification before docketing.',
        ];

        $errors = [];
        foreach ($requiredCriteria as $key => $message) {
            if (empty($kpEligibility[$key])) {
                $errors["kp_eligibility.{$key}"] = [$message];
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        // 4. Atomic Execution inside Database Transaction with concurrency lock and post-lock reload
        return DB::transaction(function () use ($complaint, $validated, $actor, $kpEligibility) {
            // Concurrency lock & reload inside transaction
            $locked = ComplaintIntake::where('id', $complaint->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new DomainException('Complaint intake record could not be found.');
            }

            // Reload fresh state from DB to detect concurrent commits
            $locked->refresh();

            // Concurrency idempotency check post-lock
            if ($locked->status === 'docketed' && $locked->case_id) {
                $existingCase = BarangayCase::find($locked->case_id);
                if ($existingCase) {
                    return $existingCase;
                }
            }

            if (! in_array($locked->status, ['pending', 'needs_clarification'])) {
                throw new DomainException("Cannot docket an intake with status '{$locked->status}'. Only pending or clarified complaints can be docketed.");
            }

            $fy = $this->fiscalYearService->forNewRecord();
            $caseNumber = $this->numberingService->next('case', $fy);
            $caseType = CaseType::findOrFail($validated['case_type_id']);

            $title = "{$caseType->name}: {$locked->complainant_name} vs. {$locked->respondent_name}";

            $narrativeSections = [];
            $narrativeSections[] = $validated['what_happened'];
            if (! empty($validated['why_how_happened'])) {
                $narrativeSections[] = "Circumstances:\n".$validated['why_how_happened'];
            }
            if (! empty($validated['rights_violated'])) {
                $narrativeSections[] = "Rights Violated:\n".$validated['rights_violated'];
            }
            if (! empty($validated['relief_requested'])) {
                $narrativeSections[] = "Relief Requested:\n".$validated['relief_requested'];
            }
            $fullNarrative = implode("\n\n", $narrativeSections);

            $incidentDate = null;
            $parsedWhenHappened = null;
            if (! empty($validated['when_happened']) && $validated['when_happened'] !== 'Not specified in narrative') {
                $ts = strtotime($validated['when_happened']);
                if ($ts !== false && $ts > 0) {
                    $incidentDate = date('Y-m-d', $ts);
                    $parsedWhenHappened = date('Y-m-d H:i:s', $ts);
                }
            }

            $case = BarangayCase::create([
                'case_number' => $caseNumber,
                'fiscal_year_id' => $fy->id,
                'case_type_id' => $caseType->id,
                'source' => 'complaint_intake',
                'title' => substr($title, 0, 150),
                'narrative' => $fullNarrative,
                'filed_on' => now()->toDateString(),
                'incident_date' => $incidentDate,
                'incident_location' => $validated['where_happened'] ?? 'Barangay Calarian',
                'purok_id' => $validated['purok_id'] ?? null,
                'status' => CaseStatus::FILED,
                'encoded_by' => $actor->id,
                'assigned_to' => $validated['assigned_to'] ?? null,
                'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
                'eligibility_checklist' => $kpEligibility,
            ]);

            // Match or create Complainant Party using PartyMatchingService
            $complainantParty = $this->matchOrCreateParty(
                fullName: $locked->complainant_name,
                alias: $locked->complainant_alias,
                contactNumber: $locked->complainant_contact,
                addressLine: $locked->complainant_address,
                residencyStatus: $locked->complainant_residency_claim ?? 'resident',
                purokId: $validated['purok_id'] ?? null
            );

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $complainantParty->id,
                'role' => 'complainant',
                'residency_at_filing' => $complainantParty->residency_status,
            ]);

            // Match or create Respondent Party using PartyMatchingService
            $respondentParty = $this->matchOrCreateParty(
                fullName: $locked->respondent_name,
                alias: $locked->respondent_alias,
                contactNumber: $locked->respondent_contact,
                addressLine: $locked->respondent_address,
                residencyStatus: 'resident',
                purokId: $validated['purok_id'] ?? null
            );

            CaseParty::create([
                'case_id' => $case->id,
                'party_id' => $respondentParty->id,
                'role' => 'respondent',
                'residency_at_filing' => $respondentParty->residency_status,
            ]);

            // Assign official complaint_number upon docketing if unassigned (e.g. online complaint)
            $complaintNumber = $locked->complaint_number ?: $this->numberingService->next('complaint', $fy);

            $oldStatus = $locked->status;

            // Mark complaint as docketed with two-way linkage
            $locked->update([
                'complaint_number' => $complaintNumber,
                'status' => 'docketed',
                'case_id' => $case->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'what_happened' => $validated['what_happened'],
                'who_involved' => $validated['who_involved'] ?? $locked->who_involved,
                'when_happened' => $parsedWhenHappened ?? $locked->when_happened,
                'where_happened' => $validated['where_happened'] ?? $locked->where_happened,
                'why_how_happened' => $validated['why_how_happened'] ?? $locked->why_how_happened,
                'rights_violated' => $validated['rights_violated'] ?? $locked->rights_violated,
                'relief_requested' => $validated['relief_requested'] ?? $locked->relief_requested,
                'field_provenance' => $validated['field_provenance'] ?? $locked->field_provenance,
            ]);

            $this->audit->log(
                by: $actor,
                action: 'complaint_intake.docketed',
                subject: $locked,
                old: ['status' => $oldStatus],
                new: [
                    'status' => 'docketed',
                    'case_id' => $case->id,
                    'case_number' => $case->case_number,
                    'complaint_number' => $complaintNumber,
                ]
            );

            return $case;
        });
    }

    /**
     * Match an existing active party using PartyMatchingService, or create a new party if no exact match is found.
     */
    protected function matchOrCreateParty(
        string $fullName,
        ?string $alias,
        ?string $contactNumber,
        ?string $addressLine,
        string $residencyStatus,
        ?int $purokId
    ): Party {
        $matches = $this->partyMatchingService->findPossibleDuplicates($fullName, null, $contactNumber);

        // Find exact match by normalized name or alias
        $exactMatch = $matches->first(function (Party $candidate) use ($fullName) {
            return strcasecmp(trim($candidate->full_name), trim($fullName)) === 0;
        });

        if ($exactMatch) {
            return $exactMatch;
        }

        return Party::create([
            'full_name' => $fullName,
            'alias' => $alias,
            'contact_number' => $contactNumber,
            'address_line' => $addressLine,
            'residency_status' => $residencyStatus,
            'purok_id' => $purokId,
        ]);
    }
}
