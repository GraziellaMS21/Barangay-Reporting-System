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
        Route::put('/{complaint}/update-fields', [ComplaintController::class, 'updateFields'])->name('update-fields');
        Route::post('/{complaint}/update-fields', [ComplaintController::class, 'updateFields'])->name('update-fields.post');
        Route::post('/{complaint}/notes', [ComplaintController::class, 'storeNote'])->name('notes.store');
        Route::post('/{complaint}/move-to-case', [ComplaintController::class, 'moveToCase'])->name('move-to-case');
        Route::post('/{complaint}/docket', [ComplaintController::class, 'docket'])->name('docket');
        Route::post('/{complaint}/reject', [ComplaintController::class, 'reject'])->name('reject');
        Route::post('/{complaint}/clarify', [ComplaintController::class, 'requestClarification'])->name('clarify');
        Route::post('/{complaint}/refer', [ComplaintController::class, 'refer'])->name('refer');
        Route::post('/{complaint}/retry-ai', [ComplaintController::class, 'retryAi'])->name('retry-ai');
    });
});
