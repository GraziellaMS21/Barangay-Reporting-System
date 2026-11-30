<?php

namespace App\Services;

use App\Models\Report;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Database\Query\Builder;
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
