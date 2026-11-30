<?php

use App\Http\Controllers\Admin\BlotterController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:staff'])->prefix('admin/blotter')->name('admin.blotter.')->group(function () {
    Route::middleware(['permission:cases.create'])->group(function () {
        Route::get('/create', [BlotterController::class, 'create'])->name('create');
        Route::post('/', [BlotterController::class, 'store'])->name('store');
        Route::post('/{blotter}/convert-to-complaint', [BlotterController::class, 'convertToComplaint'])->name('convert-to-complaint');
    });

    Route::middleware(['permission:cases.view'])->group(function () {
        Route::get('/', [BlotterController::class, 'index'])->name('index');
        Route::get('/export/csv', [BlotterController::class, 'exportCsv'])->middleware('permission:reports_center.export')->name('export-csv');
        Route::get('/{blotter}', [BlotterController::class, 'show'])->name('show');
        Route::get('/{blotter}/attachment/{index}', [BlotterController::class, 'downloadAttachment'])->name('attachment');
        Route::get('/{blotter}/supplement/{index}/attachment', [BlotterController::class, 'downloadSupplementAttachment'])->name('supplement.attachment');
    });

    Route::middleware(['permission:cases.edit'])->group(function () {
        Route::post('/{blotter}/amend', [BlotterController::class, 'amend'])->name('amend');
        Route::post('/{blotter}/refer', [BlotterController::class, 'refer'])->name('refer');
    });
});
