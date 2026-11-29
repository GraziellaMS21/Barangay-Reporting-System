<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoundaryDataset extends Model
{
    use HasFactory;

    protected $fillable = [
        'version',
        'source_filename',
        'source_authority',
        'received_date',
        'crs',
        'feature_count',
        'features_summary',
        'raw_geojson',
        'validation_report',
        'status',
        'is_active',
        'activated_at',
        'activated_by',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'activated_at' => 'datetime',
            'is_active' => 'boolean',
            'features_summary' => 'array',
            'validation_report' => 'array',
            'feature_count' => 'integer',
        ];
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isValid(): bool
    {
        return (bool) ($this->validation_report['is_valid'] ?? false);
    }

    public function hasBlockingErrors(): bool
    {
        return ! empty($this->validation_report['blocking_errors']);
    }

    public function getBlockingErrors(): array
    {
        return $this->validation_report['blocking_errors'] ?? [];
    }

    public function getWarnings(): array
    {
        return $this->validation_report['warnings'] ?? [];
    }
}
