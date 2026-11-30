<?php

namespace App\Services;

use App\Jobs\ScoreComplaintCandidatesJob;
use App\Models\ComplaintIntake;
use App\Models\RecordLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ComplaintDuplicateService
{
    public const DATE_WINDOW_DAYS = 3;

    /**
     * Find potential duplicate or related candidates for a complaint intake.
     * Evaluates rules:
     * - Name matching (exact/normalized complainant and respondent).
     * - Reversed roles detection (complainant <-> respondent => cross_complaint).
     * - Incident date window (+/- 3 days).
     * - Same purok.
     * - Same case type suggestion.
     * Never suggests records with existing links (especially dismissed suggestions).
     *
     * @return Collection<int, array{candidate: ComplaintIntake, relationship_type: string, score: float, signals: array}>
     */
    public function findMatches(ComplaintIntake $complaint): Collection
    {
        $narrative = trim((string) ($complaint->what_happened ?: $complaint->incident_narrative));
        if ($narrative === '') {
            return collect();
        }

        // Exclude candidates that already have a link in either direction
        $excludedCandidateIds = RecordLink::query()
            ->where(function (Builder $q) use ($complaint) {
                $q->where(function ($sub) use ($complaint) {
                    $sub->where('source_type', ComplaintIntake::class)
                        ->where('source_id', $complaint->id);
                })->orWhere(function ($sub) use ($complaint) {
                    $sub->where('target_type', ComplaintIntake::class)
                        ->where('target_id', $complaint->id);
                });
            })
            ->get()
            ->flatMap(function (RecordLink $link) {
                $ids = [];
                if ($link->source_type === ComplaintIntake::class) {
                    $ids[] = $link->source_id;
                }
                if ($link->target_type === ComplaintIntake::class) {
                    $ids[] = $link->target_id;
                }

                return $ids;
            })
            ->unique()
            ->filter(fn (int $id) => $id !== $complaint->id)
            ->all();

        $referenceDate = $complaint->when_happened ?? $complaint->submitted_at ?? $complaint->created_at ?? now();
        $windowStart = $referenceDate->copy()->subDays(self::DATE_WINDOW_DAYS)->startOfDay();
        $windowEnd = $referenceDate->copy()->addDays(self::DATE_WINDOW_DAYS)->endOfDay();

        $normComplainant = $this->normalizeName($complaint->complainant_name);
        $normRespondent = $this->normalizeName($complaint->respondent_name);

        $query = ComplaintIntake::query()
            ->where('id', '!=', $complaint->id)
            ->whereNotIn('id', $excludedCandidateIds)
            ->where(function (Builder $q) use ($windowStart, $windowEnd, $complaint, $normRespondent) {
                // Same date window or same purok or matching names
                $q->where(function (Builder $dateQuery) use ($windowStart, $windowEnd) {
                    $dateQuery->whereBetween('when_happened', [$windowStart, $windowEnd])
                        ->orWhereBetween('submitted_at', [$windowStart, $windowEnd]);
                });

                if ($complaint->purok_id) {
                    $q->orWhere('purok_id', $complaint->purok_id);
                }

                if ($normRespondent !== '') {
                    $q->orWhereRaw('LOWER(respondent_name) LIKE ?', ['%'.strtolower($complaint->respondent_name).'%'])
                        ->orWhereRaw('LOWER(complainant_name) LIKE ?', ['%'.strtolower($complaint->respondent_name).'%']);
                }
            });

        $candidates = $query->get();
        $matches = collect();

        foreach ($candidates as $candidate) {
            $candComplainant = $this->normalizeName($candidate->complainant_name);
            $candRespondent = $this->normalizeName($candidate->respondent_name);

            $signals = [];
            $score = 0.0;
            $relationshipType = 'related';

            // Check reversed roles (Cross-complaint detection)
            $isReversed = false;
            if ($normComplainant !== '' && $normRespondent !== '') {
                $compMatchesResp = ($normComplainant === $candRespondent) || $this->isFuzzyNameMatch($normComplainant, $candRespondent);
                $respMatchesComp = ($normRespondent === $candComplainant) || $this->isFuzzyNameMatch($normRespondent, $candComplainant);

                if ($compMatchesResp && $respMatchesComp) {
                    $isReversed = true;
                    $relationshipType = 'cross_complaint';
                    $score += 0.55;
                    $signals[] = 'Reversed parties: complainant is respondent and respondent is complainant';
                }
            }

            // Check same respondent
            $isSameRespondent = false;
            if (! $isReversed && $normRespondent !== '') {
                if ($normRespondent === $candRespondent || $this->isFuzzyNameMatch($normRespondent, $candRespondent)) {
                    $isSameRespondent = true;
                    $score += 0.35;
                    $signals[] = "Same named respondent ({$candidate->respondent_name})";
                }
            }

            // Check same complainant (potential duplicate submission)
            $isSameComplainant = false;
            if (! $isReversed && $normComplainant !== '') {
                if ($normComplainant === $candComplainant || $this->isFuzzyNameMatch($normComplainant, $candComplainant)) {
                    $isSameComplainant = true;
                    $score += 0.35;
                    $signals[] = "Same complainant ({$candidate->complainant_name})";
                }
            }

            // Date proximity
            $candDate = $candidate->when_happened ?? $candidate->submitted_at ?? $candidate->created_at;
            if ($candDate) {
                $daysDiff = abs($referenceDate->diffInDays($candDate));
                if ($daysDiff <= 1) {
                    $score += 0.20;
                    $signals[] = 'Incident dates within 24 hours';
                } elseif ($daysDiff <= self::DATE_WINDOW_DAYS) {
                    $score += 0.10;
                    $signals[] = "Incident dates within {$daysDiff} days";
                }
            }

            // Same Purok
            if ($complaint->purok_id && $candidate->purok_id && $complaint->purok_id === $candidate->purok_id) {
                $score += 0.15;
                $purokName = $complaint->purok?->name ?? "Purok {$complaint->purok_id}";
                $signals[] = "Same location area ({$purokName})";
            }

            // Same case type suggestion
            if ($complaint->case_type_suggestion && $candidate->case_type_suggestion && strcasecmp(trim($complaint->case_type_suggestion), trim($candidate->case_type_suggestion)) === 0) {
                $score += 0.10;
                $signals[] = "Matching case type ({$complaint->case_type_suggestion})";
            }

            // Determine primary relationship type if not already cross_complaint
            if (! $isReversed) {
                if ($isSameComplainant && $isSameRespondent) {
                    $relationshipType = 'duplicate';
                } elseif ($isSameRespondent || $score >= 0.30) {
                    $relationshipType = 'related';
                }
            }

            if ($score >= 0.25 || $isReversed || ($isSameComplainant && $isSameRespondent)) {
                $normalizedScore = min(0.95, round($score, 2));

                $matches->push([
                    'candidate' => $candidate,
                    'relationship_type' => $relationshipType,
                    'score' => $normalizedScore,
                    'signals' => $signals,
                ]);

                // Record suggested link in database
                RecordLink::updateOrCreate(
                    [
                        'source_type' => ComplaintIntake::class,
                        'source_id' => $complaint->id,
                        'target_type' => ComplaintIntake::class,
                        'target_id' => $candidate->id,
                        'relationship_type' => $relationshipType,
                    ],
                    [
                        'status' => 'suggested',
                        'source' => 'rules',
                        'score' => $normalizedScore,
                        'matched_signals' => $signals,
                    ]
                );
            }
        }

        // If candidates found and Gemini API is available, dispatch background scoring job
        if ($matches->isNotEmpty() && config('services.gemini.api_key')) {
            $candidateIds = $matches->pluck('candidate.id')->all();
            ScoreComplaintCandidatesJob::dispatch($complaint->id, $candidateIds);
        }

        return $matches;
    }

    /**
     * Redact PII (names, phone numbers, emails, addresses) from narrative before sending to AI.
     */
    public static function redactPii(string $text, ComplaintIntake $complaint): string
    {
        $redacted = $text;

        // Redact phone numbers (Philippine formats: 09xx, +639xx, 7-11 digits)
        $redacted = (string) preg_replace('/(\+?63|0)9\d{2}[-\s]?\d{3}[-\s]?\d{4}/', '[REDACTED_PHONE]', $redacted);
        $redacted = (string) preg_replace('/\b\d{7,11}\b/', '[REDACTED_NUMBER]', $redacted);

        // Redact emails
        $redacted = (string) preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[REDACTED_EMAIL]', $redacted);

        // Redact specific party names
        $namesToRedact = array_filter([
            $complaint->complainant_name,
            $complaint->complainant_alias,
            $complaint->respondent_name,
            $complaint->respondent_alias,
        ]);

        foreach ($namesToRedact as $name) {
            $cleanName = trim($name);
            if (strlen($cleanName) >= 3) {
                $redacted = (string) preg_replace('/\b'.preg_quote($cleanName, '/').'\b/i', '[REDACTED_NAME]', $redacted);
            }
        }

        // Redact address snippets if present
        $addressesToRedact = array_filter([
            $complaint->complainant_address,
            $complaint->respondent_address,
        ]);

        foreach ($addressesToRedact as $addr) {
            $cleanAddr = trim($addr);
            if (strlen($cleanAddr) >= 6) {
                $redacted = (string) preg_replace('/\b'.preg_quote($cleanAddr, '/').'\b/i', '[REDACTED_ADDRESS]', $redacted);
            }
        }

        return $redacted;
    }

    protected function normalizeName(?string $name): string
    {
        if (! $name) {
            return '';
        }

        $cleaned = strtolower(trim($name));
        $cleaned = (string) preg_replace('/[.,\-\/]/', ' ', $cleaned);

        return (string) preg_replace('/\s+/', ' ', $cleaned);
    }

    protected function isFuzzyNameMatch(string $nameA, string $nameB): bool
    {
        if ($nameA === '' || $nameB === '') {
            return false;
        }

        if (soundex($nameA) === soundex($nameB)) {
            return true;
        }

        $lev = levenshtein($nameA, $nameB);

        return $lev <= 2;
    }
}
