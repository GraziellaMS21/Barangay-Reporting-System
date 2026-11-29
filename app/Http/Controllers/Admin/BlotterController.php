<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\Purok;
use App\Models\Report;
use App\Services\AuditLogger;
use App\Services\FiscalYearContext;
use App\Services\FiscalYearService;
use App\Services\NumberingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlotterController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected FiscalYearService $fiscalYearService,
        protected FiscalYearContext $fiscalYearContext,
        protected NumberingService $numberingService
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
    public function create(Request $request): View
    {
        $sourceReportId = $request->query('source_report_id');
        $sourceReport = $sourceReportId ? Report::find($sourceReportId) : null;
        $puroks = Purok::query()->orderBy('name')->get();
        $fy = $this->fiscalYearService->forNewRecord();
        $blotterPreview = $this->numberingService->preview('blotter', $fy);

        return view('admin.blotter.create', compact('sourceReport', 'puroks', 'blotterPreview'));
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
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf,doc,docx', 'max:10240'],
        ]);

        $blotter = DB::transaction(function () use ($validated, $request) {
            $fy = $this->fiscalYearService->forNewRecord();
            $blotterNumber = $this->numberingService->next('blotter', $fy);

            $storedAttachments = [];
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
        $blotter->load(['purok', 'fiscalYear', 'recordedBy', 'sourceReport']);

        $relatedComplaints = collect();
        $relatedCases = collect();

        if ($blotter->source_report_id) {
            $relatedComplaints = ComplaintIntake::where('source_report_id', $blotter->source_report_id)->get();
            $relatedCases = BarangayCase::where('source_report_id', $blotter->source_report_id)->get();
        }

        return view('admin.blotter.show', compact('blotter', 'relatedComplaints', 'relatedCases'));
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
}
