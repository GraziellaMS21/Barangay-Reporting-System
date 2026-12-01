<?php

namespace App\Http\Controllers;

use App\Models\ConcernInfoRequest;
use App\Models\Purok;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RespondController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function show(string $token): View
    {
        $infoRequest = $this->findByToken($token);

        if (! $infoRequest || ! $infoRequest->isUsable()) {
            if ($infoRequest && $infoRequest->status === ConcernInfoRequest::STATUS_PENDING && $infoRequest->isExpired()) {
                $infoRequest->update(['status' => ConcernInfoRequest::STATUS_EXPIRED]);
            }

            return view('resident.respond.status', [
                'ok' => false,
                'title' => __('respond.status.invalid_title'),
                'message' => __('respond.status.invalid_body'),
            ]);
        }

        $report = $infoRequest->report;
        $puroks = Purok::query()->orderBy('name')->get(['id', 'name']);

        return view('resident.respond.show', [
            'token' => $token,
            'infoRequest' => $infoRequest,
            'concernCode' => $report->tracking_code,
            'puroks' => $puroks,
            'prefill' => [
                'name' => $report->reporter_name,
                'contact' => $report->reporter_contact,
                'purok_id' => $report->purok_id,
                'location' => $report->landmark,
                'incident_type' => $report->category?->name,
                'incident_date' => $report->created_at?->toDateString(),
                'narrative' => $report->effectiveDescription(),
            ],
        ]);
    }

    public function store(Request $request, string $token): Response|View
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return response()->view('resident.respond.status', [
                'ok' => false,
                'title' => __('respond.status.invalid_title'),
                'message' => __('respond.status.invalid_body'),
            ], 404);
        }

        $hash = ConcernInfoRequest::hashToken($token);
        $lookup = ConcernInfoRequest::query()->where('token_hash', $hash)->first();

        if (! $lookup || ! $lookup->isUsable()) {
            return response()->view('resident.respond.status', [
                'ok' => false,
                'title' => __('respond.status.invalid_title'),
                'message' => __('respond.status.invalid_body'),
            ], 410);
        }

        if ($lookup->form_type === ConcernInfoRequest::TYPE_BLOTTER) {
            $validated = $request->validate([
                'reporter_name' => ['required', 'string', 'min:2', 'max:150'],
                'reporter_contact' => ['nullable', 'string', 'max:50'],
                'reporter_address' => ['nullable', 'string', 'max:255'],
                'incident_date' => ['required', 'date', 'before_or_equal:today'],
                'incident_time' => ['nullable', 'string', 'max:20'],
                'purok_id' => ['nullable', 'integer', Rule::exists('puroks', 'id')],
                'incident_location' => ['nullable', 'string', 'max:255'],
                'incident_type' => ['nullable', 'string', 'max:100'],
                'respondent_name' => ['nullable', 'string', 'max:150'],
                'respondent_details' => ['nullable', 'string', 'max:500'],
                'narrative' => ['required', 'string', 'min:10', 'max:5000'],
                'attachments' => ['nullable', 'array', 'max:5'],
                'attachments.*' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf,docx', 'max:10240'],
            ]);
        } else {
            $validated = $request->validate([
                'complainant_name' => ['required', 'string', 'min:2', 'max:150'],
                'complainant_alias' => ['nullable', 'string', 'max:100'],
                'complainant_contact' => ['required', 'string', 'max:50'],
                'complainant_address' => ['required', 'string', 'max:500'],
                'complainant_residency_claim' => ['required', Rule::in(['resident', 'non_resident'])],
                'respondent_name' => ['required', 'string', 'min:2', 'max:150'],
                'respondent_alias' => ['nullable', 'string', 'max:100'],
                'respondent_contact' => ['nullable', 'string', 'max:50'],
                'respondent_address' => ['required', 'string', 'max:500'],
                'what_happened' => ['required', 'string', 'min:10', 'max:5000'],
                'when_happened' => ['nullable', 'date'],
                'where_happened' => ['nullable', 'string', 'max:500'],
                'purok_id' => ['nullable', 'integer', Rule::exists('puroks', 'id')],
                'rights_violated' => ['nullable', 'string', 'max:2000'],
                'relief_requested' => ['nullable', 'string', 'max:2000'],
            ]);
        }

        $sanitized = $this->sanitizePayload($validated);

        $saved = DB::transaction(function () use ($hash, $request, $sanitized): bool {
            $locked = ConcernInfoRequest::query()->where('token_hash', $hash)->lockForUpdate()->first();
            if (! $locked || ! $locked->isUsable()) {
                return false;
            }

            $storedAttachments = [];
            if ($locked->form_type === ConcernInfoRequest::TYPE_BLOTTER && $request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    if ($file instanceof UploadedFile && $file->isValid()) {
                        $path = $file->store('concern_info_requests/'.$locked->id, 'local');
                        $storedAttachments[] = [
                            'path' => $path,
                            'file_name' => strip_tags($file->getClientOriginalName()),
                            'size' => $file->getSize(),
                            'mime_type' => $file->getClientMimeType(),
                            'uploaded_at' => now()->toIso8601String(),
                        ];
                    }
                }
            }

            $locked->update([
                'status' => ConcernInfoRequest::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'submitted_data' => $sanitized,
                'attachments' => $storedAttachments === [] ? null : $storedAttachments,
            ]);

            $report = $locked->report;
            if ($report) {
                $report->statusLogs()->create([
                    'user_id' => null,
                    'from_status' => $report->status,
                    'to_status' => $report->status,
                    'update_type' => 'status_note',
                    'internal_note' => 'Resident submitted requested '.$locked->form_type.' intake details.',
                    'visible_to_resident' => false,
                    'notify_user_id' => $locked->created_by ?? $report->assigned_to,
                ]);

                $this->audit->log(null, 'concern_info_request.submitted', $report, [], [
                    'concern_info_request_id' => $locked->id,
                    'form_type' => $locked->form_type,
                    'attachments_count' => count($storedAttachments),
                ], role: 'resident');
            }

            return true;
        });

        if (! $saved) {
            return response()->view('resident.respond.status', [
                'ok' => false,
                'title' => __('respond.status.invalid_title'),
                'message' => __('respond.status.invalid_body'),
            ], 410);
        }

        return view('resident.respond.status', [
            'ok' => true,
            'title' => __('respond.status.submitted_title'),
            'message' => __('respond.status.submitted_body'),
        ]);
    }

    private function findByToken(string $token): ?ConcernInfoRequest
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }

        return ConcernInfoRequest::query()
            ->where('token_hash', ConcernInfoRequest::hashToken($token))
            ->with(['report.purok', 'report.category'])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function sanitizePayload(array $validated): array
    {
        unset($validated['attachments']);
        $clean = [];
        foreach ($validated as $key => $value) {
            if (is_string($value)) {
                $clean[$key] = trim(strip_tags($value));
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
