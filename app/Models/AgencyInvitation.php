<?php

namespace App\Models;

use Database\Factories\AgencyInvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyInvitation extends Model
{
    /** @use HasFactory<AgencyInvitationFactory> */
    use HasFactory;

    protected $fillable = [
        'partner_agency_id',
        'email',
        'token_hash',
        'invited_by',
        'expires_at',
        'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function partnerAgency(): BelongsTo
    {
        return $this->belongsTo(PartnerAgency::class, 'partner_agency_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
