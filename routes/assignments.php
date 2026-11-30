<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AssignedReportController;
use App\Http\Controllers\ReportThreadController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:staff'])->prefix('assignments')->name('assignments.')->group(function () {
    Route::get('/', [AssignedReportController::class, 'index'])->name('index');
    Route::get('/dashboard', [AssignedReportController::class, 'dashboard'])->name('dashboard');
    Route::get('/{report}', [AssignedReportController::class, 'show'])->name('show');
    Route::post('/{report}/acknowledge', [AssignedReportController::class, 'acknowledge'])->name('acknowledge');
    Route::post('/{report}/thread', [ReportThreadController::class, 'store'])->name('thread.store');
    Route::get('/{report}/thread/{message}/photo', [ReportThreadController::class, 'photo'])->name('thread.photo');
    Route::get('/{report}/photo', [ReportController::class, 'photo'])->name('photo');
    Route::get('/{report}/photos/{photo}', [ReportController::class, 'showPhoto'])->name('photos.show');
    Route::post('/{report}/updates', [ReportController::class, 'storeUpdate'])->name('updates.store');
    Route::get('/{report}/info-requests', [ReportController::class, 'infoThread'])->name('info-requests.index');
    Route::post('/{report}/info-requests', [ReportController::class, 'storeInfoRequest'])->name('info-requests.store');
    Route::post('/{report}/resolve', [ReportController::class, 'proposeResolution'])->name('resolve');
    Route::post('/{report}/return-to-staff', [ReportController::class, 'returnToStaff'])->name('return');
});
