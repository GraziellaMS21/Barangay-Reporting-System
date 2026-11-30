<?php

namespace App\Services;

use App\Models\Report;
use App\Models\StatusLog;
use App\Models\User;
use App\Support\AssignmentWorkspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportAssignmentLifecycle
{
    private function active(Report $report): Builder
    {
        return DB::table('report_assignment_history')->where('active_report_id', $report->id);
    }

    public function isAcknowledged(Report $report): bool
    {
        return $this->active($report)->whereNotNull('acknowledged_at')->exists();
    }

    public function awaitsAcknowledgement(Report $report): bool
    {
        return $this->active($report)->where('assignee_id', $report->assigned_to)
            ->whereNotNull('sent_at')->whereNull('acknowledged_at')
            ->whereNull('in_progress_at')->whereNull('resolved_at')->exists();
    }

    public function stages(Report $report): array
    {
        $assignment = $this->active($report)->first();
        $resolved = in_array($report->status, ['awaiting_confirmation', 'resolved'], true);
        $progress = filled($assignment?->in_progress_at)
            || (blank($assignment?->sent_at) && in_array($report->status, ['in_progress', 'on_hold'], true));
        $acknowledged = filled($assignment?->acknowledged_at);
        $current = $resolved ? 3 : ($progress ? 2 : ($acknowledged ? 1 : 0));
        $dates = [$assignment?->sent_at, $assignment?->acknowledged_at, $assignment?->in_progress_at, $assignment?->resolved_at];
        $actors = [
            $assignment?->sent_by ? User::query()->find($assignment->sent_by)?->name : null,
            $acknowledged ? $report->assignee?->name : null,
        ];

        return array_map(function (string $label, int $index) use ($current, $dates, $actors, $report): array {
            $date = $dates[$index] ? Carbon::parse($dates[$index])->format('M j, Y g:i A') : null;

            return [
                'label' => $label,
                'done' => $index < $current || ($index === 3 && $report->status === 'resolved'),
                'current' => $index === $current && $report->status !== 'resolved',
                'detail' => collect([$actors[$index] ?? null, $date])->filter()->implode(' · ')
                    ?: ($index <= $current ? 'Date unavailable' : 'Pending'),
            ];
        }, ['Sent', 'Acknowledged', 'In Progress', 'Resolved'], [0, 1, 2, 3]);
    }

    public function updates(Report $report): Collection
    {
        $sentAt = $this->active($report)->value('sent_at');

        return $report->statusLogs()->with('user')
            ->where('user_id', $report->assigned_to)->whereNotNull('user_id')
            ->where(fn ($query) => $query->whereIn('update_type', [...AssignmentWorkspace::UPDATE_TYPES, 'assignment_acknowledged'])
                ->orWhereIn('to_status', ['awaiting_confirmation', 'returned_to_staff']))
            ->when($sentAt, fn ($query) => $query->where('created_at', '>=', $sentAt))
            ->reorder('id', 'desc')->limit(50)->get();
    }

    public function start(Report $report, bool $sent = true, ?int $actorId = null): void
    {
        if ($report->assigned_to !== null && ! $report->office()->where('is_external', true)->exists()
            && ! $this->active($report)->exists()) {
            DB::table('report_assignment_history')->insert([
                'report_id' => $report->id,
                'active_report_id' => $report->id,
                'assignee_id' => $report->assigned_to,
                'sent_at' => $sent ? now() : null,
                'sent_by' => $actorId,
            ]);
        }
    }

    public function end(Report $report, ?string $reason): void
    {
        $this->active($report)->update(['active_report_id' => null, 'ended_at' => now(), 'end_reason' => $reason]);
    }

    public function acknowledge(Report $report, User $assignee): void
    {
        $this->start($report, sent: false);
        if ($this->active($report)->where('assignee_id', $assignee->id)->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now(), 'acknowledged_by' => $assignee->id])) {
            $report->statusLogs()->create([
                'from_status' => $report->status,
                'to_status' => $report->status,
                'user_id' => $assignee->id,
                'update_type' => 'assignment_acknowledged',
                'note' => 'Assignment acknowledged.',
                'visible_to_resident' => false,
            ]);
        }
    }

    public function recordTransition(Report $report, StatusLog $log): void
    {
        if ($log->to_status === 'routed') {
            $this->start($report, actorId: $log->user_id);
        } elseif (in_array($log->to_status, ['returned_to_staff', 'referred', 'merged', 'no_action'], true)) {
            if ($log->to_status === 'returned_to_staff') {
                $this->start($report, sent: false);
            }
            $this->end($report, $log->internal_note ?? $log->note);
        } elseif ($report->assigned_to !== null && (int) $report->assigned_to === (int) $log->user_id) {
            if (in_array($log->to_status, ['in_progress', 'on_hold', 'awaiting_confirmation'], true)) {
                $this->start($report, sent: false);
                $column = $log->to_status === 'awaiting_confirmation' ? 'resolved_at' : 'in_progress_at';
                $this->active($report)->whereNull($column)->update([$column => $log->created_at]);
            }
        }

        if ($log->from_status === 'awaiting_confirmation' && $log->to_status === 'in_progress') {
            $this->active($report)->update(['resolved_at' => null]);
        }
    }
}
