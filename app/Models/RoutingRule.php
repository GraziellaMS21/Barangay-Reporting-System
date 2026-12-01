<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoutingRule extends Model
{
    protected $fillable = ['category_id', 'partner_agency_id', 'default_assignee_id', 'within_authority', 'jurisdiction_note'];

    protected function casts(): array
    {
        return [
            'within_authority' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function partnerAgency(): BelongsTo
    {
        return $this->belongsTo(PartnerAgency::class, 'partner_agency_id');
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }
}
