<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\ReferralAttachment;
use App\Models\ReferralUpdate;
use App\Services\AuditLogger;
use App\Services\ReferralService;
use App\Support\AssignmentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReferralController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if(! $user->office_id || ! $user->office?->is_active, 403, 'Your partner agency account is inactive or unassigned.');
        $status = $request->query('status', 'active');

        $query = AssignmentWorkspace::visibleItems(Referral::query(), $user)->with(['report.category', 'report.purok'])->latest();

        if ($status === 'active') {
            $query->whereIn('status', ['sent', 'acknowledged', 'action_taken']);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        $referrals = $query->paginate(20)->withQueryString();

        $counts = [
            'active' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->whereIn('status', ['sent', 'acknowledged', 'action_taken'])->count(),
            'sent' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->where('status', 'sent')->count(),
            'acknowledged' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->where('status', 'acknowledged')->count(),
            'action_taken' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->where('status', 'action_taken')->count(),
            'closed' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->where('status', 'closed')->count(),
            'all' => AssignmentWorkspace::visibleItems(Referral::query(), $user)->count(),
        ];

        return view('agency.referrals.index', compact('referrals', 'counts', 'status'));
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
            $validated = $request->validate([
                'note' => ['required', 'string', 'min:5', 'max:2000'],
                'visible_to_resident' => ['nullable', 'boolean'],
                'internal_note' => ['nullable', 'string', 'max:2000'],
            ]);

            $visibleToResident = $request->boolean('visible_to_resident', true);

            DB::transaction(function () use ($referral, $validated, $request, $auditLogger, $visibleToResident, $referralService) {
                $oldStatus = $referral->status;
                $referral->update([
                    'status' => 'action_taken',
                ]);

                ReferralUpdate::create([
                    'referral_id' => $referral->id,
                    'user_id' => $request->user()->id,
                    'note' => $validated['note'],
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
                        app(\App\Services\ReportStatusService::class)->transition(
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
                    app(\App\Services\ReportStatusService::class)->transition(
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
            $validated = $request->validate([
                'note' => ['required', 'string', 'min:5', 'max:1000'],
                'outcome' => ['nullable', 'in:resolved,declined'],
                'proof_photo' => ['nullable', 'image', 'max:10240'],
            ]);

            $outcome = $validated['outcome'] ?? 'resolved';

            DB::transaction(function () use ($referral, $validated, $outcome, $request, $auditLogger) {
                $closureMode = setting('closure_mode', 'staff_verification');

                // Handle proof photo if uploaded
                if ($request->hasFile('proof_photo') && $referral->report) {
                    $photoPath = $request->file('proof_photo')->store('proof_photos', 'public');
                    $referral->report->proofPhotos()->create([
                        'photo_path' => $photoPath,
                        'caption' => 'Resolution proof from agency: '.$request->user()->name,
                    ]);
                }

                $referral->updates()->create([
                    'user_id' => $request->user()->id,
                    'note' => 'Agency resolution: '.$validated['note'],
                    'channel' => 'portal',
                    'occurred_at' => now(),
                    'visible_to_resident' => true,
                ]);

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
                                app(\App\Services\ReportStatusService::class)->transition(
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

                            app(\App\Services\ReportStatusService::class)->transition(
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
                \App\Models\ReportThreadMessage::create([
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
