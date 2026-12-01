<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="turbo-cache-control" content="no-cache">
  <meta name="turbo-prefetch" content="false">
  @php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->isAdmin() ?? false;
    $assignmentWorkspace = \App\Support\AssignmentWorkspace::appliesTo($currentUser);
    $roleLabel = $isAdmin ? 'Admin' : 'Staff';
    $roleClass = $isAdmin ? 'admin' : 'staff';
    $brandSubtitle = \App\Support\DashboardType::resolve($currentUser)->value;
    $dashboardRoute = app(\App\Support\PortalNavigation::class)->home($currentUser);
  @endphp
  <title>@yield('title', $brandSubtitle) | Barangay Calarian</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  @stack('head')
</head>
<x-hall-background class="staff-site-background" data-turbo="{{ config('features.admin_turbo', true) ? 'true' : 'false' }}">
  <div class="staff-shell">
    @php
      $adminNav = config('navigation.admin', []);
      $unconfirmedCount = 0;
      if ($currentUser->hasPermission('settings.manage')) {
          try {
              $unconfirmedCount = \App\Models\Setting::pendingForRegister()->count()
                  + \App\Models\SignatoryAssignment::where('is_confirmed', false)->count()
                  + \App\Models\CaseType::where('is_confirmed', false)->count()
                  + \App\Models\EscalationDestination::where('is_confirmed', false)->count()
                  + \App\Models\ReportTemplate::where('is_confirmed', false)->count();
          } catch (\Throwable) {}
      }
    @endphp

    <x-layout.sidebar
      :brand-title="'Calarian Reports'"
      :brand-subtitle="$brandSubtitle"
      :brand-route="$dashboardRoute"
      :sections="$adminNav"
      :current-user="$currentUser"
      :user-role-label="$roleLabel"
      :user-role-class="$roleClass"
      :portal-type="'admin'"
    />

    <div class="staff-main">
      <header class="staff-topbar z-30">
        <div class="admin-navigation-progress" role="progressbar" aria-label="Loading page"></div>
        <button type="button" class="staff-menu-toggle" aria-label="Open staff navigation"
          aria-controls="staff-sidebar" aria-expanded="false">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <div class="min-w-0 flex-1">
          <h1>@yield('page-heading', $brandSubtitle)</h1>
          <p>Barangay Calarian · Operations</p>
        </div>
        <div class="staff-header-actions flex flex-wrap items-center gap-3">
          @unless($assignmentWorkspace || (request()->routeIs('admin.dashboard') && $brandSubtitle === \App\Support\DashboardType::Office->value))
            <x-ui.global-search />
          @endunless
          @if(\App\Support\AssignmentWorkspace::canCoordinate($currentUser))
            <x-ui.concern-notifications :internal="$assignmentWorkspace" />
          @endif
          <x-year-switcher />
          @if($unconfirmedCount > 0)
            <x-ui.pending-badge :count="$unconfirmedCount" />
          @endif
          <div class="staff-user">
            <span class="staff-avatar" aria-hidden="true">{{ str($currentUser?->name ?? 'U')->substr(0, 1)->upper() }}</span>
            <span class="staff-user-name">
              <strong>{{ $currentUser?->name }}</strong>
              <span class="role-badge role-{{ $roleClass }}">
                {{ $roleLabel }}
              </span>
            </span>
          </div>
        </div>
      </header>

      <main class="staff-content">
        @if(session('fiscal_year_error'))
          <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2" role="alert">
            <span>{{ session('fiscal_year_error') }}</span>
            <a href="{{ route('admin.fiscal-years.index') }}" class="font-bold underline text-red-800 shrink-0">
              Open Fiscal Year Settings &rarr;
            </a>
          </div>
        @endif
        @yield('content')
      </main>
    </div>
  </div>
  <x-ui.toast />
  @if($isAdmin || ($currentUser && $currentUser->hasPermission('settings.manage')))
    @include('components.ui.floating-setup-guide')
  @endif
  <button type="button" class="staff-drawer-overlay" aria-label="Close staff navigation" tabindex="-1"></button>
  @stack('scripts')
</x-hall-background>
</html>
