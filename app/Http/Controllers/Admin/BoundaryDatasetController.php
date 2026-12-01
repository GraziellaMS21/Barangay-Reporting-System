<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoundaryDataset;
use App\Models\Purok;
use App\Services\AuditLogger;
use App\Services\BoundaryImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BoundaryDatasetController extends Controller
{
    public function __construct(
        protected BoundaryImportService $boundaryImportService,
        protected AuditLogger $audit
    ) {}

    /**
     * Download a CSV boundary template or export for all active puroks (WKT format, lng lat order).
     */
    public function templateCsv(Request $request): StreamedResponse
    {
        $blank = $request->query('mode') === 'blank';
        $filename = $blank ? 'purok-boundaries-blank-template.csv' : 'purok-boundaries-template.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $activePuroks = Purok::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'boundary_geometry']);

        return response()->streamDownload(function () use ($activePuroks, $blank): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['purok_name', 'zone_code', 'boundary_wkt']);

            foreach ($activePuroks as $purok) {
                $wkt = '';
                $geom = $purok->boundary_geometry;
                if (! $blank && is_string($geom) && trim($geom) !== '') {
                    $geom = json_decode($geom, true);
                }
                if (! $blank && is_array($geom)) {
                    $wkt = $this->boundaryImportService->geometryToWkt($geom) ?? '';
                }

                fputcsv($out, [
                    $purok->name,
                    $purok->code,
                    $wkt,
                ]);
            }

            fclose($out);
        }, $filename, $headers);
    }

    /**
     * Download a valid sample GeoJSON boundary template (RFC 7946 [lng, lat] order).
     */
    public function templateGeojson(): StreamedResponse
    {
        $payload = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'purok_name' => 'Purok 1',
                        'zone_code' => 'purok-1',
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [
                            [
                                [122.0250, 6.9150],
                                [122.0280, 6.9150],
                                [122.0280, 6.9180],
                                [122.0250, 6.9180],
                                [122.0250, 6.9150],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return response()->streamDownload(function () use ($payload): void {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }, 'purok-boundaries-template.geojson', [
            'Content-Type' => 'application/geo+json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="purok-boundaries-template.geojson"',
        ]);
    }

    /**
     * Validate and process GeoJSON or CSV boundary upload.
     */
    public function store(Request $request): RedirectResponse
    {
        $fileKey = $request->hasFile('boundary_file') ? 'boundary_file' : 'geojson_file';

        $request->validate([
            'version' => ['nullable', 'string', 'max:64', 'unique:boundary_datasets,version'],
            'source_authority' => ['nullable', 'string', 'max:150'],
            'received_date' => ['nullable', 'date'],
            $fileKey => ['required', 'file', 'max:10240'], // 10MB max
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $request->file($fileKey);
        $rawContent = (string) file_get_contents($file->getRealPath());

        $version = $request->string('version')->trim()->value() ?: 'v'.now()->format('Ymd-His');
        $sourceAuthority = $request->string('source_authority')->trim()->value() ?: 'Barangay Calarian GIS';
        $receivedDate = $request->string('received_date')->value() ?: now()->toDateString();

        $dataset = $this->boundaryImportService->processUpload(
            metadata: [
                'version' => $version,
                'source_authority' => $sourceAuthority,
                'received_date' => $receivedDate,
                'notes' => $request->string('notes')->trim()->value() ?: null,
            ],
            rawContent: $rawContent,
            filename: $file->getClientOriginalName(),
            actor: $request->user(),
        );

        $this->audit->log($request->user(), 'boundary.uploaded', $dataset, [], [
            'version' => $dataset->version,
            'source_authority' => $dataset->source_authority,
            'feature_count' => $dataset->feature_count,
            'is_valid' => $dataset->isValid(),
        ]);

        $redirect = redirect()->route('admin.puroks.index', [
            'tab' => 'boundaries',
            'dataset' => $dataset->id,
        ]);

        if ($dataset->hasBlockingErrors()) {
            return $redirect->with('warning', 'Boundary file uploaded but has blocking validation errors. Review the error details below.');
        }

        return $redirect->with('success', 'Boundary file parsed and validated. Preview it below and click Activate to apply.');
    }

    /**
     * Atomically activate a boundary dataset and apply geometries to canonical puroks.
     */
    public function activate(BoundaryDataset $boundary, Request $request): RedirectResponse
    {
        if ($boundary->hasBlockingErrors()) {
            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('error', 'Cannot activate this boundary dataset because it contains blocking validation errors.');
        }

        $validated = $request->validate([
            'unmatched_action' => ['nullable', Rule::in(['skip', 'create'])],
        ]);
        $unmatchedAction = $validated['unmatched_action'] ?? 'skip';

        try {
            $this->boundaryImportService->activate($boundary, $request->user(), $unmatchedAction);

            $this->audit->log($request->user(), 'boundary.activated', $boundary, ['is_active' => false], [
                'is_active' => true,
                'version' => $boundary->version,
                'feature_count' => $boundary->feature_count,
                'unmatched_action' => $unmatchedAction,
            ]);

            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('success', "Boundary dataset '{$boundary->version}' activated and applied to Puroks & Zones.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('error', 'Activation failed: '.$e->getMessage());
        }
    }

    /**
     * Rollback / switch to an existing validated boundary dataset.
     */
    public function rollback(BoundaryDataset $boundary, Request $request): RedirectResponse
    {
        if ($boundary->hasBlockingErrors()) {
            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('error', 'Cannot rollback to this dataset because it has blocking errors.');
        }

        try {
            $this->boundaryImportService->rollbackTo($boundary, $request->user());

            $this->audit->log($request->user(), 'boundary.rolled_back', $boundary, [], [
                'target_version' => $boundary->version,
            ]);

            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('success', "Rolled back official boundaries to dataset '{$boundary->version}'.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $boundary->id])
                ->with('error', 'Rollback failed: '.$e->getMessage());
        }
    }

    /**
     * Delete a boundary dataset.
     */
    public function destroy(BoundaryDataset $boundary, Request $request): RedirectResponse
    {
        $version = $boundary->version;
        $this->boundaryImportService->deleteDataset($boundary);

        $this->audit->log($request->user(), 'boundary.deleted', $boundary, ['version' => $version], []);

        return redirect()->route('admin.puroks.index', ['tab' => 'boundaries'])
            ->with('success', "Boundary dataset '{$version}' deleted.");
    }
}
