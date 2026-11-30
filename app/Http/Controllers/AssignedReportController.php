<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Models\StatusLog;
use App\Services\ReportAssignmentLifecycle;
use App\Support\AssignmentWorkspace;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssignedReportController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        $now = now()->toImmutable();
        $base = Report::query()->assignedWorkspaceVisibleTo($user)->where('reports.assigned_to', $user->id);
        $dated = (clone $base)->leftJoin('report_assignment_history as assignment', function ($join): void {
            $join->on('assignment.active_report_id', '=', 'reports.id')
                ->on('assignment.assignee_id', '=', 'reports.assigned_to');
        });
        $finished = (clone $dated)->where('reports.status', 'resolved');
        $statuses = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = $statuses->sum();
        $resolved = $statuses->get('resolved', 0);
        $open = (clone $base)->open();
        $completionDate = StatusLog::query()->select('expected_completion_date')
            ->whereColumn('report_id', 'reports.id')->whereNotNull('expected_completion_date')
            ->latest('id')->limit(1);
        $overdueCondition = "reports.due_at < ? or ({$completionDate->toSql()}) < ?";
        $deadlineBindings = [$now, $now->toDateString()];
        $averageDaysExpression = $base->getConnection()->getDriverName() === 'sqlite'
            ? 'julianday(reports.resolved_at) - julianday(assignment.sent_at)'
            : 'timestampdiff(second, assignment.sent_at, reports.resolved_at) / 86400';
        $averageDays = (clone $finished)->whereColumn('reports.resolved_at', '>=', 'assignment.sent_at')
            ->selectRaw("avg($averageDaysExpression) as average_days")->first()->average_days;

        $metrics = [
            ['Total reports assigned to me', $total, 'inbox'],
            ['Reports completed', $resolved, 'circle-check'],
            ['Pending / in progress', $statuses->except(Report::CLOSED_STATUSES)->sum(), 'clock'],
            ['Overdue reports', (clone $open)->whereRaw("($overdueCondition)", $deadlineBindings)->count(), 'calendar-xmark'],
            ['My completion rate', ($total ? round(100 * $resolved / $total, 1) : 0).'%', 'percent'],
            ['Average resolution time', $averageDays === null ? '—' : round($averageDays, 1).' days', 'hourglass-half'],
            ['Assigned this week', (clone $dated)->whereBetween('assignment.sent_at', [$now->startOfWeek(), $now])->count(), 'calendar-week'],
            ['Assigned this month', (clone $dated)->whereBetween('assignment.sent_at', [$now->startOfMonth(), $now])->count(), 'calendar-days'],
        ];

        $months = collect(range(5, 0))->map(fn (int $offset) => $now->startOfMonth()->subMonths($offset));
        $assigned = $this->monthlyCounts($dated, 'assignment.sent_at', $months->first(), $now);
        $completed = $this->monthlyCounts($finished, 'reports.resolved_at', $months->first(), $now);
        $categories = (clone $base)->leftJoin('categories', 'categories.id', '=', 'reports.category_id')
            ->selectRaw("coalesce(categories.name, 'Uncategorized') as category_label, count(*) as total")
            ->groupBy('category_label')->orderByDesc('total')->orderBy('category_label')->pluck('total', 'category_label');
        $charts = [
            ['My reports by status', 'doughnut', [
                'labels' => $statuses->keys()->map(fn (string $status) => Report::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status)))->all(),
                'counts' => $statuses->values()->all(),
            ]],
            ['Assigned and completed by month', 'line', [
                'labels' => $months->map(fn ($month) => $month->format('M Y'))->all(),
                'counts' => $months->map(fn ($month) => $assigned[$month->format('Y-m')] ?? 0)->all(),
                'label' => 'Assigned',
                'comparison' => $months->map(fn ($month) => $completed[$month->format('Y-m')] ?? 0)->all(),
            ]],
            ['My reports by category', 'horizontal-bar', ['labels' => $categories->keys()->all(), 'counts' => $categories->values()->all()]],
        ];
        $attention = $open->select('reports.*')->with(['category', 'workspaceCompletionUpdate'])
            ->selectRaw("case when $overdueCondition then 1 else 0 end as is_overdue", $deadlineBindings)
            ->orderByDesc('is_overdue')->latest('reports.updated_at')->latest('reports.id')->limit(5)->get()
            ->map(fn (Report $report) => [
                'url' => route('assignments.show', $report),
                'reference' => $report->tracking_code,
                'category' => $report->category?->name ?? 'Uncategorized',
                'date' => collect([$report->due_at, $report->workspaceCompletionUpdate?->expected_completion_date])->filter()->sort()->first()?->format('M j, Y') ?? 'Not scheduled',
                'overdue' => (bool) $report->is_overdue,
            ]);

        return view('assignments.dashboard', compact('metrics', 'charts', 'attention'));
    }

    private function monthlyCounts(Builder $query, string $column, DateTimeInterface $start, DateTimeInterface $end): array
    {
        return $query->whereBetween($column, [$start, $end])
            ->selectRaw("substr($column, 1, 7) as month_key, count(*) as total")
            ->groupBy('month_key')->pluck('total', 'month_key')->all();
    }

    public function acknowledge(Request $request, Report $report, ReportAssignmentLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->acknowledge($report, $request->user());

        return back()->with('success', 'Assignment acknowledged.');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Report::STATUSES))],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $status = $filters['status'] ?? null;
        $search = trim($filters['q'] ?? '');
        $reports = AssignmentWorkspace::visibleItems(Report::query(), $request->user())
            ->where('reports.assigned_to', $request->user()->id)
            ->with(['category', 'purok', 'latestWorkspaceActivity', 'workspaceCompletionUpdate'])
            ->addSelect(['thread_unread' => ReportThreadMessage::query()->selectRaw('count(*)')
                ->whereColumn('report_id', 'reports.id')->where('reports.assigned_to', $request->user()->id)->unreadBy($request->user())])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('tracking_code', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')
                ->orWhere('staff_description', 'like', '%'.$search.'%')
                ->orWhereHas('category', fn (Builder $category) => $category->where('name', 'like', '%'.$search.'%'))))
            ->latest('updated_at')->paginate(15)->withQueryString();

        return view('agency.referrals.index', compact('reports', 'status', 'search'));
    }

    public function show(Request $request, Report $report, ReportAssignmentLifecycle $lifecycle): View
    {
        $report->load(['category', 'office', 'purok', 'residentPurok', 'photos']);
        $timeline = $report->statusLogs()
            ->where(fn ($logs) => $logs->where('visible_to_resident', true)->whereNotNull('note')
                ->orWhere('notify_user_id', $request->user()->id)
                ->orWhere(fn ($mine) => $mine->where('user_id', $request->user()->id)->whereNotNull('update_type')))
            ->with('user:id,name')->latest('id')->get();
        $canWork = (int) $report->assigned_to === (int) $request->user()->id
            && ! $report->is_emergency && in_array($report->status, AssignmentWorkspace::WORK_STATUSES, true);

        $thread = (int) $report->assigned_to === (int) $request->user()->id
            ? ReportThreadMessage::openFor($report, $request->user()) : null;

        $instruction = $thread !== null ? $report->statusLogs()
            ->where('to_status', 'routed')->whereNotNull('notify_user_id')->whereNotNull('internal_note')->latest('id')->value('internal_note') : null;

        $canAcknowledge = $canWork && ! $lifecycle->isAcknowledged($report);
        $canWork = $canWork && ! $lifecycle->awaitsAcknowledgement($report);

        return view('agency.referrals.show', compact('report', 'timeline', 'canWork', 'canAcknowledge', 'thread', 'instruction'));
    }
}
