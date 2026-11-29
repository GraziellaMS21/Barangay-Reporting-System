<?php

namespace App\Services;

use App\Models\Report;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function reportQuery(array $filters = []): Builder
    {
        $query = Report::query();

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('reports.created_at', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('reports.created_at', '<=', $filters['date_to']);
        }

        if (filled($filters['status'] ?? null) && $filters['status'] !== 'all') {
            $query->where('reports.status', $filters['status']);
        }

        if (filled($filters['current_category_id'] ?? null)) {
            if ($filters['current_category_id'] === 'unclassified') {
                $query->whereNull('reports.category_id');
            } else {
                $query->where('reports.category_id', $filters['current_category_id']);
            }
        }

        if (filled($filters['purok_id'] ?? null)) {
            if ($filters['purok_id'] === 'unassigned') {
                $query->whereNull('reports.purok_id');
            } else {
                $query->where('reports.purok_id', $filters['purok_id']);
            }
        }

        if (filled($filters['office_id'] ?? null)) {
            if ($filters['office_id'] === 'unassigned') {
                $query->whereNull('reports.office_id');
            } else {
                $query->where('reports.office_id', $filters['office_id']);
            }
        }

        if (filled($filters['assigned_to'] ?? null)) {
            if ($filters['assigned_to'] === 'unassigned') {
                $query->whereNull('reports.assigned_to');
            } else {
                $query->where('reports.assigned_to', $filters['assigned_to']);
            }
        }

        if (($filters['emergency'] ?? 'all') === '1') {
            $query->where(fn (Builder $emergencyQuery): Builder => $emergencyQuery
                ->where('reports.is_emergency', true)
                ->orWhere('reports.status', 'emergency_flagged'));
        } elseif (($filters['emergency'] ?? 'all') === '0') {
            $query->where('reports.is_emergency', false)
                ->where('reports.status', '!=', 'emergency_flagged');
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function averageResolutionHours(array $filters = []): ?float
    {
        $driver = DB::connection()->getDriverName();
        $averageExpression = match ($driver) {
            'sqlite' => 'AVG(CASE WHEN created_at <= resolved_at THEN (julianday(resolved_at) - julianday(created_at)) * 24 END)',
            'mysql', 'mariadb' => 'AVG(CASE WHEN created_at <= resolved_at THEN TIMESTAMPDIFF(SECOND, created_at, resolved_at) / 3600 END)',
            default => throw new \LogicException("Unsupported database driver [{$driver}] for dashboard resolution aggregation."),
        };

        $averageHours = $this->reportQuery($filters)
            ->where('status', 'resolved')
            ->whereNotNull('resolved_at')
            ->selectRaw($averageExpression.' as average_hours')
            ->first()
            ?->average_hours;

        return $averageHours === null ? null : round((float) $averageHours, 1);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array{labels: list<string>, counts: list<int>, drilldowns: list<array<string, string>>, unit?: string}>
     */
    public function chartData(array $filters = []): array
    {
        $categoryRows = $this->reportQuery($filters)
            ->leftJoin('categories', 'reports.category_id', '=', 'categories.id')
            ->where('reports.status', '!=', 'emergency_flagged')
            ->where('reports.is_emergency', false)
            ->selectRaw("categories.id as filter_value, COALESCE(categories.name, 'Unclassified') as label, COUNT(reports.id) as total")
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('label')
            ->get();

        $statusCounts = $this->reportQuery($filters)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $purokRows = $this->reportQuery($filters)
            ->leftJoin('puroks', 'reports.purok_id', '=', 'puroks.id')
            ->selectRaw("puroks.id as filter_value, COALESCE(puroks.name, 'Unassigned') as label, COUNT(reports.id) as total")
            ->groupBy('puroks.id', 'puroks.name')
            ->orderByDesc('total')
            ->orderBy('label')
            ->limit(8)
            ->get();
        $urgencyCounts = $this->reportQuery($filters)
            ->where('reports.status', '!=', 'emergency_flagged')
            ->where('reports.is_emergency', false)
            ->whereIn('reports.urgency', ['Low', 'Medium', 'High', 'Critical'])
            ->select('urgency')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('urgency')
            ->pluck('total', 'urgency');
        $trend = $this->trendData($filters);

        return [
            'category' => [
                'labels' => $categoryRows->pluck('label')->all(),
                'counts' => $categoryRows->map(fn (object $row): int => (int) $row->total)->all(),
                'drilldowns' => $categoryRows->map(fn (object $row): array => [
                    'current_category_id' => $row->filter_value === null ? 'unclassified' : (string) $row->filter_value,
                    'non_emergency' => '1',
                ])->all(),
            ],
            'status' => [
                'labels' => array_values(Report::STATUSES),
                'counts' => array_map(
                    fn (string $status): int => (int) $statusCounts->get($status, 0),
                    array_keys(Report::STATUSES)
                ),
                'drilldowns' => array_map(
                    fn (string $status): array => $status === 'emergency_flagged'
                        ? ['status_exact' => $status]
                        : ['status' => $status],
                    array_keys(Report::STATUSES)
                ),
            ],
            'trend' => $trend,
            'purok' => [
                'labels' => $purokRows->pluck('label')->all(),
                'counts' => $purokRows->map(fn (object $row): int => (int) $row->total)->all(),
                'drilldowns' => $purokRows->map(fn (object $row): array => [
                    'purok_id' => $row->filter_value === null ? 'unassigned' : (string) $row->filter_value,
                ])->all(),
            ],
            'urgency' => [
                'labels' => ['Low', 'Medium', 'High', 'Critical'],
                'counts' => array_map(
                    fn (string $urgency): int => (int) $urgencyCounts->get($urgency, 0),
                    ['Low', 'Medium', 'High', 'Critical']
                ),
                'drilldowns' => array_map(
                    fn (string $urgency): array => ['urgency' => $urgency, 'non_emergency' => '1'],
                    ['Low', 'Medium', 'High', 'Critical']
                ),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, counts: list<int>, drilldowns: list<array<string, string>>, unit: string}
     */
    private function trendData(array $filters): array
    {
        $rangeEnd = filled($filters['date_to'] ?? null)
            ? CarbonImmutable::parse($filters['date_to'])
            : CarbonImmutable::now();
        $rangeStart = filled($filters['date_from'] ?? null)
            ? CarbonImmutable::parse($filters['date_from'])
            : $rangeEnd->startOfWeek()->subWeeks(7);

        if ($rangeStart->gt($rangeEnd)) {
            return ['labels' => [], 'counts' => [], 'drilldowns' => [], 'unit' => 'week'];
        }

        $unit = $rangeStart->diffInDays($rangeEnd) > 180 ? 'month' : 'week';
        $firstBucket = $unit === 'month' ? $rangeStart->startOfMonth() : $rangeStart->startOfWeek();
        $lastBucket = $unit === 'month' ? $rangeEnd->startOfMonth() : $rangeEnd->startOfWeek();
        $bucketStarts = [];

        for ($bucket = $firstBucket; $bucket->lte($lastBucket); $bucket = $unit === 'month' ? $bucket->addMonth() : $bucket->addWeek()) {
            $bucketStarts[] = $bucket;
        }

        $trendFilters = $filters;
        $trendFilters['date_from'] = $rangeStart->format('Y-m-d');
        $trendFilters['date_to'] = $rangeEnd->format('Y-m-d');
        $dailyCounts = $this->reportQuery($trendFilters)
            ->selectRaw('DATE(reports.created_at) as report_date, COUNT(*) as total')
            ->groupByRaw('DATE(reports.created_at)')
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->report_date => (int) $row->total]);
        $countsByBucket = [];

        foreach ($dailyCounts as $date => $count) {
            $day = CarbonImmutable::parse($date);
            $bucketKey = $unit === 'month' ? $day->format('Y-m') : $day->startOfWeek()->format('Y-m-d');
            $countsByBucket[$bucketKey] = ($countsByBucket[$bucketKey] ?? 0) + $count;
        }

        return [
            'labels' => array_map(
                fn (CarbonImmutable $bucket): string => $bucket->format($unit === 'month' ? 'M Y' : 'M d'),
                $bucketStarts
            ),
            'counts' => array_map(
                fn (CarbonImmutable $bucket): int => $countsByBucket[$unit === 'month' ? $bucket->format('Y-m') : $bucket->format('Y-m-d')] ?? 0,
                $bucketStarts
            ),
            'drilldowns' => array_map(function (CarbonImmutable $bucket) use ($rangeStart, $rangeEnd, $unit): array {
                $bucketEnd = $unit === 'month' ? $bucket->endOfMonth() : $bucket->endOfWeek();
                $dateFrom = $bucket->lt($rangeStart) ? $rangeStart : $bucket;
                $dateTo = $bucketEnd->gt($rangeEnd) ? $rangeEnd : $bucketEnd;

                return [
                    'date_from' => $dateFrom->format('Y-m-d'),
                    'date_to' => $dateTo->format('Y-m-d'),
                ];
            }, $bucketStarts),
            'unit' => $unit,
        ];
    }
}
