<?php

namespace App\Services\Reporting;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\FiscalYearContext;
use App\Support\CaseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public function __construct(
        protected FiscalYearContext $fiscalYearContext,
    ) {}

    /**
     * Build aggregated dataset for the 6 visual analytics views.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, User $user): array
    {
        $fiscalYear = null;
        if (! empty($filters['fiscal_year_id'])) {
            $fiscalYear = FiscalYear::find($filters['fiscal_year_id']);
        }
        if (! $fiscalYear) {
            $fiscalYear = $this->fiscalYearContext->viewing() ?? FiscalYear::first();
        }

        $appliedFilters = [];
        if ($fiscalYear) {
            $appliedFilters['Fiscal Year'] = $fiscalYear->label;
        }

        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        if ($dateFrom) {
            $appliedFilters['From'] = $dateFrom;
        }
        if ($dateTo) {
            $appliedFilters['To'] = $dateTo;
        }

        $categoryId = $filters['category_id'] ?? null;
        if ($categoryId) {
            if ($categoryId === 'unclassified') {
                $appliedFilters['Category'] = 'Unclassified';
            } else {
                $cat = Category::find($categoryId);
                if ($cat) {
                    $appliedFilters['Category'] = $cat->name;
                }
            }
        }

        $purokId = $filters['purok_id'] ?? null;
        if ($purokId) {
            if ($purokId === 'unassigned') {
                $appliedFilters['Purok'] = 'Unknown / Unassigned';
            } else {
                $p = Purok::find($purokId);
                if ($p) {
                    $appliedFilters['Purok'] = $p->name;
                }
            }
        }

        $status = $filters['status'] ?? null;
        if ($status && $status !== 'all') {
            $appliedFilters['Status'] = Report::STATUSES[$status] ?? $status;
        }

        $canViewCases = $user->hasPermission('cases.view');
        $canManageReferrals = $user->hasPermission('referrals.manage');

        // 1. Volume over time
        $volumeOverTime = $this->buildVolumeOverTime($fiscalYear, $filters, $user, $canViewCases);

        // 2. By Category and Status
        $categoryAndStatus = $this->buildCategoryAndStatus($fiscalYear, $filters);

        // 3. By Purok (including Unknown / Unassigned)
        $purokBreakdown = $this->buildPurokBreakdown($fiscalYear, $filters, $user, $canViewCases);

        // 4. Resolution performance
        $resolutionPerformance = $this->buildResolutionPerformance($fiscalYear, $filters, $user, $canViewCases);

        // 5. Referral follow-up
        $referralFollowUp = $this->buildReferralFollowUp($fiscalYear, $filters, $canManageReferrals);

        // 6. Personnel workload
        $personnelWorkload = $this->buildPersonnelWorkload($fiscalYear, $filters, $user, $canViewCases);

        return [
            'fiscal_year' => $fiscalYear,
            'filters' => $filters,
            'applied_filters' => $appliedFilters,
            'volume_over_time' => $volumeOverTime,
            'category_and_status' => $categoryAndStatus,
            'purok_breakdown' => $purokBreakdown,
            'resolution_performance' => $resolutionPerformance,
            'referral_follow_up' => $referralFollowUp,
            'personnel_workload' => $personnelWorkload,
            'can_view_cases' => $canViewCases,
            'can_manage_referrals' => $canManageReferrals,
            'generated_at' => now(),
        ];
    }

    /**
     * 1. Volume Over Time: Concerns, Blotters, Complaints, Cases.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildVolumeOverTime(?FiscalYear $fiscalYear, array $filters, User $user, bool $canViewCases): array
    {
        $rangeEnd = filled($filters['date_to'] ?? null)
            ? CarbonImmutable::parse($filters['date_to'])
            : ($fiscalYear?->ends_on ? CarbonImmutable::parse($fiscalYear->ends_on) : CarbonImmutable::now());

        $rangeStart = filled($filters['date_from'] ?? null)
            ? CarbonImmutable::parse($filters['date_from'])
            : ($fiscalYear?->starts_on ? CarbonImmutable::parse($fiscalYear->starts_on) : $rangeEnd->subMonths(6)->startOfMonth());

        if ($rangeStart->gt($rangeEnd)) {
            $rangeStart = $rangeEnd->subMonths(1)->startOfMonth();
        }

        $unit = $rangeStart->diffInDays($rangeEnd) > 180 ? 'month' : 'week';
        $firstBucket = $unit === 'month' ? $rangeStart->startOfMonth() : $rangeStart->startOfWeek();
        $lastBucket = $unit === 'month' ? $rangeEnd->startOfMonth() : $rangeEnd->startOfWeek();

        $bucketStarts = [];
        for ($b = $firstBucket; $b->lte($lastBucket); $b = $unit === 'month' ? $b->addMonth() : $b->addWeek()) {
            $bucketStarts[] = $b;
        }

        // Queries
        $reportQ = Report::query();
        if ($fiscalYear) {
            $reportQ->forFiscalYear($fiscalYear);
        }
        $this->applyConcernFilters($reportQ, $filters);
        $reportQ->whereDate('created_at', '>=', $rangeStart->format('Y-m-d'))
            ->whereDate('created_at', '<=', $rangeEnd->format('Y-m-d'));

        $reportCounts = $reportQ->selectRaw('DATE(created_at) as r_date, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'r_date');

        $blotterCounts = collect();
        $complaintCounts = collect();
        $caseCounts = collect();

        if ($canViewCases) {
            $blotterQ = Blotter::query();
            if ($fiscalYear) {
                $blotterQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['purok_id'])) {
                if ($filters['purok_id'] === 'unassigned') {
                    $blotterQ->whereNull('purok_id');
                } else {
                    $blotterQ->where('purok_id', $filters['purok_id']);
                }
            }
            $blotterCounts = $blotterQ->whereDate('reported_at', '>=', $rangeStart->format('Y-m-d'))
                ->whereDate('reported_at', '<=', $rangeEnd->format('Y-m-d'))
                ->selectRaw('DATE(reported_at) as r_date, COUNT(*) as total')
                ->groupByRaw('DATE(reported_at)')
                ->pluck('total', 'r_date');

            $complaintQ = ComplaintIntake::query();
            if (! empty($filters['purok_id'])) {
                if ($filters['purok_id'] === 'unassigned') {
                    $complaintQ->whereNull('purok_id');
                } else {
                    $complaintQ->where('purok_id', $filters['purok_id']);
                }
            }
            $complaintCounts = $complaintQ->whereDate('created_at', '>=', $rangeStart->format('Y-m-d'))
                ->whereDate('created_at', '<=', $rangeEnd->format('Y-m-d'))
                ->selectRaw('DATE(created_at) as r_date, COUNT(*) as total')
                ->groupByRaw('DATE(created_at)')
                ->pluck('total', 'r_date');

            $caseQ = BarangayCase::query()->visibleTo($user);
            if ($fiscalYear) {
                $caseQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['purok_id'])) {
                if ($filters['purok_id'] === 'unassigned') {
                    $caseQ->whereNull('purok_id');
                } else {
                    $caseQ->where('purok_id', $filters['purok_id']);
                }
            }
            $caseCounts = $caseQ->whereDate('filed_on', '>=', $rangeStart->format('Y-m-d'))
                ->whereDate('filed_on', '<=', $rangeEnd->format('Y-m-d'))
                ->selectRaw('DATE(filed_on) as r_date, COUNT(*) as total')
                ->groupByRaw('DATE(filed_on)')
                ->pluck('total', 'r_date');
        }

        $labels = [];
        $concernData = [];
        $blotterData = [];
        $complaintData = [];
        $caseData = [];

        foreach ($bucketStarts as $bucket) {
            $bucketKey = $unit === 'month' ? $bucket->format('Y-m') : $bucket->startOfWeek()->format('Y-m-d');
            $bucketEnd = $unit === 'month' ? $bucket->endOfMonth() : $bucket->endOfWeek();
            $labels[] = $bucket->format($unit === 'month' ? 'M Y' : 'M d');

            // Aggregate daily counts falling into bucket
            $cCount = 0;
            $bCount = 0;
            $cpCount = 0;
            $csCount = 0;

            for ($d = $bucket; $d->lte($bucketEnd) && $d->lte($rangeEnd); $d = $d->addDay()) {
                $ds = $d->format('Y-m-d');
                $cCount += $reportCounts->get($ds, 0);
                $bCount += $blotterCounts->get($ds, 0);
                $cpCount += $complaintCounts->get($ds, 0);
                $csCount += $caseCounts->get($ds, 0);
            }

            $concernData[] = $cCount;
            $blotterData[] = $bCount;
            $complaintData[] = $cpCount;
            $caseData[] = $csCount;
        }

        return [
            'labels' => $labels,
            'unit' => $unit,
            'concerns' => $concernData,
            'blotters' => $blotterData,
            'complaints' => $complaintData,
            'cases' => $caseData,
            'totals' => [
                'concerns' => array_sum($concernData),
                'blotters' => array_sum($blotterData),
                'complaints' => array_sum($complaintData),
                'cases' => array_sum($caseData),
            ],
        ];
    }

    /**
     * 2. By Category and Status.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildCategoryAndStatus(?FiscalYear $fiscalYear, array $filters): array
    {
        $query = Report::query();
        if ($fiscalYear) {
            $query->forFiscalYear($fiscalYear);
        }
        $this->applyConcernFilters($query, $filters);

        $reports = $query->get(['id', 'category_id', 'status']);
        $categories = Category::query()->orderBy('name')->get(['id', 'name']);

        $categoryRows = [];
        $totalOpen = 0;
        $totalResolved = 0;
        $totalClosed = 0;
        $grandTotal = 0;

        foreach ($categories as $cat) {
            $catReports = $reports->where('category_id', $cat->id);
            $total = $catReports->count();
            $resolved = $catReports->where('status', 'resolved')->count();
            $closed = $catReports->whereIn('status', Report::CLOSED_STATUSES)->count();
            $open = $total - $closed;

            $categoryRows[] = [
                'id' => $cat->id,
                'name' => $cat->name,
                'total' => $total,
                'open' => $open,
                'resolved' => $resolved,
                'closed' => $closed,
            ];

            $totalOpen += $open;
            $totalResolved += $resolved;
            $totalClosed += $closed;
            $grandTotal += $total;
        }

        // Unclassified
        $unclassReports = $reports->whereNull('category_id');
        $unclassTotal = $unclassReports->count();
        $unclassResolved = $unclassReports->where('status', 'resolved')->count();
        $unclassClosed = $unclassReports->whereIn('status', Report::CLOSED_STATUSES)->count();
        $unclassOpen = $unclassTotal - $unclassClosed;

        $categoryRows[] = [
            'id' => 'unclassified',
            'name' => 'Unclassified Concerns',
            'total' => $unclassTotal,
            'open' => $unclassOpen,
            'resolved' => $unclassResolved,
            'closed' => $unclassClosed,
        ];

        $totalOpen += $unclassOpen;
        $totalResolved += $unclassResolved;
        $totalClosed += $unclassClosed;
        $grandTotal += $unclassTotal;

        // Status breakdown
        $statusCounts = [];
        foreach (Report::STATUSES as $statusKey => $statusLabel) {
            $statusCounts[$statusKey] = [
                'key' => $statusKey,
                'label' => $statusLabel,
                'count' => $reports->where('status', $statusKey)->count(),
            ];
        }

        return [
            'categories' => $categoryRows,
            'statuses' => $statusCounts,
            'totals' => [
                'total' => $grandTotal,
                'open' => $totalOpen,
                'resolved' => $totalResolved,
                'closed' => $totalClosed,
            ],
            'chart' => [
                'labels' => array_column($categoryRows, 'name'),
                'counts' => array_column($categoryRows, 'total'),
            ],
        ];
    }

    /**
     * 3. By Purok (concerns, blotters, complaints, cases, unknown location shown explicitly).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildPurokBreakdown(?FiscalYear $fiscalYear, array $filters, User $user, bool $canViewCases): array
    {
        $puroks = Purok::query()->orderBy('name')->get(['id', 'name']);

        // Concerns query
        $reportQ = Report::query();
        if ($fiscalYear) {
            $reportQ->forFiscalYear($fiscalYear);
        }
        $this->applyConcernFilters($reportQ, $filters);
        $reportCounts = $reportQ->select('purok_id', DB::raw('COUNT(*) as total'))
            ->groupBy('purok_id')
            ->get();

        $blotterCounts = collect();
        $complaintCounts = collect();
        $caseCounts = collect();

        if ($canViewCases) {
            $blotterQ = Blotter::query();
            if ($fiscalYear) {
                $blotterQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['date_from'])) {
                $blotterQ->whereDate('reported_at', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $blotterQ->whereDate('reported_at', '<=', $filters['date_to']);
            }
            $blotterCounts = $blotterQ->select('purok_id', DB::raw('COUNT(*) as total'))
                ->groupBy('purok_id')
                ->get();

            $complaintQ = ComplaintIntake::query();
            if (! empty($filters['date_from'])) {
                $complaintQ->whereDate('created_at', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $complaintQ->whereDate('created_at', '<=', $filters['date_to']);
            }
            $complaintCounts = $complaintQ->select('purok_id', DB::raw('COUNT(*) as total'))
                ->groupBy('purok_id')
                ->get();

            $caseQ = BarangayCase::query()->visibleTo($user);
            if ($fiscalYear) {
                $caseQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['date_from'])) {
                $caseQ->whereDate('filed_on', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $caseQ->whereDate('filed_on', '<=', $filters['date_to']);
            }
            $caseCounts = $caseQ->select('purok_id', DB::raw('COUNT(*) as total'))
                ->groupBy('purok_id')
                ->get();
        }

        $rows = [];
        $totalConcerns = 0;
        $totalBlotters = 0;
        $totalComplaints = 0;
        $totalCases = 0;

        foreach ($puroks as $purok) {
            $c = (int) ($reportCounts->firstWhere('purok_id', $purok->id)?->total ?? 0);
            $b = (int) ($blotterCounts->firstWhere('purok_id', $purok->id)?->total ?? 0);
            $cp = (int) ($complaintCounts->firstWhere('purok_id', $purok->id)?->total ?? 0);
            $cs = (int) ($caseCounts->firstWhere('purok_id', $purok->id)?->total ?? 0);
            $t = $c + $b + $cp + $cs;

            $rows[] = [
                'id' => $purok->id,
                'name' => $purok->name,
                'concerns' => $c,
                'blotters' => $b,
                'complaints' => $cp,
                'cases' => $cs,
                'total' => $t,
            ];

            $totalConcerns += $c;
            $totalBlotters += $b;
            $totalComplaints += $cp;
            $totalCases += $cs;
        }

        // Unknown / Unassigned location row
        $unknownC = (int) ($reportCounts->firstWhere('purok_id', null)?->total ?? 0);
        $unknownB = (int) ($blotterCounts->firstWhere('purok_id', null)?->total ?? 0);
        $unknownCp = (int) ($complaintCounts->firstWhere('purok_id', null)?->total ?? 0);
        $unknownCs = (int) ($caseCounts->firstWhere('purok_id', null)?->total ?? 0);
        $unknownTotal = $unknownC + $unknownB + $unknownCp + $unknownCs;

        $rows[] = [
            'id' => 'unassigned',
            'name' => 'Unknown / Unverified Location',
            'concerns' => $unknownC,
            'blotters' => $unknownB,
            'complaints' => $unknownCp,
            'cases' => $unknownCs,
            'total' => $unknownTotal,
        ];

        $totalConcerns += $unknownC;
        $totalBlotters += $unknownB;
        $totalComplaints += $unknownCp;
        $totalCases += $unknownCs;

        return [
            'rows' => $rows,
            'totals' => [
                'concerns' => $totalConcerns,
                'blotters' => $totalBlotters,
                'complaints' => $totalComplaints,
                'cases' => $totalCases,
                'grand_total' => $totalConcerns + $totalBlotters + $totalComplaints + $totalCases,
            ],
            'chart' => [
                'labels' => array_column($rows, 'name'),
                'counts' => array_column($rows, 'total'),
            ],
        ];
    }

    /**
     * 4. Resolution Performance.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildResolutionPerformance(?FiscalYear $fiscalYear, array $filters, User $user, bool $canViewCases): array
    {
        $reportQ = Report::query();
        if ($fiscalYear) {
            $reportQ->forFiscalYear($fiscalYear);
        }
        $this->applyConcernFilters($reportQ, $filters);

        $totalConcerns = (clone $reportQ)->count();
        $openConcerns = (clone $reportQ)->whereNotIn('status', Report::CLOSED_STATUSES)->count();
        $resolvedConcerns = (clone $reportQ)->where('status', 'resolved')->count();
        $closedConcerns = (clone $reportQ)->whereIn('status', Report::CLOSED_STATUSES)->count();

        // Calculate average resolution hours
        $resolvedWithTimes = (clone $reportQ)
            ->where('status', 'resolved')
            ->whereNotNull('resolved_at')
            ->get(['created_at', 'resolved_at']);

        $avgResolutionHours = null;
        if ($resolvedWithTimes->isNotEmpty()) {
            $totalHours = $resolvedWithTimes->sum(function (Report $r): float {
                $start = Carbon::parse($r->created_at);
                $end = Carbon::parse($r->resolved_at);

                return max(0, $start->diffInMinutes($end) / 60);
            });
            $avgResolutionHours = round($totalHours / $resolvedWithTimes->count(), 1);
        }

        $resolutionRate = $totalConcerns > 0
            ? round(($closedConcerns / $totalConcerns) * 100, 1)
            : 0.0;

        // Case settlement performance
        $avgDaysToSettle = null;
        $settledCasesCount = 0;
        $openCasesCount = 0;

        if ($canViewCases) {
            $caseQ = BarangayCase::query()->visibleTo($user);
            if ($fiscalYear) {
                $caseQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['date_from'])) {
                $caseQ->whereDate('filed_on', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $caseQ->whereDate('filed_on', '<=', $filters['date_to']);
            }

            $openCasesCount = (clone $caseQ)->whereIn('status', [CaseStatus::FILED, CaseStatus::IN_MEDIATION, CaseStatus::IN_CONCILIATION])->count();
            $settledCases = (clone $caseQ)->where('status', CaseStatus::SETTLED)
                ->whereNotNull('filed_on')
                ->whereNotNull('settled_on')
                ->get(['filed_on', 'settled_on']);

            $settledCasesCount = $settledCases->count();
            if ($settledCases->isNotEmpty()) {
                $avgDaysToSettle = round($settledCases->avg(fn ($c) => abs(Carbon::parse($c->filed_on)->diffInDays(Carbon::parse($c->settled_on)))), 1);
            }
        }

        return [
            'total_concerns' => $totalConcerns,
            'open_concerns' => $openConcerns,
            'resolved_concerns' => $resolvedConcerns,
            'closed_concerns' => $closedConcerns,
            'avg_resolution_hours' => $avgResolutionHours,
            'avg_resolution_days' => $avgResolutionHours !== null ? round($avgResolutionHours / 24, 1) : null,
            'resolution_rate' => $resolutionRate,
            'open_cases' => $openCasesCount,
            'settled_cases' => $settledCasesCount,
            'avg_days_to_settle' => $avgDaysToSettle,
        ];
    }

    /**
     * 5. Referral Follow-up.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildReferralFollowUp(?FiscalYear $fiscalYear, array $filters, bool $canManageReferrals): array
    {
        if (! $canManageReferrals) {
            return [
                'total' => 0,
                'overdue' => 0,
                'statuses' => [],
                'top_offices' => [],
            ];
        }

        $referralQ = Referral::query();
        if ($fiscalYear) {
            $referralQ->whereDate('created_at', '>=', $fiscalYear->starts_on)
                ->whereDate('created_at', '<=', $fiscalYear->ends_on);
        }
        if (! empty($filters['date_from'])) {
            $referralQ->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $referralQ->whereDate('created_at', '<=', $filters['date_to']);
        }

        $referrals = $referralQ->with('office:id,name,type')->get();
        $total = $referrals->count();

        $now = now();
        $overdueCount = $referrals->filter(fn (Referral $r) => $r->isOverdue())->count();

        $statusBreakdown = [];
        foreach (Referral::STATUSES as $statusKey => $statusLabel) {
            $statusBreakdown[$statusKey] = [
                'key' => $statusKey,
                'label' => $statusLabel,
                'count' => $referrals->where('status', $statusKey)->count(),
            ];
        }

        $officeGroups = $referrals->groupBy('office_id')
            ->map(fn (Collection $group): array => [
                'name' => $group->first()->office?->name ?? 'Unassigned Office',
                'type' => $group->first()->office?->type ?? 'Other',
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->take(5)
            ->values()
            ->all();

        return [
            'total' => $total,
            'overdue' => $overdueCount,
            'statuses' => $statusBreakdown,
            'top_offices' => $officeGroups,
        ];
    }

    /**
     * 6. Personnel Workload.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function buildPersonnelWorkload(?FiscalYear $fiscalYear, array $filters, User $user, bool $canViewCases): array
    {
        $staffMembers = User::query()
            ->whereIn('role', ['admin', 'staff'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $reportQ = Report::query();
        if ($fiscalYear) {
            $reportQ->forFiscalYear($fiscalYear);
        }
        $this->applyConcernFilters($reportQ, $filters);
        $allReports = $reportQ->get(['id', 'assigned_to', 'status']);

        $allCases = collect();
        if ($canViewCases) {
            $caseQ = BarangayCase::query()->visibleTo($user);
            if ($fiscalYear) {
                $caseQ->forFiscalYear($fiscalYear);
            }
            if (! empty($filters['date_from'])) {
                $caseQ->whereDate('filed_on', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $caseQ->whereDate('filed_on', '<=', $filters['date_to']);
            }
            $allCases = $caseQ->get(['id', 'encoded_by', 'status']);
        }

        $staffRows = [];
        foreach ($staffMembers as $staff) {
            $assigned = $allReports->where('assigned_to', $staff->id);
            $open = $assigned->whereNotIn('status', Report::CLOSED_STATUSES)->count();
            $resolved = $assigned->where('status', 'resolved')->count();
            $cases = $allCases->where('encoded_by', $staff->id)->count();

            $staffRows[] = [
                'id' => $staff->id,
                'name' => $staff->name,
                'role' => ucfirst($staff->role),
                'open_concerns' => $open,
                'resolved_concerns' => $resolved,
                'cases_handled' => $cases,
                'total_active' => $open + $cases,
            ];
        }

        // Unassigned queue
        $unassignedOpen = $allReports->whereNull('assigned_to')->whereNotIn('status', Report::CLOSED_STATUSES)->count();

        return [
            'staff' => $staffRows,
            'unassigned_open' => $unassignedOpen,
            'total_staff' => count($staffRows),
        ];
    }

    /**
     * Apply generic concern filters.
     */
    protected function applyConcernFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['category_id'])) {
            if ($filters['category_id'] === 'unclassified') {
                $query->whereNull('category_id');
            } else {
                $query->where('category_id', $filters['category_id']);
            }
        }
        if (! empty($filters['purok_id'])) {
            if ($filters['purok_id'] === 'unassigned') {
                $query->whereNull('purok_id');
            } else {
                $query->where('purok_id', $filters['purok_id']);
            }
        }
    }

    /**
     * Generate CSV export content with formula injection prevention.
     *
     * @param  array<string, mixed>  $data
     */
    public function exportCsv(array $data): string
    {
        $escape = function (mixed $val): string {
            $val = (string) $val;
            if (in_array(substr($val, 0, 1), ['=', '+', '-', '@'], true)) {
                $val = "'".$val;
            }

            return '"'.str_replace('"', '""', $val).'"';
        };

        $lines = [];
        $lines[] = implode(',', array_map($escape, ['REPORTS & ANALYTICS — VISUAL ANALYTICS EXPORT']));
        $lines[] = implode(',', array_map($escape, ['Generated at', $data['generated_at']->format('Y-m-d H:i:s T')]));
        $lines[] = implode(',', array_map($escape, ['Notice', 'ADVISORY: Exploratory visual analytics for decision support. For statutory submissions, use Reports Center.']));
        $lines[] = '';

        // Applied filters
        $lines[] = implode(',', array_map($escape, ['APPLIED FILTERS']));
        foreach ($data['applied_filters'] as $label => $val) {
            $lines[] = implode(',', array_map($escape, [$label, $val]));
        }
        if (empty($data['applied_filters'])) {
            $lines[] = implode(',', array_map($escape, ['None']));
        }
        $lines[] = '';

        // 1. Volume Over Time
        $lines[] = implode(',', array_map($escape, ['1. VOLUME OVER TIME']));
        $lines[] = implode(',', array_map($escape, ['Period', 'Concerns', 'Blotters', 'Complaints', 'Cases']));
        $vot = $data['volume_over_time'];
        foreach ($vot['labels'] as $idx => $label) {
            $lines[] = implode(',', array_map($escape, [
                $label,
                $vot['concerns'][$idx] ?? 0,
                $vot['blotters'][$idx] ?? 0,
                $vot['complaints'][$idx] ?? 0,
                $vot['cases'][$idx] ?? 0,
            ]));
        }
        $lines[] = implode(',', array_map($escape, [
            'TOTAL',
            $vot['totals']['concerns'],
            $vot['totals']['blotters'],
            $vot['totals']['complaints'],
            $vot['totals']['cases'],
        ]));
        $lines[] = '';

        // 2. By Category and Status
        $lines[] = implode(',', array_map($escape, ['2. CONCERNS BY CATEGORY AND STATUS']));
        $lines[] = implode(',', array_map($escape, ['Category', 'Open', 'Resolved', 'Closed', 'Total']));
        foreach ($data['category_and_status']['categories'] as $cat) {
            $lines[] = implode(',', array_map($escape, [
                $cat['name'],
                $cat['open'],
                $cat['resolved'],
                $cat['closed'],
                $cat['total'],
            ]));
        }
        $catTotals = $data['category_and_status']['totals'];
        $lines[] = implode(',', array_map($escape, [
            'TOTAL',
            $catTotals['open'],
            $catTotals['resolved'],
            $catTotals['closed'],
            $catTotals['total'],
        ]));
        $lines[] = '';

        // 3. By Purok
        $lines[] = implode(',', array_map($escape, ['3. CONCERNS AND FORMAL RECORDS BY PUROK']));
        $lines[] = implode(',', array_map($escape, ['Purok', 'Concerns', 'Blotters', 'Complaints', 'Cases', 'Total Records']));
        foreach ($data['purok_breakdown']['rows'] as $purokRow) {
            $lines[] = implode(',', array_map($escape, [
                $purokRow['name'],
                $purokRow['concerns'],
                $purokRow['blotters'],
                $purokRow['complaints'],
                $purokRow['cases'],
                $purokRow['total'],
            ]));
        }
        $purokTotals = $data['purok_breakdown']['totals'];
        $lines[] = implode(',', array_map($escape, [
            'TOTAL',
            $purokTotals['concerns'],
            $purokTotals['blotters'],
            $purokTotals['complaints'],
            $purokTotals['cases'],
            $purokTotals['grand_total'],
        ]));
        $lines[] = '';

        // 4. Resolution Performance
        $lines[] = implode(',', array_map($escape, ['4. RESOLUTION PERFORMANCE']));
        $rp = $data['resolution_performance'];
        $lines[] = implode(',', array_map($escape, ['Metric', 'Value']));
        $lines[] = implode(',', array_map($escape, ['Total Concerns', $rp['total_concerns']]));
        $lines[] = implode(',', array_map($escape, ['Open Concerns', $rp['open_concerns']]));
        $lines[] = implode(',', array_map($escape, ['Resolved Concerns', $rp['resolved_concerns']]));
        $lines[] = implode(',', array_map($escape, ['Resolution Rate', $rp['resolution_rate'].'%']));
        $lines[] = implode(',', array_map($escape, ['Avg Concern Resolution Hours', $rp['avg_resolution_hours'] !== null ? $rp['avg_resolution_hours'].' hrs' : 'N/A']));
        $lines[] = implode(',', array_map($escape, ['Avg Case Days to Settle', $rp['avg_days_to_settle'] !== null ? $rp['avg_days_to_settle'].' days' : 'N/A']));
        $lines[] = '';

        // 5. Referral Follow-up
        $lines[] = implode(',', array_map($escape, ['5. REFERRAL FOLLOW-UP']));
        $rf = $data['referral_follow_up'];
        $lines[] = implode(',', array_map($escape, ['Total Referrals', $rf['total']]));
        $lines[] = implode(',', array_map($escape, ['Overdue Follow-ups', $rf['overdue']]));
        foreach ($rf['statuses'] as $st) {
            $lines[] = implode(',', array_map($escape, [$st['label'], $st['count']]));
        }
        $lines[] = '';

        // 6. Personnel Workload
        $lines[] = implode(',', array_map($escape, ['6. PERSONNEL WORKLOAD']));
        $lines[] = implode(',', array_map($escape, ['Staff Name', 'Role', 'Open Concerns', 'Resolved Concerns', 'Cases Handled', 'Total Active']));
        foreach ($data['personnel_workload']['staff'] as $stf) {
            $lines[] = implode(',', array_map($escape, [
                $stf['name'],
                $stf['role'],
                $stf['open_concerns'],
                $stf['resolved_concerns'],
                $stf['cases_handled'],
                $stf['total_active'],
            ]));
        }
        $lines[] = implode(',', array_map($escape, ['Unassigned Open Concerns', '', $data['personnel_workload']['unassigned_open'], '', '', '']));

        return implode("\r\n", $lines);
    }
}
