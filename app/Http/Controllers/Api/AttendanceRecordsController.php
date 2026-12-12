<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiEnvelope;
use App\Models\AttendanceRecord;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Web service the Booking Reports module calls to read attendance for the bookings in a report. */
class AttendanceRecordsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), ApiEnvelope::REQUEST_RULES + [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'facilityId' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $zone = FacilityAvailabilityFacade::TIMEZONE;
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $zone);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $zone);
        if ($to->gt($from->addDays(30))) {
            return ApiEnvelope::failure($request, ['message' => 'Choose a date range of 31 days or fewer.'], 422);
        }

        $records = AttendanceRecord::query()
            ->with('booking:id,booking_code,facility_id,starts_at,ends_at')
            ->whereHas('booking', function (Builder $query) use ($from, $to, $data): void {
                $query->where('starts_at', '>=', $from)->where('starts_at', '<', $to->addDay())
                    ->when(isset($data['facilityId']), fn (Builder $booking) => $booking->where('facility_id', $data['facilityId']));
            })
            ->orderBy('id')
            ->paginate(50, page: (int) ($data['page'] ?? 1));

        return ApiEnvelope::success($request, [
            'records' => $records->getCollection()->map(fn (AttendanceRecord $record): array => [
                'bookingId' => $record->booking_id,
                'bookingReference' => $record->booking->booking_code,
                'facilityId' => $record->booking->facility_id,
                'bookingStartsAt' => $record->booking->starts_at->toIso8601String(),
                'bookingEndsAt' => $record->booking->ends_at->toIso8601String(),
                'status' => $record->status->value,
                'checkInAt' => $record->checked_in_at?->toIso8601String(),
                'checkOutAt' => $record->checked_out_at?->toIso8601String(),
                'missedAt' => $record->missed_at?->toIso8601String(),
                'durationMinutes' => $record->usageMinutes(),
            ])->values(),
            'page' => $records->currentPage(),
            'total' => $records->total(),
            'hasMore' => $records->hasMorePages(),
        ]);
    }
}
