<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarangayCase;
use App\Models\Category;
use App\Models\DuplicateSuggestion;
use App\Models\Office;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\User;
use App\Services\DashboardAnalyticsService;
use App\Services\DashboardInsightsService;
use App\Services\OverdueService;
use App\Services\StaffDashboard;
use App\Support\CaseStatus;
use App\Support\DashboardType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        DashboardAnalyticsService $dashboardAnalyticsService,
        DashboardInsightsService $dashboardInsightsService
    ): View|RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $type = DashboardType::resolve($user);
        if ($type !== DashboardType::Admin) {
            return app(StaffDashboard::class)->render($user, $type);
        }

        $filterValidator = Validator::make($request->query(), [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['nullable', Rule::in(['all', ...array_keys(Report::STATUSES)])],
            'current_category_id' => [
                'nullable',
                Rule::when(
                    $request->input('current_category_id') === 'unclassified',
                    [Rule::in(['unclassified'])],
                    ['integer', Rule::exists('categories', 'id')]
                ),
            ],
            'purok_id' => [
                'nullable',
                Rule::when(
                    $request->input('purok_id') === 'unassigned',
                    [Rule::in(['unassigned'])],
                    ['integer', Rule::exists('puroks', 'id')]
                ),
            ],
            'office_id' => [
                'nullable',
                Rule::when(
                    $request->input('office_id') === 'unassigned',
                    [Rule::in(['unassigned'])],
                    ['integer', Rule::exists('offices', 'id')]
                ),
            ],
            'assigned_to' => [
                'nullable',
                Rule::when(
                    $request->input('assigned_to') === 'unassigned',
                    [Rule::in(['unassigned'])],
                    ['integer', Rule::exists('users', 'id')]
                ),
            ],
            'emergency' => ['nullable', Rule::in(['all', '0', '1'])],
        ]);
        if ($filterValidator->fails()) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors($filterValidator)
                ->withInput($request->query());
        }

        $dashboardFilters = $filterValidator->validated();

        $canViewReports = $user->hasPermission('reports.view');
        abort_if(isset($dashboardFilters['assigned_to']) && ! $canViewReports, 403);
        $canManageReferrals = $user->hasPermission('referrals.manage');
        $canViewCases = $user->hasPermission('cases.view');
        $asOf = now();
        $reportQuery = fn (): Builder => $dashboardAnalyticsService->reportQuery($dashboardFilters);
        $workloadQuery = fn (): Builder => $dashboardAnalyticsService->reportQuery($dashboardFilters)->whereNull('reports.primary_report_id');
        $submissionFilters = $dashboardFilters;
        unset($submissionFilters['status']);
        $totalSubmissions = $dashboardAnalyticsService->reportQuery($submissionFilters)->count();
        $uniqueConcerns = $dashboardAnalyticsService->reportQuery($submissionFilters)->whereNull('reports.primary_report_id')->count();

        $counts = [
            'open' => $workloadQuery()->whereNotIn('status', Report::CLOSED_STATUSES)->count(),
            'submitted' => $totalSubmissions,
            'total_submissions' => $totalSubmissions,
            'unique_concerns' => $uniqueConcerns,
            'needs_review' => $workloadQuery()->whereIn('status', ['submitted', 'under_review'])->count(),
            'awaiting_review' => $workloadQuery()->whereIn('status', ['submitted', 'under_review'])->count(),
            'high_or_critical' => $workloadQuery()->whereIn('status', ['under_review', 'in_progress', 'routed'])->whereIn('urgency', ['High', 'Critical'])->count(),
            'in_progress' => $workloadQuery()->where('status', 'in_progress')->count(),
            'overdue' => $workloadQuery()->whereNotNull('due_at')->where('due_at', '<', $asOf)->whereNotIn('status', Report::CLOSED_STATUSES)->count(),
            'needs_attention' => $workloadQuery()
                ->where(function ($query) use ($asOf): void {
                    $query->where(function ($overdueQuery) use ($asOf): void {
                        $overdueQuery->whereNotNull('due_at')
                            ->where('due_at', '<', $asOf)
                            ->whereNotIn('status', Report::CLOSED_STATUSES);
                    })->orWhere(function ($priorityQuery): void {
                        $priorityQuery->whereIn('status', ['under_review', 'in_progress', 'routed'])
                            ->whereIn('urgency', ['High', 'Critical']);
                    });
                })
                ->count(),
            'awaiting_resident' => $workloadQuery()->whereIn('status', ['needs_info', 'awaiting_confirmation'])->count(),
            'resolved' => $workloadQuery()->where('status', 'resolved')->count(),
            'reopened' => $workloadQuery()->where('status', 'reopened')->count(),
            'referred' => $workloadQuery()->where('status', 'referred')->count(),
            'emergency' => $reportQuery()
                ->where(fn ($query) => $query
                    ->where('is_emergency', true)
                    ->orWhere('status', 'emergency_flagged'))
                ->count(),
        ];

        $chartData = $dashboardAnalyticsService->chartData($dashboardFilters);
        $averageResolutionHours = $dashboardAnalyticsService->averageResolutionHours($dashboardFilters);
        $needsAttentionReports = $canViewReports
            ? $workloadQuery()
                ->with(['category:id,name', 'purok:id,name'])
                ->whereNotIn('status', Report::CLOSED_STATUSES)
                ->where(function ($query) use ($asOf): void {
                    $query->where(function ($overdueQuery) use ($asOf): void {
                        $overdueQuery->whereNotNull('due_at')
                            ->where('due_at', '<', $asOf);
                    })->orWhere(function ($priorityQuery): void {
                        $priorityQuery->whereIn('status', ['under_review', 'in_progress', 'routed'])
                            ->whereIn('urgency', ['High', 'Critical']);
                    });
                })
                ->orderByDesc('is_emergency')
                ->orderByRaw('CASE WHEN due_at IS NOT NULL AND due_at < ? THEN 0 ELSE 1 END', [$asOf->toDateTimeString()])
                ->orderByDesc('priority_score')
                ->orderBy('created_at')
                ->limit(5)
                ->get(['id', 'tracking_code', 'description', 'category_id', 'purok_id', 'priority_score', 'urgency', 'status', 'reopened_count', 'due_at', 'created_at', 'is_emergency'])
            : collect();
        $pendingDuplicateCount = ReportLink::query()
            ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
            ->where('status', ReportLink::STATUS_SUGGESTED)
            ->whereIn('concern_id', $reportQuery()->select('reports.id'))
            ->count();
        if ($pendingDuplicateCount === 0) {
            $pendingDuplicateCount = DuplicateSuggestion::query()
                ->where('decision', 'pending')
                ->whereIn('report_id', $reportQuery()->select('reports.id'))
                ->count();
        }
        $pendingReferralCount = $canManageReferrals ? Referral::query()->needsAttention()->count() : 0;
        $pendingReferrals = $canManageReferrals
            ? Referral::query()
                ->needsAttention()
                ->with(['report:id,tracking_code', 'case:id,case_number', 'office:id,name'])
                ->orderByRaw('CASE WHEN follow_up_at IS NOT NULL AND follow_up_at < ? THEN 0 ELSE 1 END', [$asOf->toDateTimeString()])
                ->latest('id')
                ->limit(5)
                ->get()
            : collect();
        $dashboardInsights = $dashboardInsightsService->generate([
            'reports_awaiting_review' => $counts['awaiting_review'],
            'reports_high_or_critical' => $counts['high_or_critical'],
            'reports_in_progress' => $counts['in_progress'],
            'reports_resolved' => $counts['resolved'],
            'reports_emergency_flagged' => $counts['emergency'],
            'reports_by_category' => array_combine(
                $chartData['category']['labels'],
                $chartData['category']['counts']
            ) ?: [],
            'reports_by_purok' => array_combine(
                $chartData['purok']['labels'],
                $chartData['purok']['counts']
            ) ?: [],
        ]);

        $casesEnabled = (bool) setting('cases.enabled', true);
        $caseMetrics = null;
        $overdueCases = collect();

        if ($casesEnabled && $canViewCases) {
            $visibleCases = BarangayCase::query()->visibleTo($user);
            $openCasesCount = (clone $visibleCases)->whereIn('status', [CaseStatus::FILED, CaseStatus::IN_MEDIATION, CaseStatus::IN_CONCILIATION])->count();
            $filedCount = (clone $visibleCases)->where('status', CaseStatus::FILED)->count();
            $settledCount = (clone $visibleCases)->where('status', CaseStatus::SETTLED)->count();
            $escalatedCount = (clone $visibleCases)->where('status', CaseStatus::ESCALATED)->count();

            $settledCases = (clone $visibleCases)->where('status', CaseStatus::SETTLED)
                ->whereNotNull('filed_on')
                ->whereNotNull('settled_on')
                ->get(['filed_on', 'settled_on']);

            $avgDaysToSettle = $settledCases->isEmpty()
                ? 0
                : round($settledCases->avg(fn ($c) => abs(Carbon::parse($c->filed_on)->diffInDays(Carbon::parse($c->settled_on)))), 1);

            $overdueCount = 0;
            $overdueService = app(OverdueService::class);
            foreach ((clone $visibleCases)->whereIn('status', [CaseStatus::IN_MEDIATION, CaseStatus::IN_CONCILIATION])->get() as $c) {
                if ($overdueService->forCase($c)['is_overdue']) {
                    $overdueCount++;
                    $overdueCases->push($c);
                }
            }

            $caseMetrics = [
                'open_cases' => $openCasesCount,
                'cases_filed' => $filedCount,
                'cases_settled' => $settledCount,
                'ready_for_next' => $escalatedCount,
                'avg_days_to_settle' => $avgDaysToSettle,
                'overdue_cases' => $overdueCount,
            ];
        }

        $dashboardQueueFilters = array_filter(
            $dashboardFilters,
            fn (mixed $value): bool => $value !== null && $value !== '' && $value !== 'all'
        );
        $filterCategories = Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $filterPuroks = Purok::query()->orderBy('name')->get(['id', 'name']);
        $filterOffices = Office::query()->orderBy('name')->get(['id', 'name']);
        $filterAssignees = $canViewReports
            ? User::query()
                ->whereIn('role', ['admin', 'staff'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return view('admin.dashboard', compact(
            'counts',
            'chartData',
            'dashboardFilters',
            'dashboardQueueFilters',
            'canViewReports',
            'canManageReferrals',
            'canViewCases',
            'filterCategories',
            'filterPuroks',
            'filterOffices',
            'filterAssignees',
            'needsAttentionReports',
            'averageResolutionHours',
            'pendingDuplicateCount',
            'pendingReferralCount',
            'pendingReferrals',
            'dashboardInsights',
            'casesEnabled',
            'caseMetrics',
            'overdueCases',
            'asOf'
        ));
    }
}
