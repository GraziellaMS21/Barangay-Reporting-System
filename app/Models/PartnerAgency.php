<?php

namespace App\Models;

use App\Support\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerAgency extends Model
{
    use HasFactory;

    protected $table = 'partner_agencies';

    protected $fillable = [
        'name',
        'code',
        'contact_person',
        'contact_email',
        'contact_phone',
        'contact',
        'address',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isEligibleForReferral(): bool
    {
        return (bool) $this->is_active;
    }

    public function hasActiveAgencyAccount(): bool
    {
        return $this->users()
            ->where('role', UserRole::AGENCY)
            ->where('is_active', true)
            ->exists();
    }

    public function getHasAccountAttribute(): bool
    {
        if (array_key_exists('active_agency_users_count', $this->attributes)) {
            return (int) $this->attributes['active_agency_users_count'] > 0;
        }

        return $this->hasActiveAgencyAccount();
    }

    public function routingRules(): HasMany
    {
        return $this->hasMany(RoutingRule::class, 'partner_agency_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'default_partner_agency_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'partner_agency_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'partner_agency_id');
    }

    public function agencyRegistrations(): HasMany
    {
        return $this->hasMany(AgencyRegistration::class, 'partner_agency_id');
    }

    public function escalationDestinations(): HasMany
    {
        return $this->hasMany(EscalationDestination::class, 'partner_agency_id');
    }
}
