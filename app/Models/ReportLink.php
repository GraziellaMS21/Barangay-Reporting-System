<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportLink extends Model
{
    use HasFactory;

    public const TYPE_DUPLICATE = 'duplicate';

    public const TYPE_RELATED = 'related';

    public const TYPE_SUPPLEMENTAL = 'supplemental';

    public const TYPE_RECURRING = 'recurring';

    public const STATUS_SUGGESTED = 'suggested';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DISMISSED = 'dismissed';

    public const SOURCE_RULES = 'rules';

    public const SOURCE_AI = 'ai';

    public const SOURCE_STAFF = 'staff';

    protected $fillable = [
        'concern_id',
        'primary_concern_id',
        'relationship_type',
        'status',
        'source',
        'score',
        'matched_signals',
        'decided_by',
        'decided_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'matched_signals' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function concern(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'concern_id');
    }

    public function primaryConcern(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'primary_concern_id');
    }

    /**
     * Backward-compatible alias for duplicate candidate
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'primary_concern_id');
    }

    /**
     * Backward-compatible alias for originating report
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'concern_id');
    }

    public function getDecisionAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => 'merged',
            self::STATUS_DISMISSED => 'dismissed',
            default => 'pending',
        };
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeSuggested(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUGGESTED);
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CONFIRMED);
    }

    public function scopeDismissed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DISMISSED);
    }

    public function scopeDuplicates(Builder $query): Builder
    {
        return $query->where('relationship_type', self::TYPE_DUPLICATE);
    }

    public function scopeRelated(Builder $query): Builder
    {
        return $query->whereIn('relationship_type', [self::TYPE_RELATED, self::TYPE_SUPPLEMENTAL, self::TYPE_RECURRING]);
    }
}
