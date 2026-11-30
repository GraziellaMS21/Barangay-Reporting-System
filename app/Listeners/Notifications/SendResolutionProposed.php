<?php

namespace App\Listeners\Notifications;

use App\Events\ResolutionProposed;
use App\Mail\ResolutionProposedMail;
use App\Models\NotificationLog;
use App\Services\NotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendResolutionProposed implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    use InteractsWithQueue;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 1;

    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ResolutionProposed $event): void
    {
        $report = $event->report->fresh();
        $proof = $event->proof->fresh();
        if (! $report || ! $proof) {
            return;
        }

        if ($report->is_anonymous) {
            return;
        }

        $recipient = trim((string) $report->reporter_email);
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $alreadySent = NotificationLog::query()
            ->where('report_id', $report->id)
            ->where('type', 'resolution_proposed')
            ->where('status', 'sent')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();

        if ($alreadySent) {
            Log::info('Skipping duplicate resolution proposed notification.', [
                'report_id' => $report->id,
            ]);

            return;
        }

        try {
            Mail::to($recipient)->send(new ResolutionProposedMail($report, $proof));
            $this->notificationService->log($report, 'resolution_proposed', $recipient);

            // Also notify any linked child report reporters using their own tracking credentials
            foreach ($report->linkedReports()->whereNotNull('reporter_email')->get() as $linkedChild) {
                if ($linkedChild->is_anonymous) {
                    continue;
                }
                $childEmail = trim((string) $linkedChild->reporter_email);
                if ($childEmail !== '' && filter_var($childEmail, FILTER_VALIDATE_EMAIL)) {
                    try {
                        Mail::to($childEmail)->send(new ResolutionProposedMail($linkedChild, $proof));
                        $this->notificationService->log($linkedChild, 'resolution_proposed', $childEmail);
                    } catch (Throwable $childEx) {
                        Log::warning('Linked child resolution proposed notification failed: '.$childEx->getMessage());
                    }
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Resolution proposed notification failed.', [
                'report_id' => $report->id,
                'exception' => $exception::class,
            ]);
            $this->notificationService->log($report, 'resolution_proposed', $recipient, 'failed', $exception::class);

            throw $exception;
        }
    }
}
