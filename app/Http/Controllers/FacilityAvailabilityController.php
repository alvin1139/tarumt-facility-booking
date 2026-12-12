<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Http\Controllers;

use App\Http\Responses\ApiEnvelope;
use App\Models\Facility;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Web service the Booking module calls to ask whether a facility is open for a whole booking period. */
class FacilityAvailabilityController extends Controller
{
    public function __construct(private FacilityAvailabilityFacade $availability) {}

    public function api(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), ApiEnvelope::REQUEST_RULES + [
            'facilityId' => ['required', 'integer', 'min:1'],
            'startsAt' => ['required', 'date_format:'.ApiEnvelope::TIME_FORMAT],
            'endsAt' => ['required', 'date_format:'.ApiEnvelope::TIME_FORMAT, 'after:startsAt'],
        ]);

        if ($validator->fails()) {
            return ApiEnvelope::failure($request, ['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $facility = Facility::query()->find($data['facilityId']);
        if ($facility === null) {
            return ApiEnvelope::failure($request, ['message' => 'Facility not found.'], 404);
        }

        $start = CarbonImmutable::createFromFormat(ApiEnvelope::TIME_FORMAT, $data['startsAt']);
        $end = CarbonImmutable::createFromFormat(ApiEnvelope::TIME_FORMAT, $data['endsAt']);
        $result = $this->availability->check($facility, $start, $end);

        if ($result['code'] === 'invalid_time_range') {
            return ApiEnvelope::failure($request, ['message' => $result['message']], 422);
        }

        return ApiEnvelope::success($request, ['facilityId' => $facility->id] + $result);
    }
}
