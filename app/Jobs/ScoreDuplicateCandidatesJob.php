<?php

namespace App\Jobs;

use App\Models\Report;
use App\Models\ReportLink;
use App\Services\GeminiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScoreDuplicateCandidatesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [5];

    /**
     * @param  list<int>  $candidateIds
     */
    public function __construct(
        public int $reportId,
        public array $candidateIds
    ) {}

    public function handle(GeminiService $geminiService): void
    {
        $report = Report::query()->find($this->reportId);
        if (! $report || ! $report->description) {
            return;
        }

        $candidates = Report::query()
            ->whereIn('id', array_slice($this->candidateIds, 0, 5))
            ->whereNotNull('description')
            ->get(['id', 'description'])
            ->map(fn (Report $c): array => [
                'id' => $c->id,
                'description' => $c->description,
            ])
            ->all();

        if (empty($candidates)) {
            return;
        }

        try {
            $scores = $geminiService->scoreDuplicateCandidates($report->description, $candidates);
            if (empty($scores)) {
                return;
            }

            foreach ($scores as $candidateId => $result) {
                $link = ReportLink::query()
                    ->where('concern_id', $report->id)
                    ->where('primary_concern_id', $candidateId)
                    ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                    ->where('status', ReportLink::STATUS_SUGGESTED)
                    ->first();

                if ($link) {
                    $signals = $link->matched_signals ?? [];
                    $signals['ai_reason'] = $result['reason'];
                    $signals['ai_scored'] = true;

                    // Blend score: 70% AI semantic score, 30% spatial/heuristic
                    $existingRuleScore = $link->score ?? 0.5;
                    $blendedScore = round(($result['similarity_score'] * 0.7) + ($existingRuleScore * 0.3), 3);

                    $link->update([
                        'score' => $blendedScore,
                        'source' => ReportLink::SOURCE_AI,
                        'matched_signals' => $signals,
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('ScoreDuplicateCandidatesJob error: '.$e->getMessage(), [
                'report_id' => $this->reportId,
            ]);
        }
    }
}
