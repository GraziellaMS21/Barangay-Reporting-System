<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'complaint_id',
        'user_id',
        'body',
        'note_type',
        'contacted_person',
        'contact_date',
    ];

    protected function casts(): array
    {
        return [
            'contact_date' => 'date',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(ComplaintIntake::class, 'complaint_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
