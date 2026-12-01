<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\ComplaintNote;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\RecordLink;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SharedReferralService
{
    /**
     * Pre-defined agency options by record domain.
     */
    public const AGENCIES_BLOTTER = [
        'PNP Station 8 (Ayala/Calarian)' => 'Philippine National Police - Station',
        'Bureau of Fire Protection (BFP)' => 'Fire / Arson / Safety',
        'City Social Welfare and Development (CSWD)' => 'Social Welfare / Family Assistance',
        'City Health Office (CHO)' => 'Health / Sanitation / Public Safety',
        'City Engineer\'s Office (CEO)' => 'Public Works / Infrastructure',
        'Other External Agency' => 'Other Agency',
    ];

    public const AGENCIES_COMPLAINT = [
        'PNP Women and Children Protection Desk (WCPD)' => 'VAWC & Child Protection (Mandatory Referral)',
        'PNP Station 8 (Ayala/Calarian)' => 'Criminal Offenses Beyond KP Jurisdiction',
        'City Social Welfare and Development (CSWD)' => 'Family & Minor Welfare',
        'City Prosecutor\'s Office' => 'Direct Court Action / Criminal Inquest',
        'Public Attorney\'s Office (PAO)' => 'Legal Assistance for Indigent Parties',
        'Adjacent Barangay' => 'Cross-Boundary Resident Dispute',
        'Other External Agency' => 'Other Agency',
    ];

    public const AGENCIES_CONCERN = [
        'City Engineer\'s Office (CEO)' => 'Roads, Bridges, & Drainage',
        'City Environment and Natural Resources Office (CENRO)' => 'Waste Management & Environment',
        'Zamboanga City Water District (ZCWD)' => 'Water Supply & Leakage',
        'ZAMCELCO (Electric Cooperative)' => 'Electrical & Streetlights',
        'City Health Office (CHO)' => 'Sanitation & Health Hazards',
        'City Planning & Development Office (CPDO)' => 'Zoning & Urban Planning',
        'Other External Agency' => 'Other Agency',
    ];

    public const REASON_CATEGORIES = [
        'beyond_kp_jurisdiction' => 'Beyond Barangay / KP Jurisdiction',
        'vawc_child_protection' => 'VAWC / Child Protection Matter',
        'criminal_offense' => 'Criminal Offense Requiring Law Enforcement',
        'urgent_safety_hazard' => 'Immediate Public Safety / Health Hazard',
        'resident_outside_boundary' => 'Parties Reside in Different Cities/Provinces',
        'specialized_agency' => 'Specialized Technical Agency Jurisdiction',
        'other' => 'Other Legal or Administrative Ground',
    ];

    public const REFERRAL_METHODS = [
        'formal_endorsement' => 'Formal Endorsement Letter',
        'phone_coordination' => 'Direct Phone Coordination',
        'walk_in_escort' => 'Walk-in Accompanied Escort',
        'resident_self_referral' => 'Citizen Self-Referral with Endorsement Slip',
    ];

    /**
     * Get appropriate agency targets based on model type.
     *
     * @return array<string, string>
     */
    public function getAgencyOptionsFor(Model $record): array
    {
        return match (get_class($record)) {
            Blotter::class => self::AGENCIES_BLOTTER,
            ComplaintIntake::class => self::AGENCIES_COMPLAINT,
            default => self::AGENCIES_CONCERN,
        };
    }

    /**
     * Check whether any linked record (duplicate, cross-complaint, related, supplemental, recurring)
     * was already referred to the same target agency.
     *
     * @return array{warning: bool, message?: string, details?: array}|null
     */
    public function checkLinkedRecordReferralWarning(Model $record, string $agencyName): ?array
    {
        $cleanAgency = strtolower(trim($agencyName));
        if ($cleanAgency === '') {
            return null;
        }

        $recordClass = get_class($record);

        // Fetch linked record IDs
        $linkedLinks = RecordLink::query()
            ->where(function ($q) use ($recordClass, $record) {
                $q->where(function ($sub) use ($recordClass, $record) {
                    $sub->where('source_type', $recordClass)->where('source_id', $record->id);
                })->orWhere(function ($sub) use ($recordClass, $record) {
                    $sub->where('target_type', $recordClass)->where('target_id', $record->id);
                });
            })
            ->whereIn('status', ['confirmed', 'suggested'])
            ->get();

        foreach ($linkedLinks as $link) {
            $isSource = ($link->source_type === $recordClass && $link->source_id === $record->id);
            $linkedType = $isSource ? $link->target_type : $link->source_type;
            $linkedId = $isSource ? $link->target_id : $link->source_id;

            // Find existing referrals on this linked record
            $existingReferrals = Referral::query()
                ->where('referralable_type', $linkedType)
                ->where('referralable_id', $linkedId)
                ->get();

            // Fallback for reports
            if ($linkedType === Report::class && $existingReferrals->isEmpty()) {
                $existingReferrals = Referral::query()->where('report_id', $linkedId)->get();
            }

            foreach ($existingReferrals as $ref) {
                $refAgency = strtolower(trim((string) ($ref->agencyDisplayName())));
                if (str_contains($refAgency, $cleanAgency) || str_contains($cleanAgency, $refAgency)) {
                    $linkedModel = $linkedType::find($linkedId);
                    $linkedCode = $linkedModel?->complaint_number
                        ?? $linkedModel?->blotter_number
                        ?? $linkedModel?->tracking_code
                        ?? "#{$linkedId}";

                    $relLabel = ucwords(str_replace('_', ' ', $link->relationship_type));
                    $dateStr = $ref->sent_at?->format('M d, Y') ?? $ref->created_at->format('M d, Y');

                    return [
                        'warning' => true,
                        'message' => "{$linkedCode} (linked {$relLabel}) was already referred to {$ref->agencyDisplayName()} on {$dateStr}. Referral Ref: {$ref->reference_no}. Proceed anyway?",
                        'details' => [
                            'linked_code' => $linkedCode,
                            'relationship_type' => $link->relationship_type,
                            'agency_name' => $ref->agencyDisplayName(),
                            'date' => $dateStr,
                            'reference_no' => $ref->reference_no,
                        ],
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Create and record a referral for Blotter, Complaint, or Concern.
     */
    public function createReferral(Model $record, array $validated, User $user): Referral
    {
        return DB::transaction(function () use ($record, $validated, $user): Referral {
            $recordClass = get_class($record);

            $currentYear = (int) date('Y');
            $activeFiscalYear = FiscalYear::query()->where('status', 'active')->first()
                ?? FiscalYear::query()->orderByDesc('year')->first()
                ?? FiscalYear::create([
                    'year' => $currentYear,
                    'label' => "FY {$currentYear}",
                    'starts_on' => "{$currentYear}-01-01",
                    'ends_on' => "{$currentYear}-12-31",
                    'status' => 'active',
                    'is_locked' => false,
                ]);

            $agencyName = trim($validated['agency_name']);

            // Find matching Office if existing
            $office = Office::query()
                ->where('name', $agencyName)
                ->where('is_external', true)
                ->first();

            $prefix = match ($recordClass) {
                Blotter::class => 'REF-BLT-',
                ComplaintIntake::class => 'REF-CMP-',
                default => 'REF-BRG-',
            };

            $refNo = $prefix.str_pad((string) $record->id, 5, '0', STR_PAD_LEFT);
            $count = 1;
            while (Referral::query()->where('reference_no', $refNo)->exists()) {
                $refNo = $prefix.str_pad((string) $record->id, 5, '0', STR_PAD_LEFT).'-'.$count;
                $count++;
            }

            $referral = Referral::create([
                'fiscal_year_id' => $activeFiscalYear->id,
                'referralable_type' => $recordClass,
                'referralable_id' => $record->id,
                'report_id' => $record instanceof Report ? $record->id : null,
                'office_id' => $office?->id,
                'agency_id' => $office?->id,
                'agency_name' => $agencyName,
                'contact_person' => $validated['contact_person'] ?? null,
                'reference_no' => $refNo,
                'referral_text' => $validated['referral_reason'],
                'reason_category' => $validated['reason_category'] ?? null,
                'information_shared' => $validated['information_shared'] ?? [],
                'resident_informed' => (bool) ($validated['resident_informed'] ?? false),
                'resident_informed_how' => $validated['resident_informed_how'] ?? null,
                'method' => $validated['method'] ?? 'formal_endorsement',
                'mode' => 'manual',
                'status' => 'sent',
                'sent_via' => $validated['method'] ?? 'formal_endorsement',
                'sent_at' => now(),
                'prepared_by' => $user->id,
                'created_by' => $user->id,
                'follow_up_owner_id' => $user->id,
            ]);

            // Lifecycle and Audit handling per model type
            if ($record instanceof Blotter) {
                // Blotters are immutable historical records: DO NOT change status!
                // Add timeline entry via audit log
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'blotter.referred',
                    'model' => Blotter::class,
                    'model_id' => $record->id,
                    'old_values' => ['status' => $record->status],
                    'new_values' => [
                        'status' => $record->status, // Unchanged
                        'referred_to' => $agencyName,
                        'referral_ref' => $refNo,
                        'reason' => $validated['referral_reason'],
                    ],
                ]);
            } elseif ($record instanceof ComplaintIntake) {
                $oldStatus = $record->status;
                $fullReason = "Referred to {$agencyName}: {$validated['referral_reason']}";

                $record->update([
                    'status' => 'referred',
                    'outcome_reason' => $fullReason,
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);

                ComplaintNote::create([
                    'complaint_id' => $record->id,
                    'user_id' => $user->id,
                    'note_type' => 'internal',
                    'body' => "Referred to {$agencyName} (Ref: {$refNo}). Reason: {$validated['referral_reason']}",
                ]);

                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'complaint_intake.referred',
                    'model' => ComplaintIntake::class,
                    'model_id' => $record->id,
                    'old_values' => ['status' => $oldStatus],
                    'new_values' => [
                        'status' => 'referred',
                        'agency' => $agencyName,
                        'reference_no' => $refNo,
                        'reason' => $validated['referral_reason'],
                    ],
                ]);
            }

            return $referral;
        });
    }

    /**
     * Update an external referral's lifecycle status (acknowledged, action taken, returned, resolved).
     */
    public function updateReferralStatus(Referral $referral, string $newStatus, array $data, User $user): void
    {
        DB::transaction(function () use ($referral, $newStatus, $data, $user) {
            $oldStatus = $referral->status;
            $updateData = ['status' => $newStatus];

            if ($newStatus === 'acknowledged') {
                $updateData['acknowledged_at'] = now();
            } elseif ($newStatus === 'closed' || $newStatus === 'resolved') {
                $updateData['closed_at'] = now();
                $updateData['outcome'] = $data['outcome'] ?? 'resolved';
            } elseif ($newStatus === 'returned' || $newStatus === 'declined') {
                $updateData['returned_reason'] = $data['returned_reason'] ?? null;
                $updateData['outcome'] = 'declined';
            }

            if (! empty($data['agency_reference_no'])) {
                $updateData['agency_reference_no'] = $data['agency_reference_no'];
            }

            $referral->update($updateData);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'referral.status_updated',
                'model' => Referral::class,
                'model_id' => $referral->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => array_merge(['status' => $newStatus], $data),
            ]);

            // If referral was returned or declined, allow reopening complaint
            if (in_array($newStatus, ['returned', 'declined'], true) && ($data['reopen_record'] ?? false)) {
                $parent = $referral->referralable ?? ($referral->report_id ? Report::find($referral->report_id) : null);
                if ($parent instanceof ComplaintIntake) {
                    $parent->update([
                        'status' => 'pending',
                        'outcome_reason' => "Referral returned by {$referral->agencyDisplayName()}: ".($data['returned_reason'] ?? 'No reason stated'),
                    ]);

                    ComplaintNote::create([
                        'complaint_id' => $parent->id,
                        'user_id' => $user->id,
                        'note_type' => 'internal',
                        'body' => "Complaint reopened following agency return from {$referral->agencyDisplayName()}.",
                    ]);
                }
            }
        });
    }
}
