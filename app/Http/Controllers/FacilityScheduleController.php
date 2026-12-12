<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\OpeningSchedule;
use App\Models\UnavailablePeriod;
use App\Services\Facilities\FacilityScheduleChanges;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FacilityScheduleController extends Controller
{
    public function __construct(private FacilityScheduleChanges $changes) {}

    public function storeOpeningSchedule(Request $request, Facility $facility): RedirectResponse
    {
        $acceptsSingleDay = $request->has('day_of_week') && $request->missing('days_of_week');
        $data = $this->openingTimes($request, multipleDays: ! $acceptsSingleDay);
        $days = $data['days_of_week'] ?? [$data['day_of_week']];
        $times = ['opens_at' => $data['opens_at'], 'closes_at' => $data['closes_at']];

        $this->changes->apply($facility, function (Facility $lockedFacility) use ($days, $times): void {
            foreach ($days as $day) {
                $schedule = ['day_of_week' => $day] + $times;
                $this->ensureOpeningTimesDoNotOverlap($lockedFacility, $schedule);
                $lockedFacility->openingSchedules()->create($schedule);
            }
        });

        return to_route('facilities.show', $facility)->with('status', 'Opening hours added.');
    }

    public function updateOpeningSchedule(Request $request, Facility $facility, OpeningSchedule $openingSchedule): RedirectResponse
    {
        $data = $this->openingTimes($request);
        $this->changes->apply($facility, function (Facility $lockedFacility) use ($openingSchedule, $data): void {
            $schedule = $lockedFacility->openingSchedules()->findOrFail($openingSchedule->id);
            $this->ensureOpeningTimesDoNotOverlap($lockedFacility, $data, $schedule->id);
            $schedule->update($data);
        });

        return to_route('facilities.show', $facility)->with('status', 'Opening time updated.');
    }

    public function destroyOpeningSchedule(Facility $facility, OpeningSchedule $openingSchedule): RedirectResponse
    {
        $this->changes->apply($facility, fn (Facility $lockedFacility) => $lockedFacility
            ->openingSchedules()->findOrFail($openingSchedule->id)->delete());

        return to_route('facilities.show', $facility)->with('status', 'Opening time removed.');
    }

    public function storeUnavailablePeriod(Request $request, Facility $facility): RedirectResponse
    {
        $data = $this->unavailableTimes($request);
        $cancelled = $this->changes->addClosure($facility, $data, $request->boolean('cancel_affected_bookings'));

        $status = 'Unavailable period added.';
        if ($cancelled > 0) {
            $status .= ' '.trans_choice(
                '{1} 1 booking was cancelled and its member can see the reason.|[2,*] :count bookings were cancelled and their members can see the reason.',
                $cancelled,
            );
        }

        return to_route('facilities.show', $facility)->with('status', $status);
    }

    public function updateUnavailablePeriod(Request $request, Facility $facility, UnavailablePeriod $unavailablePeriod): RedirectResponse
    {
        $data = $this->unavailableTimes($request);
        $this->changes->apply($facility, fn (Facility $lockedFacility) => $lockedFacility
            ->unavailablePeriods()->findOrFail($unavailablePeriod->id)->update($data));

        return to_route('facilities.show', $facility)->with('status', 'Unavailable period updated.');
    }

    public function destroyUnavailablePeriod(Facility $facility, UnavailablePeriod $unavailablePeriod): RedirectResponse
    {
        $this->changes->apply($facility, fn (Facility $lockedFacility) => $lockedFacility
            ->unavailablePeriods()->findOrFail($unavailablePeriod->id)->delete());

        return to_route('facilities.show', $facility)->with('status', 'Unavailable period removed.');
    }

    /** @return array{day_of_week?: int|string, days_of_week?: list<int|string>, opens_at: string, closes_at: string} */
    private function openingTimes(Request $request, bool $multipleDays = false): array
    {
        $dayRules = $multipleDays
            ? [
                'days_of_week' => ['required', 'array', 'list', 'min:1', 'max:7'],
                'days_of_week.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            ]
            : ['day_of_week' => ['required', 'integer', 'between:1,7']];

        $data = $request->validate($dayRules + [
            'opens_at' => ['required', 'date_format:H:i'],
            'closes_at' => ['required', 'date_format:H:i', 'after:opens_at'],
        ], [
            'days_of_week.required' => 'Select at least one day.',
        ]);

        $data['opens_at'] .= ':00';
        $data['closes_at'] .= ':00';

        return $data;
    }

    /** @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, reason: string} */
    private function unavailableTimes(Request $request): array
    {
        $format = 'Y-m-d\TH:i';
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:'.$format],
            'ends_at' => ['required', 'date_format:'.$format, 'after:starts_at'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $data['starts_at'] = CarbonImmutable::createFromFormat('!'.$format, $data['starts_at']);
        $data['ends_at'] = CarbonImmutable::createFromFormat('!'.$format, $data['ends_at']);

        return $data;
    }

    /** @param array{day_of_week: int|string, opens_at: string, closes_at: string} $data */
    private function ensureOpeningTimesDoNotOverlap(Facility $facility, array $data, ?int $exceptId = null): void
    {
        $overlapping = $facility->openingSchedules()
            ->where('day_of_week', $data['day_of_week'])
            ->where('opens_at', '<', $data['closes_at'])
            ->where('closes_at', '>', $data['opens_at']);

        if ($exceptId !== null) {
            $overlapping->whereKeyNot($exceptId);
        }

        if ($overlapping->exists()) {
            $dayName = OpeningSchedule::DAYS_OF_WEEK[$data['day_of_week']];
            throw ValidationException::withMessages(['opens_at' => "This time overlaps existing opening hours on {$dayName}."]);
        }
    }
}
