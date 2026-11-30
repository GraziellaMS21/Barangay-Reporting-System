<?php

namespace App\Listeners\Engine;

use App\Events\ReportSubmitted;
use App\Models\Report;
use App\Services\DuplicateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessNewReport implements ShouldQueue
{
    use InteractsWithQueue;

    public bool $afterCommit = true;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [10];

    public function handle(ReportSubmitted $event): void
    {
        $report = $event->report->fresh();

        if (! $report || ! $report->exists) {
            return;
        }

        // If staff already took official review action, skip AI screening to protect official decisions,
        // while still allowing advisory duplicate detection for non-merged reports.
        if ($report->reviewed_at !== null) {
            $this->detectDuplicates($report);

            return;
        }

        $freshReport = $report->fresh();
        if (! $freshReport || ! $freshReport->exists) {
            return;
        }

        $this->detectDuplicates($freshReport);
    }

    private function detectDuplicates(Report $report): void
    {
        if ($report->status === 'merged') {
            return;
        }

        try {
            app(DuplicateService::class)->recordSuggestions($report);
        } catch (Throwable $exception) {
            Log::warning('Duplicate detection failed during asynchronous report processing.', [
                'report_id' => $report->id,
                'tracking_code' => $report->tracking_code,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
