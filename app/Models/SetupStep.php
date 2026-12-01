<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SetupStep extends Model
{
    protected $fillable = [
        'step_key',
        'confirmed_at',
        'confirmed_by',
        'skipped_at',
        'skipped_by',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'skipped_at' => 'datetime',
        ];
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function skippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'skipped_by');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function isSkipped(): bool
    {
        return $this->confirmed_at === null && $this->skipped_at !== null;
    }
}
