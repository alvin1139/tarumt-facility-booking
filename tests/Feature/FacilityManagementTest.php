<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\OpeningSchedule;
use App\Models\User;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class FacilityManagementTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    public function refreshDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Facility tests require an in-memory SQLite database.');
        }

        $this->refreshIsolatedDatabase();
    }

    public function test_visitors_can_view_and_filter_facilities(): void
    {
        $sport = FacilityCategory::factory()->create(['name' => 'Sports Facility']);
        $court = Facility::factory()->for($sport, 'category')->create(['name' => 'Badminton Court']);
        Facility::factory()->for($sport, 'category')->create(['name' => 'Football Field']);
        Facility::factory()->create(['name' => 'Badminton Hall']);

        $this->get(route('facilities.index', ['q' => 'Badminton', 'category' => $sport->id]))
            ->assertOk()->assertSee('Badminton Court')->assertSee('Sports Facility')
            ->assertDontSee('Football Field')->assertDontSee('Badminton Hall');
        $this->get(route('facilities.show', $court))->assertOk()->assertSee('Badminton Court');
    }

    public function test_only_staff_can_change_facilities(): void
    {
        $facility = Facility::factory()->create();
        $this->get(route('facilities.create'))->assertRedirect(route('login'));
        $this->put(route('facilities.update', $facility))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $this->post(route('facilities.store'))->assertForbidden();
        $this->delete(route('facilities.destroy', $facility))->assertForbidden();
        $this->post(route('openingSchedules.store', $facility))->assertForbidden();
        $this->assertNotSoftDeleted($facility);
    }

    public function test_staff_can_sign_in_and_sign_out(): void
    {
        $staff = $this->staff();
        $this->post(route('facility.login.store'), ['email' => $staff->email, 'password' => 'incorrect-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('facility.login.store'), ['email' => $staff->email, 'password' => 'facility-test-password'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($staff);
        $this->get(route('facilities.create'))->assertOk();
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_staff_can_create_update_and_soft_delete_a_facility(): void
    {
        $this->actingAs($this->staff());
        $category = FacilityCategory::factory()->create();
        $details = ['name' => 'Court A', 'location' => 'Sports Complex', 'capacity' => 4, 'facility_category_id' => $category->id];

        $this->get(route('facilities.create'))->assertOk()
            ->assertSee($category->name)
            ->assertSee('<select id="location" name="location"', false)
            ->assertSee('Sports Complex')
            ->assertSee('Library');
        $this->from(route('facilities.create'))
            ->post(route('facilities.store'), array_replace($details, [
                'location' => 'Unlisted area',
                'capacity' => 0,
                'facility_category_id' => 999,
            ]))
            ->assertSessionHasErrors(['location', 'capacity', 'facility_category_id']);
        $this->assertDatabaseCount('facilities', 0);

        $this->post(route('facilities.store'), $details)->assertRedirect();
        $facility = Facility::query()->where('name', 'Court A')->sole();
        $this->get(route('facilities.edit', $facility))->assertOk()->assertSee('Court A');
        $this->put(route('facilities.update', $facility), array_replace($details, ['location' => 'Library', 'capacity' => 6]))
            ->assertRedirect(route('facilities.show', $facility));
        $this->assertDatabaseHas('facilities', ['id' => $facility->id, 'location' => 'Library', 'capacity' => 6]);
        $this->delete(route('facilities.destroy', $facility))->assertRedirect(route('facilities.index'));
        $this->assertSoftDeleted($facility);
        $this->get(route('facilities.show', $facility))->assertNotFound();
    }

    public function test_staff_can_keep_a_saved_location_that_is_not_in_the_dropdown_catalog(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create(['location' => 'North Court']);
        $editUrl = route('facilities.edit', $facility);
        $updateUrl = route('facilities.update', $facility);

        $this->get(route('facilities.create'))->assertOk()->assertDontSee('North Court');
        $edit = $this->get($editUrl)->assertOk();
        $this->assertMatchesRegularExpression('/<option value="North Court"\s+selected>/', $edit->getContent());

        $details = [
            'name' => $facility->name,
            'location' => 'North Court',
            'capacity' => 12,
            'facility_category_id' => $facility->facility_category_id,
        ];
        $this->from($editUrl)->put($updateUrl, array_replace($details, ['location' => 'Unlisted area']))
            ->assertSessionHasErrors('location');
        $this->put($updateUrl, $details)->assertRedirect(route('facilities.show', $facility));
        $this->assertDatabaseHas('facilities', ['id' => $facility->id, 'location' => 'North Court', 'capacity' => 12]);
    }

    public function test_staff_can_add_edit_and_remove_schedules_and_closures(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $details = ['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00'];
        $this->from(route('facilities.show', $facility))
            ->post(route('openingSchedules.store', $facility), array_replace($details, ['closes_at' => '08:00']))
            ->assertSessionHasErrors('closes_at');
        $this->post(route('openingSchedules.store', $facility), $details)->assertRedirect(route('facilities.show', $facility));
        $schedule = $facility->openingSchedules()->sole();
        $this->patch(route('openingSchedules.update', [$facility, $schedule]), array_replace($details, ['closes_at' => '17:00']))
            ->assertRedirect(route('facilities.show', $facility));
        $this->assertDatabaseHas('opening_schedules', ['id' => $schedule->id, 'closes_at' => '17:00:00']);
        $this->from(route('facilities.show', $facility))
            ->post(route('openingSchedules.store', $facility), ['day_of_week' => 1, 'opens_at' => '16:00', 'closes_at' => '18:00'])
            ->assertSessionHasErrors('opens_at');

        $periodDetails = ['starts_at' => '2030-01-07T10:00', 'ends_at' => '2030-01-07T11:00', 'reason' => 'Court cleaning'];
        $this->post(route('unavailablePeriods.store', $facility), $periodDetails)->assertRedirect(route('facilities.show', $facility));
        $period = $facility->unavailablePeriods()->sole();
        $this->patch(route('unavailablePeriods.update', [$facility, $period]), array_replace($periodDetails, ['reason' => 'Court repairs']))
            ->assertRedirect(route('facilities.show', $facility));
        $this->get(route('facilities.show', $facility))->assertOk()->assertSee('Court repairs');
        $this->assertSame('temporarily_unavailable', $this->availability($facility, '2030-01-07 10:00', '2030-01-07 10:30')['code']);

        $this->delete(route('unavailablePeriods.destroy', [$facility, $period]))->assertRedirect();
        $this->delete(route('openingSchedules.destroy', [$facility, $schedule]))->assertRedirect();
        $this->assertDatabaseCount('opening_schedules', 0);
        $this->assertDatabaseCount('unavailable_periods', 0);
    }

    public function test_staff_can_add_the_same_opening_hours_for_several_days(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $this->get(route('facilities.show', $facility))->assertOk()->assertSee('name="days_of_week[]"', false);

        $this->post(route('openingSchedules.store', $facility), [
            'days_of_week' => ['1', '3', '7'], 'opens_at' => '09:00', 'closes_at' => '18:00',
        ])->assertRedirect(route('facilities.show', $facility))->assertSessionHasNoErrors();

        $this->assertSame([1, 3, 7], $facility->openingSchedules()->orderBy('day_of_week')->pluck('day_of_week')->all());
        $this->assertSame(3, $facility->openingSchedules()
            ->where('opens_at', '09:00:00')->where('closes_at', '18:00:00')->count());
    }

    public function test_opening_hours_batch_is_rejected_if_any_day_conflicts(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $existing = $facility->openingSchedules()->create([
            'day_of_week' => 3, 'opens_at' => '10:00:00', 'closes_at' => '12:00:00',
        ]);

        $this->from(route('facilities.show', $facility))->post(route('openingSchedules.store', $facility), [
            '_form' => 'schedule-new', 'days_of_week' => [2, 3, 4], 'opens_at' => '09:00', 'closes_at' => '18:00',
        ])->assertSessionHasErrors(['opens_at' => 'This time overlaps existing opening hours on Wednesday.'])
            ->assertSessionHasInput('days_of_week', [2, 3, 4]);

        $this->assertTrue($facility->openingSchedules()->sole()->is($existing));
    }

    public function test_opening_hours_require_distinct_valid_days(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $times = ['opens_at' => '09:00', 'closes_at' => '18:00'];

        $this->post(route('openingSchedules.store', $facility), $times)->assertSessionHasErrors('days_of_week');
        $this->post(route('openingSchedules.store', $facility), $times + ['days_of_week' => ['1', '1', '9']])
            ->assertSessionHasErrors(['days_of_week.0', 'days_of_week.1', 'days_of_week.2']);
        $this->assertDatabaseEmpty('opening_schedules');
    }

    public function test_staff_cannot_delete_an_opening_record_through_a_different_facility(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $schedule = OpeningSchedule::factory()->create();
        $this->delete(route('openingSchedules.destroy', [$facility, $schedule]))->assertNotFound();
        $this->assertModelExists($schedule);
    }

    public function test_existing_bookings_are_protected_when_facilities_or_schedules_change(): void
    {
        $this->travelTo(now()->setDate(2030, 1, 7)->setTime(8, 0));
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        $schedule = OpeningSchedule::factory()->for($facility)->create([
            'day_of_week' => 1, 'opens_at' => '09:00:00', 'closes_at' => '17:00:00',
        ]);
        config(['services.booking.confirmed_slots_url' => 'https://bookings.test/confirmed']);
        Http::preventStrayRequests();
        Http::fake(['https://bookings.test/confirmed*' => self::xmlResponse([
            'status' => 'S',
            'timestamp' => '2030-01-07T00:00:00+00:00',
            'data' => ['bookings' => [
                ['startsAt' => '2030-01-07T02:00:00+00:00', 'endsAt' => '2030-01-07T03:00:00+00:00'],
                ['startsAt' => '2030-01-07T11:00:00+08:00', 'endsAt' => '2030-01-07T12:00:00+08:00'],
                ['startsAt' => '2030-01-07T12:00:00+08:00', 'endsAt' => '2030-01-07T13:00:00+08:00'],
                ['startsAt' => '2030-01-07T13:00:00+08:00', 'endsAt' => '2030-01-07T14:00:00+08:00'],
            ]],
        ])]);

        $multipleConflicts = 'Affected booking times (MYT) include 7 Jan 2030 10:00–11:00, 7 Jan 2030 11:00–12:00, 7 Jan 2030 12:00–13:00. More bookings are affected.';
        $this->from(route('facilities.show', $facility))->delete(route('openingSchedules.destroy', [$facility, $schedule]))
            ->assertSessionHasErrors(['schedule' => 'This change would block confirmed bookings. '.$multipleConflicts]);
        $this->assertModelExists($schedule);

        $closureConflict = 'This change would block confirmed bookings. Affected booking times (MYT) include 7 Jan 2030 10:00–11:00.';
        $this->from(route('facilities.show', $facility))->post(route('unavailablePeriods.store', $facility), [
            'starts_at' => '2030-01-07T10:15', 'ends_at' => '2030-01-07T10:45', 'reason' => 'Repair',
        ])->assertRedirect(route('facilities.show', $facility))->assertSessionHasErrors(['schedule' => $closureConflict]);
        $this->assertDatabaseCount('unavailable_periods', 0);

        $this->delete(route('facilities.destroy', $facility))
            ->assertSessionHasErrors(['facility' => 'This facility still has confirmed bookings. '.$multipleConflicts]);
        $this->assertNotSoftDeleted($facility);
        Http::assertSent(function (ClientRequest $request) use ($facility): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['facilityId'] === (string) $facility->id && Str::isUuid($query['requestId']);
        });
    }

    public function test_schedule_changes_stop_if_the_booking_service_fails(): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        config(['services.booking.confirmed_slots_url' => 'https://bookings.test/confirmed']);
        Http::fake(['https://bookings.test/confirmed*' => self::xmlResponse(['status' => 'E', 'timestamp' => '2030-01-07T00:00:00+00:00'], 503)]);

        $this->from(route('facilities.show', $facility))->post(route('openingSchedules.store', $facility), [
            'day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00',
        ])->assertSessionHasErrors('schedule');
        $this->assertDatabaseCount('opening_schedules', 0);
    }

    #[DataProvider('bookingResponseMismatches')]
    public function test_facility_deletion_stops_when_the_booking_response_does_not_match_the_request(string $mismatchedField): void
    {
        $this->actingAs($this->staff());
        $facility = Facility::factory()->create();
        config(['services.booking.confirmed_slots_url' => 'https://bookings.test/confirmed']);
        Http::preventStrayRequests();
        Http::fake(['https://bookings.test/confirmed*' => function (ClientRequest $request) use ($facility, $mismatchedField) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $parameters);

            return self::xmlResponse([
                'status' => 'S',
                'timestamp' => '2030-01-07T00:00:00+00:00',
                'requestId' => $mismatchedField === 'requestId' ? (string) Str::uuid() : $parameters['requestId'],
                'data' => [
                    'facilityId' => $mismatchedField === 'facilityId' ? $facility->id + 1 : $facility->id,
                    'bookings' => [],
                ],
            ]);
        }]);

        $this->from(route('facilities.show', $facility))
            ->delete(route('facilities.destroy', $facility))
            ->assertRedirect(route('facilities.show', $facility))
            ->assertSessionHasErrors('schedule');
        $this->assertNotSoftDeleted($facility);
    }

    /** @return array<string, array{string}> */
    public static function bookingResponseMismatches(): array
    {
        return [
            'request ID mismatch' => ['requestId'],
            'facility ID mismatch' => ['facilityId'],
        ];
    }

    public function test_home_page_opens_the_facility_list(): void
    {
        $this->get('/')->assertRedirect('/facilities');
        $this->get(route('facilities.index'))->assertOk()->assertSee('TAR UMT Facility Booking');
    }

    public function test_operating_times_are_checked_to_the_exact_minute(): void
    {
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create([
            'day_of_week' => 1, 'opens_at' => '09:07:00', 'closes_at' => '09:38:00',
        ]);

        $this->assertTrue($this->availability($facility, '2030-01-07 09:07', '2030-01-07 09:38')['available']);
        $this->assertSame('outside_opening_hours', $this->availability($facility, '2030-01-07 09:06', '2030-01-07 09:38')['code']);
        $this->assertSame('outside_opening_hours', $this->availability($facility, '2030-01-07 09:07', '2030-01-07 09:39')['code']);
    }

    public function test_availability_api_validates_ifa_and_returns_facility_operating_status(): void
    {
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create([
            'day_of_week' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00',
        ]);
        $parameters = [
            'facilityId' => $facility->id,
            'startsAt' => '2030-01-07T10:00:00+08:00',
            'endsAt' => '2030-01-07T11:00:00+08:00',
        ];

        config(['services.facility.token' => 'test-facility-token']);
        $url = route('api.facilities.availability', $parameters + ['requestId' => 'booking-check-1']);
        $this->getXml($url)->assertUnauthorized()->assertXmlPath('status', 'F')->assertXmlMissing('data');
        $this->withToken('incorrect-token')->getXml($url)->assertUnauthorized()->assertXmlMissing('data');

        $this->withToken($this->serviceToken('services.facility.token', 'api.facilities.availability'));
        $this->getXml(route('api.facilities.availability', $parameters))
            ->assertUnprocessable()->assertXmlPath('status', 'F')->assertXmlHas('timestamp', 'errors.requestId');
        $this->getXml(route('api.facilities.availability', $parameters + ['requestId' => 'booking-check-1']))
            ->assertOk()
            ->assertXmlPath('status', 'S')
            ->assertXmlPath('data.facilityId', $facility->id)
            ->assertXmlPath('data.available', true)
            ->assertXmlPath('data.code', 'available')
            ->assertXmlHas('timestamp');
    }

    public function test_emergency_closure_cancels_bookings_that_have_not_started_and_members_see_the_reason(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-07 08:00', 'Asia/Kuala_Lumpur'));
        $facility = Facility::factory()->create();
        OpeningSchedule::factory()->for($facility)->create(['day_of_week' => 1, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00']);
        $member = User::factory()->create();
        $affected = Booking::factory()->for($facility)->for($member)->create(['starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00']);
        $later = Booking::factory()->for($facility)->create(['starts_at' => '2030-01-07 14:00', 'ends_at' => '2030-01-07 15:00']);
        $this->actingAs($this->staff());
        $closure = ['starts_at' => '2030-01-07T09:00', 'ends_at' => '2030-01-07T12:00', 'reason' => 'Burst water pipe'];

        $this->from(route('facilities.show', $facility))->post(route('unavailablePeriods.store', $facility), $closure)
            ->assertSessionHasErrors('schedule');
        $this->assertSame(BookingStatus::Confirmed, $affected->fresh()->status);
        $this->get(route('facilities.show', $facility))->assertOk()->assertSee('Emergency closure: cancel the bookings during this period');

        $this->post(route('unavailablePeriods.store', $facility), $closure + ['cancel_affected_bookings' => '1'])
            ->assertRedirect(route('facilities.show', $facility))
            ->assertSessionHas('status', 'Unavailable period added. 1 booking was cancelled and its member can see the reason.');
        $this->assertDatabaseCount('unavailable_periods', 1);
        $affected->refresh();
        $this->assertSame(BookingStatus::Cancelled, $affected->status);
        $this->assertSame('Burst water pipe', $affected->cancellation_reason);
        $this->assertSame(BookingStatus::Confirmed, $later->fresh()->status);

        $this->actingAs($member);
        $this->get(route('bookings.index'))->assertOk()->assertSee('Cancelled by facility staff: Burst water pipe');
        $this->get(route('bookings.show', $affected))->assertOk()->assertSee('Burst water pipe');
    }

    public function test_emergency_closure_cancels_nothing_while_an_affected_booking_is_in_progress(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:05', 'Asia/Kuala_Lumpur'));
        $facility = Facility::factory()->create();
        Booking::factory()->for($facility)->create(['starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00', 'booking_code' => '424242']);
        $upcoming = Booking::factory()->for($facility)->create(['starts_at' => '2030-01-07 11:00', 'ends_at' => '2030-01-07 12:00']);
        $this->actingAs($this->staff());

        $this->from(route('facilities.show', $facility))->post(route('unavailablePeriods.store', $facility), [
            'starts_at' => '2030-01-07T10:30', 'ends_at' => '2030-01-07T12:00', 'reason' => 'Power cut', 'cancel_affected_bookings' => '1',
        ])->assertSessionHasErrors([
            'schedule' => 'Booking 424242 has already started, so it cannot be cancelled. Check it out first, or start the closure after it ends at 11:00.',
        ]);
        $this->assertDatabaseCount('unavailable_periods', 0);
        $this->assertSame(BookingStatus::Confirmed, $upcoming->fresh()->status);
    }

    public function test_emergency_closure_asks_the_booking_web_service_to_cancel_the_bookings(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-07 08:00', 'Asia/Kuala_Lumpur'));
        $url = 'https://booking.example.test/api/v1/bookings/closure-cancellations';
        config(['services.booking.closure_cancellations_url' => $url, 'services.booking.token' => 'facility-to-booking']);
        $facility = Facility::factory()->create();
        $refuse = false;
        Http::preventStrayRequests();
        $down = false;
        Http::fake([$url => function (ClientRequest $request) use (&$refuse, &$down, $facility) {
            if ($down) {
                throw new ConnectionException('cURL error 28: Operation timed out after 4000 milliseconds');
            }

            return $refuse
                ? self::xmlResponse(['status' => 'F', 'timestamp' => '2030-01-07T00:05:00+00:00', 'requestId' => self::sentXml($request)['requestId'],
                    'message' => 'Booking 000009 has already started, so it cannot be cancelled.'], 409)
                : self::xmlResponse(['status' => 'S', 'timestamp' => '2030-01-07T00:00:00+00:00', 'requestId' => self::sentXml($request)['requestId'],
                    'data' => ['facilityId' => $facility->id, 'cancelled' => [
                        ['bookingId' => 7, 'bookingReference' => '000007'],
                        ['bookingId' => 8, 'bookingReference' => '000008'],
                    ]]]);
        }]);
        $this->actingAs($this->staff());
        $closure = ['starts_at' => '2030-01-07T09:00', 'ends_at' => '2030-01-07T12:00', 'reason' => 'Burst water pipe', 'cancel_affected_bookings' => '1'];

        $this->post(route('unavailablePeriods.store', $facility), $closure)
            ->assertSessionHas('status', 'Unavailable period added. 2 bookings were cancelled and their members can see the reason.');
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === $url
            && self::sentServiceToken($request, 'facility-to-booking', 'api.bookings.closure-cancellations')
            && $request->hasHeader('Content-Type', 'application/xml')
            && self::sentXml($request) === [
                'facilityId' => $facility->id,
                'startsAt' => '2030-01-07T09:00:00+08:00',
                'endsAt' => '2030-01-07T12:00:00+08:00',
                'reason' => 'Burst water pipe',
                'requestId' => self::sentXml($request)['requestId'],
            ]
            && Str::isUuid(self::sentXml($request)['requestId']));

        $refuse = true;
        $this->from(route('facilities.show', $facility))->post(route('unavailablePeriods.store', $facility), array_replace($closure, [
            'starts_at' => '2030-01-08T09:00', 'ends_at' => '2030-01-08T12:00',
        ]))->assertSessionHasErrors(['schedule' => 'Booking 000009 has already started, so it cannot be cancelled.']);
        $this->assertDatabaseCount('unavailable_periods', 1);

        $down = true;
        $this->from(route('facilities.show', $facility))->post(route('unavailablePeriods.store', $facility), array_replace($closure, [
            'starts_at' => '2030-01-09T09:00', 'ends_at' => '2030-01-09T12:00',
        ]))->assertSessionHasErrors(['schedule' => 'The booking service did not confirm the cancellations, so the closure was not saved. '
            .'Try again when it is available; any booking it already cancelled stays cancelled.']);
        $this->assertDatabaseCount('unavailable_periods', 1);
    }

    /** @return array{available: bool, code: string, message: string} */
    private function availability(Facility $facility, string $start, string $end): array
    {
        return app(FacilityAvailabilityFacade::class)->check(
            $facility,
            CarbonImmutable::parse($start, FacilityAvailabilityFacade::TIMEZONE),
            CarbonImmutable::parse($end, FacilityAvailabilityFacade::TIMEZONE),
        );
    }

    private function staff(): User
    {
        return User::factory()->create([
            'is_facility_staff' => true,
            'password' => 'facility-test-password',
        ]);
    }
}
