<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\BookingReport;
use App\Models\Facility;
use App\Services\Facilities\FacilityAvailabilityFacade;
use App\Services\Reports\BookingReportCsv;
use App\Services\Reports\BookingReportGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingReportController extends Controller
{
    public function __construct(private BookingReportGenerator $generator) {}

    public function index(Request $request): View
    {
        $periods = $this->periods();
        $requestedPeriod = $request->query('period');
        $period = is_string($requestedPeriod) && isset($periods[$requestedPeriod])
            ? $requestedPeriod
            : ($requestedPeriod === 'custom' || $request->hasAny(['starts_on', 'ends_on']) ? 'custom' : 'week');
        $dates = $periods[$period] ?? $periods['week'];
        $filters = [
            'starts_on' => $period === 'custom' ? $request->query('starts_on') : $dates['starts_on'],
            'ends_on' => $period === 'custom' ? $request->query('ends_on') : $dates['ends_on'],
            'facility_id' => $request->query('facility_id'),
            'booking_status' => $request->query('booking_status'),
        ];
        $filterValues = array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $filters);
        $filterQuery = ['period' => $period] + ($period === 'custom' ? $filterValues : [
            'facility_id' => $filterValues['facility_id'],
            'booking_status' => $filterValues['booking_status'],
        ]);
        $filterQuery = array_filter($filterQuery, static fn (string $value): bool => $value !== '');
        $validator = Validator::make($filters, $this->filterRules(), $this->filterMessages());
        $preview = new BookingReport(['starts_on' => $dates['starts_on'], 'ends_on' => $dates['ends_on']]);
        $previewError = null;
        $rows = null;
        if ($validator->fails()) {
            $previewError = $validator->errors()->first();
        } else {
            $preview->fill($this->normaliseCriteria($validator->validated()));
            try {
                $this->buildSnapshot($preview);
                $rows = $this->paginateRows($request, $preview)->appends($filterQuery)->fragment('report-records');
            } catch (ValidationException $exception) {
                $previewError = $exception->validator->errors()->first();
            }
        }

        $reports = BookingReport::query()
            ->with(['creator', 'facility'])
            ->orderByDesc('generated_at')->orderByDesc('id')
            ->paginate(12, pageName: 'saved_page')
            ->appends($filterQuery)
            ->fragment('saved-reports');
        $facilities = $this->facilities();
        $statuses = BookingStatus::cases();

        return view('reports.index', compact('reports', 'preview', 'rows', 'period', 'periods', 'facilities', 'statuses', 'previewError', 'filterValues'));
    }

    public function create(): View
    {
        $today = CarbonImmutable::today(FacilityAvailabilityFacade::TIMEZONE);
        $report = new BookingReport(['starts_on' => $today->subDays(6), 'ends_on' => $today]);

        return $this->form('reports.create', $report);
    }

    public function store(Request $request): RedirectResponse
    {
        $report = new BookingReport($this->criteria($request, nameRequired: false));
        $report->name ??= $this->defaultName($report);
        $report->creator()->associate($request->user());
        $this->buildSnapshot($report);
        $report->save();

        return to_route('reports.show', $report)->with('status', 'Booking report created.');
    }

    public function show(Request $request, BookingReport $report): View
    {
        $report->load(['creator', 'facility']);
        $rows = $this->paginateRows($request, $report);

        return view('reports.show', compact('report', 'rows'));
    }

    public function edit(BookingReport $report): View
    {
        return $this->form('reports.edit', $report);
    }

    public function update(Request $request, BookingReport $report): RedirectResponse
    {
        $criteria = $this->criteria($request);
        DB::transaction(function () use ($report, $criteria): void {
            $lockedReport = BookingReport::query()->lockForUpdate()->findOrFail($report->id);
            $lockedReport->fill($criteria);
            if ($lockedReport->isDirty(['starts_on', 'ends_on', 'facility_id', 'booking_status'])) {
                $this->buildSnapshot($lockedReport);
            }
            $lockedReport->save();
        });

        return to_route('reports.show', $report)->with('status', 'Booking report updated.');
    }

    public function regenerate(BookingReport $report): RedirectResponse
    {
        DB::transaction(function () use ($report): void {
            $lockedReport = BookingReport::query()->lockForUpdate()->findOrFail($report->id);
            $this->buildSnapshot($lockedReport);
            $lockedReport->save();
        });

        return to_route('reports.show', $report)->with('status', 'Booking report regenerated from the latest records.');
    }

    public function destroy(BookingReport $report): RedirectResponse
    {
        $report->delete();

        return to_route('reports.index')->with('status', 'Booking report deleted.');
    }

    public function export(BookingReport $report, BookingReportCsv $csv): StreamedResponse
    {
        return $csv->download($report);
    }

    private function form(string $view, BookingReport $report): View
    {
        $facilities = $this->facilities();
        $statuses = BookingStatus::cases();

        return view($view, compact('report', 'facilities', 'statuses'));
    }

    /** @return Collection<int, Facility> */
    private function facilities(): Collection
    {
        return Facility::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']);
    }

    private function paginateRows(Request $request, BookingReport $report): LengthAwarePaginator
    {
        $perPage = 15;
        $savedRows = $report->results['rows'];
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil(count($savedRows) / $perPage)));

        return new LengthAwarePaginator(
            array_slice($savedRows, ($page - 1) * $perPage, $perPage),
            count($savedRows),
            $perPage,
            $page,
            ['path' => $request->url()],
        );
    }

    /** @return array{name?: ?string, starts_on: string, ends_on: string, facility_id: ?int, booking_status: ?string} */
    private function criteria(Request $request, bool $nameRequired = true): array
    {
        return $this->normaliseCriteria($request->validate($this->filterRules() + [
            'name' => [$nameRequired ? 'required' : 'nullable', 'string', 'max:120'],
        ], $this->filterMessages()));
    }

    /** @return array<string, array<int, mixed>> */
    private function filterRules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'facility_id' => ['nullable', 'integer', Rule::exists('facilities', 'id')],
            'booking_status' => ['nullable', Rule::enum(BookingStatus::class)],
        ];
    }

    /**
     * Messages shared by the preview and by saving or updating a report, so all three word an error the same way.
     *
     * @return array<string, string>
     */
    private function filterMessages(): array
    {
        return [
            'ends_on.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }

    /**
     * @param  array{name?: ?string, starts_on: string, ends_on: string, facility_id?: int|string|null, booking_status?: ?string}  $data
     * @return array{name?: ?string, starts_on: string, ends_on: string, facility_id: ?int, booking_status: ?string}
     */
    private function normaliseCriteria(array $data): array
    {
        $data['facility_id'] = isset($data['facility_id']) ? (int) $data['facility_id'] : null;
        $data['booking_status'] ??= null;

        return $data;
    }

    /** @return array<string, array{label: string, starts_on: string, ends_on: string}> */
    private function periods(): array
    {
        $today = CarbonImmutable::today(FacilityAvailabilityFacade::TIMEZONE);
        $startOfWeek = $today->startOfWeek(CarbonImmutable::MONDAY);

        $ranges = [
            'today' => ['Today', $today, $today],
            'week' => ['This week', $startOfWeek, $startOfWeek->addDays(6)],
            'month' => ['This month', $today->startOfMonth(), $today->endOfMonth()],
        ];

        return array_map(static fn (array $range): array => [
            'label' => $range[0],
            'starts_on' => $range[1]->toDateString(),
            'ends_on' => $range[2]->toDateString(),
        ], $ranges);
    }

    private function defaultName(BookingReport $report): string
    {
        $dateRange = $report->starts_on->format('j M Y');
        if (! $report->starts_on->isSameDay($report->ends_on)) {
            $dateRange .= ' – '.$report->ends_on->format('j M Y');
        }

        return 'Booking report · '.$dateRange;
    }

    private function buildSnapshot(BookingReport $report): void
    {
        $report->results = $this->generator->generate($report->starts_on, $report->ends_on, $report->facility_id, $report->booking_status);
        $report->generated_at = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
    }
}
