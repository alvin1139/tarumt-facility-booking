<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\OpeningSchedule;
use App\Models\UnavailablePeriod;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FacilityAvailabilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('scheduleBoundaries')]
    public function test_availability_requires_unbroken_opening_hours(string $secondOpening, bool $expected): void
    {
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create(['closes_at' => '12:00:00']);
        OpeningSchedule::factory()->for($facility)->create(['opens_at' => $secondOpening]);

        $result = app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse('2026-11-23T03:30:00Z'),
            CarbonImmutable::parse('2026-11-23T04:30:00Z'),
        );

        $this->assertSame($expected, $result['available']);
        $this->assertSame($expected ? 'available' : 'outside_opening_hours', $result['code']);
    }

    /** @return array<string, array{string, bool}> */
    public static function scheduleBoundaries(): array
    {
        return [
            'adjacent windows cover the period' => ['12:00:00', true],
            'a gap prevents coverage' => ['12:15:00', false],
        ];
    }

    #[DataProvider('closureBoundaries')]
    public function test_only_overlapping_closures_prevent_availability(string $start, string $end, bool $expected): void
    {
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create();
        UnavailablePeriod::factory()->for($facility)->create([
            'starts_at' => '2026-11-23 13:00:00',
            'ends_at' => '2026-11-23 14:00:00',
        ]);

        $result = app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse('2026-11-23 '.$start, FacilityAvailabilityFacade::TIMEZONE),
            CarbonImmutable::parse('2026-11-23 '.$end, FacilityAvailabilityFacade::TIMEZONE),
        );

        $this->assertSame($expected, $result['available']);
        $this->assertSame($expected ? 'available' : 'temporarily_unavailable', $result['code']);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function closureBoundaries(): array
    {
        return [
            'overlaps start of closure' => ['12:30', '13:30', false],
            'ends as closure begins' => ['12:00', '13:00', true],
            'starts as closure ends' => ['14:00', '15:00', true],
        ];
    }

    public function test_crossing_midnight_in_campus_time_is_rejected(): void
    {
        $facility = Facility::factory()->create();

        $result = app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse('2026-11-23T15:30:00Z'),
            CarbonImmutable::parse('2026-11-23T16:30:00Z'),
        );

        $this->assertFalse($result['available']);
        $this->assertSame('invalid_time_range', $result['code']);
    }

    public function test_updated_hours_are_checked_even_if_previous_hours_were_loaded(): void
    {
        $facility = Facility::factory()->create();
        $schedule = OpeningSchedule::factory()->for($facility)->create();
        $facility->load('openingSchedules');
        $schedule->update(['closes_at' => '12:00:00']);

        $result = app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse('2026-11-23T04:00:00Z'),
            CarbonImmutable::parse('2026-11-23T05:00:00Z'),
        );

        $this->assertFalse($result['available']);
        $this->assertSame('outside_opening_hours', $result['code']);
    }

    public function test_removed_facility_is_unavailable_even_during_its_opening_hours(): void
    {
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create();
        $facility->delete();

        $result = app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse('2026-11-23T01:00:00Z'),
            CarbonImmutable::parse('2026-11-23T02:00:00Z'),
        );

        $this->assertFalse($result['available']);
        $this->assertSame('facility_deleted', $result['code']);
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))) {
            throw new LogicException('Facility availability tests require an in-memory SQLite database.');
        }
    }
}
