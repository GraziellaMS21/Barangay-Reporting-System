<?php

use App\Exceptions\FiscalYearLocked;
use App\Exceptions\NoActiveFiscalYear;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureAgencyActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ScopeAssignedReports;
use App\Http\Middleware\SetupCompleted;
use App\Support\PortalNavigation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn (Request $request): string => app(PortalNavigation::class)->home($request->user()));

        $middleware->web(append: [
            SetupCompleted::class,
            ScopeAssignedReports::class,
        ]);

        $middleware->web(append: [
            SetupCompleted::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'setup.complete' => SetupCompleted::class,
            'permission' => CheckPermission::class,
            'password.changed' => EnsurePasswordChanged::class,
            'agency.active' => EnsureAgencyActive::class,
            'setup.complete' => SetupCompleted::class,
            'permission' => CheckPermission::class,
            'password.changed' => EnsurePasswordChanged::class,
            'agency.active' => EnsureAgencyActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $renderFiscalYearIssue = function (RuntimeException $e, Request $request) {
            $message = $e->getMessage().' Please open or activate a fiscal year in Fiscal Year Settings.';

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'fiscal_years_url' => route('admin.fiscal-years.index'),
                ], 422);
            }

            if ($request->isMethod('GET')) {
                return redirect()->route('admin.fiscal-years.index')
                    ->with('error', $message)
                    ->with('fiscal_year_error', $message);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', $message)
                ->with('fiscal_year_error', $message);
        };

        $exceptions->render(function (NoActiveFiscalYear $e, Request $request) use ($renderFiscalYearIssue) {
            return $renderFiscalYearIssue($e, $request);
        });

        $exceptions->render(function (FiscalYearLocked $e, Request $request) use ($renderFiscalYearIssue) {
            return $renderFiscalYearIssue($e, $request);
        });
    })->create();
