<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class RecordLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'source_type',
        'source_id',
        'target_type',
        'target_id',
        'primary_id',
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

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeSuggested(Builder $query): Builder
    {
        return $query->where('status', 'suggested');
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    public function scopeDismissed(Builder $query): Builder
    {
        return $query->where('status', 'dismissed');
    }

    public function scopeDuplicates(Builder $query): Builder
    {
        return $query->where('relationship_type', 'duplicate');
    }

    public function scopeCrossComplaints(Builder $query): Builder
    {
        return $query->where('relationship_type', 'cross_complaint');
    }

    public function scopeRelated(Builder $query): Builder
    {
        return $query->where('relationship_type', 'related');
    }

    public function scopeSupplemental(Builder $query): Builder
    {
        return $query->where('relationship_type', 'supplemental');
    }

    public function scopeRecurring(Builder $query): Builder
    {
        return $query->where('relationship_type', 'recurring');
    }
}
