<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Services\ReportAssignmentLifecycle;
use App\Support\AssignmentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssignedReportController extends Controller
{
    public function acknowledge(Request $request, Report $report, ReportAssignmentLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->acknowledge($report, $request->user());

        return back()->with('success', 'Assignment acknowledged.');
    }

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(Report::STATUSES))]])['status'] ?? null;
        $reports = AssignmentWorkspace::visibleItems(Report::query(), $request->user())
            ->with(['category', 'purok', 'latestWorkspaceActivity', 'workspaceCompletionUpdate'])
            ->addSelect(['thread_unread' => ReportThreadMessage::query()->selectRaw('count(*)')
                ->whereColumn('report_id', 'reports.id')->where('reports.assigned_to', $request->user()->id)->unreadBy($request->user())])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('updated_at')->paginate(15)->withQueryString();

        return view('agency.referrals.index', compact('reports', 'status'));
    }

    public function show(Request $request, Report $report, ReportAssignmentLifecycle $lifecycle): View
    {
        $report->load(['category', 'purok', 'photos']);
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

        return view('agency.referrals.show', compact('report', 'timeline', 'canWork', 'canAcknowledge', 'thread', 'instruction'));
    }
}
