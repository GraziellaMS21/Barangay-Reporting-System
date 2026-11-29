<?php

namespace App\Listeners\Notifications;

use App\Events\ReportStatusChanged;
use App\Models\StatusLog;
use App\Services\NotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendStatusChanged implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    use InteractsWithQueue;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 1;

    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ReportStatusChanged $event): void
    {
        $report = $event->report->fresh();
        if (! $report) {
            return;
        }

        // Anonymous reports and reports without a reachable, consented email
        // are never emailed; the resident tracking page stays authoritative.
        if ($report->is_anonymous) {
            return;
        }

        $recipient = trim((string) $report->reporter_email);
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        // Only resident-visible status changes may trigger an email.
        $log = StatusLog::where('report_id', $report->id)
            ->where('to_status', $event->to)
            ->latest('id')
            ->first();
        if ($log && ! $log->visible_to_resident) {
            return;
        }

        // Suppress noisy no-op transitions (same status re-applied).
        if ($event->from === $event->to) {
            return;
        }

        try {
            $subject = 'Barangay Calarian — Concern Status Update ['.$report->tracking_code.']';
            $body = "Your concern {$report->tracking_code} status has changed from "
                .str_replace('_', ' ', (string) $event->from).' to '
                .str_replace('_', ' ', $event->to).".\n\n"
                .'Track your concern: '.route('track.show', $report->tracking_code)."\n";

            Mail::raw($body, function ($message) use ($recipient, $subject) {
                $message->to($recipient)->subject($subject);
            });

            $this->notificationService->log($report, 'status_changed', $recipient);
        } catch (Throwable $exception) {
            Log::warning('Status changed notification failed.', [
                'report_id' => $report->id,
                'exception' => $exception::class,
            ]);
            $this->notificationService->log($report, 'status_changed', $recipient, 'failed', $exception::class);
        }
    }
}
