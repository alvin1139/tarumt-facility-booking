<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\BookingReport;
use App\Models\Facility;
use App\Models\User;
use App\Services\Reports\BookingReportGenerator;
use App\Services\Reports\ReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class BookingReportsTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    public function refreshDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Report tests require an in-memory SQLite database.');
        }

        $this->refreshIsolatedDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.attendance.records_url' => null]);
        $this->travelTo(CarbonImmutable::parse('2026-11-26 09:00:00', 'Asia/Kuala_Lumpur'));
    }

    public function test_only_staff_can_access_or_modify_saved_reports(): void
    {
        $report = BookingReport::factory()->create();
        $this->get(route('reports.index'))->assertRedirect();

        $this->actingAs(User::factory()->create());
        $this->get(route('reports.index'))->assertForbidden();
        $this->get(route('reports.create'))->assertForbidden();
        $this->post(route('reports.store'), $this->criteria())->assertForbidden();
        $this->get(route('reports.show', $report))->assertForbidden();
        $this->get(route('reports.edit', $report))->assertForbidden();
        $this->patch(route('reports.update', $report), $this->criteria())->assertForbidden();
        $this->patch(route('reports.regenerate', $report))->assertForbidden();
        $this->get(route('reports.export', $report))->assertForbidden();
        $this->delete(route('reports.destroy', $report))->assertForbidden();
        $this->assertDatabaseCount('booking_reports', 1);
    }

    public function test_staff_can_preview_the_week_today_and_custom_filters_without_saving_a_report(): void
    {
        $this->actingAs($this->staff());
        $court = Facility::factory()->create(['name' => 'Main Court']);
        $otherCourt = Facility::factory()->create(['name' => 'Secondary Court']);
        $this->booking($court, '2026-11-23 09:00:00', ['booking_code' => '001201']);
        $this->booking($court, '2026-11-26 10:00:00', ['booking_code' => '001202']);
        $this->booking($court, '2026-11-26 11:00:00', ['booking_code' => '001203', 'status' => BookingStatus::Cancelled]);
        $this->booking($otherCourt, '2026-11-26 12:00:00', ['booking_code' => '001204', 'status' => BookingStatus::Cancelled]);
        $this->booking($court, '2026-11-29 09:00:00', ['booking_code' => '001205']);
        $this->booking($court, '2026-11-30 09:00:00', ['booking_code' => '001206']);
        $savedReport = BookingReport::factory()->create(['name' => 'Earlier snapshot']);

        $this->get(route('reports.index'))->assertOk()
            ->assertSee('Bookings by status')
            ->assertSee($savedReport->name)
            ->assertSee('001201')
            ->assertSee('001205')
            ->assertDontSee('001206');

        $this->get(route('reports.index', ['period' => 'today']))->assertOk()
            ->assertSee('001202')
            ->assertDontSee('001201')
            ->assertDontSee('001205');

        $this->get(route('reports.index', [
            'period' => 'custom',
            'starts_on' => '2026-11-26',
            'ends_on' => '2026-11-26',
            'facility_id' => $court->id,
            'booking_status' => BookingStatus::Cancelled->value,
        ]))->assertOk()
            ->assertSee('001203')
            ->assertDontSee('001202')
            ->assertDontSee('001204');

        $this->assertDatabaseCount('booking_reports', 1);
    }

    public function test_staff_can_save_a_filtered_preview_without_typing_a_name(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $court = Facility::factory()->create();
        $cancelled = $this->booking($court, '2026-11-25 09:00:00', ['status' => BookingStatus::Cancelled]);
        $this->booking($court, '2026-11-25 10:00:00');

        $response = $this->post(route('reports.store'), [
            'starts_on' => '2026-11-25',
            'ends_on' => '2026-11-26',
            'facility_id' => $court->id,
            'booking_status' => BookingStatus::Cancelled->value,
        ]);
        $report = BookingReport::query()->sole();

        $response->assertRedirectToRoute('reports.show', $report);
        $this->assertStringStartsWith('Booking report · ', $report->name);
        $this->assertSame($staff->id, $report->creator->id);
        $this->assertSame('2026-11-25', $report->starts_on->toDateString());
        $this->assertSame('2026-11-26', $report->ends_on->toDateString());
        $this->assertSame($court->id, $report->facility_id);
        $this->assertSame(BookingStatus::Cancelled, $report->booking_status);
        $this->assertSame([$cancelled->id], array_column($report->results['rows'], 'booking_id'));
    }

    public function test_invalid_preview_dates_show_an_error_and_keep_saved_reports_accessible(): void
    {
        $this->actingAs($this->staff());
        $savedReport = BookingReport::factory()->create(['name' => 'Existing report']);

        $this->get(route('reports.index', [
            'period' => 'custom', 'starts_on' => '2026-11-26', 'ends_on' => '2026-11-25',
        ]))->assertOk()
            ->assertViewHas('previewError', fn (mixed $message): bool => is_string($message) && $message !== '')
            ->assertSee($savedReport->name)
            ->assertDontSee('Save report');

        $this->assertDatabaseCount('booking_reports', 1);
    }

    public function test_an_end_date_before_the_start_date_shows_the_same_message_when_previewing_saving_or_updating(): void
    {
        $this->actingAs($this->staff());
        $savedReport = BookingReport::factory()->create(['name' => 'Existing report']);
        $message = 'The end date must be on or after the start date.';
        $backwards = ['starts_on' => '2026-11-26', 'ends_on' => '2026-11-25'];

        $this->get(route('reports.index', ['period' => 'custom'] + $backwards))
            ->assertOk()
            ->assertViewHas('previewError', $message);
        $this->post(route('reports.store'), $this->criteria($backwards))
            ->assertSessionHasErrors(['ends_on' => $message]);
        $this->patch(route('reports.update', $savedReport), $this->criteria($backwards))
            ->assertSessionHasErrors(['ends_on' => $message]);

        $this->assertDatabaseCount('booking_reports', 1);
        $this->assertSame('Existing report', $savedReport->fresh()->name);
    }

    public function test_staff_report_includes_deleted_bookings_but_excludes_archived_attendance(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $court = Facility::factory()->create(['name' => 'Court A']);
        $otherFacility = Facility::factory()->create();
        $attended = $this->booking($court, '2026-11-25 09:00:00', ['booking_code' => '001234']);
        $cancelled = $this->booking($court, '2026-11-25 10:00:00', ['status' => BookingStatus::Cancelled]);
        $absent = $this->booking($court, '2026-11-25 11:00:00', ['status' => BookingStatus::NoShow]);
        $this->booking($otherFacility, '2026-11-25 09:30:00');
        $this->booking($court, '2026-11-24 09:00:00');
        $cancelled->delete();
        $attendance = AttendanceRecord::factory()->for($attended)->checkedOut()->create();
        $archived = AttendanceRecord::factory()->for($absent)->noShow()->create();
        $archived->delete();

        $this->get(route('reports.create'))->assertOk()->assertSee($court->name);
        $response = $this->post(route('reports.store'), $this->criteria(['facility_id' => $court->id]));
        $report = BookingReport::query()->sole();
        $response->assertRedirectToRoute('reports.show', $report);
        $this->assertSame($staff->id, $report->creator->id);
        $this->assertSame($court->id, $report->facility->id);
        $this->assertSame(['total' => 3, 'confirmed' => 1, 'cancelled' => 1, 'no_show' => 1, 'completed' => 0, 'checked_in' => 1], $report->results['summary']);
        $this->assertSame(3, $report->results['facilities'][0]['total']);
        $rows = collect($report->results['rows'])->keyBy('booking_id');
        $this->assertSame([$attended->id, $cancelled->id, $absent->id], $rows->keys()->all());
        $this->assertSame('001234', $rows[$attended->id]['booking_code']);
        $this->assertSame('checked_out', $rows[$attended->id]['attendance_status']);
        $this->assertSame($attendance->checked_in_at->toIso8601String(), $rows[$attended->id]['check_in_at']);
        $this->assertSame($attendance->checked_out_at->toIso8601String(), $rows[$attended->id]['check_out_at']);
        $this->assertSame(60, $rows[$attended->id]['usage_minutes']);
        $this->assertNull($rows[$absent->id]['attendance_status']);
        $this->get(route('reports.index'))->assertOk()->assertSee($report->name);
        $this->get(route('reports.show', $report))->assertOk()->assertSee('001234')->assertSee('Bookings by status')
            ->assertSee('<span class="report-status report-tone--checked_out">Checked out</span>', false)
            ->assertSee('<span class="report-status report-tone--no_show">No-show</span>', false);
    }

    public function test_rename_keeps_snapshot_refresh_and_filter_changes_regenerate_and_delete_keeps_sources(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $court = Facility::factory()->create();
        $booked = $this->booking($court, '2026-11-25 09:00:00');
        $attendance = AttendanceRecord::factory()->for($booked)->checkedOut()->create();
        $this->post(route('reports.store'), $this->criteria())->assertRedirect();
        $original = BookingReport::query()->sole();
        $cancelled = $this->booking($court, '2026-11-25 10:00:00', ['status' => BookingStatus::Cancelled]);
        $this->travel(1)->hour();

        $renamed = $this->criteria(['name' => 'Updated title']);
        $this->get(route('reports.edit', $original))->assertOk();
        $this->patch(route('reports.update', $original), $renamed)->assertRedirectToRoute('reports.show', $original);
        $updated = $original->fresh();
        $this->assertSame('Updated title', $updated->name);
        $this->assertSame($original->results, $updated->results);
        $this->assertTrue($original->generated_at->equalTo($updated->generated_at));

        $this->patch(route('reports.regenerate', $original))->assertRedirectToRoute('reports.show', $original);
        $refreshed = $original->fresh();
        $this->assertTrue($refreshed->generated_at->greaterThan($original->generated_at));
        $this->assertSame(2, $refreshed->results['summary']['total']);

        $this->travel(1)->hour();
        $this->patch(route('reports.update', $original), $renamed + ['booking_status' => 'cancelled'])
            ->assertRedirectToRoute('reports.show', $original);
        $filtered = $original->fresh();
        $this->assertTrue($filtered->generated_at->greaterThan($refreshed->generated_at));
        $this->assertSame(BookingStatus::Cancelled, $filtered->booking_status);
        $this->assertSame([$cancelled->id], array_column($filtered->results['rows'], 'booking_id'));

        $this->delete(route('reports.destroy', $original))->assertRedirectToRoute('reports.index');
        $this->assertModelMissing($original);
        $this->assertModelExists($booked);
        $this->assertModelExists($cancelled);
        $this->assertModelExists($court);
        $this->assertModelExists($attendance);
    }

    public function test_csv_contains_snapshot_values_and_neutralizes_formula_like_text(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create(['name' => '+Sports Hall']);
        $this->booking($facility, '2026-11-25 09:00:00', ['booking_code' => '000123']);
        $this->post(route('reports.store'), $this->criteria(['name' => '=Daily summary']))->assertRedirect();
        $report = BookingReport::query()->sole();
        $facility->update(['name' => 'Renamed facility']);
        $this->booking($facility, '2026-11-25 10:00:00', ['booking_code' => '009876']);

        $response = $this->get(route('reports.export', $report));
        $response->assertOk()->assertDownload("booking-report-{$report->id}.csv");
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $rows = array_map(
            static fn (string $line): array => str_getcsv($line, escape: ''),
            explode("\r\n", trim(substr($csv, 3))),
        );

        $this->assertContains(['Report', "'=Daily summary"], $rows);
        $this->assertContains(['Total bookings', '1'], $rows);
        $this->assertContains(['Facility', 'Total', 'Confirmed', 'Cancelled', 'No-show', 'Completed'], $rows);
        $this->assertContains(["'+Sports Hall", '1', '1', '0', '0', '0'], $rows);
        $this->assertContains(['000123', "'+Sports Hall", '2026-11-25', '09:00', '10:00', 'Confirmed', '', '', '', ''], $rows);
        $this->assertStringNotContainsString('Renamed facility', $csv);
        $this->assertStringNotContainsString('009876', $csv);
    }

    public function test_report_api_requires_token_and_request_metadata_and_returns_saved_snapshot(): void
    {
        config(['services.reports.token' => 'local-test-report-token']);
        $counts = ['total' => 1, 'confirmed' => 1, 'cancelled' => 0, 'no_show' => 0, 'completed' => 0];
        $report = BookingReport::factory()->create(['results' => [
            'summary' => $counts + ['checked_in' => 0],
            'facilities' => [['facility_id' => 4, 'name' => 'Sports Hall & Gym'] + $counts],
            'rows' => [[
                'booking_id' => 9, 'booking_code' => '000123', 'facility' => 'Sports Hall & Gym', 'booking_date' => '2026-11-25',
                'starts_at' => '2026-11-25T09:00:00+08:00', 'ends_at' => '2026-11-25T10:00:00+08:00', 'status' => 'confirmed',
                'attendance_status' => null, 'check_in_at' => null, 'check_out_at' => null, 'usage_minutes' => null,
            ]],
        ]]);
        $path = route('api.reports.show', ['report' => $report]);
        $pathWithRequestId = route('api.reports.show', ['report' => $report, 'requestId' => 'check-report-1']);

        $this->getXml($pathWithRequestId)->assertUnauthorized()->assertXmlPath('status', 'F');
        $this->withToken($this->serviceToken('services.reports.token', 'api.reports.show'))->getXml($path)->assertUnprocessable()->assertXmlPath('status', 'F');
        $this->getXml($pathWithRequestId)->assertOk()
            ->assertXmlHas('timestamp', 'data.generatedAt', 'data.filters', 'data.results')
            ->assertXmlPath('status', 'S')
            ->assertXmlPath('requestId', 'check-report-1')
            ->assertXmlPath('data.reportId', $report->id)
            ->assertXmlPath('data.filters.facilityId', $report->facility_id)
            ->assertXmlPath('data.results', $report->results);
    }

    public function test_fetched_attendance_is_matched_to_booking_and_invalid_response_keeps_prior_snapshot(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $booking = $this->booking($facility, '2026-11-25 09:00:00', ['booking_code' => '001234']);
        $service = 'https://attendance.example/api/v1/attendance/records';
        config([
            'services.attendance.records_url' => $service,
            'services.attendance.reports_token' => 'local-test-attendance-token',
        ]);
        Http::preventStrayRequests();
        $returnWrongCode = false;
        Http::fake([$service.'*' => static function (ClientRequest $request) use ($booking, &$returnWrongCode) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return self::xmlResponse([
                'status' => 'S',
                'requestId' => $query['requestId'],
                'timestamp' => '2026-11-26T01:00:00+00:00',
                'data' => [
                    'page' => 1,
                    'total' => 1,
                    'hasMore' => false,
                    'records' => [[
                        'bookingId' => $booking->id,
                        'bookingReference' => $returnWrongCode ? '009876' : $booking->booking_code,
                        'facilityId' => $booking->facility_id,
                        'bookingStartsAt' => '2026-11-25T01:00:00+00:00',
                        'bookingEndsAt' => '2026-11-25T02:00:00+00:00',
                        'status' => 'checked_out',
                        'checkInAt' => '2026-11-25T01:00:00+00:00',
                        'checkOutAt' => '2026-11-25T01:40:00+00:00',
                        'durationMinutes' => 40,
                    ]],
                ],
            ]);
        }]);

        $this->post(route('reports.store'), $this->criteria(['facility_id' => $facility->id]))->assertRedirect()->assertSessionHasNoErrors();
        $report = BookingReport::query()->sole();
        $this->assertSame(1, $report->results['summary']['checked_in']);
        $this->assertSame('2026-11-25T09:40:00+08:00', $report->results['rows'][0]['check_out_at']);
        $this->assertSame(40, $report->results['rows'][0]['usage_minutes']);
        Http::assertSent(static function (ClientRequest $request) use ($service, $facility): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), $service.'?')
                && self::sentServiceToken($request, 'local-test-attendance-token', 'api.attendance.records')
                && $query['facilityId'] === (string) $facility->id
                && $query['from'] === '2026-11-25'
                && $query['to'] === '2026-11-25';
        });

        $returnWrongCode = true;
        $this->travel(1)->hour();
        $this->from(route('reports.show', $report))->patch(route('reports.regenerate', $report))
            ->assertRedirectToRoute('reports.show', $report)->assertSessionHasErrors('report');
        $this->assertSame($report->results, $report->fresh()->results);
        $this->assertTrue($report->generated_at->equalTo($report->fresh()->generated_at));
    }

    public function test_director_assembles_reports_only_through_the_builder_interface(): void
    {
        $court = Facility::factory()->create();
        $first = $this->booking($court, '2026-11-25 09:00:00');
        $second = $this->booking($court, '2026-11-25 10:00:00');
        $builder = new class implements ReportBuilder
        {
            /** @var list<string> */
            public array $steps = [];

            public function reset(): void
            {
                $this->steps[] = 'reset';
            }

            public function addBooking(Booking $booking, ?array $attendance): void
            {
                $this->steps[] = 'add '.$booking->id;
            }

            public function build(): array
            {
                $this->steps[] = 'build';

                return ['summary' => [], 'facilities' => [], 'rows' => []];
            }
        };
        $this->app->instance(ReportBuilder::class, $builder);

        $report = app(BookingReportGenerator::class)->generate(
            CarbonImmutable::parse('2026-11-25'), CarbonImmutable::parse('2026-11-25'), null, null,
        );

        $this->assertSame(['reset', 'add '.$first->id, 'add '.$second->id, 'build'], $builder->steps);
        $this->assertSame(['summary' => [], 'facilities' => [], 'rows' => []], $report);
    }

    public function test_the_same_builder_starts_every_report_empty(): void
    {
        $court = Facility::factory()->create();
        $this->booking($court, '2026-11-24 09:00:00');
        $this->booking($court, '2026-11-25 09:00:00', ['status' => BookingStatus::Cancelled]);
        $generator = app(BookingReportGenerator::class);

        $earlier = $generator->generate(CarbonImmutable::parse('2026-11-24'), CarbonImmutable::parse('2026-11-24'), null, null);
        $later = $generator->generate(CarbonImmutable::parse('2026-11-25'), CarbonImmutable::parse('2026-11-25'), null, null);

        $this->assertSame([1, 1, 0], [$earlier['summary']['total'], $earlier['summary']['confirmed'], $earlier['summary']['cancelled']]);
        $this->assertSame([1, 0, 1], [$later['summary']['total'], $later['summary']['confirmed'], $later['summary']['cancelled']]);
        $this->assertCount(1, $later['rows']);
    }

    private function staff(): User
    {
        return User::factory()->create(['is_facility_staff' => true]);
    }

    /** @param array<string, mixed> $values */
    private function booking(Facility $facility, string $startsAt, array $values = []): Booking
    {
        return Booking::factory()->for($facility)->create(['starts_at' => $startsAt] + $values);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function criteria(array $overrides = []): array
    {
        return $overrides + ['name' => 'Daily booking report', 'starts_on' => '2026-11-25', 'ends_on' => '2026-11-25'];
    }
}
