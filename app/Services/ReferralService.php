<?php

namespace App\Services;

use App\Mail\ReferralUpdateMail;
use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\EscalationDestination;
use App\Models\NotificationLog;
use App\Models\PartnerAgency;
use App\Models\Referral;
use App\Models\ReferralAttachment;
use App\Models\ReferralUpdate;
use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Models\Setting;
use App\Models\User;
use App\Support\BarangayPosition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Referral tracking for reports beyond barangay authority.
 * Agencies have no accounts: the barangay admin logs every update.
 */
class ReferralService
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly ReportStatusService $statusService
    ) {}

    /**
     * Create (or update) the referral for a report, then move the report to
     * "referred" through ReportStatusService. Runs inside one transaction.
     */
    public function prepareReferral(
        Report $report,
        ?PartnerAgency $agency,
        ?User $user,
        ?string $letterText = null,
        ?string $residentMessage = null,
        ?int $followUpOwnerId = null,
        ?string $agencyName = null,
        bool $saveToAgencyList = false,
        ?string $mode = null
    ): Referral {
        if ($agency === null && ! empty($agencyName) && $saveToAgencyList) {
            $agency = PartnerAgency::firstOrCreate(
                ['name' => trim($agencyName)],
                ['is_active' => true]
            );
        }

        if ($agency !== null) {
            if (! $agency->is_active) {
                throw new \InvalidArgumentException('The selected agency is inactive.');
            }
        } elseif (empty($agencyName)) {
            throw new \InvalidArgumentException('Choose an external agency before preparing the referral.');
        }

        return DB::transaction(function () use ($report, $agency, $user, $letterText, $residentMessage, $followUpOwnerId, $agencyName, $mode): Referral {
            $lockedReport = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($lockedReport->is_emergency || $lockedReport->status === 'emergency_flagged') {
                throw new \InvalidArgumentException('Emergency reports cannot be referred to external agencies.');
            }

            if (in_array($lockedReport->status, ['resolved', 'no_action', 'merged'], true)) {
                throw new \InvalidArgumentException('Closed or resolved reports cannot be referred.');
            }

            $referralQuery = Referral::query()->where('report_id', $lockedReport->id);
            if ($agency !== null) {
                $referralQuery->where('partner_agency_id', $agency->id);
            } else {
                $referralQuery->where('agency_name', $agencyName);
            }
            $referral = $referralQuery->first();

            if ($referral !== null && in_array($referral->status, ['sent', 'acknowledged', 'action_taken'], true)) {
                $displayName = $agency ? $agency->name : $agencyName;
                throw new \InvalidArgumentException("An active referral ({$referral->reference_no}) is already in progress with {$displayName}.");
            }

            $letter = $letterText !== null && trim($letterText) !== ''
                ? $letterText
                : ($agency ? $this->buildLetter($lockedReport, $agency) : "To: {$agencyName}\n\nRe: Endorsement of Report {$lockedReport->tracking_code}\n\nRespectfully referred for your official action.\n\nBarangay Calarian Operations");

            $ownerId = $followUpOwnerId ?? $user?->id;
            $hasAccount = $agency ? $agency->hasActiveAgencyAccount() : false;
            $resolvedMode = $mode ?? ($hasAccount ? 'in_system' : 'manual');
            $isSent = $resolvedMode === 'in_system';
            $refNo = $referral?->reference_no ?? $this->generateReferenceNo();

            $initialVersions = [
                [
                    'version' => 1,
                    'text' => $letter,
                    'saved_by' => $user?->name ?? 'Staff',
                    'saved_at' => now()->toIso8601String(),
                    'reason' => 'Initial endorsement letter',
                ],
            ];

            if ($referral === null) {
                $fy = $lockedReport->fiscalYear ?? app(FiscalYearService::class)->active();
                $referralData = [
                    'fiscal_year_id' => $fy?->id,
                    'report_id' => $lockedReport->id,
                    'partner_agency_id' => $agency?->id,
                    'agency_name' => $agency?->name ?? $agencyName,
                    'reference_no' => $refNo,
                    'referral_text' => $letter,
                    'letter_versions' => $initialVersions,
                    'mode' => $resolvedMode,
                    'status' => $isSent ? 'sent' : 'prepared',
                    'prepared_by' => $user?->id,
                    'follow_up_owner_id' => $ownerId,
                ];

                if ($isSent) {
                    $referralData['sent_at'] = now();
                    $referralData['sent_via'] = 'portal';
                    $referralData['follow_up_at'] = now()->addDays(3);
                }

                $referral = Referral::query()->create($referralData);
            } else {
                $updateData = [
                    'referral_text' => $letter,
                    'letter_versions' => $referral->letter_versions ?: $initialVersions,
                    'mode' => $resolvedMode,
                    'status' => $isSent ? 'sent' : 'prepared',
                    'prepared_by' => $user?->id ?? $referral->prepared_by,
                    'follow_up_owner_id' => $ownerId ?? $referral->follow_up_owner_id ?? $referral->prepared_by,
                    'closed_at' => null,
                    'outcome' => null,
                ];

                if ($isSent) {
                    $updateData['sent_at'] = now();
                    $updateData['sent_via'] = 'portal';
                    $updateData['follow_up_at'] = now()->addDays(3);
                }

                $referral->update($updateData);
            }

            $agencyDisplayName = $agency?->name ?? $agencyName;
            $note = $residentMessage !== null && trim($residentMessage) !== ''
                ? $residentMessage
                : 'We referred this report to '.$agencyDisplayName.'.';

            if ($lockedReport->status !== 'referred') {
                $this->statusService->transition($lockedReport, 'referred', $note, $user);
            } else {
                $lockedReport->statusLogs()->create([
                    'user_id' => $user?->id,
                    'from_status' => 'referred',
                    'to_status' => 'referred',
                    'note' => 'Referral updated: '.$referral->reference_no.' for '.$agencyDisplayName.'.',
                ]);
            }

            if ($hasAccount && $agency !== null) {
                $agencyUsers = $agency->users()->where('role', 'agency')->where('is_active', true)->get();
                foreach ($agencyUsers as $agencyUser) {
                    $lockedReport->statusLogs()->create([
                        'user_id' => $user?->id,
                        'notify_user_id' => $agencyUser->id,
                        'from_status' => $lockedReport->status,
                        'to_status' => 'referred',
                        'update_type' => 'referral_sent',
                        'internal_note' => "In-system referral {$referral->reference_no} dispatched to {$agency->name}.",
                        'visible_to_resident' => false,
                    ]);
                }

                ReportThreadMessage::create([
                    'report_id' => $lockedReport->id,
                    'sender_role' => 'system',
                    'body' => "In-system referral {$referral->reference_no} sent to {$agency->name}.",
                ]);
            }

            return $referral->refresh();
        });
    }

    /** Update letter content and record a new version. */
    public function updateLetter(Referral $referral, string $letterText, User $user, ?string $reason = null): Referral
    {
        $versions = $referral->letter_versions ?? [];
        if (empty($versions) && $referral->referral_text) {
            $versions[] = [
                'version' => 1,
                'text' => $referral->referral_text,
                'saved_by' => $referral->preparedBy?->name ?? 'Staff',
                'saved_at' => $referral->created_at?->toIso8601String() ?? now()->toIso8601String(),
                'reason' => 'Initial letter',
            ];
        }

        $nextVer = count($versions) + 1;
        $versions[] = [
            'version' => $nextVer,
            'text' => $letterText,
            'saved_by' => $user->name,
            'saved_at' => now()->toIso8601String(),
            'reason' => $reason,
        ];

        $referral->update([
            'referral_text' => $letterText,
            'letter_versions' => $versions,
        ]);

        if ($referral->report) {
            $referral->report->statusLogs()->create([
                'user_id' => $user->id,
                'from_status' => $referral->report->status,
                'to_status' => $referral->report->status,
                'update_type' => 'referral_letter_updated',
                'internal_note' => "Referral endorsement letter updated to version {$nextVer} by {$user->name}.".($reason ? " Reason: {$reason}" : ''),
                'visible_to_resident' => false,
            ]);
        }

        return $referral;
    }

    /** Acknowledge an in-system referral by an agency user. */
    public function acknowledge(Referral $referral, User $user, ?string $agencyRefNo = null): Referral
    {
        DB::transaction(function () use ($referral, $user, $agencyRefNo) {
            $attributes = [
                'status' => 'acknowledged',
                'acknowledged_at' => now(),
                'handler_user_id' => $user->id,
            ];
            if ($agencyRefNo) {
                $attributes['agency_reference_no'] = $agencyRefNo;
            }
            $referral->update($attributes);

            $referral->updates()->create([
                'user_id' => $user->id,
                'note' => 'Receipt acknowledged by '.$user->name.($agencyRefNo ? " (Ref: {$agencyRefNo})" : ''),
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => true,
            ]);

            if ($referral->report) {
                $referral->report->statusLogs()->create([
                    'user_id' => $user->id,
                    'notify_user_id' => $referral->follow_up_owner_id ?? $referral->prepared_by,
                    'from_status' => $referral->report->status,
                    'to_status' => $referral->report->status,
                    'update_type' => 'referral_acknowledged',
                    'note' => "Referral receipt acknowledged by {$user->name} ({$referral->agencyDisplayName()}).",
                    'visible_to_resident' => true,
                ]);

                ReportThreadMessage::create([
                    'report_id' => $referral->report->id,
                    'sender_role' => 'system',
                    'body' => "{$referral->agencyDisplayName()} acknowledged referral {$referral->reference_no}. Handler: {$user->name}.",
                ]);
            }
        });

        return $referral->refresh();
    }

    /** Return referral to barangay with required reason. */
    public function returnToBarangay(Referral $referral, User $user, string $reason): Referral
    {
        DB::transaction(function () use ($referral, $user, $reason) {
            $referral->update([
                'status' => 'returned_to_staff',
                'returned_reason' => $reason,
            ]);

            $referral->updates()->create([
                'user_id' => $user->id,
                'note' => 'Returned to barangay: '.$reason,
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => false,
            ]);

            if ($referral->report) {
                $report = $referral->report;
                $this->statusService->transition(
                    $report,
                    'returned_to_staff',
                    "Returned by {$referral->agencyDisplayName()} — {$reason}",
                    $user
                );

                ReportThreadMessage::create([
                    'report_id' => $report->id,
                    'sender_role' => 'agency',
                    'body' => "Returned referral to barangay: {$reason}",
                ]);
            }
        });

        return $referral->refresh();
    }

    /** Withdraw referral by staff. */
    public function withdraw(Referral $referral, User $user, string $reason): Referral
    {
        DB::transaction(function () use ($referral, $user, $reason) {
            $referral->update([
                'status' => 'closed',
                'outcome' => 'withdrawn',
                'returned_reason' => $reason,
                'closed_at' => now(),
            ]);

            $referral->updates()->create([
                'user_id' => $user->id,
                'note' => 'Referral withdrawn by staff: '.$reason,
                'channel' => 'other',
                'visible_to_resident' => false,
            ]);

            if ($referral->report) {
                $this->statusService->transition(
                    $referral->report,
                    'returned_to_staff',
                    "Referral withdrawn by staff ({$user->name}). Reason: {$reason}",
                    $user
                );
            }
        });

        return $referral->refresh();
    }

    /** Switch referral to manual tracking mode. */
    public function switchToManual(Referral $referral, User $user, ?string $reason = null): Referral
    {
        $referral->update([
            'mode' => 'manual',
        ]);

        if ($referral->report) {
            $referral->report->statusLogs()->create([
                'user_id' => $user->id,
                'from_status' => $referral->report->status,
                'to_status' => $referral->report->status,
                'update_type' => 'referral_mode_switched',
                'internal_note' => "Switched referral tracking to manual by {$user->name}.".($reason ? " Reason: {$reason}" : ''),
                'visible_to_resident' => false,
            ]);
        }

        return $referral->refresh();
    }

    /** Verify and close referral / report by staff. */
    public function verifyAndClose(Referral $referral, User $user, ?string $note = null): Referral
    {
        DB::transaction(function () use ($referral, $user, $note) {
            $referral->update([
                'status' => 'closed',
                'outcome' => 'resolved',
                'closed_at' => now(),
            ]);

            if ($referral->report) {
                $this->statusService->transition(
                    $referral->report,
                    'resolved',
                    $note ?: 'Staff verified agency resolution and closed the report.',
                    $user
                );
            }
        });

        return $referral->refresh();
    }

    /** Return referral for rework to agency. */
    public function returnForRework(Referral $referral, User $user, string $reason): Referral
    {
        DB::transaction(function () use ($referral, $user, $reason) {
            $referral->update([
                'status' => 'action_taken',
            ]);

            if ($referral->report) {
                $this->statusService->transition(
                    $referral->report,
                    'in_progress',
                    "Returned for rework: {$reason}",
                    $user
                );

                ReportThreadMessage::create([
                    'report_id' => $referral->report->id,
                    'sender_role' => 'staff',
                    'body' => "Staff returned referral for rework: {$reason}",
                ]);

                if ($referral->partnerAgency) {
                    $agencyUsers = $referral->partnerAgency->users()->where('role', 'agency')->where('is_active', true)->get();
                    foreach ($agencyUsers as $agencyUser) {
                        $referral->report->statusLogs()->create([
                            'user_id' => $user->id,
                            'notify_user_id' => $agencyUser->id,
                            'from_status' => 'for_verification',
                            'to_status' => 'in_progress',
                            'update_type' => 'returned_for_rework',
                            'internal_note' => "Returned for rework by staff: {$reason}",
                            'visible_to_resident' => false,
                        ]);
                    }
                }
            }
        });

        return $referral->refresh();
    }

    /** Mark the referral as sent and schedule the follow-up date. */
    public function markSent(Referral $referral, User $user, ?string $sentAt = null, ?string $sentVia = null, ?string $followUpAt = null): Referral
    {
        $sentDate = $sentAt ? Carbon::parse($sentAt) : now();
        $via = in_array($sentVia, array_keys(Referral::SENT_VIA), true) ? $sentVia : null;
        $followUpDate = $followUpAt
            ? Carbon::parse($followUpAt)
            : $sentDate->copy()->addDays((int) (setting('referral.follow_up_days') ?? Setting::value('referral_follow_up_days') ?? config('reports.referrals.follow_up_days', 3)));

        $agencyDisplayName = $referral->agencyDisplayName();

        DB::transaction(function () use ($referral, $user, $sentDate, $via, $followUpDate, $agencyDisplayName): void {
            $referral->update([
                'sent_at' => $sentDate,
                'sent_via' => $via,
                'follow_up_at' => $followUpDate,
                'status' => 'sent',
            ]);

            if ($referral->report) {
                $referral->report->statusLogs()->create([
                    'user_id' => $user->id,
                    'from_status' => $referral->report->status,
                    'to_status' => $referral->report->status,
                    'note' => 'Referral '.$referral->reference_no.' marked as sent to '.$agencyDisplayName
                        .($via ? ' via '.$via : '').'. Follow up on '.$followUpDate->format('M d, Y').'.',
                ]);
            }
        });

        if ($referral->report) {
            $this->notifyResident(
                $referral->report,
                'Your report was referred to '.$agencyDisplayName,
                'Your report '.$referral->report->tracking_code.' was referred to '.$agencyDisplayName
                    .' on '.$sentDate->format('M d, Y').'. We will keep you updated here.',
                'referral_sent'
            );
        }

        return $referral->refresh();
    }

    /**
     * Log an agency update (phone call, email reply, site visit, ...) and
     * optionally move the referral status forward (acknowledged, action_taken).
     */
    public function logUpdate(
        Referral $referral,
        User $user,
        string $note,
        string $channel,
        ?string $occurredAt = null,
        ?string $photoPath = null,
        ?string $agencyReferenceNo = null,
        ?string $newStatus = null,
        bool $visibleToResident = true
    ): ReferralUpdate {
        $update = DB::transaction(function () use ($referral, $user, $note, $channel, $occurredAt, $photoPath, $agencyReferenceNo, $newStatus, $visibleToResident): ReferralUpdate {
            $created = $referral->updates()->create([
                'user_id' => $user->id,
                'note' => $note,
                'channel' => $channel,
                'occurred_at' => $occurredAt ? Carbon::parse($occurredAt) : now(),
                'photo_path' => $photoPath,
                'visible_to_resident' => $visibleToResident,
            ]);

            $attributes = [];
            if ($agencyReferenceNo !== null && trim($agencyReferenceNo) !== '') {
                $attributes['agency_reference_no'] = trim($agencyReferenceNo);
            }
            if ($newStatus !== null && in_array($newStatus, Referral::UPDATE_TARGET_STATUSES, true) && $referral->isOpen()) {
                $attributes['status'] = $newStatus;
            }
            if ($attributes !== []) {
                $referral->update($attributes);
            }

            // Keep internal-only update text out of the resident-visible timeline.
            $timelineNote = $visibleToResident
                ? 'Referral update for '.$referral->reference_no.' ('.$referral->status.'): '.Str::limit($note, 120)
                : 'Internal referral update logged for '.$referral->reference_no.' ('.$referral->status.'). Details are not shown to the resident.';

            if ($referral->report) {
                $referral->report->statusLogs()->create([
                    'user_id' => $user->id,
                    'from_status' => $referral->report->status,
                    'to_status' => $referral->report->status,
                    'note' => $timelineNote,
                ]);
            }

            return $created;
        });

        if ($referral->report && $update->visible_to_resident) {
            $this->notifyResident(
                $referral->report,
                'Update on your report from '.$referral->agencyDisplayName(),
                'Update on report '.$referral->report->tracking_code.' ('.$referral->agencyDisplayName().'): '.Str::limit($note, 200),
                'referral_update'
            );
        }

        return $update;
    }

    /**
     * Close the referral. A resolved agency outcome moves a referred report to
     * in_progress for barangay staff verification and proof before resolution;
     * declined or no_response keeps the report open for the next action.
     */
    public function close(Referral $referral, User $user, string $outcome, string $note): Referral
    {
        $movedToInProgress = DB::transaction(function () use ($referral, $user, $outcome, $note): bool {
            $attributes = [
                'status' => 'closed',
                'closed_at' => now(),
                'outcome' => $outcome,
            ];
            if ($referral->sent_at === null) {
                $attributes['follow_up_at'] = null;
            }
            $referral->update($attributes);

            $referral->updates()->create([
                'user_id' => $user->id,
                'note' => 'Referral closed ('.$outcome.'): '.$note,
                'channel' => 'other',
                'visible_to_resident' => $outcome === 'resolved',
            ]);

            if ($referral->report) {
                if ($outcome === 'resolved' && $this->statusService->canTransition($referral->report->status, 'in_progress')) {
                    $this->statusService->transition(
                        $referral->report,
                        'in_progress',
                        'Agency reported the referred issue as resolved; awaiting barangay verification and proof: '.Str::limit($note, 150),
                        $user
                    );

                    return true;
                }

                $referral->report->statusLogs()->create([
                    'user_id' => $user->id,
                    'from_status' => $referral->report->status,
                    'to_status' => $referral->report->status,
                    'note' => 'Referral '.$referral->reference_no.' closed ('.$outcome.'). Report stays open; choose the next action.',
                ]);
            }

            return false;
        });

        if ($movedToInProgress && $referral->report) {
            $this->notifyResident(
                $referral->report,
                'Agency completed work on your report',
                'The agency handling report '.$referral->report->tracking_code.' reported the issue as completed. Barangay staff will verify and upload proof before final confirmation.',
                'referral_closed'
            );
        }

        return $referral->refresh();
    }

    /** REF-YYYY-NNNN, unique, sequential per year via NumberingService. */
    public function generateReferenceNo(): string
    {
        return app(NumberingService::class)->next('referral');
    }

    /**
     * Referrals with follow_up_at <= today and status not closed.
     *
     * @return Collection<int, Referral>
     */
    public function dueForFollowUp(): Collection
    {
        return Referral::query()
            ->with(['partnerAgency', 'report.category', 'report.purok', 'case'])
            ->where('status', '!=', 'closed')
            ->whereNotNull('follow_up_at')
            ->whereDate('follow_up_at', '<=', today())
            ->orderBy('follow_up_at')
            ->get();
    }

    /**
     * Case-to-referral handoff for escalated cases.
     */
    public function createFromCase(BarangayCase $case, EscalationDestination $destination, User $by): Referral
    {
        return DB::transaction(function () use ($case, $destination, $by): Referral {
            $agency = $destination->partnerAgency;
            if (! $agency) {
                $agency = PartnerAgency::firstOrCreate(
                    ['name' => $destination->name],
                    ['is_active' => true]
                );
            }

            $fy = $case->fiscalYear ?? app(FiscalYearService::class)->active();
            $refNo = $this->generateReferenceNo();

            $complainantsText = $case->complainants->pluck('full_name')->implode(', ') ?: 'Complainant';
            $respondentsText = $case->respondents->pluck('full_name')->implode(', ') ?: 'Respondent';
            $reason = $case->escalations()->latest()->value('reason') ?? 'Dispute reached an impasse before the Lupong Tagapamayapa.';

            $letterText = "CASE REFERRAL & ENDORSEMENT\n\n"
                ."Case Docket No.: {$case->case_number}\n"
                ."Title: {$case->title}\n"
                ."Transmitted to: {$destination->name}\n\n"
                ."Parties:\n"
                ."- Complainant(s): {$complainantsText}\n"
                ."- Respondent(s): {$respondentsText}\n\n"
                ."Impasse / Escalation Grounds:\n{$reason}\n\n"
                .'Case documents and CFA certification are attached to this referral.';

            $followUpDays = (int) Setting::value('referral_follow_up_days', config('reports.referrals.follow_up_days', 3));

            $referral = Referral::create([
                'fiscal_year_id' => $fy?->id,
                'case_id' => $case->id,
                'report_id' => $case->source_report_id,
                'partner_agency_id' => $agency->id,
                'agency_name' => $agency->name,
                'reference_no' => $refNo,
                'referral_text' => $letterText,
                'status' => 'sent',
                'sent_at' => now(),
                'sent_via' => 'portal',
                'follow_up_at' => now()->addDays($followUpDays),
                'prepared_by' => $by->id,
                'follow_up_owner_id' => $by->id,
            ]);

            $attachmentContent = "BARANGAY CALARIAN - OFFICIAL CASE DOSSIER\n"
                ."===========================================\n"
                ."Case No.: {$case->case_number}\n"
                ."Title: {$case->title}\n"
                .'Filing Date: '.($case->filed_on?->format('F d, Y') ?? 'N/A')."\n"
                ."Narrative:\n{$case->narrative}\n\n"
                ."Complainant(s): {$complainantsText}\n"
                ."Respondent(s): {$respondentsText}\n"
                ."Destination Agency: {$destination->name}\n"
                ."Escalation Grounds: {$reason}\n";

            $attachmentPath = "referral-attachments/{$referral->id}/case-{$case->case_number}-dossier.txt";
            Storage::disk('private')->put($attachmentPath, $attachmentContent);

            ReferralAttachment::create([
                'referral_id' => $referral->id,
                'label' => "Case Dossier & Summary (#{$case->case_number})",
                'path' => $attachmentPath,
                'uploaded_by' => $by->id,
            ]);

            ReferralUpdate::create([
                'referral_id' => $referral->id,
                'user_id' => $by->id,
                'note' => "Case {$case->case_number} officially transmitted to {$destination->name} portal by {$by->name}.",
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => true,
            ]);

            AuditLog::create([
                'user_id' => $by->id,
                'action' => 'referral.created_from_case',
                'model' => Referral::class,
                'model_id' => $referral->id,
                'old_values' => null,
                'new_values' => [
                    'case_id' => $case->id,
                    'case_number' => $case->case_number,
                    'reference_no' => $refNo,
                    'destination' => $destination->name,
                ],
            ]);

            return $referral;
        });
    }

    /**
     * Build the referral letter from the stored template (settings key
     * referral_letter_template) with sensible defaults.
     */
    public function buildLetter(Report $report, PartnerAgency $agency, ?string $subject = null): string
    {
        $report->loadMissing(['category', 'purok']);
        $categoryName = $report->category?->name ?? 'Not assigned';
        $mapsLink = $report->lat !== null && $report->lng !== null
            ? 'https://www.google.com/maps/search/?api=1&query='.$report->lat.','.$report->lng
            : 'Not available';
        $photoLinks = $report->photos->isNotEmpty()
            ? $report->photos
                ->map(fn ($photo): string => route('admin.reports.photos.show', [$report, $photo]))
                ->implode("\n")
            : ($report->photo_path ? route('admin.reports.photo', $report) : 'None attached');
        $barangayName = (string) (setting('barangay.name') ?: Setting::value('barangay_name', 'Barangay Calarian'));
        $captainUser = User::query()
            ->where('position', BarangayPosition::PUNONG_BARANGAY)
            ->where('is_active', true)
            ->value('name');
        $captainName = (string) ($captainUser ?: Setting::value('barangay_captain_name', 'The Barangay Captain'));
        $hallAddress = setting('barangay.hall_address');
        $contactNo = setting('barangay.contact_number');
        $barangayEmail = setting('barangay.email');
        $composedContact = collect([$hallAddress, $contactNo, $barangayEmail])->filter()->implode(' · ');
        $barangayContact = $composedContact !== ''
            ? $composedContact
            : (string) Setting::value('barangay_contact_details', 'Barangay Hall, Calarian, Zamboanga City');

        $location = trim(($report->purok?->name ?? 'Not specified')
            .(($report->landmark ?? '') !== '' ? ', near '.$report->landmark : ''));
        $coordinates = $report->lat !== null && $report->lng !== null
            ? $report->lat.', '.$report->lng
            : 'Not available';

        $tokens = [
            'reference_no' => $report->activeReferral?->reference_no ?? 'Assigned on send',
            'date' => now()->format('F j, Y'),
            'agency_name' => $agency->name,
            'agency_head' => $agency->contact_person ?? 'The Agency Head',
            'agency_address' => $agency->address ?? 'Zamboanga City',
            'subject' => $subject ?? 'Referral of report '.$report->tracking_code.' ('.$categoryName.')',
            'tracking_code' => $report->tracking_code,
            'category' => $categoryName,
            'priority' => $report->urgency ?? 'Not set',
            'date_reported' => $report->created_at->format('M d, Y'),
            'location' => $location,
            'landmark' => $report->landmark !== null && $report->landmark !== '' ? $report->landmark : 'Not specified',
            'purok' => $report->purok?->name ?? 'Not specified',
            'coordinates' => $coordinates,
            'maps_link' => $mapsLink,
            'final_description' => $report->staff_description ?? $report->description,
            'photo_links' => $photoLinks,
            'barangay_name' => $barangayName,
            'sign_off' => $captainName,
            'barangay_contact' => $barangayContact,
        ];

        $wrappedTokens = [];
        foreach ($tokens as $key => $val) {
            $wrappedTokens['{'.$key.'}'] = (string) $val;
            $wrappedTokens[$key] = (string) $val;
        }

        return strtr((string) Setting::value('referral_letter_template', $this->defaultLetterTemplate()), $wrappedTokens);
    }

    public function defaultLetterTemplate(): string
    {
        return <<<'TPL'
        {reference_no}
        {date}

        {agency_name}
        Attention: {agency_head}
        {agency_address}

        Subject: {subject}

        Dear {agency_head},

        The {barangay_name} received a public concern report ({tracking_code}) that appears to be beyond barangay authority and under your office's mandate. We respectfully refer the details below for your appropriate action.

        Tracking code: {tracking_code}
        Category: {category}
        Priority: {priority}
        Date reported: {date_reported}
        Location: {location}
        Coordinates: {coordinates}
        Map: {maps_link}
        Photos: {photo_links}

        Report details:
        {final_description}

        We would appreciate it if your office could acknowledge receipt of this referral and send us updates on the action taken, so we can keep the reporting resident informed.

        Sincerely,

        {sign_off}
        {barangay_name}
        {barangay_contact}
        TPL;
    }

    public function getResidentVisibleTimeline(Referral $referral): Collection
    {
        return $referral->residentVisibleUpdates()->get();
    }

    /**
     * Notify the resident by email when the referral is sent or updated.
     * Wrapped in try/catch; a mail failure never breaks the request.
     */
    private function notifyResident(Report $report, string $subject, string $line, string $type): void
    {
        if ($report->is_anonymous || ! $report->reporter_email) {
            return;
        }

        // Prevent duplicate notification on rapid retry for referral events
        if (in_array($type, ['referral_sent', 'referral_closed', 'referral_update'], true)) {
            $alreadySent = NotificationLog::query()
                ->where('report_id', $report->id)
                ->where('type', $type)
                ->where('status', 'sent')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if ($alreadySent) {
                Log::info('Skipping duplicate referral notification.', [
                    'report_id' => $report->id,
                    'type' => $type,
                ]);

                return;
            }
        }

        try {
            Mail::to($report->reporter_email)->send(new ReferralUpdateMail($report, $subject, $line));
            $this->notificationService->log($report, $type, $report->reporter_email);
        } catch (Throwable $exception) {
            Log::warning('Referral resident notification failed.', [
                'report_id' => $report->id,
                'type' => $type,
                'exception' => $exception::class,
            ]);
            $this->notificationService->log($report, $type, (string) $report->reporter_email, 'failed', $exception::class);
        }
    }

    /** Log a staff override of the rule-based jurisdiction decision (override-only). */
    public function logJurisdictionOverride(Report $report, User $user, string $ruleMode, string $chosenMode): void
    {
        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'jurisdiction_mode_override',
            'model' => Report::class,
            'model_id' => $report->id,
            'old_values' => ['within_authority' => $ruleMode === 'within'],
            'new_values' => ['within_authority' => $chosenMode === 'within'],
        ]);

        $report->statusLogs()->create([
            'user_id' => $user->id,
            'from_status' => $report->status,
            'to_status' => $report->status,
            'note' => 'Jurisdiction override: routing rule says '.$ruleMode.'; staff chose '.$chosenMode.'.',
        ]);
    }
}
