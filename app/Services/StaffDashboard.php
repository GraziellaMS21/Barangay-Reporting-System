<?php

namespace App\Services;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\Hearing;
use App\Models\Referral;
use App\Models\Report;
use App\Models\Summons;
use App\Models\User;
use App\Support\CaseStatus;
use App\Support\DashboardType;
use App\Support\PortalNavigation;
use Illuminate\View\View;

class StaffDashboard
{
    public function render(User $user, DashboardType $type): View
    {
        $counts = [];
        $lists = [];
        $links = [];
        $chart = [];
        $canViewReports = $user->hasPermission('reports.view');
        $canViewCases = $user->hasPermission('cases.view');
        $activeCases = [CaseStatus::FILED, CaseStatus::IN_MEDIATION, CaseStatus::IN_CONCILIATION];

        if ($type === DashboardType::Intake) {
            if ($canViewReports) {
                $counts['New concerns'] = Report::whereNull('primary_report_id')->where('status', 'submitted')->count();
                $counts['Needs clarification'] = Report::whereNull('primary_report_id')->where('status', 'needs_info')->count();
                $counts['Location not verified'] = Report::whereNull('primary_report_id')->open()->where(fn ($query) => $query->whereNull('jurisdiction_status')->orWhere('jurisdiction_status', 'uncertain'))->count();
                $counts['Awaiting assignment'] = Report::whereNull('primary_report_id')->open()->whereNull('assigned_to')->count();
                $links['Concern Intake'] = route('admin.reports.index');
            }
            if ($user->hasPermission('referrals.manage')) {
                $counts['Referrals needing follow-up'] = Referral::query()->needsAttention()->count();
                $links['Referrals & Routing'] = route('admin.referrals.index');
            }
            if ($user->hasPermission('reports.log_phone')) {
                $links['Log phone report'] = route('admin.reports.phone.create');
            }
            if ($user->hasPermission('cases.create')) {
                $links['New walk-in Blotter'] = route('admin.blotter.create');
                $links['New walk-in Complaint'] = route('admin.complaints.create');
            }
        }

        if ($canViewCases && in_array($type, [DashboardType::Intake, DashboardType::Lupon], true)) {
            $walkIns = $type === DashboardType::Intake;
            $lists[$walkIns ? 'Recent walk-in Blotters' : 'Recently filed Blotters'] = Blotter::query()->visibleTo($user)
                ->when($walkIns, fn ($query) => $query->where('source', 'walk_in'))
                ->latest('reported_at')->limit(5)->pluck('blotter_number');
            $lists[$walkIns ? 'Recent walk-in Complaints' : 'Recently filed Complaints'] = ComplaintIntake::query()
                ->where(fn ($query) => $query->whereNull('case_id')->orWhereHas('case', fn ($case) => $case->visibleTo($user)))
                ->when($walkIns, fn ($query) => $query->where('source', 'walk_in'))
                ->latest('submitted_at')->limit(5)->get(['id'])->map(fn (ComplaintIntake $complaint) => 'Complaint #'.$complaint->id);
        }

        if ($type === DashboardType::Lupon && $canViewCases) {
            $counts['Active cases'] = BarangayCase::query()->visibleTo($user)->whereIn('status', $activeCases)->count();
            $caseScope = fn ($query) => $query->visibleTo($user)->whereIn('status', $activeCases);
            $counts['Upcoming hearings'] = Hearing::query()->whereHas('case', $caseScope)
                ->where('status', 'scheduled')->whereNull('superseded_at')->whereBetween('scheduled_at', [now(), now()->addDays(7)])->count();
            $counts['Summons awaiting service'] = Summons::query()->whereHas('case', $caseScope)
                ->whereNull('served_on')->whereNull('voided_at')->whereNull('superseded_at')->count();
            $links['Barangay Cases'] = route('admin.cases.index');
            $links['Conciliation Hearings'] = route('admin.hearings.index');
        }

        if ($type === DashboardType::Oversight) {
            if ($canViewReports) {
                $chart = Report::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
                $counts['Concerns'] = array_sum($chart);
            }
            if ($canViewCases) {
                $counts['Blotters'] = Blotter::query()->visibleTo($user)->count();
                $counts['Complaints'] = ComplaintIntake::query()
                    ->where(fn ($query) => $query->whereNull('case_id')->orWhereHas('case', fn ($case) => $case->visibleTo($user)))->count();
                $counts['Barangay Cases'] = BarangayCase::query()->visibleTo($user)->count();
                if ($user->hasPermission('cases.view_confidential')) {
                    $counts['Confidential cases'] = BarangayCase::where('is_confidential', true)->count();
                }
            }
        }

        if ($type === DashboardType::Office && $canViewReports && $user->office_id !== null) {
            $officeReports = Report::query()->where('office_id', $user->office_id);
            $assigned = (clone $officeReports)->where('assigned_to', $user->id);
            $open = (clone $officeReports)->open();
            $counts['My assigned concerns'] = (clone $assigned)->count();
            $counts['Open concerns in my office'] = (clone $open)->count();
            $lists['My assigned concerns'] = $assigned->latest()->limit(5)->pluck('tracking_code');
            $lists['Open concerns in my office'] = $open->latest()->limit(5)->pluck('tracking_code');
        }

        if ($type === DashboardType::Minimal) {
            $links = app(PortalNavigation::class)->staffModuleLinks($user);
        }

        return view('admin.staff-dashboard', compact('user', 'type', 'counts', 'lists', 'links', 'chart'));
    }
}
