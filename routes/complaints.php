<?php

use App\Http\Controllers\Admin\ComplaintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:staff'])->prefix('admin/complaints')->name('admin.complaints.')->group(function () {
    Route::middleware(['permission:cases.create'])->group(function () {
        Route::get('/create', [ComplaintController::class, 'create'])->name('create');
        Route::post('/', [ComplaintController::class, 'store'])->name('store');
    });

    Route::middleware(['permission:cases.view'])->group(function () {
        Route::get('/', [ComplaintController::class, 'index'])->name('index');
        Route::get('/{complaint}', [ComplaintController::class, 'show'])->name('show');
    });

    Route::middleware(['permission:cases.edit'])->group(function () {
        Route::post('/{complaint}/docket', [ComplaintController::class, 'docket'])->name('docket');
        Route::post('/{complaint}/reject', [ComplaintController::class, 'reject'])->name('reject');
        Route::post('/{complaint}/clarify', [ComplaintController::class, 'requestClarification'])->name('clarify');
        Route::post('/{complaint}/refer', [ComplaintController::class, 'refer'])->name('refer');
        Route::post('/{complaint}/retry-ai', [ComplaintController::class, 'retryAi'])->name('retry-ai');
    });
});
