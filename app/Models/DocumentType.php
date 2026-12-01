<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentType extends Model
{
    protected $fillable = [
        'name',
        'key',
        'is_system',
        'is_active',
        'requires_watermark_until_confirmed',
        'template_view',
        'body_template',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'requires_watermark_until_confirmed' => 'boolean',
        ];
    }

    public function signatories(): HasMany
    {
        return $this->hasMany(DocumentTypeSignatory::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isReferenced(): bool
    {
        return SignatoryAssignment::query()->where('document_type', $this->key)->exists();
    }
}
