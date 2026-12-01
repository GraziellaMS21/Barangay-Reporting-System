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
            return $query->where('partner_agency_id', $user->partner_agency_id);
        }

        return $query->assignedWorkspaceVisibleTo($user);
    }

    public static function canCoordinate(User $user): bool
    {
        return $user->is_active && $user->isStaff() && $user->hasPermission('reports.view')
            && $user->position !== BarangayPosition::KAGAWAD_PEACE_ORDER;
    }

    public static function appliesTo(?User $user): bool
    {
        if (! $user || $user->role !== UserRole::STAFF || ! $user->is_active || ! $user->hasPermission('reports.view')
            || $user->hasPermission('reports.assign') || $user->hasPermission('reports.log_phone')
            || $user->hasPermission('referrals.manage') || $user->hasPermission('agencies.manage')
            || $user->hasPermission('cases.view_confidential') || $user->hasPermission('reports_center.view')
            || $user->hasPermission('cases.view')) {
            return false;
        }

        $position = $user->position;

        return $position !== BarangayPosition::KAGAWAD_PEACE_ORDER
            && ($position === BarangayPosition::LUPON_MEMBER || $position === BarangayPosition::BARANGAY_TANOD || $position === null);
    }
}
