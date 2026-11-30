<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComplaintIntake extends Model
{
    use HasFactory;

    protected $fillable = [
        'complaint_number',
        'tracking_code',
        'source',
        'source_report_id',
        'blotter_id',
        'encoded_by',
        'purok_id',
        'complainant_name',
        'complainant_alias',
        'complainant_age',
        'complainant_contact',
        'complainant_address',
        'complainant_residency_claim',
        'respondent_name',
        'respondent_alias',
        'respondent_address',
        'respondent_contact',
        'incident_narrative',
        'rights_and_relief',
        'what_happened',
        'who_involved',
        'when_happened',
        'where_happened',
        'why_how_happened',
        'rights_violated',
        'relief_requested',
        'case_type_suggestion',
        'ai_suggestions',
        'ai_status',
        'ai_confidence',
        'detected_language',
        'field_provenance',
        'attachments',
        'confidentiality_screen_passed',
        'consent_at',
        'status',
        'reviewed_by',
        'reviewed_at',
        'outcome_reason',
        'case_id',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'complainant_age' => 'integer',
            'when_happened' => 'datetime',
            'ai_suggestions' => 'array',
            'field_provenance' => 'array',
            'attachments' => 'array',
            'confidentiality_screen_passed' => 'boolean',
            'consent_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(BarangayCase::class, 'case_id');
    }

    public function sourceReport(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'source_report_id');
    }

    public function blotter(): BelongsTo
    {
        return $this->belongsTo(Blotter::class, 'blotter_id');
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(ComplaintNote::class, 'complaint_id')->orderByDesc('created_at');
    }

    public function clarifications(): HasMany
    {
        return $this->hasMany(ComplaintClarification::class, 'complaint_id')->orderBy('created_at');
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class, 'purok_id');
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function getReferralTargetAttribute(): ?string
    {
        if ($this->status === 'referred' && preg_match('/^Referred to ([^:]+):/', (string) $this->outcome_reason, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    public function getReviewNotesAttribute(): ?string
    {
        return $this->outcome_reason;
    }
}
