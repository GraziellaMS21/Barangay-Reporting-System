<?php

namespace App\Models;

use App\Models\Concerns\HasConfirmation;
use App\Support\BarangayPosition;
use Database\Factories\SignatoryAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatoryAssignment extends Model
{
    /** @use HasFactory<SignatoryAssignmentFactory> */
    use HasConfirmation, HasFactory;

    protected $fillable = [
        'document_type',
        'role_label',
        'user_id',
        'position',
        'sort_order',
        'is_confirmed',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_confirmed' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getPositionLabelAttribute(): ?string
    {
        return BarangayPosition::label($this->position);
    }
}
