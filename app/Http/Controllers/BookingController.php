<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Bookings\BookingTimeline;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookingService) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = is_string($status) ? BookingStatus::tryFrom($status) : null;
        $date = $this->dateFilter($request->query('date'));
        $bookings = $this->user($request)->bookings()
            ->with('facility.category')
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->when($date, fn ($query) => $query
                ->where('starts_at', '>=', $date->startOfDay())
                ->where('starts_at', '<', $date->addDay()->startOfDay()))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter(['status' => $status?->value, 'date' => $date?->toDateString()]));

        return view('bookings.index', [
            'bookings' => $bookings,
            'filters' => ['status' => $status?->value ?? '', 'date' => $date?->toDateString() ?? ''],
            'statuses' => BookingStatus::cases(),
        ]);
    }

    public function create(Request $request, BookingTimeline $bookingTimeline): View
    {
        $facilities = Facility::query()->with('category')->orderBy('name')->get();
        $facilityId = old('facility_id', $request->query('facility_id', $request->query('facility')));
        $selectedFacility = filter_var($facilityId, FILTER_VALIDATE_INT)
            ? $facilities->find((int) $facilityId)
            : null;
        $selectedFacility ??= $facilities->first();
        $date = $this->dateFilter(old('date', $request->query('date')))
            ?? CarbonImmutable::today(FacilityAvailabilityFacade::TIMEZONE);
        $defaults = Validator::make([
            'start_time' => old('start_time', $request->query('start_time')),
            'end_time' => old('end_time', $request->query('end_time')),
        ], [
            'start_time' => ['sometimes', 'date_format:H:i'],
            'end_time' => ['sometimes', 'date_format:H:i'],
        ])->valid() + ['start_time' => '', 'end_time' => ''];
        $defaults['date'] = $date->toDateString();
        $timeline = $selectedFacility
            ? $bookingTimeline->forDate($this->user($request), $selectedFacility, $date)
            : ['message' => null, 'slots' => [], 'closures' => []];

        return view('bookings.create', compact('facilities', 'selectedFacility', 'defaults', 'timeline'));
    }

    public function timeline(Request $request, BookingTimeline $bookingTimeline): JsonResponse|Response
    {
        $data = Validator::make($request->query(), [
            'facility_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'format' => ['sometimes', 'in:html'],
        ])->validate();

        $facility = Facility::query()->findOrFail($data['facility_id']);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], FacilityAvailabilityFacade::TIMEZONE);
        $timeline = $bookingTimeline->forDate($this->user($request), $facility, $date);
        $headers = ['Cache-Control' => 'private, no-store'];

        if (($data['format'] ?? null) === 'html') {
            return response()->view('bookings._timeline', [
                'timeline' => $timeline,
                'defaults' => ['start_time' => '', 'end_time' => ''],
            ], 200, $headers);
        }

        return response()->json($timeline, 200, $headers);
    }

    public function store(Request $request): RedirectResponse
    {
        $slot = $request->input('slot');
        if (is_string($slot) && preg_match('/\A(\d{2}:\d{2})\/(\d{2}:\d{2})\z/', $slot, $times)) {
            $request->merge([
                'start_time' => $request->filled('start_time') ? $request->input('start_time') : $times[1],
                'end_time' => $request->filled('end_time') ? $request->input('end_time') : $times[2],
            ]);
        }

        $data = $request->validate([
            'facility_id' => ['required', 'integer', Rule::exists('facilities', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], [
            'start_time.required' => 'Choose an available time slot.',
        ]);

        $facility = Facility::query()->findOrFail($data['facility_id']);
        $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['start_time'], FacilityAvailabilityFacade::TIMEZONE);
        $end = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['end_time'], FacilityAvailabilityFacade::TIMEZONE);
        $booking = $this->bookingService->create($this->user($request), $facility, $start, $end);

        return to_route('bookings.show', $booking)->with('status', 'Your booking is confirmed.');
    }

    public function show(Request $request, Booking $booking): View
    {
        abort_unless($booking->user_id === $this->user($request)->id, 404);
        $booking->load(['facility.category', 'attendanceRecord']);

        return view('bookings.show', [
            'booking' => $booking,
            'canCancel' => $this->bookingService->canCancel($booking),
            'canRemove' => $this->bookingService->canRemove($booking),
        ]);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->bookingService->cancel($booking, $this->user($request));

        return to_route('bookings.show', $booking)->with('status', 'Your booking has been cancelled.');
    }

    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        $this->bookingService->remove($booking, $this->user($request));

        return to_route('bookings.index')->with('status', 'The cancelled booking was removed from your list.');
    }

    private function dateFilter(mixed $date): ?CarbonImmutable
    {
        if (Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->fails()) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $date, FacilityAvailabilityFacade::TIMEZONE);
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
