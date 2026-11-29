<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlotterRelatedRecord extends Model
{
    protected $fillable = ['blotter_entry_id', 'related_type', 'related_id', 'relationship', 'linked_by', 'linked_at'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function blotterEntry(): BelongsTo
    {
        return $this->belongsTo(BlotterEntry::class);
    }

    public function linkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}
