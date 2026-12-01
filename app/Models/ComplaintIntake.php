<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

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
        'ai_analysis_metadata',
        'original_particulars',
        'ai_review_decisions',
        'detected_language',
        'field_provenance',
        'attachments',
        'supplements',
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
            'ai_analysis_metadata' => 'array',
            'original_particulars' => 'array',
            'ai_review_decisions' => 'array',
            'field_provenance' => 'array',
            'attachments' => 'array',
            'supplements' => 'array',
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

    public function claims(): HasMany
    {
        return $this->hasMany(CaseClaim::class, 'source_complaint_id');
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

    public function isDuplicateChild(): bool
    {
        if ($this->status === 'closed_duplicate') {
            return true;
        }

        return $this->recordLinksAsSource()
            ->where('relationship_type', 'duplicate')
            ->where('status', 'confirmed')
            ->exists();
    }

    public function duplicateParentLink(): ?RecordLink
    {
        return $this->recordLinksAsSource()
            ->where('relationship_type', 'duplicate')
            ->where('status', 'confirmed')
            ->first();
    }

    public function confirmedPrimary(): ?self
    {
        $link = $this->duplicateParentLink();
        if ($link && $link->target_type === self::class) {
            return self::find($link->target_id);
        }

        return null;
    }

    public function canBeDocketed(): bool
    {
        if ($this->isDuplicateChild() || $this->status === 'closed_duplicate') {
            return false;
        }

        if (in_array($this->status, ['docketed', 'moved_to_case', 'rejected', 'referred'], true)) {
            return false;
        }

        return true;
    }

    public function isParticularsReadOnly(): bool
    {
        return in_array($this->status, ['closed_duplicate', 'moved_to_case', 'docketed', 'rejected', 'referred', 'supplemental'], true)
            || $this->isDuplicateChild();
    }
}
