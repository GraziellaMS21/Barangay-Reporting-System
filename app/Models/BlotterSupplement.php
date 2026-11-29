<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlotterSupplement extends Model
{
    protected $fillable = ['blotter_entry_id', 'user_id', 'note', 'action'];

    public function blotterEntry(): BelongsTo
    {
        return $this->belongsTo(BlotterEntry::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
