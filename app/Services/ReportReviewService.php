<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Office;
use App\Models\Purok;
use App\Models\Report;
use App\Models\ReportAiResult;
use App\Models\ReportThreadMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReportReviewService
{
    public function __construct(
        private readonly PriorityService $priorityService,
        private readonly NotificationService $notificationService,
        private readonly RoutingService $routingService,
        private readonly ReportStatusService $statusService,
        private readonly ReferralService $referralService,
        private readonly ReportAssignmentService $assignmentService
    ) {}

    /**
     * Save staff-approved report values and optionally route or refer the report.
     *
     * @param  array{category_id: int, urgency: string, staff_description: string, purok_id: int|null, landmark: string|null, office_id: int|null, assigned_to: int|null, review_note: string|null, override_reason?: string|null, authority_mode?: string|null, referral_letter?: string|null, resident_message?: string|null}  $data
     */
    public function save(Report $report, array $data, User $reviewer, string $intent = 'save'): void
    {
        DB::transaction(function () use ($report, $data, $reviewer, $intent): void {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();
            $step = $lockedReport->reviewWorkspaceStep();
            abort_if($step === 3 || ($step === 2 && $intent === 'save'), 422, 'This review step is locked.');
            if ($step === 2) {
                foreach (['category_id', 'urgency', 'staff_description', 'purok_id', 'landmark'] as $field) {
                    $saved = $field === 'staff_description' ? ($lockedReport->staff_description ?? $lockedReport->description) : $lockedReport->{$field};
                    abort_if((string) ($data[$field] ?? '') !== (string) $saved, 422, 'Use Edit info to update reviewed details.');
                }
            }

            $category = Category::query()
                ->where('is_active', true)
                ->findOrFail($data['category_id']);
            $aiResult = $lockedReport->aiResult()->whereNull('error')->first();
            $routingDecision = $this->routingService->decisionForCategory($category);
            $selectedOffice = ($data['office_id'] ?? null)
                ? Office::query()->where('is_active', true)->findOrFail($data['office_id'])
                : null;
            $oldValues = $this->reviewValues($lockedReport);
            $oldAssignedTo = $lockedReport->assigned_to;
            $oldOfficeId = $lockedReport->office_id;
            $oldAssigneeName = $oldAssignedTo ? User::query()->whereKey($oldAssignedTo)->value('name') : null;
            $oldOfficeName = $oldOfficeId ? Office::query()->whereKey($oldOfficeId)->value('name') : null;

            $overrideReason = trim((string) ($data['override_reason'] ?? ''));

            // Jurisdiction mode: the routing rule decides, staff may override.
            $ruleMode = $routingDecision['within_authority'] ? 'within' : 'beyond';
            $chosenMode = in_array($data['authority_mode'] ?? null, ['within', 'beyond'], true)
                ? $data['authority_mode']
                : $ruleMode;

            if ($selectedOffice === null && ! empty($data['agency_name'])) {
                if (! empty($data['save_to_agency_list'])) {
                    $selectedOffice = Office::create([
                        'name' => trim($data['agency_name']),
                        'is_external' => true,
                        'type' => 'external',
                        'is_active' => true,
                    ]);
                }
            }

            if ($selectedOffice !== null) {
                if ($chosenMode === 'within' && $selectedOffice->is_external) {
                    throw new \InvalidArgumentException('Within-authority routing requires an internal barangay office.');
                }
                if ($chosenMode === 'beyond' && ! $selectedOffice->is_external) {
                    throw new \InvalidArgumentException('Beyond-authority routing requires an external agency.');
                }
                if ($intent === 'referral' && ! $selectedOffice->is_external) {
                    throw new \InvalidArgumentException('Choose an external agency before preparing the referral.');
                }
                if ($intent === 'referral' && ! $selectedOffice->is_active) {
                    throw new \InvalidArgumentException('The selected agency is inactive.');
                }
            } elseif ($intent === 'referral' && empty($data['agency_name'])) {
                throw new \InvalidArgumentException('Choose an external agency before preparing the referral.');
            }

            if ($lockedReport->reviewed_at === null) {
                $lockedReport->resident_category_id ??= $lockedReport->category_id;
                $lockedReport->resident_purok_id ??= $lockedReport->purok_id;
                $lockedReport->resident_landmark ??= $lockedReport->landmark;
            }
            $lockedReport->category_id = $category->id;
            $lockedReport->setRelation('category', $category);
            $lockedReport->urgency = $data['urgency'];
            $lockedReport->staff_description = $data['staff_description'];
            $lockedReport->description_provenance = $lockedReport->resolveDescriptionProvenance($data['staff_description']);
            $lockedReport->description_decided_by = $reviewer->id;
            $lockedReport->description_decided_at = now();
            $lockedReport->purok_id = array_key_exists('purok_id', $data)
                ? $data['purok_id']
                : $lockedReport->purok_id;
            $lockedReport->landmark = array_key_exists('landmark', $data)
                ? $data['landmark']
                : $lockedReport->landmark;
            $lockedReport->office_id = array_key_exists('office_id', $data)
                ? $selectedOffice?->id
                : $lockedReport->office_id;
            if ($intent !== 'referral') {
                $newAssignedTo = array_key_exists('assigned_to', $data)
                    ? $data['assigned_to']
                    : $lockedReport->assigned_to;
                $assigneeChanged = $newAssignedTo !== $lockedReport->assigned_to;

                if ($newAssignedTo !== null && $selectedOffice?->is_internal && ! User::query()
                    ->whereKey($newAssignedTo)->where('office_id', $selectedOffice->id)
                    ->where('is_active', true)->whereIn('role', ['admin', 'staff'])->exists()) {
                    throw new \InvalidArgumentException('Choose an active member of the selected committee.');
                }

                if ($assigneeChanged) {
                    $reason = trim((string) ($data['assign_reason'] ?? ''));
                    if ($lockedReport->assigned_to !== null && $reason === '') {
                        throw new \InvalidArgumentException('Provide a reason for changing the assigned staff member.');
                    }
                    $this->assignmentService->authorize($reviewer);
                }
                $lockedReport->assigned_to = $newAssignedTo;
            }
            $jurisdictionStatus = $data['jurisdiction_status'] ?? null;
            if (filled($jurisdictionStatus)) {
                if (! in_array($jurisdictionStatus, ['within', 'outside', 'uncertain'], true)) {
                    throw new \InvalidArgumentException('Invalid jurisdiction assessment.');
                }
                $jurisdictionNote = trim((string) ($data['jurisdiction_note'] ?? ''));
                if (in_array($jurisdictionStatus, ['outside', 'uncertain'], true) && $jurisdictionNote === '') {
                    throw new \InvalidArgumentException('Provide a justification for an outside or uncertain jurisdiction assessment.');
                }
                $lockedReport->jurisdiction_status = $jurisdictionStatus;
                $lockedReport->jurisdiction_note = $jurisdictionNote === '' ? null : $jurisdictionNote;
                $lockedReport->jurisdiction_assessed_by = $reviewer->id;
                $lockedReport->jurisdiction_assessed_at = now();
            }

            $lockedReport->reviewed_by = $reviewer->id;
            $lockedReport->reviewed_at = now();
            $lockedReport->review_note = array_key_exists('review_note', $data)
                ? $data['review_note']
                : $lockedReport->review_note;
            $lockedReport->priority_score = $this->priorityService->calculate($lockedReport);
            $lockedReport->save();

            $newAssignedTo = $lockedReport->assigned_to;
            if ($intent !== 'referral' && $newAssignedTo !== $oldAssignedTo) {
                $reason = trim((string) ($data['assign_reason'] ?? ''));
                $this->assignmentService->record(
                    $lockedReport,
                    $oldAssignedTo,
                    $oldOfficeId,
                    $reviewer,
                    $reason,
                    $oldAssigneeName,
                    $oldOfficeName
                );
            }

            $newValues = $this->reviewValues($lockedReport);
            if ($overrideReason !== '') {
                $newValues['override_reason'] = $overrideReason;
            }
            $locationOrJurisdictionChanged = $oldValues['purok_id'] !== $newValues['purok_id']
                || $oldValues['landmark'] !== $newValues['landmark']
                || $oldValues['jurisdiction_status'] !== $newValues['jurisdiction_status']
                || $oldValues['jurisdiction_note'] !== $newValues['jurisdiction_note'];

            if ($this->differsFromAi($data, $category, $aiResult, $routingDecision['office']?->id) || $locationOrJurisdictionChanged) {
                AuditLog::query()->create([
                    'user_id' => $reviewer->id,
                    'action' => 'staff_review',
                    'model' => Report::class,
                    'model_id' => $lockedReport->id,
                    'old_values' => $oldValues,
                    'new_values' => $newValues,
                ]);
            }

            $statusNote = $this->reviewSummary($data, $category, $aiResult, $routingDecision['office']?->id);
            if ($overrideReason !== '') {
                $statusNote .= "\nClassification override reason: ".$overrideReason;
            }
            if (($data['review_note'] ?? null) !== null && $data['review_note'] !== '') {
                $statusNote .= "\nMessage to resident: ".$data['review_note'];
            }

            if ($intent === 'route') {
                if ($lockedReport->hasUnverifiedAudio()) {
                    throw new \InvalidArgumentException('Voice report needs verification. Listen to the recording and confirm or enter what was said before routing.');
                }

                if ($lockedReport->is_emergency || $lockedReport->status === 'emergency_flagged') {
                    throw new \InvalidArgumentException('Emergency-flagged reports must be handled through the emergency banner.');
                }

                if (! in_array($lockedReport->status, ['submitted', 'under_review', 'reopened', 'needs_info', 'routed', 'referred', 'returned_to_staff'], true)) {
                    throw new \InvalidArgumentException('This report is no longer in a review state that can be routed.');
                }

                if (! $selectedOffice) {
                    throw new \InvalidArgumentException('Choose an office before confirming the report.');
                }

                $this->logOverrideIfNeeded($lockedReport, $reviewer, $ruleMode, $chosenMode, $intent);

                if (in_array($lockedReport->status, ['submitted', 'reopened', 'needs_info'], true)) {
                    $this->statusService->transition(
                        $lockedReport,
                        'under_review',
                        'Staff review completed.',
                        $reviewer
                    );
                }

                $targetStatus = $chosenMode === 'beyond' ? 'referred' : 'routed';
                if ($lockedReport->status !== $targetStatus) {
                    $this->statusService->transition(
                        $lockedReport,
                        $targetStatus,
                        $targetStatus === 'routed' ? (($data['review_note'] ?? null) ?: 'Confirmed and routed by staff.') : $statusNote,
                        $reviewer,
                        ['internal_note' => $targetStatus === 'routed' ? ($data['assignee_instruction'] ?? null) : null]
                    );
                }

                if ($targetStatus === 'referred') {
                    $this->routingService->createReferral($lockedReport, $selectedOffice, $reviewer);
                }
            } elseif ($intent === 'referral') {
                if ($lockedReport->is_emergency || $lockedReport->status === 'emergency_flagged') {
                    throw new \InvalidArgumentException('Emergency-flagged reports cannot be referred.');
                }

                if (in_array($lockedReport->status, ['resolved', 'no_action', 'merged'], true)) {
                    throw new \InvalidArgumentException('Closed or resolved reports cannot be referred.');
                }

                if (! $selectedOffice && empty($data['agency_name'])) {
                    throw new \InvalidArgumentException('Choose an external agency before preparing the referral.');
                }

                if ($selectedOffice && ! $selectedOffice->is_external) {
                    throw new \InvalidArgumentException('Choose an external agency before preparing the referral.');
                }

                if ($selectedOffice && ! $selectedOffice->is_active) {
                    throw new \InvalidArgumentException('The selected agency is inactive.');
                }

                $this->logOverrideIfNeeded($lockedReport, $reviewer, $ruleMode, $chosenMode, $intent);

                if ($lockedReport->status === 'needs_info') {
                    $this->statusService->transition(
                        $lockedReport,
                        'under_review',
                        'Review resumed before referral.',
                        $reviewer
                    );
                }

                $lockedReport->office_id = $selectedOffice?->id;
                $lockedReport->assigned_to = null;
                $lockedReport->save();

                if ($oldAssignedTo !== null) {
                    $displayName = $selectedOffice ? $selectedOffice->name : $data['agency_name'];
                    $this->assignmentService->record(
                        $lockedReport,
                        $oldAssignedTo,
                        $oldOfficeId,
                        $reviewer,
                        'Referral prepared to '.$displayName.'.',
                        $oldAssigneeName,
                        $oldOfficeName
                    );
                }

                $this->referralService->prepareReferral(
                    $lockedReport,
                    $selectedOffice,
                    $reviewer,
                    $data['referral_letter'] ?? null,
                    $data['resident_message'] ?? null,
                    isset($data['follow_up_owner_id']) ? (int) $data['follow_up_owner_id'] : $reviewer->id,
                    $data['agency_name'] ?? null,
                    ! empty($data['save_to_agency_list'])
                );
            } elseif (in_array($lockedReport->status, ['submitted', 'reopened', 'needs_info'], true)) {
                $this->statusService->transition(
                    $lockedReport,
                    'under_review',
                    $statusNote,
                    $reviewer
                );
            }
        });
    }

    public function editInfo(Report $report, array $data, User $editor): bool
    {
        return DB::transaction(function () use ($report, $data, $editor): bool {
            $locked = Report::query()->lockForUpdate()->findOrFail($report->id);
            abort_if($locked->reviewWorkspaceStep() === 1 || in_array($locked->status, [...Report::CLOSED_STATUSES, 'closed'], true), 422);
            $fields = ['category_id' => 'Category', 'urgency' => 'Urgency', 'staff_description' => 'Description', 'purok_id' => 'Purok', 'landmark' => 'Landmark'];
            $changes = [];
            $notify = false;
            foreach ($fields as $field => $label) {
                $before = $locked->{$field};
                if ($field === 'staff_description') {
                    $before ??= $locked->description;
                }
                $after = $data[$field] ?? null;
                if ((string) $before === (string) $after) {
                    continue;
                }
                $display = match ($field) {
                    'category_id' => fn ($value) => Category::find($value)?->name ?? 'None',
                    'purok_id' => fn ($value) => Purok::find($value)?->name ?? 'None',
                    default => fn ($value) => $value ?? 'None',
                };
                $changes[] = $label.': '.$display($before).' -> '.$display($after);
                $locked->{$field} = $after;
                if ($field === 'staff_description' && is_string($after)) {
                    $locked->description_provenance = $locked->resolveDescriptionProvenance($after);
                    $locked->description_decided_by = $editor->id;
                    $locked->description_decided_at = now();
                }
                $notify = $notify || $field !== 'staff_description';
            }

            if ($changes === []) {
                return false;
            }

            $locked->unsetRelation('category');
            $locked->priority_score = $this->priorityService->calculate($locked);
            $locked->save();
            $recipient = $notify && $locked->reviewWorkspaceStep() === 3 ? $locked->assigned_to : null;
            $locked->statusLogs()->create([
                'user_id' => $editor->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'update_type' => 'review_info_edited',
                'internal_note' => "Review info edited by {$editor->name}\nReason: ".$data['reason']."\n".implode("\n", $changes),
                'visible_to_resident' => false,
                'notify_user_id' => $recipient,
            ]);
            if ($recipient !== null) {
                ReportThreadMessage::create([
                    'report_id' => $locked->id,
                    'sender_role' => 'system',
                    'body' => 'Staff updated reviewed category, urgency, or location details. Check the current concern details before continuing.',
                ]);
            }

            return true;
        });
    }

    /** Log the jurisdiction override only when the staff choice differs from the rule. */
    private function logOverrideIfNeeded(
        Report $report,
        User $reviewer,
        string $ruleMode,
        string $chosenMode,
        string $intent
    ): void {
        if ($chosenMode === $ruleMode) {
            return;
        }

        $this->referralService->logJurisdictionOverride($report, $reviewer, $ruleMode, $chosenMode);
    }

    public function resolveEmergency(Report $report, bool $isEmergency, User $reviewer): void
    {
        $shouldSendEmergencyAlert = DB::transaction(function () use ($report, $isEmergency, $reviewer): bool {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();
            $aiResult = $lockedReport->aiResult()->whereNull('error')->first();
            $wasEmergency = $lockedReport->is_emergency || $lockedReport->status === 'emergency_flagged';

            $lockedReport->is_emergency = $isEmergency;
            if ($isEmergency) {
                $lockedReport->office_id = null;
                $lockedReport->priority_score = 0;
            } else {
                $lockedReport->loadMissing('category');
                $lockedReport->priority_score = $this->priorityService->calculate($lockedReport);
            }
            $lockedReport->save();

            if ($aiResult !== null && (bool) $aiResult->emergency_flag !== $isEmergency) {
                AuditLog::query()->create([
                    'user_id' => $reviewer->id,
                    'action' => 'emergency_flag_review',
                    'model' => Report::class,
                    'model_id' => $lockedReport->id,
                    'old_values' => ['emergency_flag' => (bool) $aiResult->emergency_flag],
                    'new_values' => ['is_emergency' => $isEmergency],
                ]);
            }

            $targetStatus = $isEmergency
                ? 'emergency_flagged'
                : ($lockedReport->status === 'emergency_flagged' ? 'under_review' : $lockedReport->status);
            if ($lockedReport->status !== $targetStatus) {
                $note = $isEmergency
                    ? 'Emergency concern confirmed by staff.'
                    : 'Staff determined the report is not an emergency.';
                $this->statusService->transition($lockedReport, $targetStatus, $note, $reviewer);
            }

            return $isEmergency && ! $wasEmergency;
        });

        if ($shouldSendEmergencyAlert) {
            $this->notificationService->sendEmergencyAlert($report->fresh());
        }
    }

    /**
     * Persist staff's incident description choice immediately (AI, original, or staff-edited)
     * without overwriting the immutable resident description or stored AI summary.
     */
    public function saveDescriptionDecision(Report $report, string $staffDescription, string $hint, User $actor): Report
    {
        return DB::transaction(function () use ($report, $staffDescription, $hint, $actor): Report {
            $locked = Report::query()->with('aiResult')->lockForUpdate()->findOrFail($report->id);
            abort_if(in_array($locked->status, [...Report::CLOSED_STATUSES, 'closed'], true), 422, 'Closed reports cannot be edited.');
            abort_if($locked->hasUnverifiedAudio(), 422, 'Verify the voice recording before deciding the description.');

            $previousText = $locked->effectiveDescription();
            $previousProvenance = $locked->description_provenance;
            $provenance = $locked->resolveDescriptionProvenance($staffDescription, $hint);

            $locked->staff_description = $staffDescription;
            $locked->description_provenance = $provenance;
            $locked->description_decided_by = $actor->id;
            $locked->description_decided_at = now();
            $locked->save();

            if ($previousText !== $staffDescription || $previousProvenance !== $provenance) {
                $label = match ($provenance) {
                    'ai' => 'AI suggestion selected for incident description.',
                    'original' => 'Original resident description selected for incident description.',
                    default => 'Staff-edited description saved for incident description.',
                };

                $locked->statusLogs()->create([
                    'user_id' => $actor->id,
                    'from_status' => $locked->status,
                    'to_status' => $locked->status,
                    'update_type' => 'status_note',
                    'internal_note' => $label,
                    'visible_to_resident' => false,
                ]);

                app(AuditLogger::class)->log(
                    $actor,
                    'report.description_decided',
                    $locked,
                    ['staff_description' => $previousText, 'description_provenance' => $previousProvenance],
                    ['staff_description' => $staffDescription, 'description_provenance' => $provenance]
                );
            }

            return $locked->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewValues(Report $report): array
    {
        return [
            'category_id' => $report->category_id,
            'urgency' => $report->urgency,
            'staff_description' => $report->staff_description,
            'purok_id' => $report->purok_id,
            'landmark' => $report->landmark,
            'jurisdiction_status' => $report->jurisdiction_status,
            'jurisdiction_note' => $report->jurisdiction_note,
            'office_id' => $report->office_id,
            'assigned_to' => $report->assigned_to,
        ];
    }

    private function differsFromAi(
        array $data,
        Category $category,
        ?ReportAiResult $aiResult,
        ?int $recommendedOfficeId
    ): bool {
        if ($aiResult === null) {
            return true;
        }

        $aiCategoryId = $this->aiCategoryId($aiResult);

        return $category->id !== $aiCategoryId
            || $data['urgency'] !== $aiResult->suggested_urgency
            || $data['staff_description'] !== ($aiResult->summary ?? '')
            || (array_key_exists('office_id', $data) && $data['office_id'] !== $recommendedOfficeId);
    }

    private function reviewSummary(
        array $data,
        Category $category,
        ?ReportAiResult $aiResult,
        ?int $recommendedOfficeId
    ): string {
        if ($aiResult === null) {
            return 'Review saved manually: Category, urgency, description, purok, and landmark reviewed.';
        }

        $aiCategoryId = $this->aiCategoryId($aiResult);
        $decisions = [
            'Category '.($category->id === $aiCategoryId ? 'accepted' : 'edited'),
            'Urgency '.($data['urgency'] === $aiResult->suggested_urgency ? 'accepted' : 'edited'),
            'Description '.($data['staff_description'] === ($aiResult->summary ?? '') ? 'accepted' : 'edited'),
        ];

        if (array_key_exists('office_id', $data) && $data['office_id'] !== $recommendedOfficeId) {
            $decisions[] = 'Office changed from the routing recommendation';
        } else {
            $decisions[] = 'Office recommendation accepted';
        }

        return 'Review completed: '.implode('; ', $decisions).'.';
    }

    /** Resolve the AI-suggested category slug to an active category id. */
    private function aiCategoryId(?ReportAiResult $aiResult): ?int
    {
        if ($aiResult === null || $aiResult->suggested_category === 'unclassified') {
            return null;
        }

        return Category::query()
            ->where('is_active', true)
            ->where('slug', $aiResult->suggested_category)
            ->value('id');
    }
}
