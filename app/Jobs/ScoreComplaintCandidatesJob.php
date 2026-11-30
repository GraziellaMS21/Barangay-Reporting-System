<?php

namespace App\Jobs;

use App\Models\ComplaintIntake;
use App\Models\RecordLink;
use App\Services\ComplaintDuplicateService;
use App\Services\GeminiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScoreComplaintCandidatesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public int $tries = 2;

    public array $backoff = [5];

    /**
     * @param  list<int>  $candidateIds
     */
    public function __construct(
        public int $complaintId,
        public array $candidateIds
    ) {}

    public function handle(GeminiService $geminiService): void
    {
        $complaint = ComplaintIntake::query()->find($this->complaintId);
        if (! $complaint) {
            return;
        }

        $rawNarrative = trim((string) ($complaint->what_happened ?: $complaint->incident_narrative));
        if ($rawNarrative === '') {
            return;
        }

        // Strictly redact all resident and party PII before transmitting
        $sanitizedNarrative = ComplaintDuplicateService::redactPii($rawNarrative, $complaint);

        $candidates = ComplaintIntake::query()
            ->whereIn('id', array_slice($this->candidateIds, 0, 5))
            ->get(['id', 'what_happened', 'incident_narrative', 'complainant_name', 'complainant_alias', 'respondent_name', 'respondent_alias', 'complainant_address', 'respondent_address'])
            ->map(function (ComplaintIntake $c): array {
                $rawCand = trim((string) ($c->what_happened ?: $c->incident_narrative));
                $sanitizedCand = ComplaintDuplicateService::redactPii($rawCand, $c);

                return [
                    'id' => $c->id,
                    'description' => $sanitizedCand,
                ];
            })
            ->filter(fn (array $c): bool => trim($c['description']) !== '')
            ->values()
            ->all();

        if (empty($candidates)) {
            return;
        }

        try {
            $scores = $geminiService->scoreDuplicateCandidates($sanitizedNarrative, $candidates);
            if (empty($scores)) {
                return;
            }

            foreach ($scores as $candidateId => $result) {
                $link = RecordLink::query()
                    ->where('source_type', ComplaintIntake::class)
                    ->where('source_id', $complaint->id)
                    ->where('target_type', ComplaintIntake::class)
                    ->where('target_id', $candidateId)
                    ->where('status', 'suggested')
                    ->first();

                if ($link) {
                    $aiScore = (float) ($result['similarity_score'] ?? 0.0);
                    $reason = trim((string) ($result['reason'] ?? ''));

                    // Blend rule score with AI score (40% rules, 60% AI)
                    $ruleScore = (float) ($link->score ?? 0.5);
                    $blendedScore = round(($ruleScore * 0.4) + ($aiScore * 0.6), 2);

                    $signals = $link->matched_signals ?? [];
                    $signals[] = 'AI semantic similarity: '.round($aiScore * 100).'%'.($reason ? " ({$reason})" : '');

                    $link->update([
                        'score' => $blendedScore,
                        'source' => 'ai',
                        'matched_signals' => $signals,
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('ScoreComplaintCandidatesJob failed: '.$e->getMessage());
        }
    }
}
