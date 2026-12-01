<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentTypeSignatory extends Model
{
    public const ROLES = [
        'prepared_by' => 'Prepared by',
        'approved_by' => 'Approved by',
        'attested_by' => 'Attested by',
        'presided_by' => 'Presided by',
        'noted_by' => 'Noted by',
    ];

    protected $fillable = [
        'document_type_id',
        'role',
        'assigned_position',
        'user_id',
        'sort_order',
        'is_confirmed',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_confirmed' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
