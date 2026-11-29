<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'complaint_number',
        'fiscal_year_id',
        'source',
        'source_report_id',
        'complaint_intake_id',
        'blotter_entry_id',
        'complainant_party_id',
        'respondent_party_id',
        'nature',
        'narrative',
        'incident_datetime',
        'incident_location',
        'purok_id',
        'intake_status',
        'acceptance_decision',
        'acceptance_reason',
        'assessment_notes',
        'assigned_intake_officer_id',
        'reviewed_by',
        'reviewed_at',
        'endorsed_by',
        'endorsed_at',
        'case_id',
        'is_confidential',
    ];

    protected function casts(): array
    {
        return [
            'incident_datetime' => 'datetime',
            'reviewed_at' => 'datetime',
            'endorsed_at' => 'datetime',
            'is_confidential' => 'boolean',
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

    public function complaintIntake(): BelongsTo
    {
        return $this->belongsTo(ComplaintIntake::class);
    }

    public function blotterEntry(): BelongsTo
    {
        return $this->belongsTo(BlotterEntry::class);
    }

    public function complainantParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'complainant_party_id');
    }

    public function respondentParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'respondent_party_id');
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function assignedIntakeOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_intake_officer_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function endorser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'endorsed_by');
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(BarangayCase::class, 'case_id');
    }
}
