<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoundaryDataset;
use App\Services\AuditLogger;
use App\Services\BoundaryImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BoundaryDatasetController extends Controller
{
    public function __construct(
        protected BoundaryImportService $boundaryImportService,
        protected AuditLogger $audit
    ) {}

    /**
     * Display a listing of boundary datasets and current active boundary state.
     */
    public function index(): View
    {
        $activeDataset = BoundaryDataset::with(['activatedBy', 'createdBy'])
            ->where('is_active', true)
            ->first();

        $datasets = BoundaryDataset::with(['activatedBy', 'createdBy'])
            ->latest()
            ->paginate(15);

        return view('admin.settings.boundaries.index', compact('activeDataset', 'datasets'));
    }

    /**
     * Show form to upload a new GeoJSON boundary dataset.
     */
    public function create(): View
    {
        return view('admin.settings.boundaries.create');
    }

    /**
     * Validate and process GeoJSON upload.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'version' => ['required', 'string', 'max:64', 'unique:boundary_datasets,version'],
            'source_authority' => ['required', 'string', 'max:150'],
            'received_date' => ['required', 'date'],
            'geojson_file' => ['required', 'file', 'max:10240'], // 10MB max
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $request->file('geojson_file');
        $rawJson = file_get_contents($file->getRealPath());

        $dataset = $this->boundaryImportService->processUpload(
            metadata: [
                'version' => $request->string('version')->trim()->value(),
                'source_authority' => $request->string('source_authority')->trim()->value(),
                'received_date' => $request->string('received_date')->value(),
                'notes' => $request->string('notes')->trim()->value() ?: null,
            ],
            rawJson: $rawJson,
            filename: $file->getClientOriginalName(),
            actor: $request->user(),
        );

        $this->audit->log($request->user(), 'boundary.uploaded', $dataset, [], [
            'version' => $dataset->version,
            'source_authority' => $dataset->source_authority,
            'feature_count' => $dataset->feature_count,
            'is_valid' => $dataset->isValid(),
        ]);

        if ($dataset->hasBlockingErrors()) {
            return redirect()->route('admin.boundaries.show', $dataset)
                ->with('warning', 'Boundary dataset uploaded but has blocking validation errors. It cannot be activated until resolved.');
        }

        return redirect()->route('admin.boundaries.show', $dataset)
            ->with('success', 'Boundary dataset successfully parsed and validated. Ready for review and activation.');
    }

    /**
     * Show dataset validation report, feature list, and activation controls.
     */
    public function show(BoundaryDataset $boundary): View
    {
        $boundary->load(['activatedBy', 'createdBy']);

        return view('admin.settings.boundaries.show', [
            'dataset' => $boundary,
        ]);
    }

    /**
     * Atomically activate a boundary dataset and apply geometries to canonical puroks.
     */
    public function activate(BoundaryDataset $boundary, Request $request): RedirectResponse
    {
        if ($boundary->hasBlockingErrors()) {
            return redirect()->back()
                ->with('error', 'Cannot activate this boundary dataset because it contains blocking validation errors.');
        }

        try {
            $this->boundaryImportService->activate($boundary, $request->user());

            $this->audit->log($request->user(), 'boundary.activated', $boundary, ['is_active' => false], [
                'is_active' => true,
                'version' => $boundary->version,
                'feature_count' => $boundary->feature_count,
            ]);

            return redirect()->route('admin.boundaries.show', $boundary)
                ->with('success', "Boundary dataset '{$boundary->version}' has been officially activated! Canonical purok geometries were atomically updated.");
        } catch (\Throwable $e) {
            return redirect()->back()
                ->with('error', 'Activation failed: ' . $e->getMessage());
        }
    }

    /**
     * Rollback / switch to an existing validated boundary dataset.
     */
    public function rollback(BoundaryDataset $boundary, Request $request): RedirectResponse
    {
        if ($boundary->hasBlockingErrors()) {
            return redirect()->back()
                ->with('error', 'Cannot rollback to this dataset because it has blocking errors.');
        }

        try {
            $this->boundaryImportService->rollbackTo($boundary, $request->user());

            $this->audit->log($request->user(), 'boundary.rolled_back', $boundary, [], [
                'target_version' => $boundary->version,
            ]);

            return redirect()->route('admin.boundaries.show', $boundary)
                ->with('success', "Successfully rolled back official boundaries to dataset '{$boundary->version}'.");
        } catch (\Throwable $e) {
            return redirect()->back()
                ->with('error', 'Rollback failed: ' . $e->getMessage());
        }
    }
}
