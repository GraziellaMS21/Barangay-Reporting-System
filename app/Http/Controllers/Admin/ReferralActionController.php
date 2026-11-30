<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\ReferralAttachment;
use App\Models\ReferralUpdate;
use App\Services\AuditLogger;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReferralActionController extends Controller
{
    /**
     * Dispatch referral to external agency portal.
     */
    public function send(Request $request, Referral $referral, ReferralService $referralService, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($referral->isOpen(), 409, 'This referral is already closed.');
        $oldStatus = $referral->status;

        DB::transaction(function () use ($referral, $oldStatus, $request, $referralService, $auditLogger) {
            $referralService->markSent($referral, $request->user(), now()->toDateTimeString(), 'portal');

            ReferralUpdate::create([
                'referral_id' => $referral->id,
                'user_id' => $request->user()->id,
                'note' => 'Referral officially transmitted to agency portal by '.$request->user()->name,
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => true,
            ]);

            $auditLogger->log(
                $request->user(),
                'referral.sent_to_portal',
                $referral,
                ['status' => $oldStatus],
                ['status' => 'sent', 'sent_via' => 'portal', 'sent_at' => now()->toDateTimeString()]
            );
        });

        $followUp = $referral->fresh()->follow_up_at?->format('M d, Y');
        return back()->with('success', "Referral {$referral->reference_no} sent to agency portal. Follow-up scheduled for {$followUp}.");
    }

    /**
     * Store staff message/reply in referral updates thread.
     */
    public function storeMessage(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'visible_to_resident' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($referral, $validated, $request, $auditLogger) {
            ReferralUpdate::create([
                'referral_id' => $referral->id,
                'user_id' => $request->user()->id,
                'note' => $validated['body'],
                'channel' => 'portal',
                'occurred_at' => now(),
                'visible_to_resident' => $request->boolean('visible_to_resident', false),
            ]);

            $auditLogger->log(
                $request->user(),
                'referral.staff_message',
                $referral,
                [],
                ['length' => strlen($validated['body'])]
            );
        });

        return back()->with('success', 'Message posted to referral thread.');
    }

    public function downloadAttachment(Referral $referral, ReferralAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->referral_id === $referral->id, 404);

        if (! Storage::disk('private')->exists($attachment->path)) {
            abort(404, 'Attachment file not found.');
        }

        return Storage::disk('private')->response($attachment->path, basename($attachment->path));
    }

    public function uploadAttachment(Request $request, Referral $referral, AuditLogger $auditLogger): RedirectResponse
    {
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
            'note' => "Staff attached document: {$validated['label']}",
            'channel' => 'portal',
            'occurred_at' => now(),
            'visible_to_resident' => false,
        ]);

        $auditLogger->log(
            $request->user(),
            'referral.uploaded_attachment',
            $referral,
            [],
            ['attachment_id' => $attachment->id, 'label' => $validated['label']]
        );

        return back()->with('success', 'Document attachment uploaded to referral.');
    }

    public function withdraw(Request $request, Referral $referral, ReferralService $referralService): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $referralService->withdraw($referral, $request->user(), $validated['reason']);

        return back()->with('success', 'Referral withdrawn. Report returned to staff for rerouting.');
    }

    public function switchToManual(Request $request, Referral $referral, ReferralService $referralService): RedirectResponse
    {
        $referralService->switchToManual($referral, $request->user(), $request->input('reason'));

        return back()->with('success', 'Referral tracking switched to manual.');
    }

    public function verifyAndClose(Request $request, Referral $referral, ReferralService $referralService): RedirectResponse
    {
        $referralService->verifyAndClose($referral, $request->user(), $request->input('note'));

        return back()->with('success', 'Report resolution verified and closed.');
    }

    public function returnForRework(Request $request, Referral $referral, ReferralService $referralService): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $referralService->returnForRework($referral, $request->user(), $validated['reason']);

        return back()->with('success', 'Referral returned to agency for rework.');
    }

    public function updateLetter(Request $request, Referral $referral, ReferralService $referralService): RedirectResponse
    {
        $validated = $request->validate([
            'referral_text' => ['required', 'string', 'max:20000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $referralService->updateLetter($referral, $validated['referral_text'], $request->user(), $validated['reason'] ?? null);

        return back()->with('success', 'Endorsement letter updated and new version recorded.');
    }
}
