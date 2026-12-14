<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

use App\Http\Controllers\Api\AttendanceRecordsController;
use App\Http\Controllers\Api\BookingIntegrationController;
use App\Http\Controllers\Api\BookingReportIntegrationController;
use App\Http\Controllers\FacilityAvailabilityController;
use Illuminate\Support\Facades\Route;

// Every module web service is rate limited (the "web-services" limit in AppServiceProvider: 60 calls a minute
// for each service and caller address), reads the XML <request> body of a POST (ReadXmlRequestBody), then answers
// only callers that send that service's token. Every answer is an XML <response> document (ApiEnvelope).
Route::middleware(['throttle:web-services', 'xml.request'])->prefix('v1')->group(function (): void {
    Route::get('/facilities/availability', [FacilityAvailabilityController::class, 'api'])
        ->middleware('service.token:services.facility.token')
        ->name('api.facilities.availability');

    Route::get('/bookings/confirmed-slots', [BookingIntegrationController::class, 'confirmedSlots'])
        ->middleware('service.token:services.booking.token')
        ->name('api.bookings.confirmed-slots');
    Route::post('/bookings/closure-cancellations', [BookingIntegrationController::class, 'cancelForClosure'])
        ->middleware('service.token:services.booking.token')
        ->name('api.bookings.closure-cancellations');
    Route::post('/bookings/no-show', [BookingIntegrationController::class, 'noShow'])
        ->middleware('service.token:services.booking.attendance_token')
        ->name('api.bookings.no-show');
    Route::post('/bookings/completed', [BookingIntegrationController::class, 'complete'])
        ->middleware('service.token:services.booking.attendance_token')
        ->name('api.bookings.completed');

    Route::get('/attendance/records', [AttendanceRecordsController::class, 'index'])
        ->middleware('service.token:services.attendance.reports_token')
        ->name('api.attendance.records');

    Route::get('/reports/{report}', [BookingReportIntegrationController::class, 'show'])
        ->whereNumber('report')
        ->middleware('service.token:services.reports.token')
        ->name('api.reports.show');
});
