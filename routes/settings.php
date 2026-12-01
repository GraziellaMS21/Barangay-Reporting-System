<?php

use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BoundaryDatasetController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DocumentTypeController;
use App\Http\Controllers\Admin\FiscalYearController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\PendingConfirmationController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\PurokController;
use App\Http\Controllers\Admin\SetupGuideAgencyController;
use App\Http\Controllers\Admin\SetupGuideCategoryController;
use App\Http\Controllers\Admin\SetupGuideController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\FiscalYearSwitchController;
use Illuminate\Support\Facades\Route;

// Authenticated utilities
Route::middleware(['auth'])->group(function () {
    Route::post('/year/switch', [FiscalYearSwitchController::class, 'switch'])->name('year.switch');
});

Route::middleware(['auth', 'role:staff'])->group(function () {
    Route::get('/admin/_ui', fn () => view('admin.ui-guide'))->name('admin.ui');

    Route::get('/admin/search', [GlobalSearchController::class, 'search'])
        ->middleware('throttle:30,1')
        ->name('admin.search');

    // General settings
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings')->name('admin.settings.')->group(function () {
        Route::get('/general', [GeneralSettingsController::class, 'edit'])->name('general.edit');
        Route::post('/general', [GeneralSettingsController::class, 'update'])->name('general.update');
        Route::put('/general', [GeneralSettingsController::class, 'update'])->name('general.put');
    });

    // Fiscal years
    Route::middleware(['permission:fiscal_year.manage'])->prefix('admin/settings/fiscal-years')->name('admin.fiscal-years.')->group(function () {
        Route::get('/', [FiscalYearController::class, 'index'])->name('index');
        Route::post('/', [FiscalYearController::class, 'store'])->name('store');
        Route::post('/open-next', [FiscalYearController::class, 'openNext'])->name('open-next');
        Route::post('/{fiscal_year}/activate', [FiscalYearController::class, 'activate'])->name('activate');
        Route::post('/{fiscal_year}/close', [FiscalYearController::class, 'close'])->name('close');
        Route::post('/{fiscal_year}/reopen', [FiscalYearController::class, 'reopen'])->name('reopen');
    });

    // Calendar Holidays & Working Days
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings/calendar')->name('admin.calendar.')->group(function () {
        Route::get('/', [CalendarController::class, 'index'])->name('index');
        Route::post('/working-days', [CalendarController::class, 'updateWorkingDays'])->name('working-days.update');
        Route::post('/', [CalendarController::class, 'store'])->name('store');
        Route::delete('/{date}', [CalendarController::class, 'destroy'])->name('destroy');
    });

    // Puroks & Zones (with embedded Boundary Data management)
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings/puroks')->name('admin.puroks.')->group(function () {
        Route::get('/', [PurokController::class, 'index'])->name('index');
        Route::post('/', [PurokController::class, 'store'])->name('store');
        Route::put('/{purok}', [PurokController::class, 'update'])->name('update');
        Route::patch('/{purok}/toggle-active', [PurokController::class, 'toggleActive'])->name('toggle-active');
        Route::delete('/{purok}', [PurokController::class, 'destroy'])->name('destroy');

        Route::prefix('boundaries')->name('boundaries.')->group(function () {
            Route::get('/template/csv', [BoundaryDatasetController::class, 'templateCsv'])->name('template.csv');
            Route::get('/template/geojson', [BoundaryDatasetController::class, 'templateGeojson'])->name('template.geojson');
            Route::post('/', [BoundaryDatasetController::class, 'store'])->name('store');
            Route::post('/{boundary}/activate', [BoundaryDatasetController::class, 'activate'])->name('activate');
            Route::post('/{boundary}/rollback', [BoundaryDatasetController::class, 'rollback'])->name('rollback');
            Route::delete('/{boundary}', [BoundaryDatasetController::class, 'destroy'])->name('destroy');
        });
    });

    // Pending confirmations
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings/pending')->name('admin.pending.')->group(function () {
        Route::get('/', [PendingConfirmationController::class, 'index'])->name('index');
        Route::post('/confirm', [PendingConfirmationController::class, 'confirm'])->name('confirm');
        Route::post('/confirm-group', [PendingConfirmationController::class, 'confirmGroup'])->name('confirm-group');
        Route::post('/confirm-all', [PendingConfirmationController::class, 'confirmAll'])->name('confirm-all');
        Route::get('/export', [PendingConfirmationController::class, 'exportCsv'])->name('export');
    });

    // Post-setup Setup Guide
    Route::middleware(['permission:settings.manage'])->prefix('admin/setup-guide')->name('admin.setup-guide.')->group(function () {
        Route::get('/', [SetupGuideController::class, 'index'])->name('index');
        Route::get('/step/{step}', [SetupGuideController::class, 'step'])->whereNumber('step')->name('step');
        Route::post('/step/{step}', [SetupGuideController::class, 'store'])->whereNumber('step')->name('store');
        Route::post('/step/{step}/skip', [SetupGuideController::class, 'skip'])->whereNumber('step')->name('skip');

        Route::post('/agencies', [SetupGuideAgencyController::class, 'store'])->name('agencies.store');
        Route::patch('/agencies/{agency}', [SetupGuideAgencyController::class, 'update'])->name('agencies.update');
        Route::patch('/agencies/{agency}/toggle', [SetupGuideAgencyController::class, 'toggle'])->name('agencies.toggle');
        Route::delete('/agencies/{agency}', [SetupGuideAgencyController::class, 'destroy'])->name('agencies.destroy');

        Route::post('/categories', [SetupGuideCategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}/toggle', [SetupGuideCategoryController::class, 'toggle'])->name('categories.toggle');
        Route::delete('/categories/{category}', [SetupGuideCategoryController::class, 'destroy'])->name('categories.destroy');
    });

    // Positions (shared between Setup Guide Step 1 and User Accounts)
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings/positions')->name('admin.positions.')->group(function () {
        Route::post('/', [PositionController::class, 'store'])->name('store');
        Route::patch('/{position}', [PositionController::class, 'update'])->name('update');
        Route::patch('/{position}/toggle', [PositionController::class, 'toggle'])->name('toggle');
        Route::delete('/{position}', [PositionController::class, 'destroy'])->name('destroy');
    });

    // Document Types (shared between Setup Guide Step 2, Signatories, and Printables)
    Route::middleware(['permission:settings.manage'])->prefix('admin/settings/document-types')->name('admin.document-types.')->group(function () {
        Route::post('/', [DocumentTypeController::class, 'store'])->name('store');
        Route::patch('/{documentType}', [DocumentTypeController::class, 'update'])->name('update');
        Route::patch('/{documentType}/toggle', [DocumentTypeController::class, 'toggle'])->name('toggle');
        Route::delete('/{documentType}', [DocumentTypeController::class, 'destroy'])->name('destroy');
    });

    Route::get('/admin/document-types/{documentType:key}/print/{case?}', [DocumentTypeController::class, 'printGeneric'])
        ->middleware(['permission:cases.view'])
        ->name('admin.document-types.print');

    // Response templates (read-only JSON available to all staff)
    Route::get('/admin/settings/templates/json', [TemplateController::class, 'json'])->name('admin.templates.json');

    Route::middleware(['permission:templates.manage'])->prefix('admin/settings/templates')->name('admin.templates.')->group(function () {
        Route::get('/', [TemplateController::class, 'index'])->name('index');
        Route::get('/create', [TemplateController::class, 'create'])->name('create');
        Route::post('/', [TemplateController::class, 'store'])->name('store');
        Route::get('/{template}/edit', [TemplateController::class, 'edit'])->name('edit');
        Route::put('/{template}', [TemplateController::class, 'update'])->name('update');
        Route::patch('/{template}', [TemplateController::class, 'update'])->name('patch');
        Route::delete('/{template}', [TemplateController::class, 'destroy'])->name('destroy');
    });

    // Backups
    Route::middleware(['permission:backups.manage'])->prefix('admin/settings/backups')->name('admin.backups.')->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('index');
        Route::post('/run', [BackupController::class, 'run'])->name('run');
        Route::get('/{file}', [BackupController::class, 'download'])->name('download');
    });
});
