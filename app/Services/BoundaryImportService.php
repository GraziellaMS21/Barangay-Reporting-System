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
     * @param  string  $rawJson
     */
    public function processUpload(array $metadata, string $rawContent, string $filename, ?User $actor = null): BoundaryDataset
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $rawJson = $rawContent;
        $preValidationErrors = [];

        if ($extension === 'csv') {
            $parsed = $this->parseCsvToGeoJson($rawContent);
            if ($parsed['error'] !== null) {
                $preValidationErrors[] = $parsed['error'];
                $rawJson = '';
            } else {
                $rawJson = (string) json_encode($parsed['geojson'], JSON_UNESCAPED_SLASHES);
            }
        } elseif (! in_array($extension, ['geojson', 'json', ''], true)) {
            $preValidationErrors[] = "Unsupported file type '.{$extension}'. Upload a GeoJSON (.geojson, .json) or CSV (.csv) file.";
            $rawJson = '';
        }

        if ($preValidationErrors !== []) {
            return BoundaryDataset::create([
                'version' => $metadata['version'],
                'source_filename' => $filename,
                'source_authority' => $metadata['source_authority'],
                'received_date' => $metadata['received_date'],
                'crs' => 'EPSG:4326',
                'feature_count' => 0,
                'features_summary' => [],
                'raw_geojson' => $rawContent,
                'validation_report' => [
                    'is_valid' => false,
                    'blocking_errors' => $preValidationErrors,
                    'warnings' => [],
                    'crs_detected' => 'EPSG:4326',
                    'matched_purok_count' => 0,
                    'unmatched_purok_count' => 0,
                ],
                'status' => 'rejected',
                'is_active' => false,
                'created_by' => $actor?->id,
                'notes' => $metadata['notes'] ?? null,
            ]);
        }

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
                'missing_puroks' => $validation['missing_puroks'] ?? [],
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
                'blocking_errors' => ['Malformed JSON document: '.json_last_error_msg()],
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

            // Check coordinate ranges & swapped [lat, lng] detection
            $boundsCheck = $this->calculateBoundsAndVertexCount($type, $coords);
            $featureLabel = $declaredName ?? $declaredCode ?? "Feature #{$index}";
            if ($boundsCheck['swapped_lat_lng']) {
                $blockingErrors[] = "Feature {$index} ('{$featureLabel}') appears to have swapped [latitude, longitude] coordinates. GeoJSON requires [longitude, latitude] order (e.g. [122.025, 6.915]).";
            } elseif ($boundsCheck['out_of_bounds']) {
                $blockingErrors[] = "Feature {$index} ('{$featureLabel}') contains coordinates outside valid WGS84 range (-180..180 lon, -90..90 lat).";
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
            $warnings[] = 'Dataset is missing boundary features for '.$missingPuroks->count()." active Purok(s): {$missingNames}.";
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
            'missing_puroks' => $missingPuroks->map(fn (Purok $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
            ])->values()->all(),
        ];
    }

    /**
     * Atomically activate a boundary dataset and apply geometries to canonical Puroks.
     */
    public function activate(BoundaryDataset $dataset, User $actor, string $unmatchedAction = 'skip'): void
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

        DB::transaction(function () use ($dataset, $actor, $features, $summaryByIndex, $unmatchedAction) {
            // Supersede any previously active dataset
            BoundaryDataset::where('is_active', true)
                ->where('id', '!=', $dataset->id)
                ->update([
                    'is_active' => false,
                    'status' => 'superseded',
                ]);

            $updatedSummary = $summaryByIndex->all();

            // Update matched puroks (and optionally create unmatched ones)
            foreach ($features as $index => $feature) {
                $meta = $summaryByIndex->get($index);
                $purok = $meta && ! empty($meta['matched_purok_id'])
                    ? Purok::find($meta['matched_purok_id'])
                    : null;

                if (! $purok && $unmatchedAction === 'create' && isset($feature['geometry'])) {
                    $name = trim((string) ($meta['declared_name'] ?? $meta['declared_code'] ?? ''));
                    $code = trim((string) ($meta['declared_code'] ?? ''));
                    if ($name !== '' || $code !== '') {
                        $resolvedName = $name !== '' ? $name : $code;
                        $resolvedCode = Str::slug($code !== '' ? $code : $resolvedName);
                        $purok = Purok::firstOrCreate(
                            ['code' => $resolvedCode],
                            ['name' => $resolvedName, 'is_active' => true]
                        );
                        if (isset($updatedSummary[$index])) {
                            $updatedSummary[$index]['matched_purok_id'] = $purok->id;
                            $updatedSummary[$index]['matched_purok_name'] = $purok->name;
                            $updatedSummary[$index]['matched_purok_code'] = $purok->code;
                        }
                    }
                }

                if ($purok && isset($feature['geometry'])) {
                    $purok->update([
                        'boundary_geometry' => $feature['geometry'],
                    ]);
                }
            }

            // Mark dataset active
            $dataset->update([
                'features_summary' => array_values($updatedSummary),
                'is_active' => true,
                'status' => 'active',
                'activated_at' => now(),
                'activated_by' => $actor->id,
            ]);
        });
    }

    /**
     * Delete a boundary dataset (clearing canonical purok geometries if it was active).
     */
    public function deleteDataset(BoundaryDataset $dataset): void
    {
        DB::transaction(function () use ($dataset): void {
            if ($dataset->is_active) {
                Purok::query()->update(['boundary_geometry' => null]);
            }

            $dataset->delete();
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
        $swappedLatLng = false;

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
                        if (abs($lat) > 90.0 && abs($lng) <= 90.0) {
                            $swappedLatLng = true;
                        }
                    } elseif ($lng >= 4.0 && $lng <= 22.0 && $lat >= 115.0 && $lat <= 128.0) {
                        $swappedLatLng = true;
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
            'swapped_lat_lng' => $swappedLatLng,
        ];
    }

    /**
     * Parse either WKT-based CSV (purok_name, zone_code, boundary_wkt)
     * or vertex-row CSV (purok_name, vertex_order, latitude, longitude) into a GeoJSON FeatureCollection.
     *
     * @return array{geojson: ?array<string, mixed>, error: ?string}
     */
    protected function parseCsvToGeoJson(string $rawCsv): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return ['geojson' => null, 'error' => 'Unable to read uploaded CSV stream.'];
        }

        fwrite($handle, $rawCsv);
        rewind($handle);

        $headerRow = fgetcsv($handle);
        if (! is_array($headerRow) || $headerRow === []) {
            fclose($handle);

            return ['geojson' => null, 'error' => 'CSV file is empty or missing a header row.'];
        }

        $headers = array_map(function ($col): string {
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', (string) $col);

            return strtolower(str_replace([' ', '-'], '_', trim($cleaned)));
        }, $headerRow);

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            if (count($row) !== count($headers)) {
                fclose($handle);

                return ['geojson' => null, 'error' => 'Malformed CSV: row column count does not match header count.'];
            }
            $rows[] = array_combine($headers, $row);
        }
        fclose($handle);

        if ($rows === []) {
            return ['geojson' => null, 'error' => 'CSV file contains no data rows.'];
        }

        $nameCol = $this->firstMatchingHeader($headers, ['purok_name', 'name', 'purok']);
        $codeCol = $this->firstMatchingHeader($headers, ['zone_code', 'purok_code', 'code']);
        $wktCol = $this->firstMatchingHeader($headers, ['boundary_wkt', 'wkt', 'geometry']);
        $latCol = $this->firstMatchingHeader($headers, ['latitude', 'lat']);
        $lngCol = $this->firstMatchingHeader($headers, ['longitude', 'lng', 'lon']);
        $orderCol = $this->firstMatchingHeader($headers, ['vertex_order', 'order', 'seq']);

        if ($nameCol === null) {
            return ['geojson' => null, 'error' => 'CSV must include a purok_name column.'];
        }

        $features = [];

        if ($wktCol !== null) {
            foreach ($rows as $rowIndex => $row) {
                $rowNum = $rowIndex + 2;
                $name = trim((string) ($row[$nameCol] ?? ''));
                $code = $codeCol !== null ? trim((string) ($row[$codeCol] ?? '')) : '';
                $wkt = trim((string) ($row[$wktCol] ?? ''));
                $label = $name !== '' ? $name : ($code !== '' ? $code : "Row {$rowNum}");

                if ($name === '' && $code === '') {
                    return ['geojson' => null, 'error' => "CSV row {$rowNum} is missing purok_name."];
                }
                if ($wkt === '') {
                    continue;
                }

                $geometry = $this->parseWktGeometry($wkt);
                if ($geometry === null) {
                    return ['geojson' => null, 'error' => "CSV row {$rowNum} ('{$label}') has invalid WKT geometry. Expected POLYGON((lng lat, ...)) or MULTIPOLYGON(((...)))."];
                }

                $ringError = $this->validateGeometryRings($geometry, $rowNum, $label);
                if ($ringError !== null) {
                    return ['geojson' => null, 'error' => $ringError];
                }

                $features[] = [
                    'type' => 'Feature',
                    'properties' => array_filter([
                        'name' => $name ?: null,
                        'code' => $code !== '' ? $code : null,
                    ], fn ($v) => $v !== null),
                    'geometry' => $geometry,
                ];
            }

            if ($features === []) {
                return ['geojson' => null, 'error' => 'CSV contains no boundary_wkt geometries. Fill in at least one boundary_wkt polygon before uploading.'];
            }
        } elseif ($latCol !== null && $lngCol !== null) {
            $grouped = [];
            foreach ($rows as $rowIndex => $row) {
                $name = trim((string) ($row[$nameCol] ?? ''));
                $code = $codeCol !== null ? trim((string) ($row[$codeCol] ?? '')) : '';
                if ($name === '') {
                    return ['geojson' => null, 'error' => 'CSV row '.($rowIndex + 2).' is missing purok_name.'];
                }
                $latRaw = trim((string) ($row[$latCol] ?? ''));
                $lngRaw = trim((string) ($row[$lngCol] ?? ''));
                if (! is_numeric($latRaw) || ! is_numeric($lngRaw)) {
                    return ['geojson' => null, 'error' => 'CSV row '.($rowIndex + 2)." ('{$name}') has non-numeric latitude/longitude."];
                }
                $order = $orderCol !== null && is_numeric($row[$orderCol]) ? (int) $row[$orderCol] : $rowIndex;
                $grouped[$name]['code'] ??= $code;
                $grouped[$name]['points'][] = [
                    'order' => $order,
                    'pt' => [(float) $lngRaw, (float) $latRaw],
                ];
            }

            foreach ($grouped as $purokName => $data) {
                usort($data['points'], fn (array $a, array $b) => $a['order'] <=> $b['order']);
                $ring = array_map(fn (array $item) => $item['pt'], $data['points']);

                if (count($ring) < 3) {
                    return ['geojson' => null, 'error' => "Purok '{$purokName}' needs at least 3 vertices to form a polygon."];
                }

                $first = $ring[0];
                $last = $ring[count($ring) - 1];
                if (abs($first[0] - $last[0]) > 1e-9 || abs($first[1] - $last[1]) > 1e-9) {
                    $ring[] = $first;
                }

                $features[] = [
                    'type' => 'Feature',
                    'properties' => array_filter([
                        'name' => $purokName,
                        'code' => $data['code'] !== '' ? $data['code'] : null,
                    ], fn ($v) => $v !== null),
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [$ring],
                    ],
                ];
            }
        } else {
            return ['geojson' => null, 'error' => 'Unrecognized CSV columns. Use (purok_name, zone_code, boundary_wkt) or (purok_name, vertex_order, latitude, longitude).'];
        }

        return [
            'geojson' => [
                'type' => 'FeatureCollection',
                'features' => $features,
            ],
            'error' => null,
        ];
    }

    /** @param list<string> $headers @param list<string> $candidates */
    protected function firstMatchingHeader(array $headers, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $headers, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return ?array<string, mixed> */
    protected function parseWktGeometry(string $wkt): ?array
    {
        if (preg_match('/^\s*POLYGON\s*\(\((.+)\)\)\s*$/is', $wkt, $m)) {
            $rings = $this->parseWktRings($m[1]);
            if ($rings === null) {
                return null;
            }

            return ['type' => 'Polygon', 'coordinates' => $rings];
        }

        if (preg_match('/^\s*MULTIPOLYGON\s*\(\(\((.+)\)\)\)\s*$/is', $wkt, $m)) {
            $polyStrings = preg_split('/\)\)\s*,\s*\(\(/', $m[1]) ?: [];
            $polygons = [];
            foreach ($polyStrings as $polyStr) {
                $rings = $this->parseWktRings($polyStr);
                if ($rings === null) {
                    return null;
                }
                $polygons[] = $rings;
            }

            return $polygons !== [] ? ['type' => 'MultiPolygon', 'coordinates' => $polygons] : null;
        }

        return null;
    }

    /** @return ?list<list<list<float>>> */
    protected function parseWktRings(string $ringsText): ?array
    {
        $ringStrings = preg_split('/\)\s*,\s*\(/', $ringsText) ?: [];
        $rings = [];

        foreach ($ringStrings as $ringStr) {
            $points = [];
            foreach (explode(',', $ringStr) as $pair) {
                $parts = preg_split('/\s+/', trim($pair)) ?: [];
                if (count($parts) < 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
                    return null;
                }
                $points[] = [(float) $parts[0], (float) $parts[1]];
            }
            if ($points === []) {
                return null;
            }
            $rings[] = $points;
        }

        return $rings !== [] ? $rings : null;
    }

    /**
     * Convert a GeoJSON Polygon or MultiPolygon geometry into WKT (lng lat order).
     *
     * @param  array<string, mixed>  $geometry
     */
    public function geometryToWkt(array $geometry): ?string
    {
        $type = $geometry['type'] ?? null;
        $coords = $geometry['coordinates'] ?? null;
        if (! is_array($coords) || $coords === []) {
            return null;
        }

        $formatRing = static function (array $ring): ?string {
            $pairs = [];
            foreach ($ring as $pt) {
                if (! is_array($pt) || count($pt) < 2 || ! is_numeric($pt[0]) || ! is_numeric($pt[1])) {
                    continue;
                }
                $pairs[] = ((float) $pt[0]).' '.((float) $pt[1]);
            }

            return count($pairs) >= 4 ? '('.implode(', ', $pairs).')' : null;
        };

        if ($type === 'Polygon') {
            $ringTexts = [];
            foreach ($coords as $ring) {
                if (! is_array($ring)) {
                    continue;
                }
                $formatted = $formatRing($ring);
                if ($formatted !== null) {
                    $ringTexts[] = $formatted;
                }
            }

            return $ringTexts !== [] ? 'POLYGON('.implode(', ', $ringTexts).')' : null;
        }

        if ($type === 'MultiPolygon') {
            $polyTexts = [];
            foreach ($coords as $polygon) {
                if (! is_array($polygon)) {
                    continue;
                }
                $ringTexts = [];
                foreach ($polygon as $ring) {
                    if (! is_array($ring)) {
                        continue;
                    }
                    $formatted = $formatRing($ring);
                    if ($formatted !== null) {
                        $ringTexts[] = $formatted;
                    }
                }
                if ($ringTexts !== []) {
                    $polyTexts[] = '('.implode(', ', $ringTexts).')';
                }
            }

            return $polyTexts !== [] ? 'MULTIPOLYGON('.implode(', ', $polyTexts).')' : null;
        }

        return null;
    }

    /**
     * Validate WKT polygon rings for closure, minimum points, WGS84 bounds, and self-intersection.
     *
     * @param  array<string, mixed>  $geometry
     */
    protected function validateGeometryRings(array $geometry, int $rowNum, string $label): ?string
    {
        $polygons = $geometry['type'] === 'MultiPolygon'
            ? $geometry['coordinates']
            : [$geometry['coordinates']];

        foreach ($polygons as $polygon) {
            foreach ($polygon as $ring) {
                if (count($ring) < 4) {
                    return "CSV row {$rowNum} ('{$label}'): polygon ring must have at least 4 coordinates (3 distinct vertices plus closing point).";
                }

                $first = $ring[0];
                $last = $ring[count($ring) - 1];
                if (abs($first[0] - $last[0]) > 1e-9 || abs($first[1] - $last[1]) > 1e-9) {
                    return "CSV row {$rowNum} ('{$label}'): polygon ring is not closed (first and last coordinates must match).";
                }

                foreach ($ring as $pt) {
                    $lng = $pt[0];
                    $lat = $pt[1];
                    if ($lng < -180.0 || $lng > 180.0 || $lat < -90.0 || $lat > 90.0) {
                        return "CSV row {$rowNum} ('{$label}'): coordinates ({$lng}, {$lat}) are outside valid WGS84 bounds.";
                    }
                }

                if ($this->ringSelfIntersects($ring)) {
                    return "CSV row {$rowNum} ('{$label}'): polygon boundary is self-intersecting.";
                }
            }
        }

        return null;
    }

    /**
     * @param  list<list<float>>  $ring
     */
    protected function ringSelfIntersects(array $ring): bool
    {
        $n = count($ring) - 1;
        if ($n < 4) {
            return false;
        }

        for ($i = 0; $i < $n; $i++) {
            $a1 = $ring[$i];
            $a2 = $ring[$i + 1];
            for ($j = $i + 2; $j < $n; $j++) {
                // Skip adjacent closing edge (first and last share vertex 0)
                if ($i === 0 && $j === $n - 1) {
                    continue;
                }
                if ($this->segmentsIntersect($a1, $a2, $ring[$j], $ring[$j + 1])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<float>  $p1
     * @param  list<float>  $p2
     * @param  list<float>  $q1
     * @param  list<float>  $q2
     */
    private function segmentsIntersect(array $p1, array $p2, array $q1, array $q2): bool
    {
        $ccw = static fn (array $a, array $b, array $c): float => ($c[1] - $a[1]) * ($b[0] - $a[0]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        $d1 = $ccw($q1, $q2, $p1);
        $d2 = $ccw($q1, $q2, $p2);
        $d3 = $ccw($p1, $p2, $q1);
        $d4 = $ccw($p1, $p2, $q2);

        return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0))
            && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0));
    }
}
