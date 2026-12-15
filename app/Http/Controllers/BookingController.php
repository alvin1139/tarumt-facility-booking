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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    /** The lengths, in minutes, offered for a demo booking that starts now. */
    private const DEMO_MINUTES = [15, 30, 60];

    public function __construct(private BookingService $bookingService) {}

    /**
     * A member sees their own bookings; staff see every booking, but only to view it.
     * Staff can also search by the member's name or email, or by booking code.
     */
    public function index(Request $request): View
    {
        $user = $this->user($request);
        $viewsAll = $user->can('view-all-bookings');
        $search = $request->query('search');
        $search = $viewsAll && is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $status = $request->query('status');
        $status = is_string($status) ? BookingStatus::tryFrom($status) : null;
        $date = $this->dateFilter($request->query('date'));
        $facilities = Facility::withTrashed()
            ->whereIn('id', $this->visibleBookings($user, $viewsAll)->select('facility_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
        $facilityId = $request->query('facility_id');
        $facility = filter_var($facilityId, FILTER_VALIDATE_INT) ? $facilities->find((int) $facilityId) : null;
        $bookings = $this->visibleBookings($user, $viewsAll)
            ->with($viewsAll ? ['facility.category', 'user'] : ['facility.category'])
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('booking_code', 'like', '%'.$search.'%')
                ->orWhereHas('user', fn ($member) => $member
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%'))))
            ->when($facility, fn ($query) => $query->where('facility_id', $facility->id))
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->when($date, fn ($query) => $query
                ->where('starts_at', '>=', $date->startOfDay())
                ->where('starts_at', '<', $date->addDay()->startOfDay()))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(array_filter([
                'search' => $search,
                'facility_id' => $facility?->id,
                'status' => $status?->value,
                'date' => $date?->toDateString(),
            ]));

        return view('bookings.index', [
            'bookings' => $bookings,
            'viewsAll' => $viewsAll,
            'facilities' => $facilities,
            'filters' => [
                'search' => $search,
                'facility_id' => (string) ($facility?->id ?? ''),
                'status' => $status?->value ?? '',
                'date' => $date?->toDateString() ?? '',
            ],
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

        return view('bookings.create', compact('facilities', 'selectedFacility', 'defaults', 'timeline') + [
            'demoMode' => config('app.demo_mode') === true,
            'demoMinutes' => self::DEMO_MINUTES,
        ]);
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

    /** Demo mode only: books the chosen facility from the current minute, so staff can check it in at once. */
    public function startNow(Request $request): RedirectResponse
    {
        abort_unless(config('app.demo_mode') === true, 404);
        $data = $request->validate([
            'demo_facility_id' => ['required', 'integer', Rule::exists('facilities', 'id')->whereNull('deleted_at')],
            'demo_minutes' => ['required', 'integer', Rule::in(self::DEMO_MINUTES)],
        ], [
            'demo_facility_id.required' => 'Choose a facility.',
            'demo_facility_id.exists' => 'Choose a facility from the list.',
            'demo_minutes.required' => 'Choose how long the booking lasts.',
            'demo_minutes.in' => 'Choose one of the listed lengths.',
        ]);

        $facility = Facility::query()->findOrFail($data['demo_facility_id']);
        try {
            $booking = $this->bookingService->createStartingNow($this->user($request), $facility, (int) $data['demo_minutes']);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['demo' => $exception->validator->errors()->first()]);
        }

        return to_route('bookings.show', $booking)
            ->with('status', "Demo booking confirmed. It has started, so staff can check it in now with code {$booking->booking_code}.");
    }

    /** The member who made a booking can view it and act on it; staff can view any booking, but not change it. */
    public function show(Request $request, Booking $booking): View
    {
        $user = $this->user($request);
        $isOwner = $booking->user_id === $user->id;
        abort_unless($isOwner || $user->can('view-all-bookings'), 404);
        $booking->load(['facility.category', 'attendanceRecord', 'user']);

        return view('bookings.show', [
            'booking' => $booking,
            'viewsAll' => $user->can('view-all-bookings'),
            'awaitsCheckIn' => $booking->status === BookingStatus::Confirmed
                && $booking->attendanceRecord === null
                && $booking->ends_at->isFuture(),
            'canCancel' => $isOwner && $this->bookingService->canCancel($booking),
            'canRemove' => $isOwner && $this->bookingService->canRemove($booking),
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

    /** @return Builder<Booking>|HasMany<Booking, User> */
    private function visibleBookings(User $user, bool $viewsAll): Builder|HasMany
    {
        return $viewsAll ? Booking::query() : $user->bookings();
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
