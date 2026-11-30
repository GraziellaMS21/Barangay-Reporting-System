<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFiscalYear;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Referral extends Model
{
    use BelongsToFiscalYear;

    public const STATUSES = [
        'prepared' => 'Prepared',
        'sent' => 'Sent',
        'acknowledged' => 'Acknowledged',
        'action_taken' => 'Action taken',
        'closed' => 'Closed',
    ];

    public const OUTCOMES = [
        'resolved' => 'Resolved',
        'declined' => 'Declined',
        'no_response' => 'No response',
    ];

    public const SENT_VIA = [
        'email' => 'Email',
        'hand_delivered' => 'Hand delivered',
        'phone' => 'Phone',
        'portal' => 'Agency Portal',
    ];

    public const CHANNELS = [
        'phone' => 'Phone call',
        'email' => 'Email',
        'site_visit' => 'Site visit',
        'other' => 'Other',
    ];

    /** Statuses an open referral may move to through an agency update. */
    public const UPDATE_TARGET_STATUSES = ['acknowledged', 'action_taken'];

    protected $fillable = [
        'fiscal_year_id',
        'report_id',
        'case_id',
        'referralable_type',
        'referralable_id',
        'office_id',
        'agency_id',
        'agency_name',
        'contact_person',
        'reference_no',
        'referral_text',
        'reason_category',
        'information_shared',
        'resident_informed',
        'resident_informed_how',
        'letter_versions',
        'mode',
        'status',
        'method',
        'sent_at',
        'sent_via',
        'agency_reference_no',
        'follow_up_at',
        'acknowledged_at',
        'expected_completion_date',
        'closed_at',
        'outcome',
        'prepared_by',
        'created_by',
        'follow_up_owner_id',
        'handler_user_id',
        'returned_reason',
        'on_hold_reason',
    ];

    protected static function booted(): void
    {
        static::creating(function (Referral $referral): void {
            if ($referral->follow_up_owner_id === null && $referral->prepared_by !== null) {
                $referral->follow_up_owner_id = $referral->prepared_by;
            }
            if ($referral->agency_id === null && $referral->office_id !== null) {
                $referral->agency_id = $referral->office_id;
            }
            if ($referral->office_id === null && $referral->agency_id !== null) {
                $referral->office_id = $referral->agency_id;
            }
            if (empty($referral->mode)) {
                $referral->mode = 'manual';
            }
        });
    }

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'follow_up_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'expected_completion_date' => 'date',
            'closed_at' => 'datetime',
            'letter_versions' => 'array',
            'information_shared' => 'array',
            'resident_informed' => 'boolean',
        ];
    }

    public function referralable(): MorphTo
    {
        return $this->morphTo();
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(BarangayCase::class, 'case_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'agency_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_user_id');
    }

    public function isInSystem(): bool
    {
        return $this->mode === 'in_system';
    }

    public function isManual(): bool
    {
        return ! $this->isInSystem();
    }

    public function agencyDisplayName(): string
    {
        return $this->agency?->name ?? $this->agency_name ?? $this->office?->name ?? 'External Agency';
    }

    public function hasActiveLinkedAccount(): bool
    {
        return ($this->agency && $this->agency->hasActiveAgencyAccount())
            || ($this->office && $this->office->hasActiveAgencyAccount());
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReferralAttachment::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function followUpOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_owner_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ReferralUpdate::class)->latest('occurred_at')->latest('id');
    }

    public function residentVisibleUpdates(): HasMany
    {
        return $this->hasMany(ReferralUpdate::class)
            ->where('visible_to_resident', true)
            ->latest('occurred_at')
            ->latest('id');
    }

    public function isOpen(): bool
    {
        return $this->status !== 'closed';
    }

    public function isUnacknowledgedDue(): bool
    {
        return $this->isOpen()
            && $this->isInSystem()
            && $this->acknowledged_at === null
            && $this->sent_at !== null
            && $this->sent_at->copy()->addDays(3)->isPast();
    }

    public function isOverdue(): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        if ($this->expected_completion_date !== null) {
            return $this->expected_completion_date->isPast();
        }

        return $this->follow_up_at !== null && $this->follow_up_at->isPast();
    }

    public function scopeNeedsAttention($query)
    {
        return $query->where(function ($query): void {
            $query->where('status', 'prepared')
                ->orWhere(function ($inner): void {
                    $inner->whereNotNull('follow_up_at')
                        ->where('follow_up_at', '<', now())
                        ->whereNotIn('status', ['closed']);
                });
        });
    }
}
