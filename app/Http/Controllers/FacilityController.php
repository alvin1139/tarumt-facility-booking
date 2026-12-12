<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Services\Facilities\FacilityScheduleChanges;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FacilityController extends Controller
{
    private const LOCATIONS = [
        'Sports Complex',
        'Library',
        'Student Centre',
        'Academic Block',
        'Engineering Block',
        'Science Block',
        'Multipurpose Hall',
        'Administration Block',
    ];

    public function index(Request $request): View
    {
        $facilities = Facility::with('category')
            ->orderBy('name')
            ->orderBy('id');

        $query = $request->query('q');
        if (is_string($query) && trim($query) !== '') {
            $facilities->where('name', 'like', '%'.mb_substr(trim($query), 0, 100).'%');
        }

        $category = filter_var($request->query('category'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($category !== false) {
            $facilities->where('facility_category_id', $category);
        }

        return view('facilities.index', [
            'facilities' => $facilities->paginate(12)->withQueryString(),
            'categories' => $this->categories(),
        ]);
    }

    public function create(): View
    {
        return view('facilities.create', [
            'categories' => $this->categories(),
            'locations' => $this->locations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $details = $this->validateDetails($request);
        $facility = new Facility;

        $this->saveDetails($facility, $details);

        return to_route('facilities.show', $facility)->with('status', 'Facility added.');
    }

    public function show(Facility $facility): View
    {
        $facility->load([
            'category',
            'openingSchedules' => fn (HasMany $schedules) => $schedules->orderBy('day_of_week')->orderBy('opens_at'),
            'unavailablePeriods' => fn (HasMany $periods) => $periods->orderBy('starts_at'),
        ]);

        return view('facilities.show', ['facility' => $facility]);
    }

    public function edit(Facility $facility): View
    {
        return view('facilities.edit', [
            'facility' => $facility,
            'categories' => $this->categories(),
            'locations' => $this->locations($facility),
        ]);
    }

    public function update(Request $request, Facility $facility): RedirectResponse
    {
        DB::transaction(function () use ($facility, $request): void {
            $lockedFacility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $details = $this->validateDetails($request, $lockedFacility);
            $this->saveDetails($lockedFacility, $details);
        });

        return to_route('facilities.show', $facility)->with('status', 'Facility updated.');
    }

    public function destroy(Facility $facility, FacilityScheduleChanges $changes): RedirectResponse
    {
        $changes->removeFacility($facility);

        return to_route('facilities.index')->with('status', 'Facility removed from the booking list.');
    }

    /** @return Collection<int, FacilityCategory> */
    private function categories(): Collection
    {
        return FacilityCategory::query()->orderBy('name')->get();
    }

    /** @return list<string> */
    private function locations(?Facility $facility = null): array
    {
        $currentLocation = $facility?->location;
        if (filled($currentLocation) && ! in_array($currentLocation, self::LOCATIONS, true)) {
            return [...self::LOCATIONS, $currentLocation];
        }

        return self::LOCATIONS;
    }

    /** @return array{name: string, location: string, capacity: int|string, facility_category_id: int|string} */
    private function validateDetails(Request $request, ?Facility $facility = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255', Rule::in($this->locations($facility))],
            'capacity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'facility_category_id' => ['required', 'integer', 'exists:facility_categories,id'],
        ], [
            'location.in' => 'Choose a location from the list.',
        ]);
    }

    /** @param array{name: string, location: string, capacity: int|string, facility_category_id: int|string} $details */
    private function saveDetails(Facility $facility, array $details): void
    {
        $facility->fill(Arr::only($details, ['name', 'location', 'capacity']));
        $facility->category()->associate(FacilityCategory::query()->findOrFail($details['facility_category_id']));
        $facility->save();
    }
}
