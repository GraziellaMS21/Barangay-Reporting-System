<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PortalNavigation
{
    public static function allows(?User $user, array $item): bool
    {
        $route = $item['route'] ?? '';
        $isAssignee = AssignmentWorkspace::appliesTo($user);
        if (in_array($route, ['assignments.dashboard', 'assignments.index'], true)) {
            return $isAssignee;
        }
        if ($isAssignee && Str::is(AssignmentWorkspace::STAFF_REPORT_ROUTES, $route)) {
            return false;
        }

        return $user !== null
            && (empty($item['admin_only']) || $user->isAdmin())
            && (empty($item['office_admin_only']) || $user->agencyRegistration?->is_office_admin)
            && (empty($item['permission']) || $user->hasPermission($item['permission']))
            && (empty($item['requires']) || $user->hasPermission($item['requires']));
    }

    private function routes(User $user): array
    {
        $portal = match ($user->role) {
            'admin', 'staff' => 'admin',
            'agency' => 'agency',
            default => null,
        };

        return collect($portal ? config('navigation.'.$portal, []) : [])
            ->pluck('items')->collapse()
            ->filter(fn (array $item): bool => self::allows($user, $item))
            ->pluck('route')->values()->all();
    }

    public function home(User $user): string
    {
        $destination = $this->routes($user)[0] ?? null;
        if ($destination === null && $user->role === 'staff' && $user->hasPermission('reports.log_phone')) {
            $destination = 'admin.reports.phone.create';
        }

        return route($destination ?? 'home');
    }

    public function staffModuleLinks(User $user): array
    {
        $routes = $this->routes($user);

        return collect(config('navigation.admin', []))->pluck('items')->collapse()
            ->filter(fn (array $item): bool => $item['route'] !== 'admin.dashboard' && in_array($item['route'], $routes, true))
            ->mapWithKeys(fn (array $item): array => [$item['label'] => route($item['route'])])->all();
    }

    public function afterLogin(Request $request): string
    {
        $user = $request->user();
        $intended = $request->session()->pull('url.intended');
        if (is_string($intended)) {
            if (AssignmentWorkspace::appliesTo($user) && ($intended === route('assignments.index') || $intended === url('/assignments'))) {
                return route('assignments.dashboard');
            }

            foreach ($this->routes($user) as $name) {
                $url = route($name);
                if ($intended === $url || str_starts_with($intended, $url.'?')) {
                    return $intended;
                }
            }
        }

        return $this->home($user);
    }
}
