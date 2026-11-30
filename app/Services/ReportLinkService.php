<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReportLinkService
{
    /**
     * Link a child concern as a duplicate under a primary concern.
     * Enforces:
     * - Child cannot link to itself.
     * - Child can only have one confirmed duplicate link.
     * - No chains: if candidate primary is already linked, re-point to root primary.
     * - If child was already a primary with its own linked children, re-point them to the new primary.
     * - Does NOT alter child's lifecycle status to 'merged'.
     * - Writes primary_report_id cache on child in a DB transaction.
     * - Logs StatusLog timeline entries on both concerns and an AuditLog.
     */
    public function linkAsDuplicate(Report $child, Report $targetPrimary, User $user, string $reason): ReportLink
    {
        if ($child->id === $targetPrimary->id) {
            throw new InvalidArgumentException('A concern cannot be linked as a duplicate of itself.');
        }

        return DB::transaction(function () use ($child, $targetPrimary, $user, $reason): ReportLink {
            // Lock child and primary for update
            $lockedChild = Report::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            $lockedPrimary = Report::query()->whereKey($targetPrimary->id)->lockForUpdate()->firstOrFail();

            // Chain prevention: ensure primary is a root primary
            $actualPrimary = $lockedPrimary->rootPrimary();
            if ($actualPrimary->id === $lockedChild->id) {
                throw new InvalidArgumentException('Cannot link: circular relationship detected.');
            }

            // Enforce Item 3: only one confirmed duplicate link per child report
            $existingConfirmedLink = ReportLink::query()
                ->where('concern_id', $lockedChild->id)
                ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                ->where('status', ReportLink::STATUS_CONFIRMED)
                ->first();

            if ($existingConfirmedLink && $existingConfirmedLink->primary_concern_id !== $actualPrimary->id) {
                // Deactivate/dismiss old confirmed duplicate link first
                $existingConfirmedLink->update([
                    'status' => ReportLink::STATUS_DISMISSED,
                    'reason' => 'Superseded by link to primary '.$actualPrimary->tracking_code,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                ]);
            }

            // If child was previously a primary with its own linked children, re-point them to actualPrimary
            $existingChildren = Report::query()
                ->where('primary_report_id', $lockedChild->id)
                ->where('id', '!=', $actualPrimary->id)
                ->lockForUpdate()
                ->get();

            foreach ($existingChildren as $subChild) {
                $subChild->primary_report_id = $actualPrimary->id;
                $subChild->save();

                ReportLink::query()->updateOrInsert(
                    [
                        'concern_id' => $subChild->id,
                        'primary_concern_id' => $actualPrimary->id,
                        'relationship_type' => ReportLink::TYPE_DUPLICATE,
                    ],
                    [
                        'status' => ReportLink::STATUS_CONFIRMED,
                        'source' => ReportLink::SOURCE_STAFF,
                        'decided_by' => $user->id,
                        'decided_at' => now(),
                        'reason' => "Re-pointed from {$lockedChild->tracking_code} to new root primary {$actualPrimary->tracking_code}",
                        'updated_at' => now(),
                    ]
                );

                StatusLog::create([
                    'report_id' => $subChild->id,
                    'from_status' => $subChild->status,
                    'to_status' => $subChild->status,
                    'note' => "Primary concern re-pointed to {$actualPrimary->tracking_code} because former primary {$lockedChild->tracking_code} was linked under it.",
                    'user_id' => $user->id,
                    'visible_to_resident' => false,
                ]);
            }

            // Create or update the confirmed link for the child
            $link = ReportLink::query()->updateOrInsert(
                [
                    'concern_id' => $lockedChild->id,
                    'primary_concern_id' => $actualPrimary->id,
                    'relationship_type' => ReportLink::TYPE_DUPLICATE,
                ],
                [
                    'status' => ReportLink::STATUS_CONFIRMED,
                    'source' => ReportLink::SOURCE_STAFF,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            // Update primary_report_id cache on child
            $lockedChild->primary_report_id = $actualPrimary->id;
            $lockedChild->save();

            // Timeline entries on both concerns (do NOT change child lifecycle status to 'merged')
            StatusLog::create([
                'report_id' => $lockedChild->id,
                'from_status' => $lockedChild->status,
                'to_status' => $lockedChild->status,
                'note' => "Linked as duplicate under primary concern {$actualPrimary->tracking_code}. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            StatusLog::create([
                'report_id' => $actualPrimary->id,
                'from_status' => $actualPrimary->status,
                'to_status' => $actualPrimary->status,
                'note' => "Linked duplicate concern {$lockedChild->tracking_code} added. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            // Audit Log
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'link_duplicate_report',
                'model' => Report::class,
                'model_id' => $lockedChild->id,
                'new_values' => [
                    'child_tracking_code' => $lockedChild->tracking_code,
                    'primary_report_id' => $actualPrimary->id,
                    'primary_tracking_code' => $actualPrimary->tracking_code,
                    'reason' => $reason,
                ],
            ]);

            return ReportLink::query()
                ->where('concern_id', $lockedChild->id)
                ->where('primary_concern_id', $actualPrimary->id)
                ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                ->firstOrFail();
        });
    }

    /**
     * Unlink a child report from its primary concern.
     * Restores child to queue as a standalone concern.
     */
    public function unlink(Report $child, User $user, string $reason): void
    {
        if ($child->primary_report_id === null) {
            throw new InvalidArgumentException('Report is not currently linked to any primary concern.');
        }

        DB::transaction(function () use ($child, $user, $reason): void {
            $lockedChild = Report::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            $oldPrimaryId = $lockedChild->primary_report_id;
            $primary = Report::query()->find($oldPrimaryId);
            $primaryCode = $primary?->tracking_code ?? 'Primary #'.$oldPrimaryId;

            // Deactivate confirmed duplicate link in report_links
            ReportLink::query()
                ->where('concern_id', $lockedChild->id)
                ->where('primary_concern_id', $oldPrimaryId)
                ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                ->where('status', ReportLink::STATUS_CONFIRMED)
                ->update([
                    'status' => ReportLink::STATUS_DISMISSED,
                    'reason' => 'Unlinked: '.$reason,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            // Reset primary cache
            $lockedChild->primary_report_id = null;
            $lockedChild->save();

            // Timeline entries on both records
            StatusLog::create([
                'report_id' => $lockedChild->id,
                'from_status' => $lockedChild->status,
                'to_status' => $lockedChild->status,
                'note' => "Unlinked from primary concern {$primaryCode}. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            if ($primary) {
                StatusLog::create([
                    'report_id' => $primary->id,
                    'from_status' => $primary->status,
                    'to_status' => $primary->status,
                    'note' => "Concern {$lockedChild->tracking_code} was unlinked. Reason: {$reason}",
                    'user_id' => $user->id,
                    'visible_to_resident' => false,
                ]);
            }

            // Audit log
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'unlink_duplicate_report',
                'model' => Report::class,
                'model_id' => $lockedChild->id,
                'old_values' => [
                    'primary_report_id' => $oldPrimaryId,
                    'primary_tracking_code' => $primaryCode,
                ],
                'new_values' => [
                    'primary_report_id' => null,
                    'reason' => $reason,
                ],
            ]);
        });
    }

    /**
     * Promote a linked report to become the primary concern.
     * All sibling linked reports and the former primary are re-pointed to this report.
     */
    public function promoteToPrimary(Report $newPrimary, User $user, string $reason): void
    {
        if ($newPrimary->primary_report_id === null) {
            throw new InvalidArgumentException('This report is already a primary or standalone concern.');
        }

        DB::transaction(function () use ($newPrimary, $user, $reason): void {
            $lockedNewPrimary = Report::query()->whereKey($newPrimary->id)->lockForUpdate()->firstOrFail();
            $oldPrimaryId = $lockedNewPrimary->primary_report_id;
            $lockedOldPrimary = Report::query()->whereKey($oldPrimaryId)->lockForUpdate()->firstOrFail();

            // Find all reports currently linked to old primary (excluding new primary)
            $siblings = Report::query()
                ->where('primary_report_id', $lockedOldPrimary->id)
                ->where('id', '!=', $lockedNewPrimary->id)
                ->lockForUpdate()
                ->get();

            // 1. New primary becomes root primary
            $lockedNewPrimary->primary_report_id = null;
            $lockedNewPrimary->save();

            // 2. Old primary is linked under new primary
            $lockedOldPrimary->primary_report_id = $lockedNewPrimary->id;
            $lockedOldPrimary->save();

            ReportLink::query()->updateOrInsert(
                [
                    'concern_id' => $lockedOldPrimary->id,
                    'primary_concern_id' => $lockedNewPrimary->id,
                    'relationship_type' => ReportLink::TYPE_DUPLICATE,
                ],
                [
                    'status' => ReportLink::STATUS_CONFIRMED,
                    'source' => ReportLink::SOURCE_STAFF,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => "Promoted {$lockedNewPrimary->tracking_code} to primary. {$reason}",
                    'updated_at' => now(),
                ]
            );

            // Update former link between new primary and old primary
            ReportLink::query()
                ->where('concern_id', $lockedNewPrimary->id)
                ->where('primary_concern_id', $lockedOldPrimary->id)
                ->delete();

            // 3. Re-point all sibling linked reports to new primary
            foreach ($siblings as $sibling) {
                $sibling->primary_report_id = $lockedNewPrimary->id;
                $sibling->save();

                ReportLink::query()
                    ->where('concern_id', $sibling->id)
                    ->where('primary_concern_id', $lockedOldPrimary->id)
                    ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                    ->delete();

                ReportLink::query()->updateOrInsert(
                    [
                        'concern_id' => $sibling->id,
                        'primary_concern_id' => $lockedNewPrimary->id,
                        'relationship_type' => ReportLink::TYPE_DUPLICATE,
                    ],
                    [
                        'status' => ReportLink::STATUS_CONFIRMED,
                        'source' => ReportLink::SOURCE_STAFF,
                        'decided_by' => $user->id,
                        'decided_at' => now(),
                        'reason' => "Re-pointed to promoted primary {$lockedNewPrimary->tracking_code}",
                        'updated_at' => now(),
                    ]
                );

                StatusLog::create([
                    'report_id' => $sibling->id,
                    'from_status' => $sibling->status,
                    'to_status' => $sibling->status,
                    'note' => "Primary concern re-pointed to {$lockedNewPrimary->tracking_code} (promoted by staff).",
                    'user_id' => $user->id,
                    'visible_to_resident' => false,
                ]);
            }

            // Timeline entries on new primary and old primary
            StatusLog::create([
                'report_id' => $lockedNewPrimary->id,
                'from_status' => $lockedNewPrimary->status,
                'to_status' => $lockedNewPrimary->status,
                'note' => "Promoted to primary concern over {$lockedOldPrimary->tracking_code}. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            StatusLog::create([
                'report_id' => $lockedOldPrimary->id,
                'from_status' => $lockedOldPrimary->status,
                'to_status' => $lockedOldPrimary->status,
                'note' => "Demoted to linked duplicate concern under newly promoted primary {$lockedNewPrimary->tracking_code}. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            // Audit log
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'promote_report_to_primary',
                'model' => Report::class,
                'model_id' => $lockedNewPrimary->id,
                'old_values' => ['former_primary_id' => $lockedOldPrimary->id],
                'new_values' => ['promoted_primary_id' => $lockedNewPrimary->id, 'reason' => $reason],
            ]);
        });
    }

    /**
     * Mark two concerns as related / recurring / supplemental (reference only, not child duplicate).
     * Does NOT set primary_report_id and does NOT hide from queue.
     */
    public function markReference(Report $concern, Report $related, User $user, string $type, string $reason): ReportLink
    {
        if ($concern->id === $related->id) {
            throw new InvalidArgumentException('Cannot link report to itself.');
        }

        if (! in_array($type, [ReportLink::TYPE_RELATED, ReportLink::TYPE_RECURRING, ReportLink::TYPE_SUPPLEMENTAL], true)) {
            $type = ReportLink::TYPE_RELATED;
        }

        return DB::transaction(function () use ($concern, $related, $user, $type, $reason): ReportLink {
            ReportLink::query()->updateOrInsert(
                [
                    'concern_id' => $concern->id,
                    'primary_concern_id' => $related->id,
                    'relationship_type' => $type,
                ],
                [
                    'status' => ReportLink::STATUS_CONFIRMED,
                    'source' => ReportLink::SOURCE_STAFF,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            $typeLabel = ucfirst($type);
            StatusLog::create([
                'report_id' => $concern->id,
                'from_status' => $concern->status,
                'to_status' => $concern->status,
                'note' => "Marked as {$typeLabel} to {$related->tracking_code}. Reason: {$reason}",
                'user_id' => $user->id,
                'visible_to_resident' => false,
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'mark_reference_report',
                'model' => Report::class,
                'model_id' => $concern->id,
                'new_values' => [
                    'related_report_id' => $related->id,
                    'relationship_type' => $type,
                    'reason' => $reason,
                ],
            ]);

            return ReportLink::query()
                ->where('concern_id', $concern->id)
                ->where('primary_concern_id', $related->id)
                ->where('relationship_type', $type)
                ->firstOrFail();
        });
    }

    /**
     * Dismiss a suggestion. Dismissed suggestions are never recreated on re-run.
     */
    public function dismissSuggestion(ReportLink $link, User $user, ?string $note = null): void
    {
        $oldStatus = $link->status;
        $link->update([
            'status' => ReportLink::STATUS_DISMISSED,
            'decided_by' => $user->id,
            'decided_at' => now(),
            'reason' => $note ?? $link->reason,
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'dismiss_duplicate_suggestion',
            'model' => Report::class,
            'model_id' => $link->concern_id,
            'old_values' => ['decision' => $oldStatus],
            'new_values' => [
                'decision' => 'dismissed',
                'suggestion_id' => $link->id,
                'candidate_id' => $link->primary_concern_id,
                'decided_by' => $user->id,
                'note' => $note,
            ],
        ]);
    }
}
