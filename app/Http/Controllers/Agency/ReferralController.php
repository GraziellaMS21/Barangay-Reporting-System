<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\ReferralAttachment;
use App\Models\ReferralUpdate;
use App\Models\ReportThreadMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReferralService;
use App\Services\ReportStatusService;
use App\Support\AssignmentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReferralController extends Controller
{
    private const ACTIVE_STATUSES = ['sent', 'acknowledged', 'action_taken', 'in_progress', 'on_hold'];

    private function assignedReferrals(Request $request): Builder
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403);

        return AssignmentWorkspace::visibleItems(Referral::query(), $user)->where('status', '!=', 'prepared');
    }

    public function dashboard(Request $request): View
    {
        $base = $this->assignedReferrals($request);
        $now = now()->toImmutable();
        $finished = (clone $base)->where('status', 'closed')->where('outcome', 'resolved');
        $statusCounts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = $statusCounts->sum();
        $resolved = $finished->count();
        $metrics = [
            ['Total reports assigned', $total, 'inbox'],
            ['Finished / resolved', $resolved, 'circle-check'],
            ['Pending / in progress', $statusCounts->only(self::ACTIVE_STATUSES)->sum(), 'clock'],
            ['Overdue reports', (clone $base)->whereIn('status', self::ACTIVE_STATUSES)
                ->where(fn (Builder $dates) => $dates->where('expected_completion_date', '<', $now->toDateString())
                    ->orWhere(fn (Builder $followUp) => $followUp->whereNull('expected_completion_date')->where('follow_up_at', '<', $now)))
                ->count(), 'calendar-xmark'],
            ['Completion rate', ($total ? round(100 * $resolved / $total, 1) : 0).'%', 'percent'],
            ['Assigned this month', (clone $base)->whereBetween('sent_at', [$now->startOfMonth(), $now])->count(), 'calendar-days'],
            ['Assigned this week', (clone $base)->whereBetween('sent_at', [$now->startOfWeek(), $now])->count(), 'calendar-week'],
        ];
        $months = collect(range(5, 0))->map(fn (int $offset) => $now->startOfMonth()->subMonths($offset));
        $received = $this->monthlyCounts(clone $base, 'sent_at', $months->first(), $now);
        $completed = $this->monthlyCounts($finished, 'closed_at', $months->first(), $now);
        $categories = Referral::query()->whereIn('referrals.id', (clone $base)->select('id'))
            ->leftJoin('reports', 'reports.id', '=', 'referrals.report_id')
            ->leftJoin('categories', 'categories.id', '=', 'reports.category_id')
            ->selectRaw("case when referrals.case_id is not null and referrals.report_id is null then 'Barangay Case' else coalesce(categories.name, 'Uncategorized') end as category_label, count(*) as total")
            ->groupBy('category_label')->orderByDesc('total')->orderBy('category_label')->pluck('total', 'category_label');
        $charts = [
            ['Reports by status', 'doughnut', [
                'labels' => $statusCounts->keys()->map(fn (string $status) => Referral::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status)))->all(),
                'counts' => $statusCounts->values()->all(),
            ]],
            ['Received and finished by month', 'line', [
                'labels' => $months->map(fn ($month) => $month->format('M Y'))->all(),
                'counts' => $months->map(fn ($month) => $received[$month->format('Y-m')] ?? 0)->all(),
                'label' => 'Received',
                'comparison' => $months->map(fn ($month) => $completed[$month->format('Y-m')] ?? 0)->all(),
            ]],
            ['Reports by category', 'horizontal-bar', ['labels' => $categories->keys()->all(), 'counts' => $categories->values()->all()]],
        ];
        $recent = (clone $base)->with(['report.category', 'case'])->latest('sent_at')->latest('id')->limit(5)->get();

        return view('agency.referrals.dashboard', compact('metrics', 'charts', 'recent'));
    }

    private function monthlyCounts(Builder $query, string $column, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $query->whereBetween($column, [$start, $end])
            ->selectRaw("substr($column, 1, 7) as month_key, count(*) as total")
            ->groupBy('month_key')->pluck('total', 'month_key')->all();
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:120']]);
        $status = $filters['status'] ?? 'active';
        $search = trim($filters['q'] ?? '');

        $base = $this->assignedReferrals($request);
        $query = (clone $base)->with(['report.category', 'report.purok'])->latest();
        $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
            ->where('reference_no', 'like', '%'.$search.'%')
            ->orWhere('referral_text', 'like', '%'.$search.'%')
            ->orWhereHas('report', fn (Builder $report) => $report->where('tracking_code', 'like', '%'.$search.'%'))
            ->orWhereHas('case', fn (Builder $case) => $case->where('case_number', 'like', '%'.$search.'%'))));

        if ($status === 'active') {
            $query->whereIn('status', self::ACTIVE_STATUSES);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        $referrals = $query->paginate(20)->withQueryString();

        $counts = $base->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts['all'] = $counts->sum();
        $counts['active'] = $counts->only(self::ACTIVE_STATUSES)->sum();

        return view('agency.referrals.index', compact('referrals', 'counts', 'status', 'search'));
    }

    public function show(Request $request, Referral $referral, AuditLogger $auditLogger): View
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');

        // Enforce agency scoping
        if ($referral->office_id !== $user->office_id && $referral->agency_id !== $user->office_id) {
            abort(403, 'Unauthorized access to this referral.');
        }

        $referral->load(['report.category', 'report.purok', 'updates.user', 'attachments.uploadedBy', 'case']);

        $auditLogger->log(
            $request->user(),
            'agency.viewed_referral',
            $referral,
            [],
            ['reference_no' => $referral->reference_no]
        );

        return view('agency.referrals.show', compact('referral'));
    }

    public function update(Request $request, Referral $referral, AuditLogger $auditLogger, ReferralService $referralService): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');

        if ($referral->office_id !== $user->office_id && $referral->agency_id !== $user->office_id) {
            abort(403, 'Unauthorized access to this referral.');
        }

        if ($referral->status === 'returned_to_staff' || $referral->status === 'closed') {
            return redirect()->route('agency.referrals.show', $referral)->with('error', 'This referral is closed or returned to the barangay and is currently read-only.');
        }

        $actionType = $request->input('action_type');

        if ($actionType === 'acknowledge') {
            $validated = $request->validate([
                'agency_reference_no' => ['nullable', 'string', 'max:100'],
            ]);

            $referralService->acknowledge($referral, $request->user(), $validated['agency_reference_no'] ?? null);

            $auditLogger->log(
                $request->user(),
                'agency.acknowledged_referral',
                $referral->fresh(),
                ['status' => 'sent'],
                ['status' => 'acknowledged']
            );

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Referral receipt successfully acknowledged.');
        }

        if ($actionType === 'return_to_barangay') {
            $reasonInput = $request->input('reason') ?? $request->input('note');
            $request->merge(['reason' => $reasonInput, 'note' => $reasonInput]);

            $validated = $request->validate([
                'reason' => ['required', 'string', 'min:5', 'max:1000'],
                'note' => ['nullable', 'string', 'max:1000'],
            ], [
                'reason.required' => 'Provide a specific reason for returning this referral to the barangay.',
                'reason.min' => 'The reason must be at least 5 characters.',
            ]);

            $returnReason = $validated['reason'] ?? $validated['note'];
            $referralService->returnToBarangay($referral, $request->user(), $returnReason);

            $auditLogger->log(
                $request->user(),
                'agency.returned_referral',
                $referral->fresh(),
                [],
                ['status' => 'returned_to_staff', 'reason' => $returnReason]
            );

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Referral returned to barangay.');
        }

        if ($actionType === 'decline') {
            $validated = $request->validate([
                'note' => ['required', 'string', 'min:5', 'max:1000'],
            ], [
                'note.required' => 'Provide a specific reason for declining or declaring inability to accept this referral.',
                'note.min' => 'The reason must be at least 5 characters.',
            ]);

            $referralService->close($referral, $request->user(), 'declined', $validated['note']);

            $auditLogger->log(
                $request->user(),
                'agency.declined_referral',
                $referral->fresh(),
                [],
                ['status' => 'closed', 'outcome' => 'declined', 'reason' => $validated['note']]
            );

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Referral declined.');
        }

        if ($actionType === 'action_taken' || $actionType === 'log_update') {
            $photoConfig = config('reports.proof_photos');
            $validated = $request->validate([
                'note' => ['required', 'string', 'min:5', 'max:2000'],
                'visible_to_resident' => ['nullable', 'boolean'],
                'internal_note' => ['nullable', 'string', 'max:2000'],
                'update_type' => ['nullable', 'string', 'max:100'],
                'expected_completion_date' => ['nullable', 'date', 'after_or_equal:today'],
                'photos' => ['nullable', 'array', 'max:'.$photoConfig['max_files']],
                'photos.*' => ['required', 'image', 'mimes:'.$photoConfig['mimes'], 'max:'.$photoConfig['max_size_kb']],
            ]);

            $visibleToResident = $request->boolean('visible_to_resident', true);

            $this->recordWithPhotos($referral, $request->user(), $validated['photos'] ?? [], 'Progress photo', function () use ($referral, $validated, $request, $auditLogger, $visibleToResident): void {
                $oldStatus = $referral->status;
                $updatePayload = [
                    'status' => 'action_taken',
                ];
                if (! empty($validated['expected_completion_date'])) {
                    $updatePayload['expected_completion_date'] = $validated['expected_completion_date'];
                }
                $referral->update($updatePayload);

                $noteText = filled($validated['update_type'] ?? null) && ! str_starts_with($validated['note'], "[{$validated['update_type']}]")
                    ? "[{$validated['update_type']}] {$validated['note']}"
                    : $validated['note'];

                ReferralUpdate::create([
                    'referral_id' => $referral->id,
                    'user_id' => $request->user()->id,
                    'note' => $noteText,
                    'channel' => 'portal',
                    'occurred_at' => now(),
                    'visible_to_resident' => $visibleToResident,
                ]);

                if (! empty($validated['internal_note'])) {
                    ReferralUpdate::create([
                        'referral_id' => $referral->id,
                        'user_id' => $request->user()->id,
                        'note' => 'Internal note: '.$validated['internal_note'],
                        'channel' => 'portal',
                        'occurred_at' => now(),
                        'visible_to_resident' => false,
                    ]);
                }

                if ($referral->report) {
                    $report = $referral->report;
                    if (in_array($report->status, ['referred', 'on_hold'], true)) {
                        app(ReportStatusService::class)->transition(
                            $report,
                            'in_progress',
                            'Agency inspection / response action in progress: '.Str::limit($validated['note'], 120),
                            $request->user()
                        );
                    } else {
                        $timelineNote = $visibleToResident
                            ? 'Agency update from '.$referral->agencyDisplayName().': '.Str::limit($validated['note'], 120)
                            : 'Internal agency update logged by '.$referral->agencyDisplayName().'. (Hidden from resident)';

                        $report->statusLogs()->create([
                            'user_id' => $request->user()->id,
                            'from_status' => $report->status,
                            'to_status' => $report->status,
                            'note' => $timelineNote,
                        ]);
                    }
                }

                $auditLogger->log(
                    $request->user(),
                    'agency.action_taken',
                    $referral,
                    ['status' => $oldStatus],
                    [
                        'status' => 'action_taken',
                        'note' => $validated['note'],
                        'visible_to_resident' => $visibleToResident,
                    ]
                );
            });

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Action taken successfully recorded.');
        }

        if ($actionType === 'on_hold') {
            $validated = $request->validate([
                'reason' => ['required', 'string', 'min:5', 'max:1000'],
                'expected_completion_date' => ['required', 'date', 'after_or_equal:today'],
            ]);

            DB::transaction(function () use ($referral, $validated, $request, $auditLogger) {
                $referral->update([
                    'status' => 'on_hold',
                    'on_hold_reason' => $validated['reason'],
                    'expected_completion_date' => $validated['expected_completion_date'],
                ]);

                ReferralUpdate::create([
                    'referral_id' => $referral->id,
                    'user_id' => $request->user()->id,
                    'note' => "Placed on hold: {$validated['reason']}. Target completion: {$validated['expected_completion_date']}",
                    'channel' => 'portal',
                    'occurred_at' => now(),
                    'visible_to_resident' => false,
                ]);

                if ($referral->report) {
                    app(ReportStatusService::class)->transition(
                        $referral->report,
                        'on_hold',
                        "Placed on hold by {$referral->agencyDisplayName()}: {$validated['reason']}",
                        $request->user()
                    );
                }

                $auditLogger->log(
                    $request->user(),
                    'agency.on_hold',
                    $referral,
                    ['status' => 'on_hold'],
                    ['reason' => $validated['reason'], 'expected_date' => $validated['expected_completion_date']]
                );
            });

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Referral marked as on hold.');
        }

        if ($actionType === 'resolve' || $actionType === 'mark_resolved' || $actionType === 'close') {
            $photoConfig = config('reports.proof_photos');
            $validated = $request->validate([
                'note' => ['required', 'string', 'min:5', $actionType === 'mark_resolved' ? 'max:2000' : 'max:1000'],
                'outcome' => ['nullable', 'in:resolved,declined'],
                'proof_photo' => ['nullable', 'image', 'max:10240'],
                'proof_photos' => ['nullable', 'array', 'max:'.$photoConfig['max_files']],
                'proof_photos.*' => ['required', 'image', 'mimes:'.$photoConfig['mimes'], 'max:'.$photoConfig['max_size_kb']],
                'no_photo_reason' => ['nullable', 'string', 'max:1000'],
            ]);

            $outcome = $validated['outcome'] ?? 'resolved';
            $photos = $validated['proof_photos'] ?? [];
            if ($photos === [] && isset($validated['proof_photo'])) {
                $photos = [$validated['proof_photo']];
            }
            if ($actionType === 'mark_resolved' && $outcome === 'resolved' && $photos === [] && blank($validated['no_photo_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'no_photo_reason' => 'Upload a proof photo or explain why one is unavailable.',
                ]);
            }

            $this->recordWithPhotos($referral, $request->user(), $photos, 'Resolution proof photo', function () use ($referral, $validated, $outcome, $request, $auditLogger): void {
                $closureMode = setting('closure_mode', 'staff_verification');

                $referral->updates()->create([
                    'user_id' => $request->user()->id,
                    'note' => 'Agency resolution: '.$validated['note'],
                    'channel' => 'portal',
                    'occurred_at' => now(),
                    'visible_to_resident' => true,
                ]);

                if (filled($validated['no_photo_reason'] ?? null)) {
                    $referral->updates()->create([
                        'user_id' => $request->user()->id,
                        'note' => 'No proof photo: '.$validated['no_photo_reason'],
                        'channel' => 'portal',
                        'occurred_at' => now(),
                        'visible_to_resident' => false,
                    ]);
                }

                if ($outcome === 'declined') {
                    $referral->update([
                        'status' => 'closed',
                        'outcome' => 'declined',
                        'closed_at' => now(),
                    ]);
                    // Parent report stays referred
                } else {
                    if ($referral->report) {
                        $report = $referral->report;
                        if ($closureMode === 'staff_verification') {
                            $referral->update([
                                'status' => 'closed',
                                'outcome' => 'resolved',
                                'closed_at' => now(),
                            ]);

                            if ($report->status !== 'in_progress') {
                                app(ReportStatusService::class)->transition(
                                    $report,
                                    'in_progress',
                                    "Agency marked as resolved: {$validated['note']} (awaiting barangay verification)",
                                    $request->user()
                                );
                            }

                            // Notify staff follow up owner
                            $recipientId = $referral->follow_up_owner_id ?? $referral->prepared_by;
                            if ($recipientId) {
                                $report->statusLogs()->create([
                                    'user_id' => $request->user()->id,
                                    'notify_user_id' => $recipientId,
                                    'from_status' => 'in_progress',
                                    'to_status' => 'in_progress',
                                    'update_type' => 'agency_resolution_submitted',
                                    'note' => "Agency {$referral->agencyDisplayName()} marked as resolved: {$validated['note']} (awaiting barangay verification)",
                                    'internal_note' => "Agency {$referral->agencyDisplayName()} resolved referral {$referral->reference_no}. Verification required.",
                                    'visible_to_resident' => false,
                                ]);
                            }
                        } else {
                            $referral->update([
                                'status' => 'closed',
                                'outcome' => 'resolved',
                                'closed_at' => now(),
                            ]);

                            app(ReportStatusService::class)->transition(
                                $report,
                                'awaiting_confirmation',
                                "Agency resolved: {$validated['note']}",
                                $request->user()
                            );
                        }
                    } else {
                        $referral->update([
                            'status' => 'closed',
                            'outcome' => $outcome,
                            'closed_at' => now(),
                        ]);
                    }
                }

                $auditLogger->log(
                    $request->user(),
                    'agency.closed_referral',
                    $referral->fresh(),
                    [],
                    ['status' => $referral->status, 'outcome' => $outcome]
                );
            });

            return redirect()->route('agency.referrals.show', $referral)->with('success', 'Referral resolution recorded.');
        }

        return redirect()->route('agency.referrals.show', $referral);
    }

    /** @param array<UploadedFile> $photos */
    private function recordWithPhotos(Referral $referral, User $user, array $photos, string $label, callable $record): void
    {
        $paths = [];

        try {
            DB::transaction(function () use ($referral, $user, $photos, $label, $record, &$paths): void {
                $record();

                foreach (array_values($photos) as $index => $photo) {
                    $path = $photo->store("referral-attachments/{$referral->id}", 'private');
                    throw_if($path === false, \RuntimeException::class, 'Could not store referral photo.');
                    $paths[] = $path;

                    $referral->attachments()->create([
                        'label' => $label.' '.($index + 1),
                        'path' => $path,
                        'uploaded_by' => $user->id,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            if ($paths !== []) {
                Storage::disk('private')->delete($paths);
            }

            throw $exception;
        }
    }

    public function message(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');

        if ($referral->office_id !== $user->office_id && $referral->agency_id !== $user->office_id) {
            abort(403, 'Unauthorized access to this referral.');
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($referral, $validated, $request, $auditLogger) {
            ReferralUpdate::create([
                'referral_id' => $referral->id,
                'user_id' => $request->user()->id,
                'note' => $validated['body'],
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => false,
            ]);

            if ($referral->report) {
                ReportThreadMessage::create([
                    'report_id' => $referral->report->id,
                    'sender_id' => $request->user()->id,
                    'sender_role' => 'agency',
                    'body' => $validated['body'],
                ]);

                $recipientId = $referral->follow_up_owner_id ?? $referral->prepared_by;
                if ($recipientId) {
                    $referral->report->statusLogs()->create([
                        'user_id' => $request->user()->id,
                        'notify_user_id' => $recipientId,
                        'from_status' => $referral->report->status,
                        'to_status' => $referral->report->status,
                        'update_type' => 'agency_coordination_message',
                        'internal_note' => "Coordination message from {$referral->agencyDisplayName()}: ".Str::limit($validated['body'], 100),
                        'visible_to_resident' => false,
                    ]);
                }
            }

            $auditLogger->log(
                $request->user(),
                'agency.message_sent',
                $referral,
                [],
                ['message_length' => strlen($validated['body'])]
            );
        });

        return redirect()->route('agency.referrals.show', $referral)->with('success', 'Note sent to barangay staff.');
    }

    public function downloadAttachment(Request $request, Referral $referral, ReferralAttachment $attachment): StreamedResponse
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');

        if (($referral->office_id !== $user->office_id && $referral->agency_id !== $user->office_id) || $attachment->referral_id !== $referral->id) {
            abort(403, 'Unauthorized access to this attachment.');
        }

        if (! Storage::disk('private')->exists($attachment->path)) {
            abort(404, 'Attachment file not found.');
        }

        return Storage::disk('private')->response($attachment->path, basename($attachment->path));
    }

    public function uploadAttachment(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');

        if ($referral->office_id !== $user->office_id && $referral->agency_id !== $user->office_id) {
            abort(403, 'Unauthorized access to this referral.');
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,txt', 'max:10240'],
        ]);

        $path = $request->file('file')->store("referral-attachments/{$referral->id}", 'private');

        $attachment = ReferralAttachment::create([
            'referral_id' => $referral->id,
            'label' => $validated['label'],
            'path' => $path,
            'uploaded_by' => $request->user()->id,
        ]);

        ReferralUpdate::create([
            'referral_id' => $referral->id,
            'user_id' => $request->user()->id,
            'note' => "Attached document: {$validated['label']}",
            'channel' => 'portal',
            'occurred_at' => now(),
            'visible_to_resident' => true,
        ]);

        $auditLogger->log(
            $request->user(),
            'agency.uploaded_attachment',
            $referral,
            [],
            ['attachment_id' => $attachment->id, 'label' => $validated['label']]
        );

        return back()->with('success', 'Document attachment uploaded successfully.');
    }
}
