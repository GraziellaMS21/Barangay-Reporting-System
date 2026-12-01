<?php

namespace App\Services;

use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Centralises staff responsibility changes for concerns.
 *
 * Assignment establishes responsibility only. It never changes a report's
 * status and therefore never implies acceptance for handling. Acceptance is
 * represented by the existing workflow statuses (`routed` for internal work
 * and `referred` for external agency work).
 */
class ReportAssignmentService
{
    public const PERMISSION = 'reports.assign';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Validate and persist an assignment change.
     *
     * @param  array{assigned_to?: int|null}  $changes
     * @return bool True when responsibility changed.
     *
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function update(
        Report $report,
        User $actor,
        array $changes,
        ?string $reason = null,
        ?string $officeMode = null,
        bool $enforcePermission = true
    ): bool {
        $report->loadMissing(['assignee:id,name']);

        $oldAssignedTo = $report->assigned_to;
        $oldAssigneeName = $report->assignee?->name;

        $assigneeProvided = array_key_exists('assigned_to', $changes);
        $newAssignedTo = $assigneeProvided ? $this->normaliseId($changes['assigned_to']) : $oldAssignedTo;
        $assigneeChanged = $assigneeProvided && $newAssignedTo !== $oldAssignedTo;

        if (! $assigneeChanged) {
            return false;
        }

        if ($enforcePermission) {
            $this->authorize($actor);
        }

        $newAssignee = $newAssignedTo !== null
            ? $this->assertAssigneeEligible($newAssignedTo)
            : null;

        // Replacing (or clearing) an existing assignee must be explained.
        if ($oldAssignedTo !== null && trim((string) $reason) === '') {
            throw new \InvalidArgumentException('Provide a reason for changing the assigned staff member.');
        }

        DB::transaction(function () use (
            $report,
            $newAssignedTo,
            $oldAssignedTo,
            $oldAssigneeName,
            $newAssignee,
            $actor,
            $reason
        ): void {
            $report->assigned_to = $newAssignedTo;
            $report->save();

            $this->record(
                $report,
                $oldAssignedTo,
                null,
                $actor,
                $reason,
                $oldAssigneeName,
                null,
                $newAssignee?->name,
                null
            );
        });

        return true;
    }

    /**
     * Write the canonical assignment audit entry when the report's assignee
     * differs from the supplied previous state.
     */
    public function record(
        Report $report,
        ?int $oldAssignedTo,
        ?int $unusedOldOfficeId,
        User $actor,
        ?string $reason = null,
        ?string $oldAssigneeName = null,
        ?string $unusedOldOfficeName = null,
        ?string $newAssigneeName = null,
        ?string $unusedNewOfficeName = null
    ): void {
        $newAssignedTo = $report->assigned_to;

        if ($newAssignedTo === $oldAssignedTo) {
            return;
        }

        $newAssigneeName ??= $newAssignedTo !== null
            ? User::query()->whereKey($newAssignedTo)->value('name')
            : null;

        $action = $oldAssignedTo !== null
            ? 'reassign_report'
            : 'assign_report';

        $oldValues = [
            'assigned_to' => $oldAssignedTo,
            'assignee_name' => $oldAssigneeName,
        ];
        $newValues = [
            'assigned_to' => $newAssignedTo,
            'assignee_name' => $newAssigneeName,
        ];

        $reason = trim((string) $reason);
        if ($reason !== '') {
            $newValues['reason'] = $reason;
        }

        $this->auditLogger->log($actor, $action, $report, $oldValues, $newValues, $reason !== '' ? $reason : null);
        $lifecycle = app(ReportAssignmentLifecycle::class);
        $lifecycle->end($report, $reason ?: null);
        if (in_array($report->status, ['routed', 'in_progress', 'on_hold', 'needs_info'], true)) {
            $lifecycle->start($report, actorId: $actor->id);
        }
        if ($oldAssignedTo !== null) {
            ReportThreadMessage::create([
                'report_id' => $report->id,
                'sender_role' => 'system',
                'body' => $newAssignedTo === null ? 'Assignment cleared.' : 'Concern reassigned to '.$newAssigneeName.'.',
            ]);
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(User $actor): void
    {
        if (! $actor->hasPermission(self::PERMISSION)) {
            throw new AuthorizationException('You do not have permission to assign or reassign concerns.');
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function assertAssigneeEligible(int $assigneeId): User
    {
        $assignee = User::query()->find($assigneeId);

        if ($assignee === null || ! $assignee->is_active) {
            throw new \InvalidArgumentException('The selected staff member is inactive or unavailable.');
        }

        if (! in_array($assignee->role, ['admin', 'staff'], true) || $assignee->isAgency()) {
            throw new \InvalidArgumentException('Concerns can only be assigned to barangay staff or administrators.');
        }

        return $assignee;
    }

    private function normaliseId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
