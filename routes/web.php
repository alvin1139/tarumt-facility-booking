<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingReportController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\FacilityScheduleController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/facility-auth.php';

Route::redirect('/', '/facilities')->name('home');

Route::middleware(['auth', 'can:manage-facilities'])->scopeBindings()->group(function (): void {
    Route::resource('facilities', FacilityController::class)->except(['index', 'show']);

    Route::prefix('facilities/{facility}')->group(function (): void {
        Route::post('/opening-schedules', [FacilityScheduleController::class, 'storeOpeningSchedule'])->name('openingSchedules.store');
        Route::patch('/opening-schedules/{openingSchedule}', [FacilityScheduleController::class, 'updateOpeningSchedule'])->name('openingSchedules.update');
        Route::delete('/opening-schedules/{openingSchedule}', [FacilityScheduleController::class, 'destroyOpeningSchedule'])->name('openingSchedules.destroy');

        Route::post('/unavailable-periods', [FacilityScheduleController::class, 'storeUnavailablePeriod'])->name('unavailablePeriods.store');
        Route::patch('/unavailable-periods/{unavailablePeriod}', [FacilityScheduleController::class, 'updateUnavailablePeriod'])->name('unavailablePeriods.update');
        Route::delete('/unavailable-periods/{unavailablePeriod}', [FacilityScheduleController::class, 'destroyUnavailablePeriod'])->name('unavailablePeriods.destroy');
    });
});

Route::resource('facilities', FacilityController::class)->only(['index', 'show']);

Route::middleware('auth')->group(function (): void {
    // Only members make bookings; staff accounts can view bookings but not make them.
    Route::middleware('can:make-bookings')->group(function (): void {
        Route::get('/bookings/timeline', [BookingController::class, 'timeline'])
            ->middleware('throttle:booking-timeline')
            ->name('bookings.timeline');
        Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::post('/bookings/start-now', [BookingController::class, 'startNow'])->name('bookings.start-now');
    });
    Route::resource('bookings', BookingController::class)->only(['index', 'show', 'destroy']);
    Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');

    Route::prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/{attendance}', [AttendanceController::class, 'show'])->withTrashed()->name('show');

        Route::middleware('can:manage-attendance')->group(function (): void {
            Route::post('/check-in', [AttendanceController::class, 'checkIn'])->middleware('throttle:check-in')->name('check-in');
            Route::post('/process-missed', [AttendanceController::class, 'processMissed'])->middleware('throttle:process-missed')->name('process-missed');
            // Registered before DELETE /{attendance}, which would otherwise take /demo-mode as a record id.
            Route::post('/demo-mode', [AttendanceController::class, 'startDemoMode'])->name('demo-mode.start');
            Route::delete('/demo-mode', [AttendanceController::class, 'endDemoMode'])->name('demo-mode.end');
            Route::patch('/{attendance}/check-out', [AttendanceController::class, 'checkOut'])->name('check-out');
            Route::patch('/{attendance}/correct', [AttendanceController::class, 'correct'])->name('correct');
            Route::delete('/{attendance}', [AttendanceController::class, 'destroy'])->name('destroy');
            Route::patch('/{attendance}/restore', [AttendanceController::class, 'restore'])->withTrashed()->name('restore');
        });
    });
});

Route::middleware(['auth', 'can:manage-reports'])->group(function (): void {
    Route::get('/reports/{report}/export', [BookingReportController::class, 'export'])->name('reports.export');
    Route::patch('/reports/{report}/regenerate', [BookingReportController::class, 'regenerate'])->name('reports.regenerate');
    Route::resource('reports', BookingReportController::class);
});
