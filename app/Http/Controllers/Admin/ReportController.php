<?php

namespace App\Http\Controllers\Admin;

use App\Events\InfoRequested;
use App\Events\ResolutionProposed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreReportUpdateRequest;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DuplicateSuggestion;
use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Purok;
use App\Models\Report;
use App\Models\ReportLink;
use App\Models\ReportPhoto;
use App\Models\ReportProofPhoto;
use App\Models\ReportThreadMessage;
use App\Models\ResolutionProof;
use App\Models\ResponseTemplate;
use App\Models\Setting;
use App\Models\StatusLog;
use App\Models\User;
use App\Services\GeminiService;
use App\Services\PriorityService;
use App\Services\ProofPhotoService;
use App\Services\ReferralService;
use App\Services\ReportAssignmentService;
use App\Services\ReportLinkService;
use App\Services\ReportReviewService;
use App\Services\ReportStatusService;
use App\Services\RoutingService;
use App\Support\AssignmentWorkspace;
use App\Support\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $this->validateQueueFilters($request);

        $statusFilter = $validated['status'] ?? null;
        $exactStatusFilter = $validated['status_exact'] ?? null;
        $emergencyOnly = (string) ($validated['emergency'] ?? '') === '1';
        $currentStage = $validated['stage'] ?? 'all';
        $assignedToFilter = $validated['assigned_to'] ?? null;
        $isMyCases = (string) ($validated['my_cases'] ?? '') === '1' || $request->routeIs('admin.reports.my-cases');

        if ($isMyCases) {
            $assignedToFilter = (string) auth()->id();
        }

        if ($statusFilter === 'emergency_flagged') {
            $emergencyOnly = true;
            $statusFilter = null;
            $currentStage = 'all';
        } elseif ($statusFilter !== null && $statusFilter !== 'all') {
            $currentStage = $this->stageForStatus($statusFilter) ?? $currentStage;
        }

        if ($exactStatusFilter !== null) {
            $statusFilter = null;
            $emergencyOnly = false;
            $currentStage = 'all';
        }

        $query = $this->queueQuery($validated, $currentStage, $statusFilter, $emergencyOnly, $assignedToFilter);
        $this->applyQueueOrder($query, $validated);

        $query->withMax('statusLogs as last_activity_at', 'created_at')
            ->addSelect(['expected_completion_on' => StatusLog::query()->select('expected_completion_date')
                ->whereColumn('report_id', 'reports.id')->whereNotNull('expected_completion_date')->latest('id')->limit(1)]);
        $query->addSelect(['latest_thread_sender' => ReportThreadMessage::query()
            ->select('sender_role')->whereColumn('report_id', 'reports.id')->where('sender_role', '!=', 'system')->latest('id')->limit(1)]);
        $reports = $query->paginate(15)->withQueryString();

        $baseCountQuery = Report::query();
        if ($isMyCases) {
            $baseCountQuery->where('assigned_to', auth()->id());
        }

        $statusCounts = (clone $baseCountQuery)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $stageCounts = collect(Report::STATUS_GROUPS)
            ->mapWithKeys(fn (array $group, string $stage): array => [
                $stage => $group['statuses'] === null
                    ? $statusCounts->sum()
                    : array_sum(array_map(
                        fn (string $status): int => (int) $statusCounts->get($status, 0),
                        $group['statuses']
                    )),
            ]);

        $myCasesCount = Report::query()->where('assigned_to', auth()->id())->whereNotIn('status', Report::CLOSED_STATUSES)->count();
        $overdueCount = (clone $baseCountQuery)->whereNotNull('due_at')->where('due_at', '<', now())->whereNotIn('status', Report::CLOSED_STATUSES)->count();
        $stageCounts->put('my_cases', $myCasesCount);
        $stageCounts->put('overdue', $overdueCount);
        if (setting('closure_mode', 'resident_confirmation') === 'staff_verification') {
            $verificationQueue = (clone $baseCountQuery)->where('status', ReportStatus::AWAITING_CONFIRMATION);
            if (! $request->user()->isAdmin()) {
                $verificationQueue->where('reviewed_by', $request->user()->id);
            }
            $stageCounts->put('for_verification', $verificationQueue->count());
        }

        $emergencyCount = (clone $baseCountQuery)
            ->where(fn ($emergencyQuery) => $emergencyQuery
                ->where('is_emergency', true)
                ->orWhere('status', 'emergency_flagged'))
            ->count();

        $unreadReplies = $this->unreadReplyCounts($reports->getCollection());

        $statusGroups = Report::STATUS_GROUPS;
        $statusLabels = Report::STATUSES;
        $puroks = Purok::orderBy('name')->get();
        $categories = Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $offices = Office::query()->orderBy('name')->get(['id', 'name']);
        $staffUsers = User::query()
            ->whereIn('role', ['admin', 'staff'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $isMyCases = $request->routeIs('admin.reports.my-cases');
        $fiscalYears = FiscalYear::orderByDesc('year')->get();
        $yearFilter = $validated['year'] ?? null;
        $aiStatusFilter = $validated['ai_status'] ?? null;

        return view('admin.reports.index', compact(
            'reports',
            'statusCounts',
            'statusGroups',
            'statusLabels',
            'stageCounts',
            'emergencyCount',
            'unreadReplies',
            'puroks',
            'categories',
            'offices',
            'staffUsers',
            'currentStage',
            'statusFilter',
            'exactStatusFilter',
            'assignedToFilter',
            'emergencyOnly',
            'isMyCases',
            'fiscalYears',
            'yearFilter',
            'aiStatusFilter',
        ));
    }

    /** Shared validation for the queue list, export, and bulk actions. */
    private function validateQueueFilters(Request $request): array
    {
        return $request->validate([
            'stage' => ['nullable', Rule::in([...array_keys(Report::STATUS_GROUPS), 'my_cases', 'overdue'])],
            'status' => ['nullable', Rule::in(['all', ...array_keys(Report::STATUSES)])],
            'status_exact' => ['nullable', Rule::in(array_keys(Report::STATUSES))],
            'emergency' => ['nullable', Rule::in(['0', '1'])],
            'attention' => ['nullable', Rule::in(['1'])],
            'awaiting_review' => ['nullable', Rule::in(['1'])],
            'awaiting_resident' => ['nullable', Rule::in(['1'])],
            'non_emergency' => ['nullable', Rule::in(['1'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'urgency' => ['nullable', Rule::in(['Low', 'Medium', 'High', 'Critical'])],
            'my_cases' => ['nullable', Rule::in(['0', '1'])],
            'purok_id' => [
                'nullable',
                Rule::when(
                    $request->input('purok_id') === 'unassigned',
                    [Rule::in(['unassigned'])],
                    ['integer', Rule::exists('puroks', 'id')]
                ),
            ],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'current_category_id' => [
                'nullable',
                Rule::when(
                    $request->input('current_category_id') === 'unclassified',
                    [Rule::in(['unclassified'])],
                    ['integer', Rule::exists('categories', 'id')]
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
            'assigned_to' => ['nullable', 'string'],
            'overdue' => ['nullable', Rule::in(['0', '1'])],
            'year' => ['nullable', 'string', 'max:10'],
            'ai_status' => ['nullable', 'string', Rule::in(['all', 'failed', 'done', 'pending', 'processing'])],
            'show_linked' => ['nullable', Rule::in(['0', '1'])],
            'q' => ['nullable', 'string', 'max:255'],
            // Whitelisted sorting; unknown values silently fall back to the
            // default order inside applyQueueOrder instead of erroring.
            'sort' => ['nullable', 'string', 'max:32'],
            'direction' => ['nullable', 'string', 'max:16'],
            'pin' => ['nullable', 'string', 'max:1'],
        ]);
    }

    /**
     * The report queue query shared by the table and the CSV export. Callers
     * apply ordering themselves (applyQueueOrder).
     */
    private function queueQuery(
        array $validated,
        string $currentStage,
        ?string $statusFilter,
        bool $emergencyOnly,
        ?string $assignedToFilter
    ): Builder {
        $query = Report::query()
            ->select([
                'id',
                'tracking_code',
                'description',
                'purok_id',
                'category_id',
                'office_id',
                'status',
                'urgency',
                'is_emergency',
                'is_anonymous',
                'created_at',
                'assigned_to',
                'due_at',
                'escalated_at',
                'reopened_count',
                'priority_score',
                'summary',
                'ai_status',
                'primary_report_id',
            ])
            ->withCount('linkedReports')
            ->with(['purok:id,name', 'category:id,name', 'assignee:id,name', 'office:id,name', 'activeReferral.office:id,name', 'aiResult', 'duplicateSuggestions', 'primaryReport:id,tracking_code']);

        // Default queue shows one row per primary or standalone concern. Linked reports are hidden from the default list.
        // If searching by keyword/code or if show_linked is toggled on, show linked reports.
        if (empty($validated['q']) && (string) ($validated['show_linked'] ?? '') !== '1') {
            $query->whereNull('primary_report_id');
        }

        if ((string) ($validated['my_cases'] ?? '') === '1' || $currentStage === 'my_cases') {
            $query->where('assigned_to', auth()->id())->whereNotIn('status', Report::CLOSED_STATUSES);
        } elseif ($currentStage === 'overdue') {
            $query->whereNotNull('due_at')->where('due_at', '<', now())->whereNotIn('status', Report::CLOSED_STATUSES);
        } elseif ($currentStage !== 'all' && isset(Report::STATUS_GROUPS[$currentStage]['statuses'])) {
            $query->whereIn('status', Report::STATUS_GROUPS[$currentStage]['statuses']);
        }

        if ($statusFilter !== null && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if (isset($validated['status_exact'])) {
            $query->where('status', $validated['status_exact']);
        }

        if ($emergencyOnly) {
            $query->where(fn ($emergencyQuery) => $emergencyQuery
                ->where('is_emergency', true)
                ->orWhere('status', 'emergency_flagged'));
        }

        if ((string) ($validated['overdue'] ?? '') === '1') {
            $query->whereNotNull('due_at')->where('due_at', '<', now())->whereNotIn('status', Report::CLOSED_STATUSES);
        }

        if (filled($validated['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }

        if (filled($validated['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }

        if (isset($validated['urgency'])) {
            $query->where('urgency', $validated['urgency']);
        }

        if ((string) ($validated['non_emergency'] ?? '') === '1') {
            $query->where('is_emergency', false)
                ->where('status', '!=', 'emergency_flagged');
        }

        if ((string) ($validated['attention'] ?? '') === '1') {
            $asOf = now();
            $query->whereNotIn('status', Report::CLOSED_STATUSES)
                ->where(function (Builder $attentionQuery) use ($asOf): void {
                    $attentionQuery->where(function (Builder $overdueQuery) use ($asOf): void {
                        $overdueQuery->whereNotNull('due_at')
                            ->where('due_at', '<', $asOf);
                    })->orWhere(function (Builder $priorityQuery): void {
                        $priorityQuery->whereIn('status', ['under_review', 'in_progress', 'routed'])
                            ->whereIn('urgency', ['High', 'Critical']);
                    });
                });
        }

        if ((string) ($validated['awaiting_resident'] ?? '') === '1') {
            $query->whereIn('status', ['needs_info', 'awaiting_confirmation']);
        }

        if ((string) ($validated['awaiting_review'] ?? '') === '1') {
            $query->whereIn('status', ['submitted', 'under_review']);
        }

        if (isset($validated['purok_id'])) {
            if ($validated['purok_id'] === 'unassigned') {
                $query->whereNull('purok_id');
            } else {
                $query->where('purok_id', $validated['purok_id']);
            }
        }

        if (isset($validated['category_id'])) {
            $query->where(function ($categoryQuery) use ($validated): void {
                $categoryQuery->where('category_id', $validated['category_id'])
                    ->orWhere('resident_category_id', $validated['category_id']);
            });
        }

        if (isset($validated['current_category_id'])) {
            if ($validated['current_category_id'] === 'unclassified') {
                $query->whereNull('category_id');
            } else {
                $query->where('category_id', $validated['current_category_id']);
            }
        }

        if (isset($validated['office_id'])) {
            if ($validated['office_id'] === 'unassigned') {
                $query->whereNull('office_id');
            } else {
                $query->where('office_id', $validated['office_id']);
            }
        }

        if ($assignedToFilter !== null && $assignedToFilter !== 'all') {
            if ($assignedToFilter === 'unassigned') {
                $query->whereNull('assigned_to');
            } elseif (is_numeric($assignedToFilter)) {
                $query->where('assigned_to', (int) $assignedToFilter);
            }
        }

        if (isset($validated['q'])) {
            $term = addcslashes($validated['q'], '%_\\');
            $query->where(function ($sub) use ($term) {
                $sub->where('tracking_code', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        if (isset($validated['year']) && $validated['year'] !== 'all' && $validated['year'] !== '') {
            $query->whereHas('fiscalYear', fn ($fyQuery) => $fyQuery->where('year', (int) $validated['year']));
        }

        if (filled($validated['ai_status'] ?? null) && $validated['ai_status'] !== 'all') {
            $query->where('ai_status', $validated['ai_status']);
        }

        return $query;
    }

    /**
     * Newest first (created_at desc, id desc tiebreaker) by default. The
     * "Pin emergencies to top" toggle restores the operations-first ordering.
     * Column-header sorting is whitelisted to submitted/status/urgency.
     */
    private function applyQueueOrder($query, array $validated): void
    {
        $direction = ($validated['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        if (($validated['pin'] ?? null) === '1') {
            $closedStatusesList = "'".implode("','", Report::CLOSED_STATUSES)."'";
            $now = now()->toDateTimeString();
            $query->orderByDesc('is_emergency')
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['emergency_flagged'])
                ->orderByRaw("CASE WHEN due_at IS NOT NULL AND due_at < ? AND status NOT IN ({$closedStatusesList}) THEN 0 ELSE 1 END", [$now])
                ->orderByDesc('priority_score')
                ->orderByRaw("CASE WHEN status IN ({$closedStatusesList}) THEN 1 ELSE 0 END ASC")
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            return;
        }

        switch ($validated['sort'] ?? null) {
            case 'status':
                $query->orderBy('status', $direction)
                    ->orderByRaw('CASE WHEN is_emergency = 1 OR status = ? THEN 0 ELSE 1 END', ['emergency_flagged'])
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');

                return;
            case 'urgency':
                // Highest urgency first when descending.
                $query->orderByRaw('CASE urgency '
                    ."WHEN 'Critical' THEN 4 WHEN 'High' THEN 3 WHEN 'Medium' THEN 2 WHEN 'Low' THEN 1 ELSE 0 END ".($direction === 'asc' ? 'ASC' : 'DESC'))
                    ->orderByDesc('priority_score', $direction === 'asc' ? 'asc' : 'desc')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');

                return;
            case 'submitted':
                $query->orderBy('created_at', $direction)->orderBy('id', $direction);

                return;
            default:
                $query->orderByRaw('CASE WHEN is_emergency = 1 OR status = ? THEN 0 ELSE 1 END', ['emergency_flagged'])
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');
        }
    }

    /** Unread resident-reply counts per report for the queue badge. */
    private function unreadReplyCounts(iterable $reports): Collection
    {
        return collect($reports)
            ->mapWithKeys(fn (Report $report): array => [
                $report->id => $report->infoRequests()
                    ->whereNotNull('responded_at')
                    ->get()
                    ->filter(fn ($request) => $request->response)
                    ->filter(function ($request) use ($report): bool {
                        $seenAt = session('info_thread_seen.'.$report->id);

                        return $seenAt === null || $request->responded_at->gt($seenAt);
                    })
                    ->count(),
            ]);
    }

    public function myCases(Request $request): RedirectResponse
    {
        return redirect()->route('admin.reports.index', array_merge($request->query(), ['my_cases' => '1']), 302);
    }

    private function stageForStatus(string $status): ?string
    {
        foreach (Report::STATUS_GROUPS as $stage => $group) {
            if ($group['statuses'] !== null && in_array($status, $group['statuses'], true)) {
                return $stage;
            }
        }

        return null;
    }

    public function show(Request $request, Report $report, RoutingService $routingService, ReferralService $referralService): View
    {
        $report->load([
            'purok',
            'residentPurok',
            'residentCategory',
            'statusLogs.user',
            'statusLogs.onBehalfOf',
            'aiResult',
            'category',
            'photos',
            'assignee',
            'internalNotes.user',
            'infoRequests.requester',
            'resolutionProofs.user',
            'proofPhotos',
            'activeReferral.office',
            'activeReferral.updates.user',
            'referrals.office',
            'referrals.updates.user',
            'duplicateSuggestions' => fn ($query) => $query
                ->where('decision', 'pending')
                ->orderByDesc('score')
                ->orderByDesc('id'),
            'duplicateSuggestions.candidate' => fn ($query) => $query
                ->select([
                    'id',
                    'tracking_code',
                    'status',
                    'is_emergency',
                    'category_id',
                    'resident_category_id',
                    'purok_id',
                    'resident_purok_id',
                    'landmark',
                    'description',
                    'created_at',
                ]),
            'duplicateSuggestions.candidate.category:id,name',
            'duplicateSuggestions.candidate.residentCategory:id,name',
            'duplicateSuggestions.candidate.purok:id,name',
            'duplicateSuggestions.candidate.residentPurok:id,name',
        ]);

        $manualStatuses = $report->is_emergency
            ? ['under_review', 'no_action', 'in_progress']
            : Report::MANUAL_STATUSES;

        $categories = Category::query()
            ->with(['defaultOffice' => fn ($query) => $query->where('is_active', true)])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'default_office_id', 'question_schema']);

        $offices = Office::query()
            ->active()
            ->internal()
            ->with('defaultAssignee:id,name')
            ->orderBy('name')
            ->get();
        $externalOffices = Office::query()
            ->active()
            ->external()
            ->orderBy('name')
            ->get();
        $puroks = Purok::query()->orderBy('name')->get(['id', 'name']);
        $routingDecisions = $routingService->decisionsForCategories($categories);

        // Jurisdiction decision for the report's final category (Mode A / Mode B).
        $jurisdiction = $report->category
            ? $routingService->decisionForCategory($report->category)
            : ['office' => null, 'within_authority' => true, 'jurisdiction_note' => 'Category not yet assigned.'];

        // Per-agency letter and resident message templates for the Mode B form.
        $letterTemplates = [];
        foreach ($externalOffices as $externalOffice) {
            $letterTemplates[$externalOffice->id] = [
                'letter' => $referralService->buildLetter($report, $externalOffice),
                'resident_message' => 'We referred this to '.$externalOffice->name
                    .' because '.$jurisdiction['jurisdiction_note']
                    .' We will keep you updated here.',
                'contact_person' => $externalOffice->contact_person,
                'contact_email' => $externalOffice->contact_email,
                'contact_phone' => $externalOffice->contact_phone,
                'address' => $externalOffice->address,
            ];
        }

        $staffUsers = User::query()
            ->whereIn('role', ['admin', 'staff'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'office_id']);

        $responseTemplates = ResponseTemplate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $autoCloseDays = (int) Setting::value('auto_close_days', 5);
        $aiConfidenceThreshold = (float) Setting::value('ai_confidence_threshold', 0.8);
        $aiConfidenceLowThreshold = (float) Setting::value('ai_confidence_low_threshold', 0.6);

        // Load suggestions from report_links (or fallback to duplicateSuggestions)
        $actionableDuplicateSuggestions = ReportLink::query()
            ->where('concern_id', $report->id)
            ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
            ->where('status', ReportLink::STATUS_SUGGESTED)
            ->with(['primaryConcern.category:id,name', 'primaryConcern.residentCategory:id,name', 'primaryConcern.purok:id,name', 'primaryConcern.residentPurok:id,name', 'primaryConcern.photos'])
            ->orderByDesc('score')
            ->get();

        if ($actionableDuplicateSuggestions->isEmpty() && $report->duplicateSuggestions->isNotEmpty()) {
            $actionableDuplicateSuggestions = $report->duplicateSuggestions
                ->filter(function ($suggestion): bool {
                    $candidate = $suggestion->candidate;

                    return ($suggestion->decision === 'pending' || $suggestion->status === 'suggested')
                        && $candidate !== null;
                })
                ->sortByDesc('score')
                ->values();
        }

        $isLinked = $report->isLinkedDuplicate();
        $primaryConcern = $report->primaryReport;
        $linkedReports = $report->linkedReports()->with(['photos', 'purok:id,name', 'category:id,name'])->get();
        $combinedEvidencePhotos = $report->photos->concat($linkedReports->flatMap->photos)->unique('id')->values();

        $confirmedReferenceLinks = ReportLink::query()
            ->where(function (Builder $q) use ($report) {
                $q->where('concern_id', $report->id)
                    ->orWhere('primary_concern_id', $report->id);
            })
            ->whereIn('relationship_type', [ReportLink::TYPE_RELATED, ReportLink::TYPE_RECURRING, ReportLink::TYPE_SUPPLEMENTAL])
            ->where('status', ReportLink::STATUS_CONFIRMED)
            ->with(['concern.category:id,name', 'concern.purok:id,name', 'primaryConcern.category:id,name', 'primaryConcern.purok:id,name'])
            ->get();

        $duplicateCandidates = Report::query()
            ->where('id', '!=', $report->id)
            ->whereNull('primary_report_id')
            ->where('is_emergency', false)
            ->where('status', '!=', 'emergency_flagged')
            ->latest('created_at')
            ->limit(50)
            ->get(['id', 'tracking_code', 'description', 'created_at']);

        $thread = AssignmentWorkspace::canCoordinate($request->user())
            ? ReportThreadMessage::openFor($report, $request->user()) : null;
        $activityEntries = collect();
        foreach ($report->statusLogs as $statusLog) {
            if (($statusLog->to_status === 'needs_info' || $statusLog->from_status === 'needs_info') && ! $statusLog->update_type) {
                continue;
            }

            $activityEntries->push([
                'at' => $statusLog->created_at,
                'title' => $statusLog->update_title.($statusLog->visible_to_resident === false ? ' (Internal)' : ''),
                'body' => $statusLog->note,
                'visible_to_resident' => $statusLog->visible_to_resident !== false,
                'user' => $statusLog->onBehalfOf ? $statusLog->user?->name.' on behalf of '.$statusLog->onBehalfOf->name : $statusLog->user?->name,
            ]);
        }

        foreach ($report->infoRequests as $infoRequest) {
            $requester = $infoRequest->requester?->name ?? 'Staff';
            $body = 'Needs info: requested by '.$requester.': '.$infoRequest->question.'.';
            if ($infoRequest->response !== null && $infoRequest->response !== '') {
                $body .= ' Resident replied: '.$infoRequest->response;
            }

            $activityEntries->push([
                'at' => $infoRequest->responded_at ?? $infoRequest->created_at,
                'title' => 'Information request',
                'body' => $body,
                'user' => $requester,
            ]);
        }

        foreach ($report->referrals as $historyReferral) {
            foreach ($historyReferral->updates as $referralUpdate) {
                $activityEntries->push([
                    'at' => $referralUpdate->occurred_at ?? $referralUpdate->created_at,
                    'title' => 'Referral update ('.$historyReferral->reference_no.' · '.$referralUpdate->channel.')',
                    'body' => $referralUpdate->note,
                    'user' => $referralUpdate->user?->name,
                    'visible_to_resident' => $referralUpdate->visible_to_resident,
                ]);
            }
        }

        foreach (AuditLog::query()
            ->where('model', Report::class)
            ->where('model_id', $report->id)
            ->whereIn('action', ['assign_report', 'reassign_report'])
            ->with('user')
            ->orderBy('created_at')
            ->get() as $assignmentAudit) {
            $newValues = $assignmentAudit->new_values ?? [];
            $oldValues = $assignmentAudit->old_values ?? [];
            $newAssignee = $newValues['assignee_name'] ?? null;
            $oldAssignee = $oldValues['assignee_name'] ?? null;
            $reason = $newValues['reason'] ?? null;

            $title = $assignmentAudit->action === 'reassign_report'
                ? 'Reassigned concern'
                : 'Assigned concern';
            $body = $oldAssignee !== null
                ? "From {$oldAssignee} to ".($newAssignee ?? 'Unassigned').'.'
                : 'To '.($newAssignee ?? 'Unassigned').'.';
            if (filled($reason)) {
                $body .= " Reason: {$reason}.";
            }
            if (array_key_exists('office_name', $newValues) && $newValues['office_name'] !== ($oldValues['office_name'] ?? null)) {
                $body .= ' Office: '.($oldValues['office_name'] ?? '—').' → '.($newValues['office_name'] ?? '—').'.';
            }

            $activityEntries->push([
                'at' => $assignmentAudit->created_at,
                'title' => $title,
                'body' => $body,
                'user' => $assignmentAudit->user?->name,
            ]);
        }

        $activityEntries = $activityEntries->sortByDesc('at')->values();
        $photoMismatchReviewed = AuditLog::query()
            ->where('model', Report::class)
            ->where('model_id', $report->id)
            ->where('action', 'photo_mismatch_review')
            ->exists()
            || ($report->photo_mismatch && (bool) $report->aiResult?->photo_mismatch);
        $emergencyFlagReviewed = AuditLog::query()
            ->where('model', Report::class)
            ->where('model_id', $report->id)
            ->where('action', 'emergency_flag_review')
            ->exists();
        $currentUserId = auth()->id();
        $proofConfig = config('reports.proof_photos');
        $referralConfig = config('reports.referrals');
        $infoThreadSummary = $this->infoThreadSummary($report);

        return view('admin.reports.show', compact(
            'report',
            'infoThreadSummary',
            'manualStatuses',
            'categories',
            'offices',
            'externalOffices',
            'letterTemplates',
            'jurisdiction',
            'puroks',
            'routingDecisions',
            'staffUsers',
            'responseTemplates',
            'autoCloseDays',
            'aiConfidenceThreshold',
            'aiConfidenceLowThreshold',
            'actionableDuplicateSuggestions',
            'duplicateCandidates',
            'thread',
            'activityEntries',
            'photoMismatchReviewed',
            'emergencyFlagReviewed',
            'currentUserId',
            'proofConfig',
            'referralConfig',
            'isLinked',
            'primaryConcern',
            'linkedReports',
            'combinedEvidencePhotos',
            'confirmedReferenceLinks'
        ));
    }

    public function photo(Report $report): StreamedResponse
    {
        abort_if(blank($report->photo_path), 404);

        return Storage::disk('local')->response($report->photo_path);
    }

    public function showPhoto(Report $report, ReportPhoto $photo): StreamedResponse
    {
        abort_unless($photo->report_id === $report->id, 404);

        return Storage::disk('local')->response($photo->photo_path);
    }

    public function showProofPhoto(Report $report, ResolutionProof $proof): StreamedResponse
    {
        abort_unless($proof->report_id === $report->id && $proof->photo_path, 404);

        return Storage::disk('local')->response($proof->photo_path);
    }

    public function showProofPhotoImage(Report $report, ReportProofPhoto $proofPhoto, ProofPhotoService $proofPhotoService): StreamedResponse
    {
        abort_unless($proofPhoto->report_id === $report->id, 404);

        return $proofPhotoService->response($proofPhoto);
    }

    public function storeProofPhotos(
        Request $request,
        Report $report,
        ProofPhotoService $proofPhotoService
    ): RedirectResponse {
        $config = config('reports.proof_photos');

        $validated = $request->validate([
            'proof_photos' => ['required', 'array', 'min:1', 'max:'.$config['max_files']],
            'proof_photos.*' => [
                'file',
                'image',
                'mimes:'.$config['mimes'],
                'max:'.$config['max_size_kb'],
            ],
        ], [
            'proof_photos.required' => 'Choose at least one photo to upload.',
            'proof_photos.max' => 'Upload at most '.$config['max_files'].' photos at a time.',
            'proof_photos.*.image' => 'Each proof photo must be an image.',
            'proof_photos.*.mimes' => 'Proof photos must be JPG, PNG, or WebP images.',
            'proof_photos.*.max' => 'Each proof photo must be smaller than '.round($config['max_size_kb'] / 1024).' MB.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        $result = $proofPhotoService->storeMany($report, $validated['proof_photos'], $reviewer);

        $message = 'Proof photo'.($result['stored'] === 1 ? '' : 's').' uploaded.';
        if ($result['skipped'] !== []) {
            $message .= ' Skipped: '.implode(' ', $result['skipped']);
        }

        return back()->with($result['stored'] > 0 ? 'success' : 'error', $message);
    }

    public function deleteProofPhoto(
        Request $request,
        Report $report,
        ReportProofPhoto $proofPhoto,
        ProofPhotoService $proofPhotoService
    ): RedirectResponse {
        abort_unless($proofPhoto->report_id === $report->id, 404);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        $proofPhotoService->delete($report, $proofPhoto, $reviewer);

        return back()->with('success', 'Proof photo deleted.');
    }

    public function editReviewInfo(Request $request, Report $report, ReportReviewService $service): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);
        abort_if($report->reviewWorkspaceStep() === 1 || in_array($report->status, [...Report::CLOSED_STATUSES, 'closed'], true), 422);
        $data = $request->validateWithBag('reviewInfo', [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'urgency' => ['required', Rule::in(['Low', 'Medium', 'High', 'Critical'])],
            'staff_description' => ['required', 'string', 'max:2000'],
            'purok_id' => ['nullable', 'integer', 'exists:puroks,id'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $changed = $service->editInfo($report, $data, $user);

        return back()->with('success', $changed ? 'Review information updated.' : 'No information changed.');
    }

    public function saveDescriptionDecision(Request $request, Report $report, ReportReviewService $service): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);

        $validated = $request->validate([
            'staff_description' => ['required', 'string', 'max:2000'],
            'provenance' => ['required', Rule::in(['ai', 'original', 'staff_edited'])],
        ]);

        $updated = $service->saveDescriptionDecision(
            $report,
            $validated['staff_description'],
            $validated['provenance'],
            $user
        );

        return response()->json([
            'ok' => true,
            'staff_description' => $updated->staff_description,
            'provenance' => $updated->description_provenance,
            'effective_description' => $updated->effectiveDescription(),
        ]);
    }

    public function saveReview(
        Request $request,
        Report $report,
        ReportReviewService $reportReviewService,
        RoutingService $routingService
    ): RedirectResponse {
        abort_if($report->reviewWorkspaceStep() === 3 || ($report->reviewWorkspaceStep() === 2 && ! in_array($request->input('intent'), ['route', 'referral'], true)), 422, 'This review step is locked.');

        $activeCategoryIds = Category::query()
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        $validated = $request->validate([
            'intent' => ['sometimes', Rule::in(['save', 'route', 'referral'])],
            'category_id' => ['required', 'integer', Rule::in($activeCategoryIds)],
            'urgency' => ['required', Rule::in(['Low', 'Medium', 'High', 'Critical'])],
            'staff_description' => ['required', 'string', 'max:2000'],
            'purok_id' => ['nullable', 'integer', Rule::exists('puroks', 'id')],
            'landmark' => ['nullable', 'string', 'max:255'],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('is_active', true)],
            'agency_office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('is_active', true)],
            'authority_mode' => ['nullable', Rule::in(['within', 'beyond'])],
            'referral_letter' => ['nullable', 'string', 'max:20000'],
            'resident_message' => ['nullable', 'string', 'max:1000'],
            'follow_up_owner_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['admin', 'staff'])),
            ],
            'assigned_to' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['admin', 'staff'])),
            ],
            'assign_reason' => ['nullable', 'string', 'max:500'],
            'assignee_instruction' => ['nullable', 'string', 'max:2000'],
            'review_note' => ['nullable', 'string', 'max:1000'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'jurisdiction_status' => ['nullable', 'string', 'in:within,outside,uncertain'],
            'jurisdiction_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'category_id.required' => 'Select a category before saving the review.',
            'category_id.in' => 'The selected category is no longer available. Choose an active category.',
            'urgency.in' => 'Choose a valid urgency level.',
            'staff_description.required' => 'Enter a reviewed description before saving.',
            'staff_description.max' => 'The reviewed description cannot exceed 2,000 characters.',
            'review_note.max' => 'The confirmation note cannot exceed 1,000 characters.',
            'override_reason.max' => 'The override reason cannot exceed 500 characters.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);
        $intent = $validated['intent'] ?? 'save';
        $category = Category::query()->findOrFail((int) $validated['category_id']);
        $officeId = $request->has('office_id')
            ? ($validated['office_id'] ?? null)
            : $report->office_id;
        if ($officeId === null && ($intent === 'referral' || ($validated['authority_mode'] ?? null) === 'beyond') && ! empty($validated['agency_office_id'])) {
            $officeId = (int) $validated['agency_office_id'];
        }
        $assignedTo = $request->has('assigned_to')
            ? ($validated['assigned_to'] ?? null)
            : $report->assigned_to;
        $reviewNote = $request->has('review_note')
            ? ($validated['review_note'] ?? null)
            : $report->review_note;
        if ($intent === 'route' && $officeId === null) {
            $officeId = $routingService->decisionForCategory($category)['office']?->id;
            if ($officeId === null) {
                return back()->withInput()->withErrors([
                    'office_id' => 'Choose an office before confirming and routing this report.',
                ]);
            }
        }
        if ($intent === 'referral' && $officeId === null && ! $request->filled('agency_name')) {
            return back()->withInput()->withErrors([
                'office_id' => 'Choose an agency before preparing the referral.',
            ]);
        }

        try {
            $reportReviewService->save($report, [
                'category_id' => (int) $validated['category_id'],
                'urgency' => $validated['urgency'],
                'staff_description' => $validated['staff_description'],
                'purok_id' => isset($validated['purok_id']) ? (int) $validated['purok_id'] : null,
                'landmark' => $validated['landmark'] ?? null,
                'office_id' => $officeId === null ? null : (int) $officeId,
                'agency_name' => $request->input('agency_name'),
                'save_to_agency_list' => $request->boolean('save_to_agency_list'),
                'assigned_to' => $assignedTo === null ? null : (int) $assignedTo,
                'assign_reason' => $validated['assign_reason'] ?? null,
                'review_note' => $reviewNote,
                'assignee_instruction' => $validated['assignee_instruction'] ?? null,
                'override_reason' => $validated['override_reason'] ?? null,
                'jurisdiction_status' => $validated['jurisdiction_status'] ?? null,
                'jurisdiction_note' => $validated['jurisdiction_note'] ?? null,
                'authority_mode' => $validated['authority_mode'] ?? null,
                'referral_letter' => $validated['referral_letter'] ?? null,
                'resident_message' => $validated['resident_message'] ?? null,
                'follow_up_owner_id' => isset($validated['follow_up_owner_id']) ? (int) $validated['follow_up_owner_id'] : null,
            ], $reviewer, $intent);
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['review' => $exception->getMessage()]);
        }

        $report->refresh();
        $refNo = $report->activeReferral?->reference_no ?? 'REF-NEW';
        $agencyName = $report->activeReferral?->agencyDisplayName() ?? ($report->office?->name ?? 'selected agency');
        $isInSystem = $report->activeReferral?->isInSystem();
        $message = match ([$report->status, $intent]) {
            ['referred', 'referral'] => $isInSystem
                ? "Referral {$refNo} sent in-system to {$agencyName}."
                : "Referral {$refNo} prepared for {$agencyName}. Next action: Transmit endorsement letter to agency.",
            ['referred', 'route'] => "Review saved and report referred to {$agencyName}.",
            'referred' => "Review saved and report referred to {$agencyName}.",
            ['routed', 'route'] => 'Review saved and report routed.',
            default => 'Review saved without routing.',
        };

        return back()->with('success', $message);
    }

    public function assignmentMonitor(Request $request, Report $report): View
    {
        abort_if($report->is_emergency || $report->activeReferral, 404);
        abort_unless(in_array($report->status, ['routed', 'in_progress', 'on_hold', 'needs_info', 'awaiting_confirmation', 'resolved', 'returned_to_staff'], true), 404);

        $thread = AssignmentWorkspace::canCoordinate($request->user()) && $report->assigned_to !== null;

        return view('admin.reports.partials.review.internal-assignment', compact('report', 'thread'));
    }

    public function reviewAiStatus(Report $report): JsonResponse
    {
        $report->load('aiResult');
        $aiResult = $report->aiResult;

        if (in_array($report->ai_status, ['pending', 'processing'], true)) {
            return response()->json(['status' => 'pending']);
        }

        if ($report->ai_status !== 'done' || $aiResult === null || $aiResult->error !== null) {
            return response()->json(['status' => 'unavailable']);
        }

        $category = Category::query()
            ->where('is_active', true)
            ->where('slug', $aiResult->suggested_category)
            ->first(['id', 'name']);

        return response()->json([
            'status' => 'ready',
            'confidence' => $aiResult->confidence,
            'values' => [
                'category' => ['value' => $category?->id, 'label' => $category?->name],
                'urgency' => ['value' => $aiResult->suggested_urgency, 'label' => $aiResult->suggested_urgency],
                'description' => ['value' => $aiResult->summary, 'label' => $aiResult->summary],
                'purok' => ['value' => null, 'label' => null],
                'landmark' => ['value' => null, 'label' => null],
            ],
        ]);
    }

    public function resolveEmergencyFlag(
        Request $request,
        Report $report,
        ReportReviewService $reportReviewService
    ): RedirectResponse {
        abort_if(in_array($report->status, Report::CLOSED_STATUSES, true), 409);

        $validated = $request->validate([
            'confirm' => ['required', 'boolean'],
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        try {
            $reportReviewService->resolveEmergency($report, (bool) $validated['confirm'], $reviewer);
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['emergency' => $exception->getMessage()]);
        }

        return back()->with('success', $validated['confirm']
            ? 'Emergency concern confirmed.'
            : 'Emergency concern cleared; report returned to review.');
    }

    public function resolvePhotoMismatch(Request $request, Report $report): RedirectResponse
    {
        $validated = $request->validate([
            'confirm' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($report, $validated, $request): void {
            $lockedReport = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $aiMismatch = (bool) $lockedReport->aiResult?->photo_mismatch;
            $confirmedMismatch = (bool) $validated['confirm'];
            $lockedReport->photo_mismatch = $confirmedMismatch;
            $lockedReport->save();

            if ($confirmedMismatch !== $aiMismatch) {
                AuditLog::query()->create([
                    'user_id' => $request->user()->id,
                    'action' => 'photo_mismatch_review',
                    'model' => Report::class,
                    'model_id' => $lockedReport->id,
                    'old_values' => ['photo_mismatch' => $aiMismatch],
                    'new_values' => ['photo_mismatch' => $confirmedMismatch],
                ]);
            }
        });

        return back()->with('success', $validated['confirm']
            ? 'Photo mismatch confirmed.'
            : 'Photo mismatch cleared.');
    }

    public function referReport(
        Request $request,
        Report $report,
        ReferralService $referralService
    ): RedirectResponse {
        abort_if(
            $report->is_emergency || $report->status === 'emergency_flagged' || in_array($report->status, ['resolved', 'no_action', 'merged'], true),
            409
        );

        $validated = $request->validate([
            'office_id' => [
                'nullable',
                'integer',
                Rule::exists('offices', 'id')->where('is_external', true)->where('is_active', true),
            ],
            'agency_name' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(! $request->filled('office_id')),
            ],
            'save_to_agency_list' => ['nullable', 'boolean'],
            'note' => ['required', 'string', 'max:500'],
            'referral_letter' => ['nullable', 'string', 'max:20000'],
            'follow_up_owner_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['admin', 'staff'])),
            ],
        ], [
            'office_id.exists' => 'The selected agency is invalid, inactive, or not an external agency.',
            'agency_name.required' => 'Choose an external agency or specify an agency name before preparing the referral.',
        ]);

        try {
            $office = ! empty($validated['office_id'])
                ? Office::query()->where('is_external', true)->where('is_active', true)->findOrFail((int) $validated['office_id'])
                : null;
            $agencyName = $validated['agency_name'] ?? null;
            $saveToList = ! empty($validated['save_to_agency_list']);

            $referral = $referralService->prepareReferral(
                $report,
                $office,
                $request->user(),
                $validated['referral_letter'] ?? null,
                $validated['note'] ?? null,
                isset($validated['follow_up_owner_id']) ? (int) $validated['follow_up_owner_id'] : null,
                $agencyName,
                $saveToList
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['office_id' => $e->getMessage()]);
        }

        $agencyDisplayName = $office?->name ?? $agencyName ?? $referral->agency_name ?? 'Agency';
        $msg = $referral->isInSystem()
            ? "Report referred to {$agencyDisplayName} (Reference: {$referral->reference_no}). In-system referral sent."
            : "Report referred to {$agencyDisplayName} (Reference: {$referral->reference_no}). Next action: transmit endorsement.";

        return back()->with('success', $msg);
    }

    public function markDuplicate(
        Request $request,
        Report $report,
        ReportLinkService $linkService
    ): RedirectResponse {
        abort_if($report->is_emergency || $report->status === 'emergency_flagged', 409);

        $validated = $request->validate([
            'candidate_id' => [
                'required',
                'integer',
                Rule::exists('reports', 'id')->where(fn ($query) => $query->where('id', '!=', $report->id)),
            ],
            'primary_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $reason = trim((string) ($validated['reason'] ?? $validated['note'] ?? ''));
        if ($reason === '') {
            $reason = 'Linked as duplicate';
        }

        $candidate = Report::findOrFail($validated['candidate_id']);

        // Default primary logic: if primary_id explicitly chosen, use it. Otherwise, default to older or more advanced report.
        $chosenPrimaryId = $validated['primary_id'] ?? null;
        if ((int) $chosenPrimaryId === (int) $candidate->id) {
            $child = $report;
            $primary = $candidate;
        } elseif ((int) $chosenPrimaryId === (int) $report->id) {
            $child = $candidate;
            $primary = $report;
        } else {
            $stageWeight = fn (string $status) => match ($status) {
                'resolved' => 5,
                'in_progress' => 4,
                'routed' => 3,
                'under_review' => 2,
                'submitted' => 1,
                default => 0,
            };

            if ($stageWeight($candidate->status) > $stageWeight($report->status)) {
                $child = $report;
                $primary = $candidate;
            } elseif ($stageWeight($report->status) > $stageWeight($candidate->status)) {
                $child = $candidate;
                $primary = $report;
            } elseif ($candidate->created_at < $report->created_at) {
                $child = $report;
                $primary = $candidate;
            } else {
                $child = $report;
                $primary = $candidate;
            }
        }

        try {
            $linkService->linkAsDuplicate($child, $primary, $reviewer, $reason);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['duplicate' => $e->getMessage()]);
        }

        return back()->with('success', "Concern {$child->tracking_code} successfully linked under primary {$primary->tracking_code}.");
    }

    public function unmerge(
        Request $request,
        Report $report,
        ReportLinkService $linkService
    ): RedirectResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? $validated['note'] ?? ''));
        if ($reason === '') {
            $reason = 'Unlinked by staff';
        }

        try {
            $linkService->unlink($report, $reviewer, $reason);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['unlink' => $e->getMessage()]);
        }

        return back()->with('success', 'Report unlinked and returned to queue as a standalone concern.');
    }

    public function promotePrimary(
        Request $request,
        Report $report,
        ReportLinkService $linkService
    ): RedirectResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $linkService->promoteToPrimary($report, $reviewer, $validated['reason']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['promote' => $e->getMessage()]);
        }

        return back()->with('success', "Report {$report->tracking_code} promoted to primary concern.");
    }

    public function markReference(
        Request $request,
        Report $report,
        ReportLinkService $linkService
    ): RedirectResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $validated = $request->validate([
            'related_id' => ['required', 'integer', Rule::exists('reports', 'id')->where(fn ($q) => $q->where('id', '!=', $report->id))],
            'type' => ['required', Rule::in(['related', 'recurring', 'supplemental'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $related = Report::findOrFail($validated['related_id']);
        $linkService->markReference($report, $related, $reviewer, $validated['type'], $validated['reason']);

        return back()->with('success', 'Reference link recorded successfully.');
    }

    public function reopenAndLink(
        Request $request,
        Report $report,
        ReportLinkService $linkService,
        ReportStatusService $statusService
    ): RedirectResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $validated = $request->validate([
            'primary_id' => ['required', 'integer', Rule::exists('reports', 'id')->where(fn ($q) => $q->where('id', '!=', $report->id))],
            'reopen_reason' => ['required', 'string', 'max:500'],
            'link_reason' => ['required', 'string', 'max:500'],
        ]);

        $primary = Report::findOrFail($validated['primary_id']);
        if (in_array($primary->status, ['resolved', 'no_action'], true)) {
            $statusService->transition($primary, 'reopened', $validated['reopen_reason'], $reviewer);
        }

        $linkService->linkAsDuplicate($report, $primary, $reviewer, $validated['link_reason']);

        return back()->with('success', "Primary reopened and concern {$report->tracking_code} linked as duplicate.");
    }

    public function dismissDuplicate(
        Request $request,
        Report $report,
        int|string|DuplicateSuggestion $suggestion,
        ReportLinkService $linkService
    ): RedirectResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User && $reviewer->isStaff(), 403);

        $suggestionId = is_object($suggestion) ? $suggestion->id : (int) $suggestion;
        $note = $request->input('note');

        $link = ReportLink::query()
            ->where('id', $suggestionId)
            ->where('concern_id', $report->id)
            ->first();

        if ($link) {
            if ($link->status !== ReportLink::STATUS_SUGGESTED) {
                return back()->withErrors(['duplicate' => 'This suggestion has already been decided.']);
            }
            $linkService->dismissSuggestion($link, $reviewer, $note);

            return back()->with('success', 'Duplicate suggestion dismissed.');
        }

        // Fallback for legacy duplicate_suggestions table
        $legacy = DuplicateSuggestion::query()
            ->whereKey($suggestionId)
            ->where('report_id', $report->id)
            ->first();

        if ($legacy) {
            if ($legacy->decision !== 'pending') {
                return back()->withErrors(['duplicate' => 'This suggestion has already been decided.']);
            }

            $legacy->decision = 'dismissed';
            $legacy->decided_by = $reviewer->id;
            $legacy->save();

            AuditLog::create([
                'user_id' => $reviewer->id,
                'action' => 'dismiss_duplicate_suggestion',
                'model' => Report::class,
                'model_id' => $report->id,
                'old_values' => ['decision' => 'pending'],
                'new_values' => [
                    'decision' => 'dismissed',
                    'suggestion_id' => $legacy->id,
                    'candidate_id' => $legacy->candidate_id,
                    'decided_by' => $reviewer->id,
                    'note' => $note,
                ],
            ]);

            return back()->with('success', 'Duplicate suggestion dismissed.');
        }

        abort(404);
    }

    public function retryAiAnalysis(
        Report $report,
        GeminiService $geminiService
    ): RedirectResponse {
        abort_unless(in_array($report->ai_status, ['pending', 'failed'], true) && $report->reviewed_at === null, 409);

        try {
            $geminiService->analyze($report);
        } catch (Throwable $exception) {
            Log::error('Retrying report AI analysis failed unexpectedly.', [
                'report_id' => $report->id,
                'exception' => $exception::class,
            ]);

            return back()->with('error', 'AI analysis could not be retried. You can continue manual review.');
        }

        return back()->with('success', $report->fresh()->ai_status === 'done'
            ? 'AI analysis completed.'
            : 'AI remains unavailable. You can continue manual review.');
    }

    public function cancelAiAnalysis(Report $report): RedirectResponse
    {
        if (in_array($report->ai_status, ['pending', 'processing'], true)) {
            $report->forceFill(['ai_status' => 'failed'])->save();
        }

        return back()->with('success', 'AI analysis stopped. You can continue manual review.');
    }

    public function updateStatus(
        Request $request,
        Report $report,
        RoutingService $routingService,
        PriorityService $priorityService,
        ReportStatusService $statusService,
        ReportAssignmentService $assignmentService
    ): RedirectResponse {
        $allowedStatuses = $report->is_emergency
            ? ['under_review', 'no_action', 'in_progress']
            : Report::MANUAL_STATUSES;

        $validated = $request->validate([
            'status' => ['required', Rule::in($allowedStatuses)],
            'note' => [
                Rule::requiredIf(
                    in_array($request->input('status'), ['no_action', 'referred', 'merged'], true)
                    || ($report->is_emergency && $request->input('status') === 'in_progress')
                ),
                'nullable',
                'string',
                'max:500',
            ],
            'no_action_reason' => [
                Rule::requiredIf($request->input('status') === 'no_action'),
                'nullable',
                Rule::in(ReportStatus::noActionReasons()),
            ],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('is_active', true)],
        ], [
            'note.required' => 'A note is required for this status change.',
            'no_action_reason.required' => 'A reason code is required when taking no action.',
        ]);

        if (! $report->is_emergency && in_array($validated['status'], ['in_progress', 'awaiting_confirmation', 'resolved'], true)) {
            $this->authorizeAssignmentWork($request, $report);
        }

        if ($validated['status'] === 'no_action' && ! $report->canTakeNoAction()) {
            return back()->withErrors(['status' => 'Cannot take no action on this report in its current state.'])->withInput();
        }

        try {
            DB::transaction(function () use ($report, $validated, $request, $routingService, $priorityService, $statusService, $assignmentService) {
                $toStatus = $validated['status'];
                $note = $validated['note'] ?? null;
                $officeId = $validated['office_id'] ?? null;

                if ($officeId !== null) {
                    $assignmentService->assertOfficeEligible((int) $officeId);
                }

                if ($toStatus === ReportStatus::AWAITING_CONFIRMATION && ! $report->proofPhotos()->exists()) {
                    throw new \InvalidArgumentException('At least one proof photo is required before awaiting confirmation.');
                }

                if ($report->is_emergency && $toStatus === 'in_progress') {
                    AuditLog::query()->create([
                        'user_id' => $request->user()->id,
                        'action' => 'emergency_handled_internally',
                        'model' => Report::class,
                        'model_id' => $report->id,
                        'old_values' => ['status' => $report->status, 'is_emergency' => true],
                        'new_values' => ['status' => 'in_progress', 'note' => $note],
                    ]);
                }

                if ($report->is_emergency) {
                    $report->office_id = null;
                    $report->priority_score = 0;
                } else {
                    if ($officeId) {
                        $report->office_id = $officeId;
                    } elseif ($report->category) {
                        $recommendedOffice = $routingService->recommendedOffice($report->category);
                        $report->office_id = $recommendedOffice?->id ?? $report->office_id;
                    }

                    $report->priority_score = $priorityService->calculate($report);
                }

                $report->save();

                $office = Office::find($report->office_id);
                if (! $report->is_emergency && $toStatus === 'routed' && $report->category && $office && $office->is_external) {
                    $routingService->createReferral($report, $office, $request->user());
                }

                $extra = [];
                if ($toStatus === ReportStatus::NO_ACTION) {
                    $extra['no_action_reason'] = $validated['no_action_reason'] ?? null;
                }

                $statusService->transition($report, $toStatus, $note, $request->user(), $extra);
            });
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()])->withInput();
        }

        return back()->with('success', 'Report status updated successfully.');
    }

    public function assign(
        Request $request,
        Report $report,
        ReportAssignmentService $assignmentService
    ): RedirectResponse {
        $validated = $request->validate([
            'assigned_to' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', ['admin', 'staff'])),
            ],
            'assign_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            DB::transaction(fn () => $assignmentService->update(
                Report::query()->lockForUpdate()->findOrFail($report->id),
                $actor,
                ['assigned_to' => $validated['assigned_to'] ?? null],
                $validated['assign_reason'] ?? null
            ));
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['assigned_to' => $exception->getMessage()])->withInput();
        }

        $assigneeName = $report->fresh()->assignee?->name ?? 'Unassigned';

        return back()->with('success', "Report assigned to: {$assigneeName}.");
    }

    public function storeInfoRequest(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse|JsonResponse {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'user_id' => ['nullable', 'integer'],
        ]);

        $infoRequest = $report->infoRequests()->create([
            'requested_by' => $request->user()->id,
            'question' => $validated['question'],
        ]);

        $statusService->transition(
            $report,
            ReportStatus::NEEDS_INFO,
            'Information requested from resident: '.str($validated['question'])->limit(120),
            $request->user()
        );

        event(new InfoRequested($report, $infoRequest));

        // Chat-modal clients send with Accept: application/json and append the
        // message without reloading; normal form posts keep the redirect flow.
        if ($request->expectsJson()) {
            $scopedUserId = $request->input('user_id') ? (int) $request->input('user_id') : null;

            return response()->json([
                'report_status' => $report->fresh()->status,
                'summary' => $this->infoThreadSummary($report, $scopedUserId),
                'messages' => $this->infoThreadMessages($report, $scopedUserId),
            ], 201);
        }

        return back()->with('success', 'Information requested from resident. Status set to Needs Info.');
    }

    /**
     * JSON thread for the "Ask Reporter for More Info" chat modal. Also marks
     * resident replies as seen so the queue badge can show unread counts.
     */
    public function infoThread(Request $request, Report $report): JsonResponse
    {
        $userId = $request->query('user_id');
        $scopedUserId = $userId ? (int) $userId : null;

        if ($request->boolean('seen')) {
            $this->markInfoThreadSeen($report, $scopedUserId);
        }

        return response()->json([
            'report' => [
                'id' => $report->id,
                'tracking_code' => $report->tracking_code,
                'reporter_name' => $report->reporter_name,
                'category' => $report->category?->name,
                'status' => $report->status,
                'status_label' => Report::STATUSES[$report->status] ?? $report->status,
                'description' => $report->description,
                'purok' => $report->purok?->name,
            ],
            'summary' => $this->infoThreadSummary($report, $scopedUserId),
            'messages' => $this->infoThreadMessages($report, $scopedUserId),
        ]);
    }

    /**
     * @return array{count: int, awaiting_reply: bool, unread: int}
     */
    public function infoThreadSummary(Report $report, ?int $userId = null): array
    {
        $query = $report->infoRequests()->orderBy('created_at');
        if ($userId !== null) {
            $query->where('requested_by', $userId);
        }
        $requests = $query->with('requester:id,name')->get();
        $last = $requests->last();
        $awaitingReply = $last !== null && $last->responded_at === null;

        return [
            'count' => $requests->count(),
            'awaiting_reply' => $awaitingReply,
            'unread' => $this->unreadInfoReplyCount($report, $requests, $userId),
        ];
    }

    /**
     * Staff questions and resident replies, oldest first, shaped for the chat log.
     *
     * @return array<int, array{id: int, sender: string, sender_name: string, text: string, at: string}>
     */
    private function infoThreadMessages(Report $report, ?int $userId = null): array
    {
        $messages = [];
        $query = $report->infoRequests()->orderBy('created_at')->orderBy('id');
        if ($userId !== null) {
            $query->where('requested_by', $userId);
        }
        $requests = $query->with('requester:id,name')->get();

        foreach ($requests as $request) {
            $messages[] = [
                'id' => 'q'.$request->id,
                'sender' => 'staff',
                'sender_name' => $request->requester?->name ?? 'Staff',
                'text' => (string) $request->question,
                'at' => optional($request->created_at)->toIso8601String() ?? now()->toIso8601String(),
            ];

            if ($request->responded_at && $request->response) {
                $messages[] = [
                    'id' => 'r'.$request->id,
                    'sender' => 'resident',
                    'sender_name' => 'Resident',
                    'text' => (string) $request->response,
                    'at' => optional($request->responded_at)->toIso8601String() ?? now()->toIso8601String(),
                ];
            }
        }

        return $messages;
    }

    /** Resident replies newer than the staff member's last seen marker. */
    private function unreadInfoReplyCount(Report $report, ?iterable $requests = null, ?int $userId = null): int
    {
        $sessionKey = 'info_thread_seen.'.$report->id.($userId ? '.'.$userId : '');
        $seenAt = session($sessionKey) ?? session('info_thread_seen.'.$report->id);
        $requests ??= ($userId ? $report->infoRequests()->where('requested_by', $userId)->whereNotNull('responded_at')->get() : $report->infoRequests()->whereNotNull('responded_at')->get());

        return collect($requests)
            ->filter(fn ($request) => $request->responded_at !== null && $request->response)
            ->filter(fn ($request) => $seenAt === null || $request->responded_at->gt($seenAt))
            ->count();
    }

    private function markInfoThreadSeen(Report $report, ?int $userId = null): void
    {
        $query = $report->infoRequests()
            ->whereNotNull('responded_at')
            ->orderByDesc('responded_at');
        if ($userId !== null) {
            $query->where('requested_by', $userId);
        }
        $latestReply = $query->value('responded_at');

        if ($latestReply !== null) {
            $sessionKey = 'info_thread_seen.'.$report->id.($userId ? '.'.$userId : '');
            session([$sessionKey => $latestReply]);
        }
    }

    public function storeInternalNote(Request $request, Report $report): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
        ]);

        $report->internalNotes()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        return back()->with('success', 'Internal note saved.');
    }

    public function proposeResolution(
        Request $request,
        Report $report,
        ReportStatusService $statusService,
        ProofPhotoService $proofPhotoService
    ): RedirectResponse {
        $this->authorizeAssignmentWork($request, $report);
        $proofConfig = config('reports.proof_photos');

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
            // Legacy single-photo input; kept until the new multi-upload is verified.
            'no_photo_reason' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'proof_photos' => ['nullable', 'array', 'max:'.$proofConfig['max_files']],
            'proof_photos.*' => [
                'file',
                'image',
                'mimes:'.$proofConfig['mimes'],
                'max:'.$proofConfig['max_size_kb'],
            ],
        ], [
            'proof_photos.max' => 'Upload at most '.$proofConfig['max_files'].' photos at a time.',
            'proof_photos.*.image' => 'Each proof photo must be an image.',
            'proof_photos.*.mimes' => 'Proof photos must be JPG, PNG, or WebP images.',
            'proof_photos.*.max' => 'Each proof photo must be smaller than '.round($proofConfig['max_size_kb'] / 1024).' MB.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        $staffMode = setting('closure_mode', 'resident_confirmation') === 'staff_verification';
        $assigneeResolution = $request->routeIs('assignments.resolve');
        $direct = $staffMode && $request->input('resolution_action') === 'direct';
        if ($staffMode) {
            abort_unless($reviewer->is_active && in_array($reviewer->role, ['admin', 'staff'], true), 403);
            abort_unless(in_array($report->status, ['routed', 'in_progress', 'on_hold'], true), 422);
        }
        if ($direct) {
            abort_unless(($reviewer->isAdmin() || $report->reviewed_by === $reviewer->id)
                && ($report->assigned_to === null || $report->assigned_to === $reviewer->id), 403);
        }
        $requireProof = ! $assigneeResolution && (! $staffMode || config('reports.staff_resolution_requires_proof', true));

        $files = array_values($validated['proof_photos'] ?? []);
        if ($assigneeResolution && $files === [] && blank($validated['no_photo_reason'] ?? null)) {
            throw ValidationException::withMessages(['no_photo_reason' => 'Upload a proof photo or explain why one is unavailable.']);
        }
        if ($requireProof && $files === [] && ! $report->proofPhotos()->exists()) {
            throw ValidationException::withMessages([
                'proof_photos' => 'Upload at least one proof photo before proposing resolution.',
            ]);
        }

        $storedPhotoPath = null;
        $storedProofPaths = [];

        try {
            if ($request->hasFile('photo')) {
                $storedPhotoPath = $request->file('photo')->store('resolution_proofs', 'local');
            }

            $proof = DB::transaction(function () use (
                $report,
                $validated,
                $reviewer,
                $storedPhotoPath,
                $proofPhotoService,
                $statusService,
                $files,
                &$storedProofPaths,
                $requireProof,
                $staffMode,
                $assigneeResolution,
                $direct
            ): ResolutionProof {
                $proof = $report->resolutionProofs()->create([
                    'user_id' => $reviewer->id,
                    'note' => $validated['note'],
                    'photo_path' => $storedPhotoPath,
                    'no_photo_reason' => $assigneeResolution && $files === [] ? ($validated['no_photo_reason'] ?? null) : null,
                ]);

                if ($files !== []) {
                    $result = $proofPhotoService->storeMany($report, $files, $reviewer);
                    $storedProofPaths = $result['paths'];
                }

                if ($requireProof && ! $report->proofPhotos()->exists()) {
                    throw ValidationException::withMessages([
                        'proof_photos' => 'Upload at least one valid proof photo before proposing resolution.',
                    ]);
                }

                $statusService->transition(
                    $report,
                    $direct ? ReportStatus::RESOLVED : ReportStatus::AWAITING_CONFIRMATION,
                    $direct ? 'Barangay staff resolved this concern.' : ($staffMode ? 'Resolution submitted for review.' : 'Resolution proposed with proof: '.str($validated['note'])->limit(120)),
                    $reviewer,
                    $staffMode ? ['visible_to_resident' => $direct] : [],
                    staffResolution: $staffMode,
                    assigneeResolution: $assigneeResolution
                );

                return $proof;
            });
        } catch (Throwable $exception) {
            if ($storedPhotoPath !== null) {
                Storage::disk('local')->delete($storedPhotoPath);
            }
            foreach ($storedProofPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            if ($exception instanceof \InvalidArgumentException) {
                return back()->withErrors(['status' => $exception->getMessage()])->withInput();
            }

            throw $exception;
        }

        if ($staffMode) {
            return back()->with('success', $direct ? 'Concern resolved.' : 'Resolution submitted for staff verification.');
        }

        event(new ResolutionProposed($report, $proof));

        return back()->with('success', 'Resolution proposed. Case status updated to Awaiting Confirmation.');
    }

    public function closeManually(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($report->status === ReportStatus::AWAITING_CONFIRMATION, 422, 'Only reports awaiting confirmation can be verified and closed.');

        $assignedBy = DB::table('report_assignment_history')
            ->where('active_report_id', $report->id)
            ->value('sent_by');

        $canVerify = $user->isAdmin()
            || ($user->role === 'staff' && $report->reviewed_by === $user->id)
            || ($user->role === 'staff' && (int) $assignedBy > 0 && (int) $assignedBy === (int) $user->id)
            || ($user->role === 'staff' && $user->hasPermission('reports.assign'));

        abort_unless($canVerify, 403, 'Final confirmation is restricted to the assigning official, review officer, or administrators.');

        $action = $request->input('verification_action', 'close');
        if ($action === 'rework') {
            $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
            $statusService->transition($report, ReportStatus::IN_PROGRESS, $reason, $user, ['visible_to_resident' => false]);

            return back()->with('success', 'Concern returned for rework.');
        }

        $noPhotoReason = $report->resolutionProofs()->latest('id')->value('no_photo_reason');
        abort_if(config('reports.staff_resolution_requires_proof', true) && ! $report->proofPhotos()->exists() && blank($noPhotoReason), 422);

        $justification = $request->input('justification') ?: 'Barangay staff verified the resolution and closed this concern.';

        $previousStatus = $report->status;
        DB::transaction(function () use ($report, $previousStatus, $justification, $user, $statusService): void {
            $statusService->transition(
                $report,
                ReportStatus::RESOLVED,
                $justification,
                $user,
                ['visible_to_resident' => true]
            );

            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'verify_close_report',
                'model' => Report::class,
                'model_id' => $report->id,
                'old_values' => ['status' => $previousStatus],
                'new_values' => ['status' => ReportStatus::RESOLVED, 'justification' => $justification],
            ]);
        });

        return back()->with('success', 'Resolution verified and closed.');
    }

    public function storeUpdate(
        StoreReportUpdateRequest $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        $this->authorizeAssignmentWork($request, $report);
        $validated = $request->validated();
        $user = $request->user();

        $updateType = $validated['update_type'];
        $updateTypeConfig = Report::UPDATE_TYPES[$updateType] ?? null;

        if ($request->routeIs('assignments.*') && $updateTypeConfig === null) {
            $targetStatus = 'in_progress';
            $message = ($validated['message'] ?? null) ?: $updateType;
        } else {
            abort_unless($updateTypeConfig !== null, 422);

            $targetStatus = $updateType === 'waiting_materials' && ($request->routeIs('assignments.*') || $request->has('internal_note'))
                ? 'on_hold'
                : $updateTypeConfig['status'];
            $message = ($validated['message'] ?? null) ?: ($updateTypeConfig['template'] ?? null);
        }
        $expectedDate = $validated['expected_completion_date'] ?? null;
        $splitMessages = $request->routeIs('assignments.*') || $request->has('internal_note');
        $visibleToResident = $splitMessages ? filled($validated['message'] ?? null) : $request->boolean('visible_to_resident', true);
        if ($splitMessages) {
            $message = $validated['message'] ?? null;
        }

        DB::transaction(function () use (
            $request,
            $report,
            $targetStatus,
            $message,
            $user,
            $validated,
            $expectedDate,
            $visibleToResident,
            $statusService
        ): void {
            $storedAttachments = [];
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photoFile) {
                    if ($photoFile && $photoFile->isValid()) {
                        $storedAttachments[] = $photoFile->store('progress_photos', 'public');
                    }
                }
            }

            $extra = [
                'update_type' => $validated['update_type'],
                'expected_completion_date' => $expectedDate,
                'visible_to_resident' => $visibleToResident,
                'office_id' => $report->office_id,
                'attachments' => $storedAttachments,
                'internal_note' => $validated['internal_note'] ?? null,
                'on_behalf_of_id' => $report->assigned_to !== $user->id ? $report->assigned_to : null,
            ];
            if ($targetStatus === ReportStatus::NO_ACTION) {
                $extra['no_action_reason'] = ReportStatus::REASON_CANNOT_RESOLVE;
            }

            $statusService->transition(
                $report,
                $targetStatus,
                $message,
                $user,
                $extra
            );
        });

        return back()->with('success', 'Progress update posted successfully.');
    }

    public function withdrawRouting(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && ($user->isAdmin() || $user->isStaff()), 403);
        abort_unless($report->canWithdrawRouting(), 422, 'Cannot withdraw routing for this report in its current state.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'A reason is required to withdraw routing.',
            'reason.min' => 'The reason must be at least 5 characters.',
        ]);

        $reason = $validated['reason'];
        $fromStatus = $report->status;
        $oldAssignee = $report->assigned_to;
        $oldOffice = $report->office_id;

        DB::transaction(function () use ($report, $reason, $user, $statusService, $fromStatus, $oldAssignee, $oldOffice) {
            $report->assigned_to = null;
            $report->office_id = null;
            $report->reviewed_at = null;
            $report->save();

            $statusService->transition(
                $report,
                'under_review',
                $reason,
                $user,
                [
                    'update_type' => 'status_note',
                    'note' => "Routing withdrawn: {$reason}",
                    'visible_to_resident' => false,
                ]
            );

            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'routing_withdrawn',
                'model' => Report::class,
                'model_id' => $report->id,
                'old_values' => [
                    'status' => $fromStatus,
                    'assigned_to' => $oldAssignee,
                    'office_id' => $oldOffice,
                ],
                'new_values' => [
                    'status' => 'under_review',
                    'assigned_to' => null,
                    'office_id' => null,
                    'reason' => $reason,
                ],
            ]);
        });

        return back()->with('success', 'Routing has been withdrawn. Concern returned to triage review.');
    }

    public function returnToStaff(Request $request, Report $report, ReportStatusService $statusService): RedirectResponse
    {
        $this->authorizeAssignmentWork($request, $report);
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && ($user->isAdmin() || $user->role === 'staff'), 403);
        abort_unless($statusService->canTransition($report->status, 'returned_to_staff'), 422);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
        $statusService->transition($report, 'returned_to_staff', null, $user, ['internal_note' => $reason, 'visible_to_resident' => false]);

        return back()->with('success', 'Concern returned to the staff review queue.');
    }

    private function authorizeAssignmentWork(Request $request, Report $report): void
    {
        abort_if(! $request->routeIs('assignments.*') && $report->assigned_to !== null
            && $report->office()->where('is_internal', true)->where('is_external', false)->exists(), 403);
    }

    public function reopenReport(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['admin', 'staff'], true), 403);

        $allowedReopen = [ReportStatus::RESOLVED, ReportStatus::NO_ACTION];
        abort_unless(in_array($report->status, $allowedReopen, true), 422);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'A reason is required to reopen this report.',
            'reason.min' => 'The reopen reason must be at least 5 characters.',
        ]);

        $oldStatus = $report->status;
        $oldReason = $report->no_action_reason;

        if ($oldStatus === ReportStatus::NO_ACTION) {
            AuditLog::query()->create([
                'user_id' => $user->id,
                'action' => 'resume_no_action_report',
                'model' => Report::class,
                'model_id' => $report->id,
                'old_values' => ['status' => ReportStatus::NO_ACTION, 'no_action_reason' => $oldReason],
                'new_values' => ['status' => ReportStatus::IN_PROGRESS, 'reason' => $validated['reason']],
            ]);
        }

        $statusService->transition(
            $report,
            ReportStatus::IN_PROGRESS,
            'Report reopened by staff: '.$validated['reason'],
            $user,
            [
                'visible_to_resident' => setting('closure_mode', 'resident_confirmation') !== 'staff_verification',
                'office_id' => $report->office_id,
            ]
        );

        return back()->with('success', 'Report reopened back to In Progress.');
    }

    public function bulkConfirm(
        Request $request,
        RoutingService $routingService,
        PriorityService $priorityService,
        ReportStatusService $statusService
    ): RedirectResponse {
        $validated = $request->validate([
            'report_ids' => ['required', 'array'],
            'report_ids.*' => ['integer', 'exists:reports,id'],
        ]);

        $threshold = (float) Setting::value('ai_confidence_threshold', 0.8);
        $confirmed = 0;

        foreach ($validated['report_ids'] as $id) {
            $report = Report::query()->with(['category', 'aiResult', 'duplicateSuggestions', 'audio'])->find($id);
            if (! $report) {
                continue;
            }
            $ai = $report->aiResult;
            $hasPendingDuplicates = ReportLink::query()
                ->where('concern_id', $report->id)
                ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
                ->where('status', ReportLink::STATUS_SUGGESTED)
                ->exists()
                || DuplicateSuggestion::query()
                    ->where('report_id', $report->id)
                    ->where('decision', 'pending')
                    ->exists();

            $ready = $report->ai_status === 'done' && $ai && $ai->error === null
                && (float) $ai->confidence >= $threshold
                && $report->category_id && $report->urgency
                && $report->getRecommendedOffice() && ! $report->is_emergency
                && ! $report->hasUnverifiedAudio()
                && ! $hasPendingDuplicates;
            if (! $ready) {
                continue;
            }

            DB::transaction(function () use ($report, $routingService, $priorityService, $statusService, $request) {
                if (! $report->office_id && $report->category) {
                    $recommendedOffice = $routingService->recommendedOffice($report->category);
                    $report->office_id = $recommendedOffice?->id;
                }
                $report->priority_score = $priorityService->calculate($report);
                $report->save();
                $statusService->transition($report, 'routed', 'Confirmed and routed via bulk review.', $request->user());
            });
            $confirmed++;
        }

        return back()->with('success', "Confirmed and routed {$confirmed} report(s).");
    }

    /**
     * Bulk quick actions from the queue's selection bar: assign to me or a
     * status change. Every row runs through the same services (audit logs and
     * status logs stay intact); disallowed transitions are skipped per row.
     */
    public function bulkAction(
        Request $request,
        RoutingService $routingService,
        PriorityService $priorityService,
        ReportStatusService $statusService,
        ReportAssignmentService $assignmentService
    ): RedirectResponse {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['assign_me', 'status'])],
            'report_ids' => ['required', 'array', 'min:1'],
            'report_ids.*' => ['integer', 'exists:reports,id'],
            'status' => ['nullable', Rule::in(Report::MANUAL_STATUSES)],
            'note' => ['nullable', 'string', 'max:500'],
            'assign_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ($validated['action'] === 'assign_me') {
            $assignmentService->authorize($user);
            $needsReason = Report::query()
                ->whereIn('id', $validated['report_ids'])
                ->whereNotNull('assigned_to')
                ->where('assigned_to', '!=', $user->id)
                ->exists();
            if ($needsReason && blank($validated['assign_reason'] ?? null)) {
                return back()->withErrors(['assign_reason' => 'Provide a reason for reassigning reports that already have an assignee.'])->withInput();
            }
        }

        if ($validated['action'] === 'status' && ($validated['status'] ?? null) === null) {
            return back()->withErrors(['status' => 'Choose a status for the selected reports.']);
        }

        $note = $validated['note'] ?? null;
        $reason = $validated['assign_reason'] ?? null;
        $changed = 0;
        $skipped = 0;

        foreach (Report::query()->whereIn('id', $validated['report_ids'])->get() as $report) {
            try {
                if ($validated['action'] === 'assign_me') {
                    $didChange = $assignmentService->update($report, $user, ['assigned_to' => $user->id], $reason);
                    if ($didChange || $report->fresh()->assigned_to === $user->id) {
                        $changed++;
                    }
                } else {
                    $toStatus = $validated['status'];

                    if ($toStatus === ReportStatus::AWAITING_CONFIRMATION && ! $report->proofPhotos()->exists()) {
                        throw new \InvalidArgumentException('At least one proof photo is required before awaiting confirmation.');
                    }

                    $report->office_id = $report->office_id
                        ?? ($report->category ? $routingService->recommendedOffice($report->category)?->id : null);
                    $report->priority_score = $priorityService->calculate($report);
                    $report->save();

                    $office = Office::find($report->office_id);
                    if ($toStatus === 'routed' && $report->category && $office && $office->is_external) {
                        $this->createLegacyReferral($report, $office, $user, $routingService);
                    }

                    $extra = [];
                    if ($toStatus === ReportStatus::NO_ACTION) {
                        $extra['no_action_reason'] = $request->input('no_action_reason', ReportStatus::REASON_CANNOT_RESOLVE);
                    }

                    $statusService->transition($report, $toStatus, $note, $user, $extra);
                }
                if ($validated['action'] === 'status') {
                    $changed++;
                }
            } catch (\InvalidArgumentException) {
                $skipped++;
            }
        }

        $message = $validated['action'] === 'assign_me'
            ? "Assigned {$changed} report(s) to you."
            : "Updated status for {$changed} report(s).";

        if ($skipped > 0) {
            $message .= " {$skipped} skipped (invalid transition).";
        }

        return back()->with('success', $message);
    }

    /** Legacy referral creation kept only for the routed-to-external case. */
    private function createLegacyReferral(Report $report, Office $office, User $user, RoutingService $routingService): void
    {
        $routingService->createReferral($report, $office, $user);
    }

    /** CSV export of the current queue (same filters, no pagination). */
    public function export(Request $request): StreamedResponse
    {
        $validated = $this->validateQueueFilters($request);

        $statusFilter = $validated['status'] ?? null;
        $emergencyOnly = ($validated['emergency'] ?? null) === '1';
        $currentStage = $validated['stage'] ?? 'all';
        $assignedToFilter = $validated['assigned_to'] ?? null;

        if ($statusFilter !== null && $statusFilter !== 'all' && $statusFilter !== 'emergency_flagged') {
            $currentStage = $this->stageForStatus($statusFilter) ?? $currentStage;
        }

        $query = $this->queueQuery($validated, $currentStage, $statusFilter, $emergencyOnly, $assignedToFilter);
        // The CSV export is for staff use, so reporter details are allowed here
        // (they stay out of the queue table per the privacy policy).
        $query->addSelect('reporter_name');
        $this->applyQueueOrder($query, $validated);

        $filename = 'calarian-reports-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Tracking code', 'Description', 'Category', 'Reporter', 'Purok', 'Status',
                'Urgency', 'Priority', 'Assignee', 'Submitted', 'Due',
            ]);

            $query->chunk(500, function ($reports) use ($out): void {
                foreach ($reports as $report) {
                    fputcsv($out, [
                        $report->tracking_code,
                        $report->summary ?: $report->description,
                        $report->category?->name ?? '',
                        $report->is_anonymous ? 'Anonymous' : ($report->reporter_name ?? ''),
                        $report->purok?->name ?? '',
                        Report::STATUSES[$report->status] ?? $report->status,
                        $report->urgency ?? '',
                        $report->priority_score ?? '',
                        $report->assignee?->name ?? '',
                        optional($report->created_at)->format('Y-m-d H:i:s'),
                        optional($report->due_at)->format('Y-m-d H:i:s'),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function acceptReview(
        Request $request,
        Report $report,
        ReportReviewService $reportReviewService,
        ReportStatusService $statusService
    ): RedirectResponse {
        abort_if($report->reviewWorkspaceStep() !== 1, 422, 'Triage is locked.');
        $activeCategoryIds = Category::query()->where('is_active', true)->pluck('id')->all();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::in($activeCategoryIds)],
            'urgency' => ['required', Rule::in(['Low', 'Medium', 'High', 'Critical'])],
            'staff_description' => ['required', 'string', 'max:2000'],
            'purok_id' => ['nullable', 'integer', Rule::exists('puroks', 'id')],
            'landmark' => ['nullable', 'string', 'max:255'],
        ], [
            'category_id.required' => 'Select a category before saving the review.',
            'urgency.required' => 'Select an urgency before saving the review.',
            'staff_description.required' => 'Enter a reviewed description before saving.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        $aiResult = $report->aiResult;
        $photoMismatch = $aiResult?->photo_mismatch ?? (bool) $report->photo_mismatch;
        $isEmergency = $aiResult?->emergency_flag ?? (bool) $report->is_emergency;

        $reportReviewService->save($report, [
            'category_id' => (int) $validated['category_id'],
            'urgency' => $validated['urgency'],
            'staff_description' => $validated['staff_description'],
            'photo_mismatch' => $photoMismatch,
            'is_emergency' => $isEmergency,
            'review_note' => null,
            'purok_id' => $validated['purok_id'] ?? $report->purok_id,
            'landmark' => $validated['landmark'] ?? $report->landmark,
        ], $reviewer);

        $report->refresh();
        if (in_array($report->status, ['submitted', 'reopened'], true)) {
            try {
                $statusService->transition($report, 'under_review', 'Review accepted by '.$reviewer->name, $reviewer);
            } catch (Throwable $e) {
                // ignore if not allowed
            }
        }

        return back()->with('success', 'Review accepted.');
    }

    public function routeReport(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        abort_if($report->reviewWorkspaceStep() === 3, 422, 'Routing is locked. Use Reassign to change responsibility.');
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        if ($report->hasUnverifiedAudio()) {
            return back()->with('error', 'Voice report needs verification. Listen to the recording and confirm or enter what was said before routing.');
        }

        if (! $report->category_id || ! $report->urgency) {
            return back()->withErrors(['category_id' => 'Category and urgency are required before routing.'])->withInput();
        }

        $validated = $request->validate([
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('is_active', true)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', ['admin', 'staff']))],
            'assign_reason' => ['nullable', 'string', 'max:500'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $recommended = $report->category ? app(RoutingService::class)->recommendedOffice($report->category) : null;
        $oldOfficeId = $report->office_id;
        $oldAssignedTo = $report->assigned_to;

        $newOfficeId = $validated['office_id'] ?: ($recommended?->id ?? $report->office_id);
        $newAssignedTo = array_key_exists('assigned_to', $validated) && $validated['assigned_to'] !== null
            ? (int) $validated['assigned_to']
            : $report->assigned_to;

        $canAssign = $reviewer->hasPermission(ReportAssignmentService::PERMISSION);
        if ($newAssignedTo === null && $recommended !== null && $canAssign) {
            $newAssignedTo = $reviewer->id;
        }

        $report->review_note = $validated['review_note'] ?? $report->review_note;

        if ($newOfficeId !== $oldOfficeId || $newAssignedTo !== $oldAssignedTo) {
            try {
                $assignmentService = app(ReportAssignmentService::class);
                $assignmentService->update(
                    $report,
                    $reviewer,
                    ['office_id' => $newOfficeId, 'assigned_to' => $newAssignedTo],
                    $validated['assign_reason'] ?? null,
                    null,
                    true
                );
            } catch (\InvalidArgumentException $exception) {
                return back()->withErrors(['assign' => $exception->getMessage()])->withInput();
            }
        } else {
            $report->office_id = $newOfficeId;
            $report->assigned_to = $newAssignedTo;
            $report->save();
        }

        if ($oldOfficeId !== $report->office_id) {
            AuditLog::query()->create([
                'user_id' => $reviewer->id,
                'action' => 'office_override',
                'model' => Report::class,
                'model_id' => $report->id,
                'old_values' => ['office_id' => $oldOfficeId],
                'new_values' => ['office_id' => $report->office_id],
            ]);
        }

        try {
            $statusService->transition($report, 'routed', ($validated['review_note'] ?? null) ?: 'Confirmed and routed by staff.', $reviewer);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Confirmed and routed.');
    }

    public function acceptAndRoute(
        Request $request,
        Report $report,
        ReportReviewService $reportReviewService,
        ReportStatusService $statusService,
        RoutingService $routingService
    ): RedirectResponse {
        // perform accept then route in one request
        $request->merge([]);
        $this->acceptReview($request, $report, $reportReviewService, $statusService);
        $report->refresh();
        $this->routeReport($request, $report, $statusService);

        return back()->with('success', 'Accepted and routed.');
    }

    public function escalate(
        Request $request,
        Report $report,
        ReportStatusService $statusService
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $report->escalated_at = now();
        $report->save();

        $statusService->transition(
            $report,
            $report->status,
            'Case escalated: '.($validated['reason'] ?: 'Escalated due to overdue SLA.'),
            $request->user()
        );

        return back()->with('success', 'Case has been escalated.');
    }
}
