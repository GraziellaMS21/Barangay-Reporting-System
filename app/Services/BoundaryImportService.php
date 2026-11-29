<?php

namespace App\Services;

use App\Models\BoundaryDataset;
use App\Models\Purok;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BoundaryImportService
{
    public function __construct(
        protected BoundaryService $boundaryService
    ) {}

    /**
     * Inspect, parse, validate GeoJSON and create a BoundaryDataset record.
     *
     * @param array{
     *     version: string,
     *     source_authority: string,
     *     received_date: string,
     *     notes?: ?string
     * } $metadata
     * @param string $rawJson
     * @param string $filename
     * @param User|null $actor
     * @return BoundaryDataset
     */
    public function processUpload(array $metadata, string $rawJson, string $filename, ?User $actor = null): BoundaryDataset
    {
        $validation = $this->validateGeoJsonContent($rawJson);

        $status = $validation['is_valid'] ? 'pending_review' : 'rejected';

        return BoundaryDataset::create([
            'version' => $metadata['version'],
            'source_filename' => $filename,
            'source_authority' => $metadata['source_authority'],
            'received_date' => $metadata['received_date'],
            'crs' => $validation['crs'] ?? 'EPSG:4326',
            'feature_count' => count($validation['features_summary'] ?? []),
            'features_summary' => $validation['features_summary'] ?? [],
            'raw_geojson' => $rawJson,
            'validation_report' => [
                'is_valid' => $validation['is_valid'],
                'blocking_errors' => $validation['blocking_errors'],
                'warnings' => $validation['warnings'],
                'crs_detected' => $validation['crs'],
                'matched_purok_count' => $validation['matched_purok_count'],
                'unmatched_purok_count' => $validation['unmatched_purok_count'],
            ],
            'status' => $status,
            'is_active' => false,
            'created_by' => $actor?->id,
            'notes' => $metadata['notes'] ?? null,
        ]);
    }

    /**
     * Validate GeoJSON content string against pure-PHP specifications and Canonical Puroks.
     *
     * @return array{
     *     is_valid: bool,
     *     blocking_errors: list<string>,
     *     warnings: list<string>,
     *     crs: string,
     *     features_summary: list<array<string, mixed>>,
     *     matched_purok_count: int,
     *     unmatched_purok_count: int
     * }
     */
    public function validateGeoJsonContent(string $rawJson): array
    {
        $blockingErrors = [];
        $warnings = [];
        $featuresSummary = [];
        $matchedPurokCount = 0;
        $unmatchedPurokCount = 0;

        // 1. JSON Parsing
        $decoded = json_decode($rawJson, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return [
                'is_valid' => false,
                'blocking_errors' => ['Malformed JSON document: ' . json_last_error_msg()],
                'warnings' => [],
                'crs' => 'Unknown',
                'features_summary' => [],
                'matched_purok_count' => 0,
                'unmatched_purok_count' => 0,
            ];
        }

        // 2. CRS Validation (RFC 7946 specifies GeoJSON coordinates are in EPSG:4326/WGS84)
        $crs = 'EPSG:4326';
        if (isset($decoded['crs'])) {
            $crsName = $decoded['crs']['properties']['name'] ?? '';
            if (is_string($crsName) && $crsName !== '') {
                $crs = $crsName;
                if (! Str::contains($crsName, ['4326', 'WGS84', 'CRS84'], true)) {
                    $blockingErrors[] = "Unsupported Coordinate Reference System (CRS): {$crsName}. Standard RFC 7946 WGS84 (EPSG:4326) coordinate system is required.";
                }
            }
        }

        // 3. FeatureCollection Structure Check
        $fcCheck = $this->boundaryService->validateFeatureCollection($decoded);
        if (! $fcCheck['valid']) {
            $blockingErrors[] = $fcCheck['error'] ?? 'Invalid GeoJSON FeatureCollection structure.';
            return [
                'is_valid' => false,
                'blocking_errors' => $blockingErrors,
                'warnings' => $warnings,
                'crs' => $crs,
                'features_summary' => [],
                'matched_purok_count' => 0,
                'unmatched_purok_count' => 0,
            ];
        }

        $features = $fcCheck['features'];
        if (count($features) === 0) {
            $blockingErrors[] = 'GeoJSON FeatureCollection contains zero features.';
        }

        // Load all canonical puroks for matching
        $allPuroks = Purok::all();
        $puroksByCode = $allPuroks->keyBy(fn (Purok $p) => strtolower(trim($p->code ?? '')));
        $puroksByName = $allPuroks->keyBy(fn (Purok $p) => strtolower(trim($p->name)));

        $seenPurokCodesInUpload = [];

        foreach ($features as $index => $feature) {
            $props = $feature['properties'] ?? [];
            if (! is_array($props)) {
                $props = [];
            }

            // Identify purok code or name
            $declaredCode = $props['code'] ?? $props['purok_code'] ?? $props['id'] ?? null;
            $declaredName = $props['name'] ?? $props['purok_name'] ?? $props['purok'] ?? null;

            if (is_numeric($declaredCode)) {
                $declaredCode = (string) $declaredCode;
            }
            if (is_string($declaredCode)) {
                $declaredCode = trim($declaredCode);
            } else {
                $declaredCode = null;
            }

            if (is_string($declaredName)) {
                $declaredName = trim($declaredName);
            } else {
                $declaredName = null;
            }

            // Match against canonical purok
            $matchedPurok = null;
            if ($declaredCode !== null && isset($puroksByCode[strtolower($declaredCode)])) {
                $matchedPurok = $puroksByCode[strtolower($declaredCode)];
            } elseif ($declaredName !== null && isset($puroksByName[strtolower($declaredName)])) {
                $matchedPurok = $puroksByName[strtolower($declaredName)];
            }

            $geometry = $feature['geometry'] ?? [];
            $coords = $geometry['coordinates'] ?? [];
            $type = $geometry['type'] ?? 'Unknown';

            // Check coordinate ranges (WGS84 Philippines / Global valid bounds: lon -180..180, lat -90..90)
            $boundsCheck = $this->calculateBoundsAndVertexCount($type, $coords);
            if ($boundsCheck['out_of_bounds']) {
                $blockingErrors[] = "Feature {$index} ('" . ($declaredName ?? $declaredCode ?? "Feature #{$index}") . "') contains coordinates outside valid WGS84 range (-180..180 lon, -90..90 lat).";
            }

            if ($matchedPurok) {
                $matchedPurokCount++;
                $purokCodeLower = strtolower($matchedPurok->code);

                if (isset($seenPurokCodesInUpload[$purokCodeLower])) {
                    $blockingErrors[] = "Duplicate boundary definition for Purok '{$matchedPurok->name}' ({$matchedPurok->code}) detected in Feature #{$index}.";
                }
                $seenPurokCodesInUpload[$purokCodeLower] = true;
            } else {
                $unmatchedPurokCount++;
                $label = $declaredName ?? $declaredCode ?? "Feature #{$index}";
                $warnings[] = "Feature #{$index} ('{$label}') could not be matched with any existing canonical Purok record.";
            }

            $featuresSummary[] = [
                'index' => $index,
                'declared_name' => $declaredName,
                'declared_code' => $declaredCode,
                'matched_purok_id' => $matchedPurok?->id,
                'matched_purok_name' => $matchedPurok?->name,
                'matched_purok_code' => $matchedPurok?->code,
                'geometry_type' => $type,
                'vertex_count' => $boundsCheck['vertex_count'],
                'bbox' => $boundsCheck['bbox'],
            ];
        }

        // Warning if some active canonical puroks are missing in this dataset
        $missingPuroks = $allPuroks->where('is_active', true)->filter(function (Purok $p) use ($seenPurokCodesInUpload) {
            return ! isset($seenPurokCodesInUpload[strtolower($p->code)]);
        });

        if ($missingPuroks->isNotEmpty()) {
            $missingNames = $missingPuroks->pluck('name')->implode(', ');
            $warnings[] = "Dataset is missing boundary features for " . $missingPuroks->count() . " active Purok(s): {$missingNames}.";
        }

        $isValid = count($blockingErrors) === 0;

        return [
            'is_valid' => $isValid,
            'blocking_errors' => $blockingErrors,
            'warnings' => $warnings,
            'crs' => $crs,
            'features_summary' => $featuresSummary,
            'matched_purok_count' => $matchedPurokCount,
            'unmatched_purok_count' => $unmatchedPurokCount,
        ];
    }

    /**
     * Atomically activate a boundary dataset and apply geometries to matched canonical Puroks.
     */
    public function activate(BoundaryDataset $dataset, User $actor): void
    {
        if ($dataset->hasBlockingErrors()) {
            throw new \InvalidArgumentException('Cannot activate dataset with blocking validation errors.');
        }

        $rawGeojson = $dataset->raw_geojson;
        if (empty($rawGeojson)) {
            throw new \InvalidArgumentException('Boundary dataset has no raw GeoJSON payload.');
        }

        $decoded = json_decode($rawGeojson, true);
        if (! is_array($decoded) || ! isset($decoded['features']) || ! is_array($decoded['features'])) {
            throw new \InvalidArgumentException('Invalid GeoJSON payload in boundary dataset.');
        }

        $features = $decoded['features'];
        $summary = $dataset->features_summary ?? [];
        $summaryByIndex = collect($summary)->keyBy('index');

        DB::transaction(function () use ($dataset, $actor, $features, $summaryByIndex) {
            // Supersede any previously active dataset
            BoundaryDataset::where('is_active', true)
                ->where('id', '!=', $dataset->id)
                ->update([
                    'is_active' => false,
                    'status' => 'superseded',
                ]);

            // Update matched puroks
            foreach ($features as $index => $feature) {
                $meta = $summaryByIndex->get($index);
                if (! $meta || empty($meta['matched_purok_id'])) {
                    continue;
                }

                $purok = Purok::find($meta['matched_purok_id']);
                if ($purok && isset($feature['geometry'])) {
                    $purok->update([
                        'boundary_geometry' => $feature['geometry'],
                    ]);
                }
            }

            // Mark dataset active
            $dataset->update([
                'is_active' => true,
                'status' => 'active',
                'activated_at' => now(),
                'activated_by' => $actor->id,
            ]);
        });
    }

    /**
     * Rollback / switch to another boundary dataset.
     */
    public function rollbackTo(BoundaryDataset $targetDataset, User $actor): void
    {
        $this->activate($targetDataset, $actor);
    }

    /**
     * Calculate bounding box, vertex count, and check coordinate sanity.
     *
     * @param string $type
     * @param array $coordinates
     * @return array{bbox: ?array{min_lng: float, min_lat: float, max_lng: float, max_lat: float}, vertex_count: int, out_of_bounds: bool}
     */
    protected function calculateBoundsAndVertexCount(string $type, array $coordinates): array
    {
        $minLng = INF;
        $maxLng = -INF;
        $minLat = INF;
        $maxLat = -INF;
        $vertexCount = 0;
        $outOfBounds = false;

        $polygons = $type === 'MultiPolygon' ? $coordinates : [$coordinates];

        foreach ($polygons as $polygon) {
            if (! is_array($polygon)) {
                continue;
            }
            foreach ($polygon as $ring) {
                if (! is_array($ring)) {
                    continue;
                }
                foreach ($ring as $pt) {
                    if (! is_array($pt) || count($pt) < 2 || ! is_numeric($pt[0]) || ! is_numeric($pt[1])) {
                        continue;
                    }
                    $lng = (float) $pt[0];
                    $lat = (float) $pt[1];
                    $vertexCount++;

                    if ($lng < -180.0 || $lng > 180.0 || $lat < -90.0 || $lat > 90.0) {
                        $outOfBounds = true;
                    }

                    if ($lng < $minLng) {
                        $minLng = $lng;
                    }
                    if ($lng > $maxLng) {
                        $maxLng = $lng;
                    }
                    if ($lat < $minLat) {
                        $minLat = $lat;
                    }
                    if ($lat > $maxLat) {
                        $maxLat = $lat;
                    }
                }
            }
        }

        $bbox = $vertexCount > 0 ? [
            'min_lng' => round($minLng, 6),
            'min_lat' => round($minLat, 6),
            'max_lng' => round($maxLng, 6),
            'max_lat' => round($maxLat, 6),
        ] : null;

        return [
            'bbox' => $bbox,
            'vertex_count' => $vertexCount,
            'out_of_bounds' => $outOfBounds,
        ];
    }
}
