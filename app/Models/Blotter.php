<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFiscalYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Blotter extends Model
{
    use BelongsToFiscalYear, HasFactory;

    protected $fillable = [
        'blotter_number',
        'fiscal_year_id',
        'incident_date',
        'incident_time',
        'reported_at',
        'purok_id',
        'incident_location',
        'incident_type',
        'reporter_name',
        'reporter_contact',
        'reporter_address',
        'respondent_name',
        'respondent_details',
        'narrative',
        'status',
        'source',
        'source_report_id',
        'complaint_id',
        'supplements',
        'attachments',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'incident_date' => 'date',
            'reported_at' => 'datetime',
            'supplements' => 'array',
            'attachments' => 'array',
        ];
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function sourceReport(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'source_report_id');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(ComplaintIntake::class, 'complaint_id');
    }

    public function referrals(): MorphMany
    {
        return $this->morphMany(Referral::class, 'referralable')->orderByDesc('created_at');
    }

    public function recordLinksAsSource(): HasMany
    {
        return $this->hasMany(RecordLink::class, 'source_id')->where('source_type', self::class);
    }

    public function recordLinksAsTarget(): HasMany
    {
        return $this->hasMany(RecordLink::class, 'target_id')->where('target_type', self::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        // Blotter entries are accessible to staff with cases.view permission
        return $query;
    }
}
