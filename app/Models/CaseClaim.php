<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseClaim extends Model
{
    use HasFactory;

    protected $fillable = [
        'case_id',
        'source_complaint_id',
        'claim_type',
        'complainant_name',
        'complainant_contact',
        'complainant_address',
        'respondent_name',
        'respondent_contact',
        'respondent_address',
        'allegations',
        'relief_requested',
        'evidence',
        'kp_eligible',
        'kp_ineligibility_reason',
        'status',
        'certificate_to_bar_counterclaim_issued_at',
        'certificate_to_bar_counterclaim_issued_by',
    ];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'kp_eligible' => 'boolean',
            'certificate_to_bar_counterclaim_issued_at' => 'datetime',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(BarangayCase::class, 'case_id');
    }

    public function sourceComplaint(): BelongsTo
    {
        return $this->belongsTo(ComplaintIntake::class, 'source_complaint_id');
    }

    public function certificateBarIssuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certificate_to_bar_counterclaim_issued_by');
    }

    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('claim_type', 'primary');
    }

    public function scopeCounterclaims(Builder $query): Builder
    {
        return $query->where('claim_type', 'counterclaim');
    }

    public function isCounterclaim(): bool
    {
        return $this->claim_type === 'counterclaim';
    }
}
