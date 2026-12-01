<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\ConcernInfoRequest;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Services\AuditLogger;
use App\Services\FiscalYearContext;
use App\Services\FiscalYearService;
use App\Services\NumberingService;
use App\Services\SharedReferralService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlotterController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected FiscalYearContext $fiscalYearContext,
        protected NumberingService $numberingService,
        protected SharedReferralService $sharedReferralService
    ) {}

    /**
     * Display a paginated listing of official barangay blotters.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $viewingFy = $this->fiscalYearContext->viewing();
        $selectedFy = $request->query('fiscal_year_id', $viewingFy?->id);

        $status = $request->query('status');
        $purokId = $request->query('purok_id');
        $search = trim($request->query('search', ''));
        $dateFrom = $request->query('incident_date_from');
        $dateTo = $request->query('incident_date_to');

        $query = Blotter::query()
            ->visibleTo($user)
            ->with(['purok', 'fiscalYear', 'recordedBy', 'sourceReport'])
            ->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($purokId, fn ($q) => $q->where('purok_id', $purokId))
            ->when($dateFrom, fn ($q) => $q->whereDate('incident_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('incident_date', '<=', $dateTo))
            ->when($search, function ($q, $term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('blotter_number', 'like', "%{$term}%")
                        ->orWhere('reporter_name', 'like', "%{$term}%")
                        ->orWhere('respondent_name', 'like', "%{$term}%")
                        ->orWhere('incident_location', 'like', "%{$term}%")
                        ->orWhere('narrative', 'like', "%{$term}%");
                });
            })
            ->orderBy('incident_date', 'desc')
            ->orderBy('id', 'desc');

        $blotters = $query->paginate(20)->withQueryString();
        $puroks = Purok::query()->orderBy('name')->get();

        // Metrics for summary cards
        $totalCount = Blotter::query()->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))->count();
        $recordedCount = Blotter::query()->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))->where('status', 'recorded')->count();
        $amendedCount = Blotter::query()->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))->where('status', 'amended')->count();

        return view('admin.blotter.index', compact(
            'blotters',
            'puroks',
            'selectedFy',
            'status',
            'purokId',
            'search',
            'dateFrom',
            'dateTo',
            'totalCount',
            'recordedCount',
            'amendedCount'
        ));
    }

    /**
     * Export filtered blotters as streaming CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $viewingFy = $this->fiscalYearContext->viewing();
        $selectedFy = $request->query('fiscal_year_id', $viewingFy?->id);

        $blotters = Blotter::query()
            ->visibleTo($user)
            ->with(['purok', 'fiscalYear', 'recordedBy'])
            ->when($selectedFy && $selectedFy !== 'all', fn ($q) => $q->where('fiscal_year_id', $selectedFy))
            ->orderBy('incident_date', 'desc')
            ->get();

        $fileName = 'blotter-registry-'.now()->format('Ymd-His').'.csv';

        return Response::stream(function () use ($blotters) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Blotter Number',
                'Fiscal Year',
                'Incident Date',
                'Incident Time',
                'Reported At',
                'Incident Type',
                'Purok',
                'Incident Location',
                'Reporter Name',
                'Reporter Contact',
                'Respondent Name',
                'Status',
                'Source',
                'Recorded By',
            ]);

            foreach ($blotters as $item) {
                fputcsv($handle, [
                    $item->blotter_number,
                    $item->fiscalYear?->label ?? 'N/A',
                    $item->incident_date?->format('Y-m-d'),
                    $item->incident_time ?? '',
                    $item->reported_at?->format('Y-m-d H:i:s'),
                    $item->incident_type ?? 'Incident Report',
                    $item->purok?->name ?? 'Unspecified',
                    $item->incident_location ?? '',
                    $item->reporter_name,
                    $item->reporter_contact ?? '',
                    $item->respondent_name ?? '',
                    $item->status,
                    $item->source,
                    $item->recordedBy?->name ?? 'Unknown',
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Show the form for recording a new blotter entry.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $sourceReportId = $request->query('source_report_id');
        $sourceReport = $sourceReportId ? Report::find($sourceReportId) : null;
        if ($sourceReport && ! $sourceReport->canRecordInBlotter()) {
            return redirect()->route('admin.reports.show', $sourceReport)
                ->withErrors(['report' => 'This report cannot be recorded in blotter in its current state.']);
        }
        $puroks = Purok::query()->orderBy('name')->get();
        $fy = $this->fiscalYearService->forNewRecord();
        $blotterPreview = $this->numberingService->preview('blotter', $fy);
        $infoRequestId = $request->query('info_request_id');
        $infoRequest = ($sourceReport && $infoRequestId)
            ? ConcernInfoRequest::query()
                ->where('id', $infoRequestId)
                ->where('report_id', $sourceReport->id)
                ->where('form_type', ConcernInfoRequest::TYPE_BLOTTER)
                ->where('status', ConcernInfoRequest::STATUS_SUBMITTED)
                ->first()
            : null;

        return view('admin.blotter.create', compact('sourceReport', 'puroks', 'blotterPreview', 'infoRequest'));
    }

    /**
     * Store a newly recorded blotter entry.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'incident_time' => ['nullable', 'string', 'max:20'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'purok_id' => ['nullable', 'exists:puroks,id'],
            'incident_type' => ['nullable', 'string', 'max:100'],
            'reporter_name' => ['required', 'string', 'min:2', 'max:150'],
            'reporter_contact' => ['nullable', 'string', 'max:50'],
            'reporter_address' => ['nullable', 'string', 'max:255'],
            'respondent_name' => ['nullable', 'string', 'max:150'],
            'respondent_details' => ['nullable', 'string', 'max:500'],
            'narrative' => ['required', 'string', 'min:10', 'max:5000'],
            'source' => ['nullable', 'string', 'in:walk_in,concern_handoff'],
            'source_report_id' => ['nullable', 'exists:reports,id'],
            'info_request_id' => ['nullable', 'integer', 'exists:concern_info_requests,id'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf,doc,docx', 'max:10240'],
        ]);

        if (! empty($validated['source_report_id'])) {
            $sourceReport = Report::find($validated['source_report_id']);
            if ($sourceReport && ! $sourceReport->canRecordInBlotter()) {
                return back()->withErrors(['source_report_id' => 'This report cannot be recorded in blotter in its current state.'])->withInput();
            }
        }

        $blotter = DB::transaction(function () use ($validated, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $blotterNumber = $this->numberingService->next('blotter', $fy);

            $storedAttachments = [];
            $infoRequest = ! empty($validated['info_request_id'])
                ? ConcernInfoRequest::query()
                    ->where('id', $validated['info_request_id'])
                    ->where('form_type', ConcernInfoRequest::TYPE_BLOTTER)
                    ->where('status', ConcernInfoRequest::STATUS_SUBMITTED)
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($infoRequest && is_array($infoRequest->attachments)) {
                foreach ($infoRequest->attachments as $att) {
                    if (! empty($att['path'])) {
                        $storedAttachments[] = $att + ['uploaded_by' => 'Resident'];
                    }
                }
            }

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    if ($file instanceof UploadedFile && $file->isValid()) {
                        $storedPath = $file->store('blotters', 'local');
                        $storedAttachments[] = [
                            'path' => $storedPath,
                            'file_name' => $file->getClientOriginalName(),
                            'size' => $file->getSize(),
                            'mime_type' => $file->getClientMimeType(),
                            'uploaded_at' => now()->toIso8601String(),
                            'uploaded_by' => $request->user()->name,
                        ];
                    }
                }
            }

            $blotter = Blotter::create([
                'blotter_number' => $blotterNumber,
                'fiscal_year_id' => $fy->id,
                'incident_date' => $validated['incident_date'],
                'incident_time' => $validated['incident_time'] ?? null,
                'reported_at' => now(),
                'purok_id' => $validated['purok_id'] ?? null,
                'incident_location' => $validated['incident_location'] ?? null,
                'incident_type' => $validated['incident_type'] ?? 'Incident Report',
                'reporter_name' => $validated['reporter_name'],
                'reporter_contact' => $validated['reporter_contact'] ?? null,
                'reporter_address' => $validated['reporter_address'] ?? null,
                'respondent_name' => $validated['respondent_name'] ?? null,
                'respondent_details' => $validated['respondent_details'] ?? null,
                'narrative' => $validated['narrative'],
                'status' => 'recorded',
                'source' => $validated['source'] ?? (! empty($validated['source_report_id']) ? 'concern_handoff' : 'walk_in'),
                'source_report_id' => $validated['source_report_id'] ?? null,
                'recorded_by' => $request->user()->id,
                'supplements' => null,
                'attachments' => empty($storedAttachments) ? null : $storedAttachments,
            ]);

            $this->audit->log(
                by: $request->user(),
                action: 'blotter.created',
                subject: $blotter,
                old: [],
                new: [
                    'blotter_number' => $blotter->blotter_number,
                    'reporter_name' => $blotter->reporter_name,
                    'incident_date' => $blotter->incident_date->toDateString(),
                    'attachments_count' => count($storedAttachments),
                ]
            );

            if ($blotter->source_report_id && $blotter->sourceReport) {
                $blotter->sourceReport->statusLogs()->create([
                    'user_id' => $request->user()->id,
                    'from_status' => $blotter->sourceReport->status,
                    'to_status' => $blotter->sourceReport->status,
                    'update_type' => 'status_note',
                    'note' => "Incident recorded in Barangay Blotter (Entry #{$blotter->blotter_number}).",
                    'visible_to_resident' => false,
                ]);
            }

            if ($infoRequest) {
                $infoRequest->update([
                    'status' => ConcernInfoRequest::STATUS_CONVERTED,
                    'converted_blotter_id' => $blotter->id,
                    'converted_at' => now(),
                ]);
            }

            return $blotter;
        });

        return redirect()->route('admin.blotter.show', $blotter)
            ->with('success', "Blotter entry {$blotter->blotter_number} recorded successfully.");
    }

    /**
     * Display the specified blotter entry.
     */
    public function show(Blotter $blotter): View
    {
        $blotter->load(['purok', 'fiscalYear', 'recordedBy', 'sourceReport', 'complaint.case']);

        $relatedComplaints = collect();
        $relatedCases = collect();

        if ($blotter->complaint) {
            $relatedComplaints->push($blotter->complaint);
            if ($blotter->complaint->case) {
                $relatedCases->push($blotter->complaint->case);
            }
        }

        if ($blotter->source_report_id) {
            $reportComplaints = ComplaintIntake::where('source_report_id', $blotter->source_report_id)->get();
            $relatedComplaints = $relatedComplaints->merge($reportComplaints)->unique('id');

            $reportCases = BarangayCase::where('source_report_id', $blotter->source_report_id)->get();
            $relatedCases = $relatedCases->merge($reportCases)->unique('id');
        }

        // Check if any required fields for complaint conversion are missing
        $missingComplaintFields = [];
        if (empty(trim((string) $blotter->reporter_name))) {
            $missingComplaintFields[] = 'Complainant Full Name';
        }
        if (empty(trim((string) $blotter->reporter_contact))) {
            $missingComplaintFields[] = 'Complainant Contact';
        }
        if (empty(trim((string) $blotter->reporter_address))) {
            $missingComplaintFields[] = 'Complainant Address';
        }
        if (empty(trim((string) $blotter->respondent_name))) {
            $missingComplaintFields[] = 'Named Respondent';
        }
        if (empty(trim((string) $blotter->narrative))) {
            $missingComplaintFields[] = 'Narrative';
        }

        $referrals = Referral::query()
            ->where('referralable_type', Blotter::class)
            ->where('referralable_id', $blotter->id)
            ->with(['preparedBy', 'createdBy'])
            ->orderByDesc('created_at')
            ->get();

        $timelineEntries = AuditLog::query()
            ->where('model', Blotter::class)
            ->where('model_id', $blotter->id)
            ->with('user')
            ->orderBy('created_at', 'asc')
            ->get();

        $agencyOptions = $this->sharedReferralService->getAgencyOptionsFor($blotter);

        return view('admin.blotter.show', compact('blotter', 'relatedComplaints', 'relatedCases', 'missingComplaintFields', 'referrals', 'timelineEntries', 'agencyOptions'));
    }

    /**
     * Convert an official blotter record into a formal complaint intake.
     */
    public function convertToComplaint(Request $request, Blotter $blotter): RedirectResponse
    {
        // 1. Guard against duplicate conversions
        if ($blotter->complaint_id || $blotter->complaint) {
            $complaint = $blotter->complaint ?? ComplaintIntake::find($blotter->complaint_id);

            return redirect()->route('admin.complaints.show', $complaint)
                ->with('info', "This blotter has already been converted to Complaint {$complaint->complaint_number}.");
        }

        // 2. Validate all mandatory complaint fields
        $validated = $request->validate([
            'complainant_name' => ['required', 'string', 'min:2', 'max:150'],
            'complainant_contact' => ['required', 'string', 'max:50'],
            'complainant_address' => ['required', 'string', 'max:500'],
            'respondent_name' => ['required', 'string', 'min:2', 'max:150'],
            'narrative' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'complainant_name.required' => 'Complainant full name is required to convert to a formal complaint.',
            'complainant_contact.required' => 'Complainant contact number is required to convert to a formal complaint.',
            'complainant_address.required' => 'Complainant address is required to convert to a formal complaint.',
            'respondent_name.required' => 'A named respondent is required to convert to a formal complaint.',
            'narrative.required' => 'An incident narrative is required to convert to a formal complaint.',
        ]);

        $complaint = DB::transaction(function () use ($blotter, $validated, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $complaintNumber = $this->numberingService->next('complaint', $fy);
            $trackingCode = 'TRK-'.strtoupper(Str::random(8));

            $whenHappened = $blotter->incident_date;
            if ($whenHappened && $blotter->incident_time) {
                try {
                    $whenHappened = Carbon::parse($blotter->incident_date->format('Y-m-d').' '.$blotter->incident_time);
                } catch (\Throwable) {
                    $whenHappened = $blotter->incident_date;
                }
            }

            $complaint = ComplaintIntake::create([
                'complaint_number' => $complaintNumber,
                'tracking_code' => $trackingCode,
                'source' => 'blotter',
                'source_report_id' => $blotter->source_report_id,
                'blotter_id' => $blotter->id,
                'encoded_by' => $request->user()->id,
                'purok_id' => $blotter->purok_id,
                'complainant_name' => $validated['complainant_name'],
                'complainant_contact' => $validated['complainant_contact'],
                'complainant_address' => $validated['complainant_address'],
                'complainant_residency_claim' => 'resident',
                'respondent_name' => $validated['respondent_name'],
                'respondent_address' => $blotter->respondent_details ?? $blotter->incident_location ?? 'Barangay Calarian',
                'incident_narrative' => $validated['narrative'],
                'what_happened' => $validated['narrative'],
                'when_happened' => $whenHappened ?? now(),
                'where_happened' => $blotter->incident_location ?? 'Barangay Calarian',
                'attachments' => $blotter->attachments,
                'status' => 'pending',
                'ai_status' => 'pending',
                'submitted_at' => now(),
            ]);

            // Link blotter to complaint and sync party details
            $blotter->update([
                'complaint_id' => $complaint->id,
                'reporter_name' => $validated['complainant_name'],
                'reporter_contact' => $validated['complainant_contact'],
                'reporter_address' => $validated['complainant_address'],
                'respondent_name' => $validated['respondent_name'],
                'narrative' => $validated['narrative'],
            ]);

            // Write append-only supplement on blotter logbook
            $supplements = $blotter->supplements ?? [];
            $supplements[] = [
                'id' => count($supplements) + 1,
                'statement' => "Converted to formal Complaint Intake ({$complaint->complaint_number}) by {$request->user()->name}.",
                'attachment' => null,
                'recorded_by_id' => $request->user()->id,
                'recorded_by_name' => $request->user()->name,
                'recorded_at' => now()->toIso8601String(),
            ];
            $blotter->update(['supplements' => $supplements]);

            // Write timeline entries on both records
            $this->audit->log(
                by: $request->user(),
                action: 'blotter.converted_to_complaint',
                subject: $blotter,
                old: ['complaint_id' => null],
                new: ['complaint_id' => $complaint->id, 'complaint_number' => $complaint->complaint_number]
            );

            $this->audit->log(
                by: $request->user(),
                action: 'complaint_intake.created_from_blotter',
                subject: $complaint,
                old: [],
                new: ['blotter_id' => $blotter->id, 'blotter_number' => $blotter->blotter_number]
            );

            return $complaint;
        });

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('success', "Blotter entry {$blotter->blotter_number} was successfully converted to formal Complaint {$complaint->complaint_number}.");
    }

    /**
     * Add an official append-only supplement / amendment to the blotter record.
     */
    public function amend(Request $request, Blotter $blotter): RedirectResponse
    {
        $validated = $request->validate([
            'statement' => ['required', 'string', 'min:5', 'max:3000'],
            'supplement_attachment' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf,doc,docx', 'max:10240'],
        ]);

        $user = $request->user();
        $supplements = $blotter->supplements ?? [];

        $attachmentMeta = null;
        if ($request->hasFile('supplement_attachment')) {
            $file = $request->file('supplement_attachment');
            if ($file instanceof UploadedFile && $file->isValid()) {
                $storedPath = $file->store('blotters', 'local');
                $attachmentMeta = [
                    'path' => $storedPath,
                    'file_name' => $file->getClientOriginalName(),
                    'size' => $file->getSize(),
                    'mime_type' => $file->getClientMimeType(),
                ];
            }
        }

        $newEntry = [
            'id' => count($supplements) + 1,
            'statement' => $validated['statement'],
            'attachment' => $attachmentMeta,
            'recorded_by_id' => $user->id,
            'recorded_by_name' => $user->name,
            'recorded_at' => now()->toIso8601String(),
        ];

        $supplements[] = $newEntry;

        $oldStatus = $blotter->status;
        $blotter->update([
            'supplements' => $supplements,
            'status' => 'amended',
        ]);

        $this->audit->log(
            by: $user,
            action: 'blotter.amended',
            subject: $blotter,
            old: ['status' => $oldStatus, 'supplements_count' => count($supplements) - 1],
            new: ['status' => 'amended', 'supplements_count' => count($supplements), 'new_entry' => $newEntry]
        );

        return redirect()->route('admin.blotter.show', $blotter)
            ->with('success', 'Official supplemental entry added to blotter record.');
    }

    /**
     * Download or preview an official supporting document from the blotter.
     */
    public function downloadAttachment(Blotter $blotter, int $index): StreamedResponse|BinaryFileResponse
    {
        $attachments = $blotter->attachments ?? [];
        if (! isset($attachments[$index])) {
            abort(404, 'Attachment not found.');
        }

        $item = $attachments[$index];
        $path = $item['path'] ?? null;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'File not found on storage.');
        }

        return Storage::disk('local')->download($path, $item['file_name'] ?? 'attachment');
    }

    /**
     * Download or preview an attachment associated with a specific supplement entry.
     */
    public function downloadSupplementAttachment(Blotter $blotter, int $index): StreamedResponse|BinaryFileResponse
    {
        $supplements = $blotter->supplements ?? [];
        $targetSupplement = collect($supplements)->firstWhere('id', $index) ?? ($supplements[$index] ?? null);

        if (! $targetSupplement || empty($targetSupplement['attachment'])) {
            abort(404, 'Supplement attachment not found.');
        }

        $item = $targetSupplement['attachment'];
        $path = $item['path'] ?? null;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'File not found on storage.');
        }

        return Storage::disk('local')->download($path, $item['file_name'] ?? 'supplement_attachment');
    }

    /**
     * Refer an official blotter entry to an external agency without changing blotter status.
     */
    public function refer(Request $request, Blotter $blotter): RedirectResponse
    {
        $validated = $request->validate([
            'agency_name' => ['required', 'string', 'max:150'],
            'referral_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'reason_category' => ['nullable', 'string', 'max:100'],
            'method' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'information_shared' => ['nullable', 'array'],
            'resident_informed' => ['nullable', 'boolean'],
            'resident_informed_how' => ['nullable', 'string', 'max:100'],
            'confirm_override' => ['nullable', 'boolean'],
        ]);

        if (! $request->boolean('confirm_override')) {
            $warning = $this->sharedReferralService->checkLinkedRecordReferralWarning($blotter, $validated['agency_name']);
            if ($warning) {
                return back()->withInput()->with('referral_warning', $warning['message']);
            }
        }

        $referral = $this->sharedReferralService->createReferral($blotter, $validated, $request->user());

        return redirect()->route('admin.blotter.show', $blotter)
            ->with('success', "Blotter record referred to {$validated['agency_name']} (Ref: {$referral->reference_no}). Blotter remains intact.");
    }
}
