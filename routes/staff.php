<?php

// Staff routes
use App\Http\Controllers\Admin\BlotterController;
use App\Http\Controllers\Admin\ComplaintController;
use App\Http\Controllers\Admin\MapController as AdminMapController;
use App\Http\Controllers\Admin\PhoneReportController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\ReportAudioController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\VoiceAnalyzeController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin,staff'])->group(function () {
    // Complaints (TR5.5)
    Route::middleware('permission:cases.view')->group(function () {
        Route::get('/complaints', [ComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/complaints/{complaint}', [ComplaintController::class, 'show'])->name('complaints.show');
    });
    Route::middleware('permission:cases.create')->group(function () {
        Route::get('/complaints/create', [ComplaintController::class, 'create'])->name('complaints.create');
        Route::post('/complaints', [ComplaintController::class, 'store'])->name('complaints.store');
        Route::post('/complaints/{complaint}/assess', [ComplaintController::class, 'assess'])->name('complaints.assess');
        Route::post('/complaints/{complaint}/endorse', [ComplaintController::class, 'endorse'])->name('complaints.endorse');
    });

    // Blotter entries (TR5.3)
    Route::middleware('permission:cases.view')->group(function () {
        Route::get('/blotter', [BlotterController::class, 'index'])->name('blotter.index');
        Route::get('/blotter/{blotter}', [BlotterController::class, 'show'])->name('blotter.show');
    });
    Route::middleware('permission:cases.create')->group(function () {
        Route::get('/blotter/create', [BlotterController::class, 'create'])->name('blotter.create');
        Route::post('/blotter', [BlotterController::class, 'store'])->name('blotter.store');
        Route::post('/blotter/{blotter}/supplements', [BlotterController::class, 'supplement'])->name('blotter.supplements.store');
    });
    Route::middleware('permission:reports.log_phone')->group(function () {
        Route::get('/reports/phone', [PhoneReportController::class, 'create'])->name('reports.phone.create');
        Route::post('/reports/phone', [PhoneReportController::class, 'store'])->name('reports.phone.store');
        Route::post('/reports/phone/analyze', [VoiceAnalyzeController::class, 'analyzeStaff'])->name('reports.phone.analyze');
    });

    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
        Route::post('/reports/bulk-confirm', [AdminReportController::class, 'bulkConfirm'])->name('reports.bulk-confirm');
        Route::post('/reports/bulk-action', [AdminReportController::class, 'bulkAction'])->name('reports.bulk-action');
        Route::get('/reports/export', [AdminReportController::class, 'export'])->name('reports.export');
        Route::get('/my-cases', [AdminReportController::class, 'myCases'])->name('reports.my-cases');
        Route::get('/reports/{report}/photo', [AdminReportController::class, 'photo'])->name('reports.photo');
        Route::get('/reports/{report}/photos/{photo}', [AdminReportController::class, 'showPhoto'])->name('reports.photos.show');
        Route::get('/reports/{report}/proofs/{proof}', [AdminReportController::class, 'showProofPhoto'])->name('reports.proofs.show');
        Route::get('/reports/{report}/review-ai', [AdminReportController::class, 'reviewAiStatus'])->name('reports.review-ai');
        // Review form also carries "Prepare referral" (POST from card 3, Mode B),
        // so accept both verbs through the same endpoint.
        Route::match(['post', 'patch'], '/reports/{report}/review', [AdminReportController::class, 'saveReview'])->name('reports.review');
        Route::post('/reports/{report}/proof-photos', [AdminReportController::class, 'storeProofPhotos'])->name('reports.proof-photos.store');
        Route::get('/reports/{report}/proof-photos/{proofPhoto}', [AdminReportController::class, 'showProofPhotoImage'])->name('reports.proof-photos.show');
        Route::delete('/reports/{report}/proof-photos/{proofPhoto}', [AdminReportController::class, 'deleteProofPhoto'])->name('reports.proof-photos.destroy');
        Route::patch('/reports/{report}/emergency', [AdminReportController::class, 'resolveEmergencyFlag'])->name('reports.emergency');
        Route::patch('/reports/{report}/photo-mismatch', [AdminReportController::class, 'resolvePhotoMismatch'])->name('reports.photo-mismatch');
        Route::patch('/reports/{report}/refer', [AdminReportController::class, 'referReport'])
            ->middleware('permission:referrals.manage')
            ->name('reports.refer');
        Route::patch('/reports/{report}/duplicate', [AdminReportController::class, 'markDuplicate'])->name('reports.duplicate');
        Route::patch('/reports/{report}/duplicate-suggestions/{suggestion}/dismiss', [AdminReportController::class, 'dismissDuplicate'])->name('reports.duplicate.dismiss');
        Route::patch('/reports/{report}/unmerge', [AdminReportController::class, 'unmerge'])->name('reports.unmerge');
        Route::patch('/reports/{report}/accept-review', [AdminReportController::class, 'acceptReview'])->name('reports.accept-review');
        Route::patch('/reports/{report}/route', [AdminReportController::class, 'routeReport'])->name('reports.route');
        Route::patch('/reports/{report}/accept-and-route', [AdminReportController::class, 'acceptAndRoute'])->name('reports.accept-and-route');
        Route::post('/reports/{report}/retry-ai', [AdminReportController::class, 'retryAiAnalysis'])->name('reports.retry-ai');
        Route::post('/reports/{report}/cancel-ai', [AdminReportController::class, 'cancelAiAnalysis'])->name('reports.cancel-ai');
        Route::get('/reports/{report}', [AdminReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/audio', [ReportAudioController::class, 'stream'])->name('reports.audio');
        Route::post('/reports/{report}/audio/verify', [ReportAudioController::class, 'verify'])->name('reports.audio.verify');
        Route::patch('/reports/{report}/status', [AdminReportController::class, 'updateStatus'])->name('reports.status');
        Route::patch('/reports/{report}/assign', [AdminReportController::class, 'assign'])
            ->middleware('permission:reports.assign')
            ->name('reports.assign');
        Route::post('/reports/{report}/info-requests', [AdminReportController::class, 'storeInfoRequest'])->name('reports.info-requests.store');
        // JSON thread for the chat modal (open + light polling while it is open).
        Route::get('/reports/{report}/info-requests', [AdminReportController::class, 'infoThread'])->name('reports.info-requests.index');
        Route::post('/reports/{report}/internal-notes', [AdminReportController::class, 'storeInternalNote'])->name('reports.internal-notes.store');
        Route::post('/reports/{report}/updates', [AdminReportController::class, 'storeUpdate'])->name('reports.updates.store');
        Route::post('/reports/{report}/reopen', [AdminReportController::class, 'reopenReport'])->name('reports.reopen');
        Route::post('/reports/{report}/resolve', [AdminReportController::class, 'proposeResolution'])->name('reports.resolve');
        Route::post('/reports/{report}/escalate', [AdminReportController::class, 'escalate'])->name('reports.escalate');
        Route::get('/map', [AdminMapController::class, 'index'])->name('map');
    });

    Route::middleware(['role:admin', 'permission:reports.view'])->group(function () {
        Route::post('/reports/{report}/close', [AdminReportController::class, 'closeManually'])->name('reports.close');
    });

    Route::middleware('permission:referrals.manage')->group(function () {
        Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');
        Route::get('/referrals/{referral}/letter', [ReferralController::class, 'letter'])->name('referrals.letter');
        Route::get('/referrals/{referral}/updates/{update}/photo', [ReferralController::class, 'updatePhoto'])->name('referrals.updates.photo');
        Route::post('/referrals/{referral}/mark-sent', [ReferralController::class, 'markSent'])->name('referrals.mark-sent');
        Route::post('/referrals/{referral}/updates', [ReferralController::class, 'storeUpdate'])->name('referrals.updates.store');
        Route::post('/referrals/{referral}/close', [ReferralController::class, 'close'])->name('referrals.close');
    });
});
