<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFiscalYear;
use App\Support\CaseStatus;
use Carbon\Carbon;
use Database\Factories\BarangayCaseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class BarangayCase extends Model
{
    /** @use HasFactory<BarangayCaseFactory> */
    use BelongsToFiscalYear, HasFactory;

    protected $table = 'cases';

    public const RESIDENCY_VERIFICATION_METHODS = [
        'barangay_record' => 'Barangay record / registry',
        'valid_id' => 'Valid ID',
        'sworn_declaration' => 'Sworn declaration',
        'other' => 'Other (specify)',
    ];

    protected $fillable = [
        'case_number',
        'blotter_record_number',
        'fiscal_year_id',
        'case_type_id',
        'record_type',
        'source',
        'source_report_id',
        'title',
        'narrative',
        'filed_on',
        'first_meeting_on',
        'mediation_started_at',
        'complaint_started_on',
        'endorsed_to_pangkat_on',
        'conciliation_extension_days',
        'incident_date',
        'incident_location',
        'purok_id',
        'status',
        'complaint_printed_at',
        'complaint_signed_received_at',
        'complaint_signed_received_by',
        'complaint_signed_document_path',
        'notices_issued_at',
        'summons_service_status',
        'summons_served_at',
        'summons_served_by',
        'summons_recipient_name',
        'summons_recipient_relation',
        'mediation_outcome',
        'repudiation_ends_at',
        'repudiated_at',
        'repudiation_ground',
        'repudiated_by',
        'repudiation_document_path',
        'court_transmitted_at',
        'cfa_issued_at',
        'encoded_by',
        'assigned_to',
        'pangkat_chairman_user_id',
        'settled_on',
        'settlement_terms',
        'settlement_amount',
        'settlement_agreement_path',
        'outcome_note',
        'is_confidential',
        'eligibility_checklist',
    ];

    protected function casts(): array
    {
        return [
            'filed_on' => 'date',
            'first_meeting_on' => 'date',
            'mediation_started_at' => 'datetime',
            'complaint_started_on' => 'date',
            'endorsed_to_pangkat_on' => 'date',
            'incident_date' => 'date',
            'complaint_printed_at' => 'datetime',
            'complaint_signed_received_at' => 'datetime',
            'notices_issued_at' => 'datetime',
            'summons_served_at' => 'datetime',
            'repudiation_ends_at' => 'datetime',
            'repudiated_at' => 'datetime',
            'court_transmitted_at' => 'datetime',
            'cfa_issued_at' => 'datetime',
            'settled_on' => 'date',
            'settlement_amount' => 'decimal:2',
            'is_confidential' => 'boolean',
            'eligibility_checklist' => 'array',
        ];
    }

    public function caseType(): BelongsTo
    {
        return $this->belongsTo(CaseType::class);
    }

    public function sourceReport(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'source_report_id');
    }

    public function complaintIntake(): HasOne
    {
        return $this->hasOne(ComplaintIntake::class, 'case_id');
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function encodedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function pangkatChairman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pangkat_chairman_user_id');
    }

    public function caseParties(): HasMany
    {
        return $this->hasMany(CaseParty::class, 'case_id');
    }

    public function parties(): BelongsToMany
    {
        return $this->belongsToMany(Party::class, 'case_parties', 'case_id', 'party_id')
            ->withPivot(['role', 'residency_at_filing', 'representative_name', 'notes'])
            ->withTimestamps();
    }

    public function complainants(): BelongsToMany
    {
        return $this->parties()->wherePivot('role', 'complainant');
    }

    public function respondents(): BelongsToMany
    {
        return $this->parties()->wherePivot('role', 'respondent');
    }

    public function witnesses(): BelongsToMany
    {
        return $this->parties()->wherePivot('role', 'witness');
    }

    public function summons(): HasMany
    {
        return $this->hasMany(Summons::class, 'case_id');
    }

    public function activeSummons(): HasMany
    {
        return $this->summons()->whereNull('voided_at')->whereNull('superseded_at');
    }

    public function hearings(): HasMany
    {
        return $this->hasMany(Hearing::class, 'case_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(CaseClaim::class, 'case_id');
    }

    public function primaryClaim(): HasOne
    {
        return $this->hasOne(CaseClaim::class, 'case_id')->where('claim_type', 'primary');
    }

    public function counterclaims(): HasMany
    {
        return $this->hasMany(CaseClaim::class, 'case_id')->where('claim_type', 'counterclaim');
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

    public function activeHearings(): HasMany
    {
        return $this->hearings()->whereNull('superseded_at');
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(CaseEscalation::class, 'case_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(CaseStatusLog::class, 'case_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CaseNote::class, 'case_id');
    }

    /**
     * Scope visible cases according to SPEC_ADDENDUM.md section 7:
     * - Admin: see everything
     * - Others: see all non-confidential cases, and confidential cases where the user has
     *   cases.view_confidential permission, or is the encoder, or is the assignee.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('is_confidential', false);

            if ($user->hasPermission('cases.view_confidential')) {
                $q->orWhere('is_confidential', true);
            } else {
                $q->orWhere(function (Builder $sub) use ($user) {
                    $sub->where('is_confidential', true)
                        ->where(function (Builder $owner) use ($user) {
                            $owner->where('encoded_by', $user->id)
                                ->orWhere('assigned_to', $user->id);
                        });
                });
            }
        });
    }

    /**
     * Determine the KP eligibility screening state for this case.
     *
     * @return 'screened'|'legacy'|'not_recorded'|'pending'
     */
    public function kpScreeningState(): string
    {
        $checklist = $this->eligibility_checklist ?? [];

        $hasCoreCriteria = ! empty($checklist['same_barangay'])
            && ! empty($checklist['kp_matter'])
            && ! empty($checklist['non_confidential']);

        $method = $checklist['residency_verification_method'] ?? null;
        if ($hasCoreCriteria && is_string($method) && array_key_exists($method, self::RESIDENCY_VERIFICATION_METHODS)) {
            if ($method !== 'other' || trim((string) ($checklist['residency_verification_other'] ?? '')) !== '') {
                return 'screened';
            }
        }

        if ($hasCoreCriteria && ! empty($checklist['residency_verified'])) {
            return 'legacy';
        }

        return $this->status === CaseStatus::FOR_DOCKETING ? 'pending' : 'not_recorded';
    }

    /**
     * Resolve the human-readable residency verification label, if recorded.
     */
    public function residencyVerificationLabel(): ?string
    {
        $checklist = $this->eligibility_checklist ?? [];
        $method = $checklist['residency_verification_method'] ?? null;

        if (! is_string($method) || ! array_key_exists($method, self::RESIDENCY_VERIFICATION_METHODS)) {
            return null;
        }

        $label = self::RESIDENCY_VERIFICATION_METHODS[$method];

        if ($method === 'other') {
            $other = trim((string) ($checklist['residency_verification_other'] ?? ''));

            return $other !== '' ? "Other: {$other}" : $label;
        }

        return $label;
    }

    /**
     * Safely resolve the name of the user who performed KP screening.
     */
    public function kpScreenerName(): string
    {
        $screenerId = $this->eligibility_checklist['screened_by'] ?? null;

        if (! $screenerId) {
            return 'Unknown user';
        }

        return User::query()->whereKey($screenerId)->value('name') ?? 'Unknown user';
    }

    /**
     * Safely parse the screening timestamp, if recorded.
     */
    public function kpScreenedAt(): ?Carbon
    {
        $raw = $this->eligibility_checklist['screened_at'] ?? null;

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }
}
