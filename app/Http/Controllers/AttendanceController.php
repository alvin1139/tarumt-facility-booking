<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Facility;
use App\Models\User;
use App\Services\Attendance\AttendanceDemoMode;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\MissedBookingProcessor;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendanceService) {}

    public function index(Request $request, AttendanceDemoMode $demoMode): View
    {
        $user = $this->user($request);
        $canManage = $user->can('manage-attendance');
        $filters = Validator::make($request->query(), [
            'date' => ['date_format:Y-m-d'],
            'status' => [Rule::enum(AttendanceStatus::class)],
            'facility_id' => ['integer', 'min:1'],
            'q' => ['string', 'regex:/\A[0-9]{1,6}\z/'],
            'archived' => ['in:1'],
        ])->valid();
        $filters = array_map(static fn (mixed $value): string => (string) $value, $filters) + [
            'date' => '', 'status' => '', 'facility_id' => '', 'q' => '', 'archived' => '',
        ];
        $facilities = $canManage ? Facility::withTrashed()->orderBy('name')->get(['id', 'name']) : collect();
        if (! $canManage) {
            $filters['archived'] = '';
        }

        $records = AttendanceRecord::query()
            ->when($filters['archived'] === '1', fn (Builder $query) => $query->onlyTrashed())
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->with(['booking.facility', 'booking.user'])
            ->whereHas('booking', function (Builder $query) use ($user, $canManage, $filters): void {
                $query->when(! $canManage, fn (Builder $booking) => $booking->whereBelongsTo($user))
                    ->when($filters['date'], fn (Builder $booking, string $date) => $booking->whereDate('starts_at', $date))
                    ->when($filters['facility_id'], fn (Builder $booking, string $id) => $booking->where('facility_id', $id))
                    ->when($filters['q'] !== '', fn (Builder $booking) => $booking->where('booking_code', 'like', '%'.$filters['q'].'%'));
            })
            ->latest('id')
            ->paginate(12)
            ->appends(array_filter($filters, fn (string $filter): bool => $filter !== ''));
        $statuses = AttendanceStatus::cases();
        $demoAvailable = $canManage && $demoMode->isAvailable();
        $demoSession = $demoAvailable ? $demoMode->current()?->load('startedBy') : null;

        return view('attendance.index', compact('records', 'canManage', 'facilities', 'filters', 'statuses', 'demoAvailable', 'demoSession'));
    }

    public function show(Request $request, AttendanceRecord $attendance): View
    {
        $user = $this->user($request);
        $canManage = $user->can('manage-attendance');
        $attendance->load(['booking.facility', 'booking.user']);
        abort_unless($canManage || (! $attendance->trashed() && $attendance->booking->user_id === $user->id), 404);

        if ($canManage) {
            $attendance->load(['checkedInBy', 'checkedOutBy', 'changes' => fn ($changes) => $changes->latest('id'), 'changes.staff']);
        }

        return view('attendance.show', [
            'record' => $attendance,
            'canManage' => $canManage,
            'restoreBlockedReason' => $canManage && $attendance->trashed()
                ? $this->attendanceService->restoreBlockedReason($attendance)
                : null,
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ], [
            'reference.required' => 'Enter the six-digit booking code.',
            'reference.regex' => 'Enter exactly six digits.',
        ]);
        $record = $this->attendanceService->checkIn($data['reference'], $this->user($request));

        return to_route('attendance.show', $record)->with('status', 'Check-in recorded.');
    }

    public function checkOut(Request $request, AttendanceRecord $attendance): RedirectResponse
    {
        $this->attendanceService->checkOut($attendance, $this->user($request));

        return to_route('attendance.show', $attendance)->with('status', 'Check-out recorded.');
    }

    public function correct(Request $request, AttendanceRecord $attendance): RedirectResponse
    {
        $data = $request->validate([
            'checked_in_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'checked_out_at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->attendanceService->correct(
            $attendance,
            $this->localTime($data['checked_in_at']),
            isset($data['checked_out_at']) ? $this->localTime($data['checked_out_at']) : null,
            $data['reason'],
            $this->user($request),
        );

        return to_route('attendance.show', $attendance)->with('status', 'Attendance corrected.');
    }

    public function destroy(Request $request, AttendanceRecord $attendance): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $this->attendanceService->delete($attendance, $reason, $this->user($request));

        return to_route('attendance.index')->with('status', 'Attendance record archived.');
    }

    public function restore(Request $request, AttendanceRecord $attendance): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $this->attendanceService->restore($attendance, $reason, $this->user($request));

        return to_route('attendance.show', $attendance)->with('status', 'Attendance record restored.');
    }

    public function processMissed(MissedBookingProcessor $processor): RedirectResponse
    {
        $results = $processor->run();
        $response = to_route('attendance.index')->with(
            'status',
            $results['recorded'] === 0
                ? 'No new missed bookings were found.'
                : trans_choice('{1} :count missed booking recorded.|[2,*] :count missed bookings recorded.', $results['recorded']),
        );

        return $results['failed'] === 0
            ? $response
            : $response->withErrors(['attendance' => 'Some bookings could not be checked. They can be retried.']);
    }

    /** Turns demo attendance mode on (staff only, and only while DEMO_MODE is on). */
    public function startDemoMode(Request $request, AttendanceDemoMode $demoMode): RedirectResponse
    {
        abort_unless($demoMode->isAvailable(), 404);
        $demoMode->start($this->user($request));

        return to_route('attendance.index')
            ->with('status', 'Demo attendance mode is on. Staff can check bookings in at any time until they end.');
    }

    /** Turns demo attendance mode off, so the normal check-in grace period applies again. */
    public function endDemoMode(Request $request, AttendanceDemoMode $demoMode): RedirectResponse
    {
        abort_unless($demoMode->isAvailable(), 404);
        $demoMode->end($this->user($request));

        return to_route('attendance.index')
            ->with('status', 'Demo attendance mode is off. The normal check-in grace period applies again.');
    }

    private function localTime(string $time): CarbonImmutable
    {
        $format = strlen($time) === 16 ? '!Y-m-d\TH:i' : '!Y-m-d\TH:i:s';

        return CarbonImmutable::createFromFormat($format, $time, FacilityAvailabilityFacade::TIMEZONE);
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
