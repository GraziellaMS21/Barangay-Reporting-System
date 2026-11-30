<?php

namespace App\Support;

use App\Models\User;

enum DashboardType: string
{
    case Admin = 'Admin Dashboard';
    case Intake = 'Intake Desk Dashboard';
    case Lupon = 'Lupon Case Desk Dashboard';
    case Oversight = 'Oversight Dashboard';
    case Office = 'Office Staff Dashboard';
    case Minimal = 'Staff Dashboard';

    public static function resolve(User $user): self
    {
        return match (true) {
            $user->isAdmin() => self::Admin,
            $user->hasPermission('reports.assign') => self::Intake,
            $user->hasPermission('cases.summons') => self::Lupon,
            $user->hasPermission('cases.view_confidential'), $user->hasPermission('reports_center.view') => self::Oversight,
            $user->office_id !== null && $user->hasPermission('reports.view') => self::Office,
            default => self::Minimal,
        };
    }
}
