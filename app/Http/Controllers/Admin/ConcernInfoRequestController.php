<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConcernInfoRequest;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ConcernInfoRequestController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(Request $request, Report $report): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);

        $validated = $request->validate([
            'form_type' => ['required', Rule::in([ConcernInfoRequest::TYPE_BLOTTER, ConcernInfoRequest::TYPE_COMPLAINT])],
        ]);

        $formType = $validated['form_type'];

        [$infoLink, $plainToken] = DB::transaction(function () use ($report, $formType, $user): array {
            $report->concernInfoRequests()
                ->where('form_type', $formType)
                ->where('status', ConcernInfoRequest::STATUS_PENDING)
                ->update(['status' => ConcernInfoRequest::STATUS_CANCELLED]);

            [$plain, $hash] = ConcernInfoRequest::generateTokenPair();

            $created = $report->concernInfoRequests()->create([
                'form_type' => $formType,
                'token_hash' => $hash,
                'status' => ConcernInfoRequest::STATUS_PENDING,
                'expires_at' => now()->addDays(7),
                'created_by' => $user->id,
            ]);

            $this->audit->log($user, 'concern_info_request.created', $report, [], [
                'concern_info_request_id' => $created->id,
                'form_type' => $formType,
                'expires_at' => $created->expires_at->toIso8601String(),
            ]);

            return [$created, $plain];
        });

        $url = route('respond.show', ['token' => $plainToken]);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $infoLink->id,
                'form_type' => $infoLink->form_type,
                'status' => $infoLink->status,
                'url' => $url,
                'expires_at' => $infoLink->expires_at->toIso8601String(),
            ], 201);
        }

        return back()->with('success', 'New intake link generated. Copy or send it from Ask Reporter for More Info.');
    }

    public function cancel(Request $request, Report $report, ConcernInfoRequest $infoLink): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);
        abort_unless($infoLink->report_id === $report->id, 404);

        if ($infoLink->status === ConcernInfoRequest::STATUS_PENDING) {
            $infoLink->update(['status' => ConcernInfoRequest::STATUS_CANCELLED]);

            $this->audit->log($user, 'concern_info_request.cancelled', $report, [
                'status' => ConcernInfoRequest::STATUS_PENDING,
            ], [
                'concern_info_request_id' => $infoLink->id,
                'status' => ConcernInfoRequest::STATUS_CANCELLED,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $infoLink->status]);
        }

        return back()->with('success', 'Intake link cancelled.');
    }
}
