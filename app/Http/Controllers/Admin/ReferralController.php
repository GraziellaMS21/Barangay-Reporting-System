<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartnerAgency;
use App\Models\Referral;
use App\Models\ReferralUpdate;
use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReferralService;
use App\Services\SharedReferralService;
use App\Services\SignatoryResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unified Referrals and routing tracking for both internal barangay offices
 * (Mode A) and external agencies (Mode B).
 */
class ReferralController extends Controller
{
    public function __construct(private readonly ReferralService $referralService) {}

    public function index(Request $request): View
    {
        $allowedStatuses = array_unique(array_merge(
            ['all'],
            array_keys(Referral::STATUSES),
            array_keys(Report::STATUSES)
        ));

        $validated = $request->validate([
            'type' => ['nullable', Rule::in(['all', 'internal', 'external'])],
            'status' => ['nullable', Rule::in($allowedStatuses)],
            'partner_agency_id' => ['nullable', 'integer', Rule::exists('partner_agencies', 'id')],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $typeFilter = $validated['type'] ?? 'all';
        $statusFilter = $validated['status'] ?? 'all';
        $agencyFilter = $validated['partner_agency_id'] ?? null;
        $search = $validated['search'] ?? null;

        $partnerAgencies = PartnerAgency::query()
            ->with(['users' => fn ($q) => $q->where('is_active', true)->select('id', 'name', 'email', 'partner_agency_id', 'role', 'is_active')])
            ->withCount(['referrals', 'categories', 'routingRules', 'users', 'agencyRegistrations'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $selectedAgency = $agencyFilter !== null
            ? $partnerAgencies->firstWhere('id', (int) $agencyFilter)
            : null;

        $items = collect();

        // 1. External agency referrals (Mode B)
        if ($typeFilter === 'all' || $typeFilter === 'external') {
            $referralQuery = Referral::query()
                ->with([
                    'report.category:id,name',
                    'case:id,case_number',
                    'partnerAgency:id,name',
                    'followUpOwner:id,name',
                    'preparedBy:id,name',
                ])
                ->latest('id');

            if ($statusFilter !== 'all') {
                $referralQuery->where('status', $statusFilter);
            }

            if ($agencyFilter !== null) {
                $referralQuery->where('partner_agency_id', (int) $agencyFilter);
            }

            if ($search) {
                $referralQuery->where(function ($q) use ($search) {
                    $q->where('reference_no', 'like', "%{$search}%")
                        ->orWhereHas('report', fn ($rq) => $rq->where('tracking_code', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"))
                        ->orWhereHas('case', fn ($cq) => $cq->where('case_number', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%"));
                });
            }

            foreach ($referralQuery->get() as $referral) {
                $ownerName = $referral->followUpOwner?->name
                    ?? $referral->preparedBy?->name
                    ?? 'Unassigned';

                $items->push([
                    'kind' => 'external',
                    'id' => $referral->id,
                    'report_id' => $referral->report_id,
                    'reference_no' => $referral->reference_no ?? 'Not assigned',
                    'tracking_code' => $referral->report?->tracking_code ?? $referral->case?->case_number,
                    'type_label' => 'External',
                    'partner_agency_id' => $referral->partner_agency_id,
                    'agency_name' => $referral->agencyDisplayName(),
                    'category_name' => $referral->report?->category?->name ?? ($referral->case ? 'Lupon Case' : 'General'),
                    'urgency' => $referral->report?->urgency ?? 'Normal',
                    'status' => $referral->status,
                    'status_label' => Referral::STATUSES[$referral->status] ?? $referral->status,
                    'routed_or_sent_at' => $referral->sent_at,
                    'routed_or_sent_empty' => 'Not sent',
                    'follow_up_at' => $referral->follow_up_at,
                    'is_overdue' => $referral->isOverdue(),
                    'owner_name' => $ownerName,
                    'url' => $referral->report_id ? route('admin.reports.show', $referral->report_id) : ($referral->case_id ? route('admin.cases.show', $referral->case_id) : '#'),
                    'sort_at' => $referral->sent_at ?? $referral->created_at,
                    'model' => $referral,
                ]);
            }
        }

        // 2. Internal barangay routed reports (Mode A — assigned directly to staff users)
        if (($typeFilter === 'all' || $typeFilter === 'internal') && $agencyFilter === null) {
            $internalQuery = Report::query()
                ->with([
                    'category:id,name',
                    'assignee:id,name,position',
                    'statusLogs' => fn ($q) => $q->where('to_status', 'routed')->latest('id'),
                ])
                ->whereNotNull('assigned_to')
                ->whereIn('status', ['routed', 'in_progress', 'needs_info', 'awaiting_confirmation', 'resolved', 'no_action'])
                ->latest('id');

            if ($statusFilter !== 'all') {
                $internalQuery->where('status', $statusFilter);
            }

            if ($search) {
                $internalQuery->where(function ($q) use ($search) {
                    $q->where('tracking_code', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            foreach ($internalQuery->get() as $report) {
                $routedLog = $report->statusLogs->first();
                $routedAt = $routedLog?->created_at ?? $report->reviewed_at ?? $report->created_at;
                $isOverdue = $report->due_at !== null
                    && $report->due_at->isPast()
                    && ! in_array($report->status, Report::CLOSED_STATUSES, true);

                $items->push([
                    'kind' => 'internal',
                    'id' => $report->id,
                    'report_id' => $report->id,
                    'reference_no' => $report->tracking_code,
                    'tracking_code' => $report->tracking_code,
                    'type_label' => 'Within barangay',
                    'partner_agency_id' => null,
                    'agency_name' => $report->assignee?->position_label ?? 'Barangay Staff',
                    'category_name' => $report->category?->name ?? 'General',
                    'urgency' => $report->urgency ?? 'Normal',
                    'status' => $report->status,
                    'status_label' => Report::STATUSES[$report->status] ?? $report->status,
                    'routed_or_sent_at' => $routedAt,
                    'routed_or_sent_empty' => 'Not routed',
                    'follow_up_at' => $report->due_at,
                    'is_overdue' => $isOverdue,
                    'owner_name' => $report->assignee?->name ?? 'Unassigned',
                    'url' => route('admin.reports.show', $report),
                    'sort_at' => $routedAt ?? $report->created_at,
                    'model' => $report,
                ]);
            }
        }

        $sorted = $items->sortByDesc(fn (array $row) => $row['sort_at']?->getTimestamp() ?? 0)->values();
        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $referrals = new LengthAwarePaginator(
            $sorted->forPage($currentPage, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $statusOptions = [
            'External referrals' => Referral::STATUSES,
            'Within barangay reports' => [
                'routed' => Report::STATUSES['routed'],
                'in_progress' => Report::STATUSES['in_progress'],
                'needs_info' => Report::STATUSES['needs_info'],
                'awaiting_confirmation' => Report::STATUSES['awaiting_confirmation'],
                'resolved' => Report::STATUSES['resolved'],
                'no_action' => Report::STATUSES['no_action'],
            ],
        ];

        // Compute overdue from the ACTUAL items collection so KPI and row badges always agree
        $overdueCount = $items->filter(fn (array $row) => $row['is_overdue'] && $row['follow_up_at'])->count();

        $metrics = [
            'totalAgencies' => $partnerAgencies->count(),
            'activeInternalReports' => $items->where('kind', 'internal')->count(),
            'activeExternalReferrals' => $items->where('kind', 'external')->count(),
            'overdueCases' => $overdueCount,
        ];

        $staffUsers = User::query()
            ->whereIn('role', ['admin', 'staff'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'position']);

        $tab = $request->input('tab', 'referrals');

        return view('admin.referrals.index', compact(
            'referrals',
            'partnerAgencies',
            'selectedAgency',
            'typeFilter',
            'statusFilter',
            'agencyFilter',
            'search',
            'statusOptions',
            'metrics',
            'staffUsers',
            'tab'
        ));
    }

    /** Printable referral letter (Print / Save as PDF). */
    public function letter(Referral $referral, SignatoryResolver $signatoryResolver): View
    {
        $referral->load(['report.purok', 'report.category', 'partnerAgency', 'case']);
        $signatories = $signatoryResolver->forDocument('referral_letter', now());
        $signatoriesConfirmed = ! empty($signatories) && collect($signatories)->every(fn (array $s): bool => ! empty($s['is_confirmed']));
        $settingsConfirmed = Setting::whereIn('key', ['barangay.name', 'barangay.hall_address'])
            ->where('is_confirmed', false)
            ->doesntExist();

        return view('admin.referrals.letter', [
            'referral' => $referral,
            'report' => $referral->report,
            'partnerAgency' => $referral->partnerAgency,
            'signatories' => $signatories,
            'isConfirmed' => $signatoriesConfirmed && $settingsConfirmed,
        ]);
    }

    public function markSent(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($referral->isOpen(), 409, 'This referral is already closed.');

        $validated = $request->validate([
            'sent_at' => ['nullable', 'date'],
            'sent_via' => ['nullable', Rule::in(array_keys(Referral::SENT_VIA))],
            'follow_up_at' => ['nullable', 'date'],
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);
        $oldStatus = $referral->status;

        $referral = $this->referralService->markSent(
            $referral,
            $reviewer,
            $validated['sent_at'] ?? null,
            $validated['sent_via'] ?? null,
            $validated['follow_up_at'] ?? null
        );

        $auditLogger->log(
            $reviewer,
            'referral.marked_sent',
            $referral,
            ['status' => $oldStatus],
            [
                'status' => 'sent',
                'sent_at' => $referral->sent_at?->toDateTimeString(),
                'sent_via' => $referral->sent_via,
                'follow_up_at' => $referral->follow_up_at?->toDateString(),
            ]
        );

        return back()->with('success', 'Referral '.$referral->reference_no.' marked as sent. Follow-up scheduled for '
            .$referral->follow_up_at?->format('M d, Y').'.');
    }

    public function storeUpdate(Request $request, Referral $referral): RedirectResponse
    {
        abort_unless($referral->isOpen(), 409, 'This referral is already closed.');

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
            'channel' => ['required', Rule::in(array_keys(Referral::CHANNELS))],
            'occurred_at' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(Referral::UPDATE_TARGET_STATUSES)],
            'agency_reference_no' => ['nullable', 'string', 'max:100'],
            'visible_to_resident' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ], [
            'note.required' => 'Describe what the agency reported.',
            'channel.required' => 'Choose how the update was received.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('referral_updates', 'public');
        }

        $update = $this->referralService->logUpdate(
            $referral,
            $reviewer,
            $validated['note'],
            $validated['channel'],
            $validated['occurred_at'] ?? null,
            $photoPath,
            $validated['agency_reference_no'] ?? null,
            $validated['status'] ?? null,
            (bool) ($validated['visible_to_resident'] ?? true)
        );

        return back()->with('success', 'Referral update logged for '.$referral->reference_no
            .($update->visible_to_resident ? ' and shared with the resident.' : ' (internal only).'));
    }

    public function close(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($referral->isOpen(), 409, 'This referral is already closed.');

        $validated = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(Referral::OUTCOMES))],
            'note' => ['required', 'string', 'max:2000'],
        ], [
            'outcome.required' => 'Choose the referral outcome.',
            'note.required' => 'Add a short note explaining the outcome.',
        ]);

        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 403);
        $oldStatus = $referral->status;

        $referral = $this->referralService->close($referral, $reviewer, $validated['outcome'], $validated['note']);

        $auditLogger->log(
            $reviewer,
            'referral.closed',
            $referral,
            ['status' => $oldStatus],
            ['status' => 'closed', 'outcome' => $validated['outcome'], 'note' => $validated['note']]
        );

        $reportStatus = $referral->report?->status;
        $successMsg = match ($reportStatus) {
            'in_progress' => 'Referral closed as resolved. The report is now in progress awaiting barangay site verification and proof photos.',
            'resolved' => 'Referral closed as resolved. The report is now resolved.',
            default => 'Referral closed ('.$validated['outcome'].'). The parent record stays open for follow-up.',
        };

        return back()->with('success', $successMsg);
    }

    public function updatePhoto(Referral $referral, ReferralUpdate $update): StreamedResponse
    {
        abort_unless($update->referral_id === $referral->id && $update->photo_path, 404);

        if (Storage::disk('public')->exists($update->photo_path)) {
            return Storage::disk('public')->response($update->photo_path);
        }

        abort_unless(Storage::disk('local')->exists($update->photo_path), 404);

        return Storage::disk('local')->response($update->photo_path);
    }

    public function destroy(Referral $referral): RedirectResponse
    {
        abort_unless($referral->isOpen(), 409);

        $referral->delete();

        return back()->with('success', 'Referral deleted.');
    }

    /**
     * Update referral status and optionally reopen parent record if returned/declined.
     */
    public function updateStatus(Request $request, Referral $referral, SharedReferralService $sharedReferralService): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:prepared,sent,acknowledged,action_taken,returned,declined,resolved,closed'],
            'returned_reason' => ['nullable', 'string', 'max:1000'],
            'agency_reference_no' => ['nullable', 'string', 'max:100'],
            'outcome' => ['nullable', 'string', 'max:50'],
            'reopen_record' => ['nullable', 'boolean'],
        ]);

        $sharedReferralService->updateReferralStatus($referral, $validated['status'], $validated, $request->user());

        return back()->with('success', "Referral status updated to {$validated['status']}.");
    }
}
