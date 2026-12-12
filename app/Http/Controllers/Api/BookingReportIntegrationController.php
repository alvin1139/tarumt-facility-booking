<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiEnvelope;
use App\Models\BookingReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Web service that returns a saved booking report to another system. */
class BookingReportIntegrationController extends Controller
{
    public function show(Request $request, string $report): JsonResponse
    {
        $validator = Validator::make($request->query(), ApiEnvelope::REQUEST_RULES);
        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $savedReport = BookingReport::query()->find($report);
        if ($savedReport === null) {
            return ApiEnvelope::failure($request, ['message' => 'Booking report not found.'], 404);
        }

        return ApiEnvelope::success($request, [
            'reportId' => $savedReport->id,
            'name' => $savedReport->name,
            'generatedAt' => $savedReport->generated_at->toIso8601String(),
            'filters' => [
                'from' => $savedReport->starts_on->toDateString(),
                'to' => $savedReport->ends_on->toDateString(),
                'facilityId' => $savedReport->facility_id,
                'bookingStatus' => $savedReport->booking_status?->value,
            ],
            'results' => $savedReport->results,
        ]);
    }
}
