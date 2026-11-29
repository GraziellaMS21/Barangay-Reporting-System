<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlotterEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'blotter_number',
        'fiscal_year_id',
        'source',
        'source_report_id',
        'incident_datetime',
        'reported_datetime',
        'reporting_person',
        'persons_involved',
        'description',
        'incident_location',
        'purok_id',
        'receiving_officer_id',
        'recording_officer_id',
        'status',
        'attachments',
    ];

    protected function casts(): array
    {
        return [
            'incident_datetime' => 'datetime',
            'reported_datetime' => 'datetime',
            'attachments' => 'array',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function sourceReport(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'source_report_id');
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function receivingOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiving_officer_id');
    }

    public function recordingOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recording_officer_id');
    }

    public function supplements(): HasMany
    {
        return $this->hasMany(BlotterSupplement::class);
    }

    public function relatedRecords(): HasMany
    {
        return $this->hasMany(BlotterRelatedRecord::class);
    }
}
