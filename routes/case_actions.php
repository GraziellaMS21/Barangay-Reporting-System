<?php

use App\Http\Controllers\Admin\CaseEscalationController;
use App\Http\Controllers\Admin\CasePrintableController;
use App\Http\Controllers\Admin\CaseSettlementController;
use App\Http\Controllers\Admin\CaseWorkflowController;
use App\Http\Controllers\Admin\EscalationDestinationController;
use App\Http\Controllers\Admin\HearingController;
use App\Http\Controllers\Admin\SecretaryDashboardController;
use App\Http\Controllers\Admin\SummonsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:staff'])->prefix('admin')->name('admin.')->group(function () {
    // Secretary dashboard
    Route::middleware(['permission:cases.view'])->group(function () {
        Route::get('/secretary', [SecretaryDashboardController::class, 'index'])->name('secretary');
    });

    // Escalation destinations
    Route::middleware(['permission:settings.manage'])->group(function () {
        Route::resource('settings/escalation-destinations', EscalationDestinationController::class)
            ->names('escalation-destinations');
    });

    // Hearings list
    Route::middleware(['permission:cases.view', 'permission:cases.summons'])->group(function () {
        Route::get('/hearings', [HearingController::class, 'index'])->name('hearings.index');
    });

    // Summons, hearings, escalation, settlement under case
    Route::prefix('cases/{case}')->name('cases.')->group(function () {
        Route::middleware(['permission:cases.summons'])->group(function () {
            Route::post('/summons/{summons}/service', [SummonsController::class, 'service'])->name('summons.service');
            Route::post('/summons/{summons}/attendance', [SummonsController::class, 'attendance'])->name('summons.attendance');
            Route::post('/summons/{summons}/void', [SummonsController::class, 'void'])->name('summons.void');
            Route::get('/summons/{summons}/print', [SummonsController::class, 'print'])->name('summons.print');

            Route::put('/hearings/{hearing}', [HearingController::class, 'update'])->name('hearings.update');
            Route::patch('/hearings/{hearing}', [HearingController::class, 'update'])->name('hearings.patch');
            Route::post('/hearings/{hearing}/outcome', [HearingController::class, 'outcome'])->name('hearings.outcome');
        });

        Route::middleware(['permission:cases.edit'])->group(function () {
            Route::post('/settlement', [CaseSettlementController::class, 'store'])->name('settlement.store');
            Route::get('/settlement/agreement', [CaseSettlementController::class, 'agreement'])->name('settlement.agreement');
            Route::post('/claims/{claim}/bar-counterclaim', [CaseWorkflowController::class, 'barCounterclaim'])->name('claims.bar-counterclaim');
        });

        Route::middleware(['permission:cases.escalate'])->group(function () {
            Route::get('/escalate', [CaseEscalationController::class, 'create'])->name('escalations.create');
            Route::post('/escalate', [CaseEscalationController::class, 'store'])->name('escalations.store');
            Route::get('/escalate/letter', [CaseEscalationController::class, 'letter'])->name('escalations.letter');
            Route::get('/escalate/cfa', [CaseEscalationController::class, 'cfa'])->name('escalations.cfa');
        });

        // Official Katarungang Pambarangay Printables (Task 11)
        Route::middleware(['permission:cases.view'])->prefix('printables')->name('printables.')->group(function () {
            Route::get('/blotter-extract', [CasePrintableController::class, 'blotterExtract'])->name('blotter-extract');
            Route::get('/complaint', [CasePrintableController::class, 'complaint'])->name('complaint');
            Route::get('/summons/{summons?}', [CasePrintableController::class, 'summons'])->name('summons');
            Route::get('/conciliation-notice/{hearing?}', [CasePrintableController::class, 'conciliationNotice'])->name('conciliation-notice');
            Route::get('/settlement', [CasePrintableController::class, 'settlement'])->name('settlement');
            Route::get('/cfa', [CasePrintableController::class, 'cfa'])->name('cfa');
        });

        // Guided Katarungang Pambarangay Milestones & Post-Docket Workflow
        Route::middleware(['permission:cases.edit'])->prefix('workflow')->name('workflow.')->group(function () {
            Route::post('/mark-signed-complaint', [CaseWorkflowController::class, 'markSignedComplaint'])->name('mark-signed-complaint');
            Route::post('/schedule-and-issue-summons', [CaseWorkflowController::class, 'scheduleHearingAndIssueSummons'])
                ->middleware('permission:cases.summons')->name('schedule-and-issue-summons');
            Route::post('/reschedule-hearing', [CaseWorkflowController::class, 'rescheduleHearing'])->name('reschedule-hearing');
            Route::post('/record-summons-service', [CaseWorkflowController::class, 'recordSummonsService'])->name('record-summons-service');
            Route::post('/skip-summons-service', [CaseWorkflowController::class, 'skipSummonsService'])->name('skip-summons-service');
            Route::post('/voluntary-appearance', [CaseWorkflowController::class, 'recordVoluntaryAppearance'])->name('voluntary-appearance');
            Route::post('/record-hearing-outcome', [CaseWorkflowController::class, 'recordHearingOutcome'])->name('record-hearing-outcome');
            Route::post('/mark-signed-settlement', [CaseWorkflowController::class, 'markSignedSettlement'])->name('mark-signed-settlement');
            Route::post('/record-repudiation', [CaseWorkflowController::class, 'recordRepudiation'])->name('record-repudiation');
            Route::post('/mark-court-transmitted', [CaseWorkflowController::class, 'markCourtTransmitted'])->name('mark-court-transmitted');
            Route::post('/issue-cfa', [CaseWorkflowController::class, 'issueCfa'])
                ->middleware('permission:cases.escalate')->name('issue-cfa');
        });
    });
});
