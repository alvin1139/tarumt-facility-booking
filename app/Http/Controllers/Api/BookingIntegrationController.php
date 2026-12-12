<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiEnvelope;
use App\Models\Booking;
use App\Models\Facility;
use App\Services\Attendance\AttendanceService;
use App\Services\Bookings\BookingService;
use App\Services\Bookings\ConfirmedBookingSlots;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Web services the Booking module provides to the Facility and Attendance modules. */
class BookingIntegrationController extends Controller
{
    public function confirmedSlots(Request $request, ConfirmedBookingSlots $slots): JsonResponse
    {
        $validator = Validator::make($request->query(), ApiEnvelope::REQUEST_RULES + [
            'facilityId' => ['required', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $facility = Facility::query()->find($validator->validated()['facilityId']);
        if ($facility === null) {
            return ApiEnvelope::failure($request, ['message' => 'Facility not found.'], 404);
        }

        $bookings = array_map(
            fn (array $slot): array => [
                'startsAt' => $slot['start']->toIso8601String(),
                'endsAt' => $slot['end']->toIso8601String(),
            ],
            $slots->forFacility($facility),
        );

        return ApiEnvelope::success($request, ['facilityId' => $facility->id, 'bookings' => $bookings]);
    }

    public function noShow(Request $request, AttendanceService $attendance): JsonResponse
    {
        $validator = Validator::make($request->all(), ApiEnvelope::REQUEST_RULES + [
            'bookingId' => ['required', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $booking = Booking::query()->find($validator->validated()['bookingId']);
        if ($booking === null) {
            return ApiEnvelope::failure($request, ['message' => 'Booking not found.'], 404);
        }

        try {
            $processed = $attendance->recordMissed($booking);
        } catch (ValidationException $exception) {
            return ApiEnvelope::failure($request, ['errors' => $exception->errors()], 422);
        }

        $booking->refresh();
        if ($booking->status !== BookingStatus::NoShow || $booking->no_show_at === null) {
            return ApiEnvelope::failure($request, ['message' => 'This booking cannot be marked as a no-show.'], 409);
        }

        return ApiEnvelope::success($request, [
            'bookingId' => $booking->id,
            'status' => $booking->status->value,
            'noShowAt' => $booking->no_show_at->toIso8601String(),
            'processed' => $processed,
        ]);
    }

    /** Facility calls this before an emergency closure, to cancel the confirmed bookings that overlap it. */
    public function cancelForClosure(Request $request, BookingService $bookings): JsonResponse
    {
        $validator = Validator::make($request->all(), ApiEnvelope::REQUEST_RULES + [
            'facilityId' => ['required', 'integer', 'min:1'],
            'startsAt' => ['required', 'date_format:'.ApiEnvelope::TIME_FORMAT],
            'endsAt' => ['required', 'date_format:'.ApiEnvelope::TIME_FORMAT, 'after:startsAt'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $facility = Facility::query()->find($data['facilityId']);
        if ($facility === null) {
            return ApiEnvelope::failure($request, ['message' => 'Facility not found.'], 404);
        }

        try {
            $cancelled = $bookings->cancelForClosure(
                $facility,
                CarbonImmutable::createFromFormat(ApiEnvelope::TIME_FORMAT, $data['startsAt']),
                CarbonImmutable::createFromFormat(ApiEnvelope::TIME_FORMAT, $data['endsAt']),
                $data['reason'],
            );
        } catch (ValidationException $exception) {
            return ApiEnvelope::failure($request, ['message' => $exception->validator->errors()->first()], 409);
        }

        return ApiEnvelope::success($request, [
            'facilityId' => $facility->id,
            'cancelled' => $cancelled->map(fn (Booking $booking): array => [
                'bookingId' => $booking->id,
                'bookingReference' => $booking->booking_code,
            ])->values()->all(),
        ]);
    }

    /** Attendance calls this after a check-out, so the booking is completed and its remaining time is released. */
    public function complete(Request $request, BookingService $bookings): JsonResponse
    {
        $validator = Validator::make($request->all(), ApiEnvelope::REQUEST_RULES + [
            'bookingId' => ['required', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $booking = Booking::query()->find($validator->validated()['bookingId']);
        if ($booking === null) {
            return ApiEnvelope::failure($request, ['message' => 'Booking not found.'], 404);
        }

        try {
            $processed = $bookings->complete($booking);
        } catch (ValidationException $exception) {
            return ApiEnvelope::failure($request, ['message' => $exception->validator->errors()->first()], 409);
        }

        $booking->refresh();

        return ApiEnvelope::success($request, [
            'bookingId' => $booking->id,
            'status' => $booking->status->value,
            'completedAt' => $booking->completed_at->toIso8601String(),
            'processed' => $processed,
        ]);
    }
}
