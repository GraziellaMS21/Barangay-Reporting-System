<?php

namespace App\Services;

use App\Jobs\ScoreDuplicateCandidatesJob;
use App\Models\Report;
use App\Models\ReportLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DuplicateService
{
    public const LOOKBACK_DAYS = 30;

    public const MAX_DISTANCE_METERS = 100.0;

    public const MIN_SIMILARITY_PERCENT = 35.0;

    private const BOUNDING_BOX_LAT_DEGREES = 0.0015;

    /**
     * Find potential duplicate candidates for a report.
     * Evaluates rules: same category, <= 100m (or same purok), <= 30 days, excludes emergencies & sensitive categories.
     * Excludes any candidate with an existing dismissed or confirmed link.
     *
     * @return Collection<int, array{candidate: Report, distance_meters: ?float, similarity_score: float, matched_signals: array}>
     */
    public function findMatches(Report $report): Collection
    {
        // 1. Guard against emergency reports
        if ($report->is_emergency || $report->status === 'emergency_flagged') {
            return collect();
        }

        // 2. Guard against sensitive / confidential categories (VAWC, child protection, confidential)
        $category = $report->category ?? $report->residentCategory;
        if ($category && $category->is_sensitive) {
            return collect();
        }

        $effectiveCategoryId = $category?->id;
        if (! $effectiveCategoryId) {
            return collect();
        }

        $reportDescription = trim((string) ($report->description ?? ''));
        if ($reportDescription === '') {
            return collect();
        }

        $hasCoordinates = $report->lat !== null && $report->lng !== null;
        if (! $hasCoordinates && ! $report->purok_id) {
            return collect();
        }

        $referenceTime = ($report->created_at ?? now())->copy();
        $windowStart = $referenceTime->copy()->subDays(self::LOOKBACK_DAYS);

        // Find candidate IDs to exclude (already dismissed or already confirmed linked in either direction)
        $excludedCandidateIds = ReportLink::query()
            ->where(function (Builder $q) use ($report) {
                $q->where('concern_id', $report->id)
                    ->orWhere('primary_concern_id', $report->id);
            })
            ->whereIn('status', [ReportLink::STATUS_DISMISSED, ReportLink::STATUS_CONFIRMED])
            ->get()
            ->flatMap(fn (ReportLink $link) => [$link->concern_id, $link->primary_concern_id])
            ->unique()
            ->filter(fn (int $id) => $id !== $report->id)
            ->all();

        $query = Report::query()
            ->where('id', '!=', $report->id)
            ->whereNotIn('id', $excludedCandidateIds)
            ->where('is_emergency', false)
            ->where('status', '!=', 'emergency_flagged')
            ->where('created_at', '>=', $windowStart)
            ->where('created_at', '<=', $referenceTime)
            ->whereNotNull('description')
            ->where('description', '!=', '')
            ->where(function (Builder $categoryQuery) use ($effectiveCategoryId): void {
                $categoryQuery->where('category_id', $effectiveCategoryId)
                    ->orWhere(function (Builder $fallbackQuery) use ($effectiveCategoryId): void {
                        $fallbackQuery->whereNull('category_id')
                            ->where('resident_category_id', $effectiveCategoryId);
                    });
            })
            ->where(function (Builder $sensitiveQuery): void {
                $sensitiveQuery->whereDoesntHave('category', fn (Builder $q) => $q->where('is_sensitive', true))
                    ->whereDoesntHave('residentCategory', fn (Builder $q) => $q->where('is_sensitive', true));
            });

        // If candidate is closed/resolved/no_action, only consider if resolved recently (e.g. within 7 days)
        $query->where(function (Builder $statusQuery): void {
            $statusQuery->whereNotIn('status', ['resolved', 'no_action'])
                ->orWhere('updated_at', '>=', now()->subDays(7));
        });

        if ($hasCoordinates) {
            $latMargin = self::BOUNDING_BOX_LAT_DEGREES;
            $cosLat = max(0.01, abs(cos(deg2rad((float) $report->lat))));
            $lngMargin = $latMargin / $cosLat;

            $query->whereNotNull('lat')
                ->whereNotNull('lng')
                ->whereBetween('lat', [(float) $report->lat - $latMargin, (float) $report->lat + $latMargin])
                ->whereBetween('lng', [(float) $report->lng - $lngMargin, (float) $report->lng + $lngMargin]);
        } else {
            $query->where('purok_id', $report->purok_id);
        }

        $reportDescriptionLower = strtolower($reportDescription);
        $reportLandmarkLower = filled($report->landmark) ? strtolower(trim($report->landmark)) : null;

        return $query->with(['category:id,name', 'purok:id,name'])->get()
            ->map(function (Report $candidate) use ($report, $hasCoordinates, $reportDescriptionLower, $reportLandmarkLower): ?array {
                $candidateDescription = trim((string) ($candidate->description ?? ''));
                if ($candidateDescription === '') {
                    return null;
                }

                $distanceMeters = null;
                if ($hasCoordinates && $candidate->lat !== null && $candidate->lng !== null) {
                    $distanceMeters = $this->haversineDistance(
                        (float) $report->lat,
                        (float) $report->lng,
                        (float) $candidate->lat,
                        (float) $candidate->lng
                    );

                    if ($distanceMeters > self::MAX_DISTANCE_METERS) {
                        return null;
                    }
                }

                $similarityPercent = 0.0;
                similar_text($reportDescriptionLower, strtolower($candidateDescription), $similarityPercent);

                $landmarkMatch = false;
                if ($reportLandmarkLower && filled($candidate->landmark)) {
                    $candLandmarkLower = strtolower(trim($candidate->landmark));
                    if ($candLandmarkLower === $reportLandmarkLower || str_contains($candLandmarkLower, $reportLandmarkLower) || str_contains($reportLandmarkLower, $candLandmarkLower)) {
                        $landmarkMatch = true;
                    }
                }

                // Weighted score: 50% text, 30% distance proximity, 20% landmark
                $distScore = ($distanceMeters !== null) ? max(0.0, 1.0 - ($distanceMeters / self::MAX_DISTANCE_METERS)) : 0.7;
                $textScore = min(1.0, max(0.0, $similarityPercent / 100));
                $landScore = $landmarkMatch ? 1.0 : 0.0;

                $compositeScore = round(($textScore * 0.5) + ($distScore * 0.3) + ($landScore * 0.2), 3);

                // Allow match if text similarity is decent or landmark matches nearby
                if ($similarityPercent < self::MIN_SIMILARITY_PERCENT && ! $landmarkMatch) {
                    return null;
                }

                return [
                    'candidate' => $candidate,
                    'distance_meters' => $distanceMeters ? round($distanceMeters, 1) : null,
                    'similarity_score' => $compositeScore,
                    'matched_signals' => [
                        'distance_meters' => $distanceMeters ? round($distanceMeters, 1) : null,
                        'same_category' => true,
                        'category_name' => $candidate->category?->name ?? 'Same Category',
                        'landmark_match' => $landmarkMatch,
                        'days_apart' => $report->created_at ? abs($candidate->created_at->diffInDays($report->created_at)) : 0,
                    ],
                ];
            })
            ->filter()
            ->sortByDesc('similarity_score')
            ->take(5) // Limit to top 5 candidates only
            ->values();
    }

    /**
     * Persist candidate duplicate suggestions without resetting existing staff decisions.
     * Queues AI semantic scoring for the top candidates.
     *
     * @return Collection<int, ReportLink>
     */
    public function recordSuggestions(Report $report): Collection
    {
        $matches = $this->findMatches($report);
        if ($matches->isEmpty()) {
            return collect();
        }

        $now = now();
        $candidateIds = [];

        $savedLinks = $matches->map(function (array $match) use ($report, $now, &$candidateIds): ReportLink {
            /** @var Report $candidate */
            $candidate = $match['candidate'];
            $candidateIds[] = $candidate->id;
            $score = $match['similarity_score'];

            /** @var ReportLink|null $existing */
            $existing = ReportLink::query()
                ->where('concern_id', $report->id)
                ->where('primary_concern_id', $candidate->id)
                ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                ->first();

            if ($existing !== null) {
                if ($existing->status === ReportLink::STATUS_SUGGESTED && (float) $existing->score !== (float) $score) {
                    $existing->update([
                        'score' => $score,
                        'matched_signals' => $match['matched_signals'],
                    ]);
                }

                return $existing;
            }

            return ReportLink::create([
                'concern_id' => $report->id,
                'primary_concern_id' => $candidate->id,
                'relationship_type' => ReportLink::TYPE_DUPLICATE,
                'status' => ReportLink::STATUS_SUGGESTED,
                'source' => ReportLink::SOURCE_RULES,
                'score' => $score,
                'matched_signals' => $match['matched_signals'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        })->values();

        // Dispatch queued AI semantic scoring on top candidates (descriptions only, max 5)
        if (! empty($candidateIds)) {
            ScoreDuplicateCandidatesJob::dispatch($report->id, array_slice($candidateIds, 0, 5));
        }

        return $savedLinks;
    }

    /**
     * Alias for recordSuggestions.
     *
     * @return Collection<int, ReportLink>
     */
    public function findAndStoreDuplicateSuggestions(Report $report): Collection
    {
        return $this->recordSuggestions($report);
    }

    protected function haversineDistance(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return PHP_FLOAT_MAX;
        }

        $earthRadius = 6371; // km
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) * sin($latDelta / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($lngDelta / 2) * sin($lngDelta / 2);

        return 2 * $earthRadius * atan2(sqrt($a), sqrt(1 - $a)) * 1000;
    }
}
