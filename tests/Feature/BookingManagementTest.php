<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\FacilityCategory;
use App\Models\User;
use App\Services\Bookings\BookingCodeGenerator;
use App\Services\Bookings\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class BookingManagementTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    public function refreshDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Booking tests require an in-memory SQLite database.');
        }

        $this->refreshIsolatedDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2030-01-07 08:00', 'Asia/Kuala_Lumpur'));
    }

    public function test_member_can_book_view_cancel_and_remove_a_cancelled_booking(): void
    {
        $facility = $this->openFacility();
        $member = User::factory()->create();
        $this->get(route('bookings.index'))->assertRedirect(route('login'));
        $this->get(route('facilities.show', $facility))->assertOk()->assertSee('Book this facility');
        $this->actingAs($member);
        $this->get(route('bookings.create', ['facility' => $facility->id]))
            ->assertOk()->assertSee($facility->name);

        $response = $this->post(route('bookings.store'), $this->slot($facility) + [
            'user_id' => 99, 'status' => 'cancelled', 'booking_code' => 'not-a-valid-code',
        ]);
        $booking = Booking::query()->sole();
        $response->assertRedirect(route('bookings.show', $booking));
        $this->assertSame($member->id, $booking->user->id);
        $this->assertSame($facility->facility_category_id, $booking->policy->facility_category_id);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $booking->booking_code);
        $this->get(route('bookings.show', $booking))->assertOk()
            ->assertSee($booking->booking_code)
            ->assertDontSee($booking->reference);
        $this->get(route('bookings.index', ['status' => 'cancelled']))->assertOk()->assertDontSee($booking->booking_code);
        $this->get(route('bookings.index', ['status' => 'confirmed', 'date' => '2030-01-07']))
            ->assertOk()->assertSee($booking->booking_code);

        $this->from(route('bookings.show', $booking))->delete(route('bookings.destroy', $booking))
            ->assertSessionHasErrors('booking');
        $this->assertNotSoftDeleted($booking);
        $this->patch(route('bookings.cancel', $booking))->assertRedirect(route('bookings.show', $booking));
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->delete(route('bookings.destroy', $booking))->assertRedirect(route('bookings.index'));
        $this->assertSoftDeleted($booking);
        $this->get(route('bookings.show', $booking))->assertNotFound();
        $this->get(route('bookings.index'))->assertOk()->assertDontSee($booking->booking_code);
    }

    public function test_the_database_rejects_duplicate_codes_on_the_same_booking_date(): void
    {
        $booking = Booking::factory()->create([
            'booking_code' => '001234',
            'starts_at' => '2030-01-07 10:00:00',
            'status' => BookingStatus::Cancelled,
        ]);
        $booking->delete();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('bookings.booking_date, bookings.booking_code');
        Booking::factory()->create([
            'booking_code' => '001234',
            'starts_at' => '2030-01-07 12:00:00',
        ]);
    }

    public function test_booking_retries_a_daily_code_collision_without_reusing_a_deleted_bookings_code(): void
    {
        $archived = Booking::factory()->create([
            'booking_code' => '001234',
            'starts_at' => '2030-01-07 12:00:00',
            'status' => BookingStatus::Cancelled,
        ]);
        $archived->delete();
        $this->mock(BookingCodeGenerator::class)
            ->shouldReceive('generate')->twice()->andReturn('001234', '091234');

        $facility = $this->openFacility();
        $member = User::factory()->create();
        $this->actingAs($member);
        $response = $this->post(route('bookings.store'), $this->slot($facility));

        $booking = $member->bookings()->sole();
        $response->assertRedirect(route('bookings.show', $booking));
        $this->assertSame('091234', $booking->booking_code);
        $this->assertSoftDeleted($archived);
    }

    public function test_bookings_respect_the_facility_schedule_overlap_and_policy(): void
    {
        $facility = $this->openFacility();
        $facility->unavailablePeriods()->create([
            'starts_at' => '2030-01-07 14:00', 'ends_at' => '2030-01-07 15:00', 'reason' => 'Maintenance',
        ]);
        $this->actingAs(User::factory()->create());
        $this->post(route('bookings.store'), $this->slot($facility, '10:00', '13:00'))->assertSessionHasErrors('end_time');
        $this->post(route('bookings.store'), $this->slot($facility, '17:30', '18:30'))->assertSessionHasErrors('start_time');
        $this->post(route('bookings.store'), $this->slot($facility, '14:00', '14:30'))->assertSessionHasErrors('start_time');
        $this->post(route('bookings.store'), array_replace($this->slot($facility), ['date' => '2030-01-22']))
            ->assertSessionHasErrors('date');
        $this->assertDatabaseCount('bookings', 0);

        $this->post(route('bookings.store'), $this->slot($facility))->assertSessionHasNoErrors();
        $firstBooking = Booking::query()->sole();

        $this->actingAs(User::factory()->create());
        $this->post(route('bookings.store'), $this->slot($facility, '10:30', '11:30'))->assertSessionHasErrors('start_time');
        $this->post(route('bookings.store'), $this->slot($facility, '11:00', '12:00'))->assertSessionHasNoErrors();
        $this->actingAs($firstBooking->user);
        $this->patch(route('bookings.cancel', $firstBooking))->assertSessionHasNoErrors();
        $this->post(route('bookings.store'), $this->slot($facility))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_confirmed_bookings_block_conflicting_facility_changes(): void
    {
        $facility = $this->openFacility();
        Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00',
        ]);
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]));

        $this->from(route('facilities.show', $facility))
            ->post(route('unavailablePeriods.store', $facility), [
                'starts_at' => '2030-01-07T10:30', 'ends_at' => '2030-01-07T11:30', 'reason' => 'Repairs',
            ])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('unavailable_periods', 0);
        $this->delete(route('facilities.destroy', $facility))->assertSessionHasErrors();
        $this->assertNotSoftDeleted($facility);
    }

    public function test_active_booking_limit_applies_per_facility_category_until_a_booking_is_cancelled(): void
    {
        $facility = $this->openFacility();
        $sameCategory = $this->openFacility($facility->category);
        $otherCategory = $this->openFacility();
        $this->actingAs(User::factory()->create());

        $this->post(route('bookings.store'), $this->slot($facility, '09:00', '10:00'))->assertSessionHasNoErrors();
        $firstBooking = Booking::query()->sole();
        $this->post(route('bookings.store'), $this->slot($sameCategory, '10:00', '11:00'))->assertSessionHasNoErrors();
        $this->post(route('bookings.store'), $this->slot($facility, '11:00', '12:00'))->assertSessionHasNoErrors();

        $limitMessage = 'You can have up to 3 active bookings in this facility category.';
        $fourthSlot = $this->slot($sameCategory, '14:00', '15:00');
        $this->post(route('bookings.store'), $fourthSlot)->assertSessionHasErrors(['facility_id' => $limitMessage]);
        $this->assertDatabaseCount('bookings', 3);
        $this->getJson(route('bookings.timeline', ['facility_id' => $sameCategory->id, 'date' => $fourthSlot['date']]))
            ->assertOk()
            ->assertJsonPath('message', $limitMessage);

        $this->post(route('bookings.store'), $this->slot($otherCategory, '15:00', '16:00'))->assertSessionHasNoErrors();
        $this->patch(route('bookings.cancel', $firstBooking))->assertSessionHasNoErrors();
        $this->post(route('bookings.store'), $fourthSlot)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 5);
    }

    public function test_members_cannot_read_or_change_other_members_bookings(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->get(route('bookings.index'))->assertOk()->assertDontSee($booking->booking_code);
        $this->get(route('bookings.index', ['facility_id' => $booking->facility_id]))->assertOk()->assertDontSee($booking->booking_code);
        $this->get(route('bookings.show', $booking))->assertNotFound();
        $this->patch(route('bookings.cancel', $booking))->assertNotFound();
        $this->delete(route('bookings.destroy', $booking))->assertNotFound();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertNotSoftDeleted($booking);
    }

    public function test_members_can_filter_their_bookings_by_facility(): void
    {
        $member = User::factory()->create();
        $hall = Facility::factory()->create(['name' => 'Main Hall']);
        $court = Facility::factory()->create(['name' => 'Badminton Court']);
        $unbooked = Facility::factory()->create(['name' => 'Music Room']);
        $inHall = Booking::factory()->for($member)->for($hall)->create();
        $onCourt = Booking::factory()->for($member)->for($court)->create(['starts_at' => now()->addDays(2)->setTime(9, 0)]);
        $someoneElsesInHall = Booking::factory()->for($hall)->create(['starts_at' => now()->addDays(3)->setTime(9, 0)]);
        $hall->delete();
        $this->actingAs($member);

        $this->get(route('bookings.index'))->assertOk()
            ->assertSee('All facilities')
            ->assertSee('Main Hall')
            ->assertSee('Badminton Court')
            ->assertDontSee('Music Room')
            ->assertSee($inHall->booking_code)
            ->assertSee($onCourt->booking_code)
            ->assertDontSee($someoneElsesInHall->booking_code);
        $this->get(route('bookings.index', ['facility_id' => $hall->id]))->assertOk()
            ->assertSee('<option value="'.$hall->id.'" selected>Main Hall</option>', false)
            ->assertSee('Clear')
            ->assertSee($inHall->booking_code)
            ->assertDontSee($onCourt->booking_code)
            ->assertDontSee($someoneElsesInHall->booking_code);
        $this->get(route('bookings.index', ['facility_id' => $court->id, 'status' => 'cancelled']))->assertOk()
            ->assertSee('No bookings match these filters.');

        foreach ([$unbooked->id, 'not-a-facility'] as $ignoredFacility) {
            $this->get(route('bookings.index', ['facility_id' => $ignoredFacility]))->assertOk()
                ->assertSee($inHall->booking_code)
                ->assertSee($onCourt->booking_code);
        }
    }

    public function test_staff_can_view_every_booking_but_cannot_make_or_change_bookings(): void
    {
        config(['app.demo_mode' => true]);
        $facility = $this->openFacility();
        $member = User::factory()->create(['name' => 'Aisyah Rahman']);
        $booking = Booking::factory()->for($member)->for($facility)->create();
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff);

        $this->get(route('bookings.index'))->assertOk()
            ->assertSee('Staff accounts can view bookings but cannot make or cancel them.')
            ->assertSee('Booked by Aisyah Rahman')
            ->assertSee($booking->booking_code)
            ->assertDontSee('New booking');
        $this->get(route('bookings.index', ['facility_id' => $facility->id]))->assertOk()->assertSee($booking->booking_code);
        $this->get(route('bookings.show', $booking))->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Aisyah Rahman')
            ->assertSee('Back to bookings')
            ->assertDontSee('Cancel booking');
        $this->get(route('facilities.show', $facility))->assertOk()->assertDontSee('Book this facility');

        $this->get(route('bookings.create', ['facility' => $facility->id]))->assertForbidden()->assertSee('Access denied');
        $this->getJson(route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']))->assertForbidden();
        $this->post(route('bookings.store'), $this->slot($facility))->assertForbidden();
        $this->post(route('bookings.start-now'), ['demo_facility_id' => $facility->id, 'demo_minutes' => 30])->assertForbidden();
        $this->patch(route('bookings.cancel', $booking))->assertNotFound();
        $this->delete(route('bookings.destroy', $booking))->assertNotFound();
        $this->assertSame(1, Booking::query()->count());
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->actingAs($member)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Back to my bookings')
            ->assertSee('Cancel booking')
            ->assertDontSee($member->email);
    }

    public function test_staff_can_search_bookings_by_member_name_email_or_booking_code(): void
    {
        $aisyah = User::factory()->create(['name' => 'Aisyah Rahman', 'email' => 'aisyah@example.test']);
        $weiMing = User::factory()->create(['name' => 'Tan Wei Ming', 'email' => 'weiming@example.test']);
        $aisyahBooking = Booking::factory()->for($aisyah)->create(['booking_code' => '123456']);
        $weiMingBooking = Booking::factory()->for($weiMing)->create([
            'booking_code' => '654321',
            'starts_at' => now()->addDays(2)->setTime(9, 0),
        ]);
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]));

        $this->get(route('bookings.index'))->assertOk()
            ->assertSee('name="search"', false)
            ->assertSee($aisyahBooking->booking_code)
            ->assertSee($weiMingBooking->booking_code);

        foreach (['aisyah', 'RAHMAN', 'aisyah@example', '1234'] as $search) {
            $this->get(route('bookings.index', ['search' => $search]))->assertOk()
                ->assertSee('Booked by Aisyah Rahman')
                ->assertDontSee('Booked by Tan Wei Ming');
        }

        $this->get(route('bookings.index', ['search' => '  weiming@  ']))->assertOk()
            ->assertSee('value="weiming@"', false)
            ->assertSee('Booked by Tan Wei Ming')
            ->assertDontSee('Booked by Aisyah Rahman');
        $this->get(route('bookings.index', ['search' => 'nobody', 'status' => 'confirmed']))->assertOk()
            ->assertSee('No bookings match these filters.')
            ->assertSee('Clear');
    }

    public function test_members_get_no_search_box_and_still_see_only_their_own_bookings(): void
    {
        $member = User::factory()->create(['name' => 'Siti Aminah']);
        $own = Booking::factory()->for($member)->create();
        $someoneElses = Booking::factory()->for(User::factory()->create(['name' => 'Aisyah Rahman']))
            ->create(['starts_at' => now()->addDays(2)->setTime(9, 0)]);
        $this->actingAs($member);

        $this->get(route('bookings.index', ['search' => 'Aisyah']))->assertOk()
            ->assertDontSee('name="search"', false)
            ->assertSee($own->booking_code)
            ->assertDontSee($someoneElses->booking_code);
    }

    public function test_booking_details_show_the_member_name_and_booking_code_prominently(): void
    {
        $member = User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@example.test']);
        $booking = Booking::factory()->for($member)->create(['booking_code' => '070346']);
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $memberHint = 'Show this code to facility staff when you arrive to check in.';

        $this->actingAs($member)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('<strong class="booking-identity-name">Siti Aminah</strong>', false)
            ->assertSee('<strong class="booking-identity-value">070346</strong>', false)
            ->assertSeeText($memberHint)
            ->assertDontSee('siti@example.test');
        $this->actingAs($staff)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('<strong class="booking-identity-name">Siti Aminah</strong>', false)
            ->assertSee('<strong class="booking-identity-value">070346</strong>', false)
            ->assertSeeText('siti@example.test')
            ->assertSeeText('Enter this code on the Attendance page to check the member in.')
            ->assertDontSeeText($memberHint);

        $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
        $this->actingAs($member)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('<strong class="booking-identity-value">070346</strong>', false)
            ->assertDontSeeText($memberHint);
    }

    public function test_bookings_that_start_now_are_only_offered_in_demo_mode(): void
    {
        config(['app.demo_mode' => false]);
        $facility = $this->openFacility();
        $member = User::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:07:30', 'Asia/Kuala_Lumpur'));
        $this->actingAs($member);

        $this->get(route('bookings.create', ['facility' => $facility->id]))->assertOk()->assertDontSee('Start a booking now');
        $this->post(route('bookings.start-now'), ['demo_facility_id' => $facility->id, 'demo_minutes' => 30])->assertNotFound();
        $this->assertThrows(
            fn () => app(BookingService::class)->createStartingNow($member, $facility, 30),
            ValidationException::class,
            'Bookings that start now are only available in demo mode.',
        );
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_a_demo_booking_starts_now_so_staff_can_check_it_in_and_complete_it_at_once(): void
    {
        config(['app.demo_mode' => true]);
        $facility = $this->openFacility();
        $member = User::factory()->create();
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:07:30', 'Asia/Kuala_Lumpur'));
        $this->actingAs($member);
        $this->get(route('bookings.create', ['facility' => $facility->id]))->assertOk()->assertSee('Start a booking now');

        $response = $this->post(route('bookings.start-now'), ['demo_facility_id' => $facility->id, 'demo_minutes' => 30]);
        $booking = Booking::query()->sole();
        $response->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', "Demo booking confirmed. It has started, so staff can check it in now with code {$booking->booking_code}.");
        $this->assertSame($member->id, $booking->user_id);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertTrue($booking->starts_at->equalTo(CarbonImmutable::parse('2030-01-07 10:07', 'Asia/Kuala_Lumpur')));
        $this->assertTrue($booking->ends_at->equalTo(CarbonImmutable::parse('2030-01-07 10:37', 'Asia/Kuala_Lumpur')));
        $this->get(route('bookings.show', $booking))->assertOk()->assertDontSee('Cancel booking');

        $this->actingAs($staff)->post(route('attendance.check-in'), ['reference' => $booking->booking_code])
            ->assertSessionHasNoErrors();
        $record = $booking->attendanceRecord()->sole();
        $this->assertSame(AttendanceStatus::CheckedIn, $record->status);

        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:20', 'Asia/Kuala_Lumpur'));
        $this->patch(route('attendance.check-out', $record))->assertSessionHasNoErrors();
        $this->assertSame(AttendanceStatus::CheckedOut, $record->fresh()->status);
        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
    }

    public function test_a_demo_booking_still_follows_the_other_booking_rules(): void
    {
        config(['app.demo_mode' => true]);
        $facility = $this->openFacility();
        $this->actingAs(User::factory()->create());
        $startNow = fn (int|string $minutes = 30): TestResponse => $this->post(route('bookings.start-now'), [
            'demo_facility_id' => $facility->id,
            'demo_minutes' => $minutes,
        ]);

        $startNow()->assertSessionHasErrors('demo');
        $startNow(45)->assertSessionHasErrors('demo_minutes');
        $this->post(route('bookings.start-now'), ['demo_facility_id' => 999999, 'demo_minutes' => 30])
            ->assertSessionHasErrors('demo_facility_id');

        $this->travelTo(CarbonImmutable::parse('2030-01-07 17:50', 'Asia/Kuala_Lumpur'));
        $startNow()->assertSessionHasErrors('demo');

        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:00', 'Asia/Kuala_Lumpur'));
        Booking::factory()->for($facility)->create(['starts_at' => now()->setTime(10, 15)]);
        $startNow()->assertSessionHasErrors(['demo' => 'This facility is already booked during part of that time.']);
        $startNow(15)->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::query()->count());
    }

    public function test_booking_api_returns_only_active_confirmed_time_ranges(): void
    {
        $facility = $this->openFacility();
        $active = Booking::factory()->for($facility)->create();
        Booking::factory()->for($facility)->create(['status' => BookingStatus::Cancelled]);
        Booking::factory()->for($facility)->create(['status' => BookingStatus::NoShow]);
        Booking::factory()->for($facility)->create(['starts_at' => '2030-01-06 10:00', 'ends_at' => '2030-01-06 11:00']);

        config(['services.booking.token' => 'test-booking-slots-token']);
        $url = route('api.bookings.confirmed-slots', ['facilityId' => $facility->id, 'requestId' => 'demo-1']);
        $this->getXml($url)->assertUnauthorized()->assertXmlPath('status', 'F')->assertXmlMissing('data');
        $this->withToken('incorrect-token')->getXml($url)->assertUnauthorized()->assertXmlMissing('data');

        $this->withToken($this->serviceToken('services.booking.token', 'api.bookings.confirmed-slots'));
        $this->getXml(route('api.bookings.confirmed-slots', ['facilityId' => $facility->id]))
            ->assertUnprocessable()->assertXmlPath('status', 'F')->assertXmlHas('timestamp', 'errors');
        $this->getXml($url)
            ->assertOk()
            ->assertXmlPath('status', 'S')
            ->assertXmlPath('requestId', 'demo-1')
            ->assertXmlPath('data.facilityId', $facility->id)
            ->assertXmlPath('data.bookings.0.startsAt', $active->starts_at->toIso8601String())
            ->assertXmlPath('data.bookings.0.endsAt', $active->ends_at->toIso8601String())
            ->assertXmlCount(1, 'data.bookings')
            ->assertXmlMissing('data.bookings.0.userId')
            ->assertXmlHas('timestamp');
    }

    public function test_booking_timeline_marks_booked_and_closed_slots_and_releases_cancelled_slots(): void
    {
        $facility = $this->openFacility();
        $booking = Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 10:30',
        ]);
        $reason = 'Maintenance for courts <A> & <B>';
        $facility->unavailablePeriods()->create([
            'starts_at' => '2030-01-07 11:00', 'ends_at' => '2030-01-07 11:30', 'reason' => $reason,
        ]);
        $timelineUrl = route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']);
        $this->getJson($timelineUrl)->assertUnauthorized();
        $viewer = User::factory()->create();
        $this->actingAs($viewer);

        $response = $this->getJson($timelineUrl)->assertOk()->assertDontSee($booking->booking_code)
            ->assertJsonPath('closures', [['start' => '11:00', 'end' => '11:30', 'reason' => $reason]]);
        $slots = collect($response->json('slots'))->keyBy('start');
        $this->assertSame('available', $slots['09:30']['status']);
        $this->assertSame(['10:00'], $slots['09:30']['end_times']);
        $this->assertSame('booked', $slots['10:00']['status']);
        $this->assertSame([], $slots['10:00']['end_times']);
        $this->assertSame('closed', $slots['11:00']['status']);
        $this->assertSame([], $slots['11:00']['end_times']);

        $fragment = $this->get($timelineUrl.'&format=html')->assertOk()
            ->assertSee('Temporary closures')
            ->assertSee('11:00–11:30')
            ->assertSee($reason)
            ->getContent();
        $this->assertMatchesRegularExpression(
            '/<label[^>]*booking-slot--booked[^>]*>\s*<input[^>]*value="10:00\/10:30"[^>]*\bdisabled\b/',
            $fragment,
        );

        $this->actingAs($booking->user);
        $this->patch(route('bookings.cancel', $booking))->assertRedirect(route('bookings.show', $booking));
        $this->actingAs($viewer);

        $slotsAfterCancellation = collect($this->getJson($timelineUrl)->assertOk()->json('slots'))->keyBy('start');
        $this->assertSame('available', $slotsAfterCancellation['10:00']['status']);
        $this->assertContains('10:30', $slotsAfterCancellation['09:30']['end_times']);
    }

    public function test_booking_timeline_follows_staff_hours_without_offering_times_across_a_gap(): void
    {
        $facility = Facility::factory()->create();
        $facility->openingSchedules()->createMany([
            ['day_of_week' => 1, 'opens_at' => '09:10', 'closes_at' => '10:20'],
            ['day_of_week' => 1, 'opens_at' => '10:50', 'closes_at' => '11:25'],
        ]);
        $this->actingAs(User::factory()->create());

        $response = $this->getJson(route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']))
            ->assertOk();
        $slots = collect($response->json('slots'));

        $this->assertSame('09:10', $slots->first()['start']);
        $this->assertSame('10:20', max($slots->first()['end_times']));
        $this->assertSame('11:25', $slots->last()['end']);
        $this->assertTrue($slots->every(fn (array $slot): bool => $slot['end'] <= '10:20' || $slot['start'] >= '10:50'));

        $this->getJson(route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-08']))
            ->assertOk()->assertJsonPath('slots', []);
    }

    public function test_booking_timeline_shows_relevant_closure_reasons_even_on_days_without_opening_hours(): void
    {
        $facility = $this->openFacility();
        $facility->unavailablePeriods()->createMany([
            ['starts_at' => '2030-01-07 17:00', 'ends_at' => '2030-01-08 12:30', 'reason' => 'Overnight floor repairs'],
            ['starts_at' => '2030-01-09 15:00', 'ends_at' => '2030-01-09 17:00', 'reason' => 'Later maintenance'],
        ]);
        Facility::factory()->create()->unavailablePeriods()->create([
            'starts_at' => '2030-01-08 10:00', 'ends_at' => '2030-01-08 11:00', 'reason' => 'Unrelated facility repairs',
        ]);
        $this->actingAs(User::factory()->create());

        $this->getJson(route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-08']))
            ->assertOk()
            ->assertJsonPath('slots', [])
            ->assertJsonPath('closures', [['start' => '00:00', 'end' => '12:30', 'reason' => 'Overnight floor repairs']]);

        $this->get(route('bookings.create', ['facility' => $facility->id, 'date' => '2030-01-08']))
            ->assertOk()
            ->assertSee('Temporary closures')
            ->assertSee('00:00–12:30')
            ->assertSee('Overnight floor repairs')
            ->assertDontSee('Later maintenance')
            ->assertDontSee('Unrelated facility repairs');
    }

    public function test_booking_slot_input_is_rechecked_when_a_displayed_slot_is_taken(): void
    {
        $facility = $this->openFacility();
        $member = User::factory()->create();
        $this->actingAs($member);
        $timelineUrl = route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']);
        $slots = collect($this->getJson($timelineUrl)->assertOk()->json('slots'))->keyBy('start');
        $this->assertSame('available', $slots['10:00']['status']);

        Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 10:30',
        ]);
        $slotForm = ['facility_id' => $facility->id, 'date' => '2030-01-07'];

        $this->post(route('bookings.store'), $slotForm + ['slot' => '10:00/10:30'])
            ->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('bookings', 1);

        $response = $this->post(route('bookings.store'), $slotForm + ['slot' => '10:30/11:00']);
        $newBooking = $member->bookings()->sole();
        $response->assertRedirect(route('bookings.show', $newBooking));
        $this->assertSame('10:30', $newBooking->starts_at->format('H:i'));
        $this->assertSame('11:00', $newBooking->ends_at->format('H:i'));
    }

    public function test_attendance_can_mark_a_booking_no_show_once_after_the_grace_period(): void
    {
        config(['services.booking.attendance_token' => 'test-attendance-key']);
        $booking = Booking::factory()->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00',
        ]);
        $url = route('api.bookings.no-show');
        $payload = ['bookingId' => $booking->id, 'requestId' => 'attendance-1'];
        $headers = fn (): array => ['Authorization' => 'Bearer '.$this->serviceToken('services.booking.attendance_token', 'api.bookings.no-show')];
        $this->postXml($url, $payload)->assertUnauthorized()->assertXmlHas('status', 'timestamp');
        $this->postXml($url, $payload, $headers())->assertUnprocessable();

        $this->travel(135)->minutes();
        $this->postXml($url, $payload, $headers())->assertOk()
            ->assertXmlPath('data.bookingId', $booking->id)
            ->assertXmlPath('data.status', 'no_show')
            ->assertXmlPath('data.processed', true);
        $markedAt = $booking->fresh()->no_show_at->toIso8601String();
        $this->travel(5)->minutes();
        $this->postXml($url, $payload, $headers())->assertOk()
            ->assertXmlPath('data.noShowAt', $markedAt)
            ->assertXmlPath('data.processed', false);
    }

    public function test_attendance_completes_a_started_booking_once_and_its_remaining_time_is_released(): void
    {
        config(['services.booking.attendance_token' => 'test-attendance-key']);
        $facility = $this->openFacility();
        $member = User::factory()->create();
        $booking = Booking::factory()->for($facility)->for($member)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00',
        ]);
        $url = route('api.bookings.completed');
        $payload = ['bookingId' => $booking->id, 'requestId' => 'attendance-2'];
        $headers = fn (): array => ['Authorization' => 'Bearer '.$this->serviceToken('services.booking.attendance_token', 'api.bookings.completed')];
        $this->postXml($url, $payload)->assertUnauthorized();
        $this->postXml($url, $payload, $headers())->assertConflict()
            ->assertXmlPath('requestId', 'attendance-2')
            ->assertXmlPath('message', 'A booking cannot be completed before it starts.');

        $this->travelTo(CarbonImmutable::parse('2030-01-07 10:30', 'Asia/Kuala_Lumpur'));
        $this->postXml($url, $payload, $headers())->assertOk()
            ->assertXmlPath('status', 'S')
            ->assertXmlPath('requestId', 'attendance-2')
            ->assertXmlPath('data.status', 'completed')
            ->assertXmlPath('data.processed', true);
        $completedAt = $booking->fresh()->completed_at->toIso8601String();
        $this->travel(5)->minutes();
        $this->postXml($url, $payload, $headers())->assertOk()
            ->assertXmlPath('data.completedAt', $completedAt)
            ->assertXmlPath('data.processed', false);

        $this->actingAs($member);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Completed')->assertSee('Completed at check-out');
        $this->assertFalse(app(BookingService::class)->canCancel($booking->fresh()));
        $this->actingAs(User::factory()->create());
        $this->post(route('bookings.store'), $this->slot($facility, '10:45', '11:00'))->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::query()->where('facility_id', $facility->id)->count());

        $cancelled = Booking::factory()->create(['status' => BookingStatus::Cancelled]);
        $this->postXml($url, ['bookingId' => $cancelled->id, 'requestId' => 'attendance-3'], $headers())->assertConflict()
            ->assertXmlPath('message', 'Only a confirmed booking can be completed.');
        $this->postXml($url, ['bookingId' => 999999, 'requestId' => 'attendance-4'], $headers())->assertNotFound();
    }

    public function test_facility_can_cancel_the_bookings_that_overlap_an_emergency_closure_all_or_none(): void
    {
        config(['services.booking.token' => 'facility-key']);
        $facility = $this->openFacility();
        $overlapping = Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00', 'booking_code' => '111111',
        ]);
        $touching = Booking::factory()->for($facility)->create(['starts_at' => '2030-01-07 12:00', 'ends_at' => '2030-01-07 13:00']);
        $elsewhere = Booking::factory()->create(['starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00']);
        $url = route('api.bookings.closure-cancellations');
        $payload = [
            'facilityId' => $facility->id, 'startsAt' => '2030-01-07T09:30:00+08:00', 'endsAt' => '2030-01-07T12:00:00+08:00',
            'reason' => 'Burst water pipe', 'requestId' => 'facility-9',
        ];
        $headers = fn (): array => ['Authorization' => 'Bearer '.$this->serviceToken('services.booking.token', 'api.bookings.closure-cancellations')];

        $this->postXml($url, $payload)->assertUnauthorized();
        $this->postXml($url, ['reason' => '   '] + $payload, $headers())->assertUnprocessable()->assertXmlHas('errors.reason');
        $this->postXml($url, $payload, $headers())->assertOk()
            ->assertXmlPath('requestId', 'facility-9')
            ->assertXmlPath('data.facilityId', $facility->id)
            ->assertXmlPath('data.cancelled', [['bookingId' => $overlapping->id, 'bookingReference' => '111111']]);
        $overlapping->refresh();
        $this->assertSame(BookingStatus::Cancelled, $overlapping->status);
        $this->assertSame('Burst water pipe', $overlapping->cancellation_reason);
        $this->assertSame(BookingStatus::Confirmed, $touching->fresh()->status);
        $this->assertSame(BookingStatus::Confirmed, $elsewhere->fresh()->status);

        $this->travelTo(CarbonImmutable::parse('2030-01-07 12:05', 'Asia/Kuala_Lumpur'));
        $next = Booking::factory()->for($facility)->create(['starts_at' => '2030-01-07 14:00', 'ends_at' => '2030-01-07 15:00']);
        $this->postXml($url, ['startsAt' => '2030-01-07T12:30:00+08:00', 'endsAt' => '2030-01-07T15:00:00+08:00'] + $payload, $headers())
            ->assertConflict()
            ->assertXmlPath('requestId', 'facility-9');
        $this->assertSame(BookingStatus::Confirmed, $touching->fresh()->status);
        $this->assertSame(BookingStatus::Confirmed, $next->fresh()->status);
    }

    public function test_booking_calls_facility_api_and_fails_closed_on_an_invalid_reply(): void
    {
        $url = 'https://facility.example.test/api/v1/facilities/availability';
        config(['services.facility.availability_url' => $url]);
        $facility = $this->openFacility();
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();
        Http::fake([$url.'*' => Http::sequence()
            ->pushResponse(self::xmlResponse(['status' => 'S', 'timestamp' => 'invalid', 'data' => ['available' => true]]))
            ->push(json_encode([
                'status' => 'S',
                'timestamp' => '2030-01-07T00:00:00+00:00',
                'data' => ['facilityId' => $facility->id, 'available' => true, 'code' => 'available', 'message' => 'Open.'],
            ]), 200, ['Content-Type' => 'application/json'])
            ->pushResponse(self::xmlResponse([
                'status' => 'S',
                'timestamp' => '2030-01-07T00:00:00+00:00',
                'data' => ['facilityId' => $facility->id, 'available' => true, 'code' => 'available', 'message' => 'Open.'],
            ]))]);

        $this->post(route('bookings.store'), $this->slot($facility))->assertSessionHasErrors();
        $this->assertDatabaseCount('bookings', 0);
        $this->post(route('bookings.store'), $this->slot($facility))->assertSessionHasErrors();
        $this->assertDatabaseCount('bookings', 0);
        $this->post(route('bookings.store'), $this->slot($facility))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 1);
        Http::assertSent(function (ClientRequest $request) use ($url, $facility): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), $url.'?')
                && ($query['facilityId'] ?? null) === (string) $facility->id
                && ($query['startsAt'] ?? null) === '2030-01-07T10:00:00+08:00'
                && ($query['endsAt'] ?? null) === '2030-01-07T11:00:00+08:00'
                && isset($query['requestId']);
        });
    }

    private function openFacility(?FacilityCategory $category = null): Facility
    {
        $factory = Facility::factory();
        if ($category !== null) {
            $factory = $factory->for($category, 'category');
        }

        $facility = $factory->create();
        $facility->openingSchedules()->create(['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00']);

        return $facility;
    }

    /** @return array{facility_id: int, date: string, start_time: string, end_time: string} */
    private function slot(Facility $facility, string $start = '10:00', string $end = '11:00'): array
    {
        return ['facility_id' => $facility->id, 'date' => '2030-01-07', 'start_time' => $start, 'end_time' => $end];
    }
}
