<?php

namespace App\Http\Middleware;

use App\Models\Report;
use App\Services\ReportAssignmentLifecycle;
use App\Support\AssignmentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ScopeAssignedReports
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $request->routeIs('assignments.*')) {
            if ($request->routeIs(AssignmentWorkspace::STAFF_REPORT_ROUTES)
                && AssignmentWorkspace::appliesTo($user)) {
                if ($request->routeIs('admin.dashboard*')) {
                    return redirect()->route('assignments.dashboard');
                }
                abort(403);
            }

            return $next($request);
        }

        abort_unless(AssignmentWorkspace::appliesTo($user), 403);
        $report = $request->route('report');
        if ($report === null) {
            return $next($request);
        }

        $reportId = $report instanceof Report ? $report->getKey() : $report;
        $query = AssignmentWorkspace::visibleItems(Report::query(), $user)->whereKey($reportId);
        if ($request->isMethodSafe()) {
            $request->route()->setParameter('report', $query->firstOrFail());

            return $next($request);
        }

        return DB::transaction(function () use ($request, $next, $query, $user, $reportId): Response {
            $report = Report::query()->whereKey($reportId)->lockForUpdate()->firstOrFail();
            abort_unless((int) $report->assigned_to === (int) $user->id && $query->exists(), 403);
            if ($request->routeIs('assignments.thread.store', 'assignments.info-requests.store')) {
                $request->route()->setParameter('report', $report);

                return $next($request);
            }

            abort_unless(in_array($report->status, AssignmentWorkspace::WORK_STATUSES, true), 422);
            abort_if($report->is_emergency || $request->hasAny(['resolution_action', 'photo']), 403);
            if ($request->routeIs('assignments.updates.store', 'assignments.resolve')) {
                abort_if(app(ReportAssignmentLifecycle::class)->awaitsAcknowledgement($report), 422, 'Acknowledge the assignment before posting work.');
            }
            $request->route()->setParameter('report', $report);

            return $next($request);
        });
    }
}
