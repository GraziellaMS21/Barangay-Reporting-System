<?php

namespace App\Support;

use App\Models\Referral;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AssignmentWorkspace
{
    public const WORK_STATUSES = ['routed', 'in_progress', 'on_hold'];

    public const UPDATE_TYPES = ['inspection_scheduled', 'work_started', 'waiting_materials'];

    public const STAFF_REPORT_ROUTES = ['admin.dashboard*', 'admin.reports.*', 'admin.map*', 'admin.search*', 'admin.reports-center.*', 'admin.referrals.*'];

    public static function visibleItems(Builder $query, User $user): Builder
    {
        if ($query->getModel() instanceof Referral) {
            return $query->where(function ($q) use ($user) {
                $q->where('office_id', $user->office_id)
                  ->orWhere('agency_id', $user->office_id);
            });
        }

        return $query->assignedWorkspaceVisibleTo($user);
    }

    public static function canCoordinate(User $user): bool
    {
        return $user->is_active && $user->isStaff() && $user->hasPermission('reports.view')
            && $user->personnel?->position?->code !== 'kagawad_peace_order';
    }

    public static function appliesTo(?User $user): bool
    {
        if (! $user || $user->role !== UserRole::STAFF || ! $user->is_active || ! $user->hasPermission('reports.view')
            || $user->hasPermission('reports.assign') || $user->hasPermission('reports.log_phone')) {
            return false;
        }

        $position = $user->personnel?->position?->code;

        return $position !== 'kagawad_peace_order'
            && ($position === 'lupon_member' || $user->office?->is_internal);
    }
}
