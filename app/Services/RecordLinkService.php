<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ComplaintIntake;
use App\Models\ComplaintNote;
use App\Models\RecordLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordLinkService
{
    /**
     * Link a child record as a duplicate under a primary record.
     * Enforces:
     * - A record cannot be linked to itself.
     * - A record can be a confirmed duplicate child of only one primary.
     * - No chains: if candidate primary is already linked under another, resolve to root primary.
     * - If child was previously a primary with its own children, re-point them to the root primary.
     * - Child record is closed as duplicate and cannot be docketed; primary proceeds.
     * - Unlink restores it.
     */
    public function linkAsDuplicate(Model $child, Model $targetPrimary, User $user, string $reason): RecordLink
    {
        if (get_class($child) === get_class($targetPrimary) && $child->id === $targetPrimary->id) {
            throw new InvalidArgumentException('A record cannot be linked as a duplicate of itself.');
        }

        return DB::transaction(function () use ($child, $targetPrimary, $user, $reason): RecordLink {
            $childClass = get_class($child);
            $primaryClass = get_class($targetPrimary);

            // Find root primary (prevent chains)
            $rootPrimary = $this->findRootPrimary($targetPrimary);

            if (get_class($rootPrimary) === $childClass && $rootPrimary->id === $child->id) {
                throw new InvalidArgumentException('Cannot link: circular duplicate relationship detected.');
            }

            // Dismiss any existing confirmed duplicate link for this child
            $existingConfirmedLink = RecordLink::query()
                ->where('source_type', $childClass)
                ->where('source_id', $child->id)
                ->where('relationship_type', 'duplicate')
                ->where('status', 'confirmed')
                ->first();

            if ($existingConfirmedLink && ($existingConfirmedLink->target_id !== $rootPrimary->id || $existingConfirmedLink->target_type !== get_class($rootPrimary))) {
                $existingConfirmedLink->update([
                    'status' => 'dismissed',
                    'reason' => 'Superseded by new link to primary #'.$rootPrimary->id,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                ]);
            }

            // Re-point any children that were linked under this child to rootPrimary
            $subLinks = RecordLink::query()
                ->where('target_type', $childClass)
                ->where('target_id', $child->id)
                ->where('relationship_type', 'duplicate')
                ->where('status', 'confirmed')
                ->get();

            foreach ($subLinks as $subLink) {
                $subLink->update([
                    'target_type' => get_class($rootPrimary),
                    'target_id' => $rootPrimary->id,
                    'primary_id' => $rootPrimary->id,
                    'reason' => "Re-pointed to root primary #{$rootPrimary->id} because former primary #{$child->id} was linked under it.",
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                ]);

                if ($subLink->source_type === ComplaintIntake::class) {
                    ComplaintNote::create([
                        'complaint_id' => $subLink->source_id,
                        'user_id' => $user->id,
                        'note_type' => 'internal',
                        'body' => "Duplicate link re-pointed to root primary #{$rootPrimary->id} (former primary #{$child->id} was linked under it).",
                    ]);
                }
            }

            // Create or update link record
            $link = RecordLink::query()->updateOrInsert(
                [
                    'source_type' => $childClass,
                    'source_id' => $child->id,
                    'target_type' => get_class($rootPrimary),
                    'target_id' => $rootPrimary->id,
                    'relationship_type' => 'duplicate',
                ],
                [
                    'primary_id' => $rootPrimary->id,
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                ]
            );

            // Fetch the model
            $linkRecord = RecordLink::query()
                ->where('source_type', $childClass)
                ->where('source_id', $child->id)
                ->where('target_type', get_class($rootPrimary))
                ->where('target_id', $rootPrimary->id)
                ->where('relationship_type', 'duplicate')
                ->firstOrFail();

            // Update child status if it's a ComplaintIntake
            if ($child instanceof ComplaintIntake) {
                $childFresh = ComplaintIntake::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
                $oldStatus = $childFresh->status;
                $targetCode = $rootPrimary instanceof ComplaintIntake ? ($rootPrimary->complaint_number ?: $rootPrimary->tracking_code) : "#{$rootPrimary->id}";

                $childFresh->update([
                    'status' => 'closed_duplicate',
                    'outcome_reason' => "Duplicate of {$targetCode}: {$reason}",
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);

                ComplaintNote::create([
                    'complaint_id' => $childFresh->id,
                    'user_id' => $user->id,
                    'note_type' => 'internal',
                    'body' => "Linked as duplicate of {$targetCode}. Reason: {$reason}",
                ]);

                if ($rootPrimary instanceof ComplaintIntake) {
                    $childCode = $childFresh->complaint_number ?: $childFresh->tracking_code;
                    ComplaintNote::create([
                        'complaint_id' => $rootPrimary->id,
                        'user_id' => $user->id,
                        'note_type' => 'internal',
                        'body' => "Complaint {$childCode} was linked as a duplicate child under this record.",
                    ]);
                }

                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'complaint_intake.linked_duplicate',
                    'model' => ComplaintIntake::class,
                    'model_id' => $childFresh->id,
                    'old_values' => ['status' => $oldStatus],
                    'new_values' => [
                        'status' => 'closed_duplicate',
                        'primary_type' => get_class($rootPrimary),
                        'primary_id' => $rootPrimary->id,
                        'reason' => $reason,
                    ],
                ]);
            }

            return $linkRecord;
        });
    }

    /**
     * Unlink a record relationship and restore child status if needed.
     */
    public function unlink(RecordLink $link, User $user, ?string $reason = null): void
    {
        DB::transaction(function () use ($link, $user, $reason) {
            $isDuplicate = $link->relationship_type === 'duplicate';
            $oldStatus = $link->status;

            $link->update([
                'status' => 'dismissed',
                'reason' => 'Unlinked by staff: '.($reason ?: 'No reason specified'),
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);

            if ($isDuplicate && $link->source_type === ComplaintIntake::class) {
                $child = ComplaintIntake::find($link->source_id);
                if ($child && $child->status === 'closed_duplicate') {
                    $child->update([
                        'status' => 'pending',
                        'outcome_reason' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                    ]);

                    ComplaintNote::create([
                        'complaint_id' => $child->id,
                        'user_id' => $user->id,
                        'note_type' => 'internal',
                        'body' => 'Unlinked from duplicate primary. Record restored to pending intake.',
                    ]);

                    AuditLog::create([
                        'user_id' => $user->id,
                        'action' => 'complaint_intake.unlinked',
                        'model' => ComplaintIntake::class,
                        'model_id' => $child->id,
                        'old_values' => ['status' => 'closed_duplicate'],
                        'new_values' => ['status' => 'pending', 'unlinked_from' => $link->target_id],
                    ]);
                }
            }
        });
    }

    /**
     * Confirm a cross-complaint relationship between two complaints.
     * Both stay active!
     */
    public function confirmCrossComplaint(ComplaintIntake $complaintA, ComplaintIntake $complaintB, User $user, ?string $reason = null): RecordLink
    {
        if ($complaintA->id === $complaintB->id) {
            throw new InvalidArgumentException('Cannot link a complaint as a cross-complaint of itself.');
        }

        return DB::transaction(function () use ($complaintA, $complaintB, $user, $reason): RecordLink {
            // Store canonical pair: lower ID as source, higher ID as target
            $first = $complaintA->id < $complaintB->id ? $complaintA : $complaintB;
            $second = $complaintA->id < $complaintB->id ? $complaintB : $complaintA;

            $link = RecordLink::query()->updateOrInsert(
                [
                    'source_type' => ComplaintIntake::class,
                    'source_id' => $first->id,
                    'target_type' => ComplaintIntake::class,
                    'target_id' => $second->id,
                    'relationship_type' => 'cross_complaint',
                ],
                [
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                ]
            );

            $linkRecord = RecordLink::query()
                ->where('source_type', ComplaintIntake::class)
                ->where('source_id', $first->id)
                ->where('target_type', ComplaintIntake::class)
                ->where('target_id', $second->id)
                ->where('relationship_type', 'cross_complaint')
                ->firstOrFail();

            $codeA = $complaintA->complaint_number ?: $complaintA->tracking_code;
            $codeB = $complaintB->complaint_number ?: $complaintB->tracking_code;

            ComplaintNote::create([
                'complaint_id' => $complaintA->id,
                'user_id' => $user->id,
                'note_type' => 'internal',
                'body' => "Confirmed as cross-complaint with {$codeB}.".($reason ? " Reason: {$reason}" : ''),
            ]);

            ComplaintNote::create([
                'complaint_id' => $complaintB->id,
                'user_id' => $user->id,
                'note_type' => 'internal',
                'body' => "Confirmed as cross-complaint with {$codeA}.".($reason ? " Reason: {$reason}" : ''),
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'complaint_intake.cross_complaint_confirmed',
                'model' => ComplaintIntake::class,
                'model_id' => $complaintA->id,
                'old_values' => [],
                'new_values' => ['cross_complaint_id' => $complaintB->id, 'reason' => $reason],
            ]);

            return $linkRecord;
        });
    }

    /**
     * Mark two records as related. Both stay active.
     */
    public function markRelated(Model $recordA, Model $recordB, User $user, ?string $reason = null): RecordLink
    {
        if (get_class($recordA) === get_class($recordB) && $recordA->id === $recordB->id) {
            throw new InvalidArgumentException('Cannot link a record as related to itself.');
        }

        return DB::transaction(function () use ($recordA, $recordB, $user, $reason): RecordLink {
            $classA = get_class($recordA);
            $classB = get_class($recordB);

            // Canonical ordering
            if ($classA === $classB && $recordA->id > $recordB->id) {
                [$recordA, $recordB] = [$recordB, $recordA];
                [$classA, $classB] = [$classB, $classA];
            }

            RecordLink::query()->updateOrInsert(
                [
                    'source_type' => $classA,
                    'source_id' => $recordA->id,
                    'target_type' => $classB,
                    'target_id' => $recordB->id,
                    'relationship_type' => 'related',
                ],
                [
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                ]
            );

            $link = RecordLink::query()
                ->where('source_type', $classA)
                ->where('source_id', $recordA->id)
                ->where('target_type', $classB)
                ->where('target_id', $recordB->id)
                ->where('relationship_type', 'related')
                ->firstOrFail();

            if ($recordA instanceof ComplaintIntake) {
                ComplaintNote::create([
                    'complaint_id' => $recordA->id,
                    'user_id' => $user->id,
                    'note_type' => 'internal',
                    'body' => "Marked as related to #{$recordB->id}.".($reason ? " Note: {$reason}" : ''),
                ]);
            }

            if ($recordB instanceof ComplaintIntake) {
                ComplaintNote::create([
                    'complaint_id' => $recordB->id,
                    'user_id' => $user->id,
                    'note_type' => 'internal',
                    'body' => "Marked as related to #{$recordA->id}.".($reason ? " Note: {$reason}" : ''),
                ]);
            }

            return $link;
        });
    }

    /**
     * Add an incoming complaint as supplemental info to a primary complaint.
     * Appends an addendum (text and files, with date and source) to primary's record.
     * Does NOT overwrite the original narrative.
     */
    public function addSupplemental(ComplaintIntake $incoming, ComplaintIntake $primary, User $user, ?string $reason = null): RecordLink
    {
        if ($incoming->id === $primary->id) {
            throw new InvalidArgumentException('Cannot add a complaint as supplemental info to itself.');
        }

        return DB::transaction(function () use ($incoming, $primary, $user, $reason): RecordLink {
            $lockedPrimary = ComplaintIntake::query()->whereKey($primary->id)->lockForUpdate()->firstOrFail();
            $lockedIncoming = ComplaintIntake::query()->whereKey($incoming->id)->lockForUpdate()->firstOrFail();

            $incomingCode = $lockedIncoming->complaint_number ?: $lockedIncoming->tracking_code;
            $primaryCode = $lockedPrimary->complaint_number ?: $lockedPrimary->tracking_code;

            $supplements = $lockedPrimary->supplements ?? [];
            $supplements[] = [
                'source_complaint_id' => $lockedIncoming->id,
                'source_complaint_code' => $incomingCode,
                'added_at' => now()->toIso8601String(),
                'added_by_id' => $user->id,
                'added_by_name' => $user->name,
                'narrative' => $lockedIncoming->what_happened ?: $lockedIncoming->incident_narrative,
                'relief_requested' => $lockedIncoming->relief_requested ?: $lockedIncoming->rights_and_relief,
                'attachments' => $lockedIncoming->attachments ?? [],
                'reason' => $reason,
            ];

            $lockedPrimary->supplements = $supplements;
            $lockedPrimary->save();

            // Update incoming status to supplemental
            $oldStatus = $lockedIncoming->status;
            $lockedIncoming->update([
                'status' => 'supplemental',
                'outcome_reason' => "Added as supplemental info to {$primaryCode}".($reason ? ": {$reason}" : ''),
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            // Create record link
            RecordLink::query()->updateOrInsert(
                [
                    'source_type' => ComplaintIntake::class,
                    'source_id' => $lockedIncoming->id,
                    'target_type' => ComplaintIntake::class,
                    'target_id' => $lockedPrimary->id,
                    'relationship_type' => 'supplemental',
                ],
                [
                    'primary_id' => $lockedPrimary->id,
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                ]
            );

            $link = RecordLink::query()
                ->where('source_type', ComplaintIntake::class)
                ->where('source_id', $lockedIncoming->id)
                ->where('target_type', ComplaintIntake::class)
                ->where('target_id', $lockedPrimary->id)
                ->where('relationship_type', 'supplemental')
                ->firstOrFail();

            ComplaintNote::create([
                'complaint_id' => $lockedPrimary->id,
                'user_id' => $user->id,
                'note_type' => 'internal',
                'body' => "Appended supplemental info from {$incomingCode}.".($reason ? " Reason: {$reason}" : ''),
            ]);

            ComplaintNote::create([
                'complaint_id' => $lockedIncoming->id,
                'user_id' => $user->id,
                'note_type' => 'internal',
                'body' => "Added as supplemental info to {$primaryCode}.".($reason ? " Reason: {$reason}" : ''),
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'complaint_intake.added_supplemental',
                'model' => ComplaintIntake::class,
                'model_id' => $lockedIncoming->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => 'supplemental', 'primary_id' => $lockedPrimary->id, 'reason' => $reason],
            ]);

            return $link;
        });
    }

    /**
     * Mark two complaints as recurring incidents between same parties. Both stay active.
     */
    public function markRecurring(ComplaintIntake $incoming, ComplaintIntake $prior, User $user, ?string $reason = null): RecordLink
    {
        if ($incoming->id === $prior->id) {
            throw new InvalidArgumentException('Cannot link a complaint as recurring with itself.');
        }

        return DB::transaction(function () use ($incoming, $prior, $user, $reason): RecordLink {
            RecordLink::query()->updateOrInsert(
                [
                    'source_type' => ComplaintIntake::class,
                    'source_id' => $incoming->id,
                    'target_type' => ComplaintIntake::class,
                    'target_id' => $prior->id,
                    'relationship_type' => 'recurring',
                ],
                [
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'reason' => $reason,
                    'updated_at' => now(),
                ]
            );

            $link = RecordLink::query()
                ->where('source_type', ComplaintIntake::class)
                ->where('source_id', $incoming->id)
                ->where('target_type', ComplaintIntake::class)
                ->where('target_id', $prior->id)
                ->where('relationship_type', 'recurring')
                ->firstOrFail();

            $incomingCode = $incoming->complaint_number ?: $incoming->tracking_code;
            $priorCode = $prior->complaint_number ?: $prior->tracking_code;

            ComplaintNote::create([
                'complaint_id' => $incoming->id,
                'user_id' => $user->id,
                'note_type' => 'internal',
                'body' => "Linked as recurring incident related to prior complaint {$priorCode}.".($reason ? " Reason: {$reason}" : ''),
            ]);

            return $link;
        });
    }

    /**
     * Dismiss a suggested relationship. Dismissed suggestions never recreate.
     */
    public function dismissSuggestion(RecordLink $link, User $user, ?string $reason = null): void
    {
        $link->update([
            'status' => 'dismissed',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'reason' => $reason ?: 'Dismissed by staff',
        ]);
    }

    /**
     * Trace up duplicate links to find the root primary model (chain prevention).
     */
    public function findRootPrimary(Model $record): Model
    {
        $current = $record;
        $visited = [get_class($current).':'.$current->id => true];

        while (true) {
            $parentLink = RecordLink::query()
                ->where('source_type', get_class($current))
                ->where('source_id', $current->id)
                ->where('relationship_type', 'duplicate')
                ->where('status', 'confirmed')
                ->first();

            if (! $parentLink) {
                break;
            }

            $targetClass = $parentLink->target_type;
            $target = $targetClass::find($parentLink->target_id);

            if (! $target) {
                break;
            }

            $key = $targetClass.':'.$target->id;
            if (isset($visited[$key])) {
                // Break cycle
                break;
            }

            $visited[$key] = true;
            $current = $target;
        }

        return $current;
    }
}
