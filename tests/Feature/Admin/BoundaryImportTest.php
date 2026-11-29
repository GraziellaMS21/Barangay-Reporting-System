<?php

namespace Tests\Feature\Admin;

use App\Models\BoundaryDataset;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BoundaryImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $staff;
    protected Purok $purokCentro;
    protected Purok $purokMabini;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        // Create canonical puroks with codes
        $this->purokCentro = Purok::factory()->create([
            'name' => 'Purok Centro',
            'code' => 'purok-centro',
            'is_active' => true,
            'boundary_geometry' => null,
        ]);

        $this->purokMabini = Purok::factory()->create([
            'name' => 'Purok Mabini',
            'code' => 'purok-mabini',
            'is_active' => true,
            'boundary_geometry' => null,
        ]);
    }

    public function test_unauthorized_user_cannot_access_boundary_datasets(): void
    {
        $this->actingAs($this->staff);

        $response = $this->get(route('admin.boundaries.index'));
        $response->assertForbidden();

        $response = $this->get(route('admin.boundaries.create'));
        $response->assertForbidden();
    }

    public function test_authorized_user_can_view_boundary_datasets_index(): void
    {
        $this->actingAs($this->admin);

        $response = $this->get(route('admin.boundaries.index'));
        $response->assertOk();
        $response->assertSee('Official Boundary Datasets');
        $response->assertSee('Provisional / Prototype');
    }

    public function test_can_upload_and_validate_valid_geojson_dataset(): void
    {
        $this->actingAs($this->admin);

        $validGeoJson = json_encode([
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'urn:ogc:def:crs:EPSG::4326']
            ],
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'code' => 'purok-centro',
                        'name' => 'Purok Centro',
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [
                            [
                                [123.880, 10.310],
                                [123.885, 10.310],
                                [123.885, 10.315],
                                [123.880, 10.315],
                                [123.880, 10.310],
                            ]
                        ]
                    ]
                ],
                [
                    'type' => 'Feature',
                    'properties' => [
                        'code' => 'purok-mabini',
                        'name' => 'Purok Mabini',
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [
                            [
                                [123.885, 10.310],
                                [123.890, 10.310],
                                [123.890, 10.315],
                                [123.885, 10.315],
                                [123.885, 10.310],
                            ]
                        ]
                    ]
                ]
            ]
        ]);

        $file = UploadedFile::fake()->createWithContent('barangay_boundaries_2026.geojson', $validGeoJson);

        $response = $this->post(route('admin.boundaries.store'), [
            'version' => '2026.Q4-OFFICIAL',
            'source_authority' => 'City Planning and Development Office',
            'received_date' => '2026-11-20',
            'notes' => 'Official boundaries survey from City GIS office.',
            'geojson_file' => $file,
        ]);

        $dataset = BoundaryDataset::where('version', '2026.Q4-OFFICIAL')->first();
        $this->assertNotNull($dataset);

        $response->assertRedirect(route('admin.boundaries.show', $dataset));
        $this->assertTrue($dataset->isValid());
        $this->assertFalse($dataset->hasBlockingErrors());
        $this->assertEquals(2, $dataset->feature_count);
        $this->assertEquals('pending_review', $dataset->status);
        $this->assertFalse($dataset->is_active);

        // Geometries on puroks should NOT be updated yet (waiting for explicit activation)
        $this->purokCentro->refresh();
        $this->assertNull($this->purokCentro->boundary_geometry);
    }

    public function test_rejects_malformed_json_upload(): void
    {
        $this->actingAs($this->admin);

        $malformedJson = "{ 'type': 'FeatureCollection', invalid json ... ";
        $file = UploadedFile::fake()->createWithContent('invalid.geojson', $malformedJson);

        $response = $this->post(route('admin.boundaries.store'), [
            'version' => '2026.INVALID',
            'source_authority' => 'CPDO',
            'received_date' => '2026-11-20',
            'geojson_file' => $file,
        ]);

        $dataset = BoundaryDataset::where('version', '2026.INVALID')->first();
        $this->assertNotNull($dataset);
        $this->assertEquals('rejected', $dataset->status);
        $this->assertTrue($dataset->hasBlockingErrors());
        $this->assertStringContainsString('Malformed JSON', $dataset->getBlockingErrors()[0]);
    }

    public function test_rejects_unsupported_crs_outside_wgs84(): void
    {
        $this->actingAs($this->admin);

        $invalidCrsGeoJson = json_encode([
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'EPSG:3857'] // Web Mercator in meters, not WGS84 EPSG:4326
            ],
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['code' => 'purok-centro'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [
                            [
                                [13789000, 1154000],
                                [13790000, 1154000],
                                [13790000, 1155000],
                                [13789000, 1155000],
                                [13789000, 1154000],
                            ]
                        ]
                    ]
                ]
            ]
        ]);

        $file = UploadedFile::fake()->createWithContent('crs_3857.geojson', $invalidCrsGeoJson);

        $this->post(route('admin.boundaries.store'), [
            'version' => '2026.CRS-ERROR',
            'source_authority' => 'External Contractor',
            'received_date' => '2026-11-20',
            'geojson_file' => $file,
        ]);

        $dataset = BoundaryDataset::where('version', '2026.CRS-ERROR')->first();
        $this->assertTrue($dataset->hasBlockingErrors());
        $this->assertStringContainsString('Unsupported Coordinate Reference System', $dataset->getBlockingErrors()[0]);
    }

    public function test_detects_duplicate_purok_boundary_features_as_blocking_error(): void
    {
        $this->actingAs($this->admin);

        $duplicateGeoJson = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['code' => 'purok-centro', 'name' => 'Purok Centro Part 1'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[123.880, 10.310], [123.885, 10.310], [123.885, 10.315], [123.880, 10.315], [123.880, 10.310]]]
                    ]
                ],
                [
                    'type' => 'Feature',
                    'properties' => ['code' => 'purok-centro', 'name' => 'Purok Centro Part 2'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[123.885, 10.310], [123.890, 10.310], [123.890, 10.315], [123.885, 10.315], [123.885, 10.310]]]
                    ]
                ]
            ]
        ]);

        $file = UploadedFile::fake()->createWithContent('duplicate.geojson', $duplicateGeoJson);

        $this->post(route('admin.boundaries.store'), [
            'version' => '2026.DUPLICATE',
            'source_authority' => 'CPDO',
            'received_date' => '2026-11-20',
            'geojson_file' => $file,
        ]);

        $dataset = BoundaryDataset::where('version', '2026.DUPLICATE')->first();
        $this->assertNotNull($dataset);
        $this->assertTrue($dataset->hasBlockingErrors());
        $this->assertStringContainsString('Duplicate boundary definition for Purok', $dataset->getBlockingErrors()[0]);
    }

    public function test_blocks_activation_when_dataset_has_errors(): void
    {
        $this->actingAs($this->admin);

        $dataset = BoundaryDataset::create([
            'version' => '2026.BLOCKED',
            'source_filename' => 'blocked.geojson',
            'source_authority' => 'Unknown',
            'received_date' => now(),
            'crs' => 'EPSG:4326',
            'validation_report' => [
                'is_valid' => false,
                'blocking_errors' => ['Duplicate feature detected.'],
                'warnings' => [],
            ],
            'status' => 'rejected',
            'is_active' => false,
        ]);

        $response = $this->post(route('admin.boundaries.activate', $dataset));
        $response->assertSessionHas('error');
        $dataset->refresh();
        $this->assertFalse($dataset->is_active);
    }

    public function test_atomic_activation_updates_purok_boundary_geometry_and_supersedes_prior_dataset(): void
    {
        $this->actingAs($this->admin);

        // Create an existing report referencing Purok Centro to verify historical data remains intact
        $historicalReport = Report::factory()->create([
            'purok_id' => $this->purokCentro->id,
            'lat' => 10.312,
            'lng' => 123.882,
        ]);

        $geojson1 = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['code' => 'purok-centro'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[123.880, 10.310], [123.885, 10.310], [123.885, 10.315], [123.880, 10.315], [123.880, 10.310]]]
                    ]
                ]
            ]
        ];

        $dataset1 = BoundaryDataset::create([
            'version' => '2025.v1',
            'source_filename' => 'v1.geojson',
            'source_authority' => 'CPDO',
            'received_date' => '2025-01-01',
            'crs' => 'EPSG:4326',
            'feature_count' => 1,
            'features_summary' => [
                [
                    'index' => 0,
                    'declared_code' => 'purok-centro',
                    'matched_purok_id' => $this->purokCentro->id,
                    'matched_purok_code' => $this->purokCentro->code,
                ]
            ],
            'raw_geojson' => json_encode($geojson1),
            'validation_report' => ['is_valid' => true, 'blocking_errors' => [], 'warnings' => []],
            'status' => 'pending_review',
            'is_active' => false,
        ]);

        // Activate Dataset 1
        $response = $this->post(route('admin.boundaries.activate', $dataset1));
        $response->assertRedirect(route('admin.boundaries.show', $dataset1));

        $dataset1->refresh();
        $this->assertTrue($dataset1->is_active);
        $this->assertEquals('active', $dataset1->status);
        $this->assertNotNull($dataset1->activated_at);
        $this->assertEquals($this->admin->id, $dataset1->activated_by);

        $this->purokCentro->refresh();
        $this->assertNotNull($this->purokCentro->boundary_geometry);
        $this->assertEquals('Polygon', $this->purokCentro->boundary_geometry['type']);

        // Verify historical report coordinates and reference are untouched
        $historicalReport->refresh();
        $this->assertEquals($this->purokCentro->id, $historicalReport->purok_id);
        $this->assertEquals(10.312, $historicalReport->lat);
        $this->assertEquals(123.882, $historicalReport->lng);

        // Now upload and activate Dataset 2 (with updated geometry)
        $geojson2 = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['code' => 'purok-centro'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[123.881, 10.311], [123.886, 10.311], [123.886, 10.316], [123.881, 10.316], [123.881, 10.311]]]
                    ]
                ]
            ]
        ];

        $dataset2 = BoundaryDataset::create([
            'version' => '2026.v2',
            'source_filename' => 'v2.geojson',
            'source_authority' => 'CPDO',
            'received_date' => '2026-06-01',
            'crs' => 'EPSG:4326',
            'feature_count' => 1,
            'features_summary' => [
                [
                    'index' => 0,
                    'declared_code' => 'purok-centro',
                    'matched_purok_id' => $this->purokCentro->id,
                    'matched_purok_code' => $this->purokCentro->code,
                ]
            ],
            'raw_geojson' => json_encode($geojson2),
            'validation_report' => ['is_valid' => true, 'blocking_errors' => [], 'warnings' => []],
            'status' => 'pending_review',
            'is_active' => false,
        ]);

        $this->post(route('admin.boundaries.activate', $dataset2));

        $dataset2->refresh();
        $dataset1->refresh();

        $this->assertTrue($dataset2->is_active);
        $this->assertEquals('active', $dataset2->status);

        // Prior dataset 1 must be superseded
        $this->assertFalse($dataset1->is_active);
        $this->assertEquals('superseded', $dataset1->status);

        // Purok Centro geometry updated to v2
        $this->purokCentro->refresh();
        $this->assertEquals(123.881, $this->purokCentro->boundary_geometry['coordinates'][0][0][0]);

        // Rollback back to Dataset 1
        $this->post(route('admin.boundaries.rollback', $dataset1));

        $dataset1->refresh();
        $dataset2->refresh();

        $this->assertTrue($dataset1->is_active);
        $this->assertEquals('active', $dataset1->status);
        $this->assertFalse($dataset2->is_active);
        $this->assertEquals('superseded', $dataset2->status);

        // Purok Centro geometry restored to v1
        $this->purokCentro->refresh();
        $this->assertEquals(123.880, $this->purokCentro->boundary_geometry['coordinates'][0][0][0]);

        // Historical report remains intact
        $historicalReport->refresh();
        $this->assertEquals($this->purokCentro->id, $historicalReport->purok_id);
    }
}
