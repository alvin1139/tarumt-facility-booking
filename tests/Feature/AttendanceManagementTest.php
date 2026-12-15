<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\AttendanceDemoSession;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    public function refreshDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Attendance tests require an in-memory SQLite database.');
        }

        $this->refreshIsolatedDatabase();
    }

    public function test_staff_check_in_requires_a_known_reference_and_an_open_check_in_window(): void
    {
        $this->at('09:59');
        $booking = $this->booking(['booking_code' => '001234']);
        $cancelled = $this->booking(['booking_code' => '004321', 'status' => BookingStatus::Cancelled]);
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff);
        $this->get(route('attendance.index'))->assertOk()
            ->assertSee('name="reference"', false)
            ->assertSee('inputmode="numeric"', false)
            ->assertDontSee('name="email"', false);

        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))
            ->assertSessionHasErrors('reference');

        $this->at('10:00');
        $this->post(route('attendance.check-in'))->assertSessionHasErrors('reference');
        foreach (['999999', '01234', '0001234', '00A234', $booking->reference] as $reference) {
            $this->post(route('attendance.check-in'), ['reference' => $reference])
                ->assertSessionHasErrors('reference');
        }
        $this->post(route('attendance.check-in'), $this->checkInDetails($cancelled))
            ->assertSessionHasErrors('reference');
        $this->assertDatabaseCount('attendance_records', 0);

        $response = $this->post(route('attendance.check-in'), $this->checkInDetails($booking));
        $record = $booking->attendanceRecord()->sole();
        $response->assertRedirect(route('attendance.show', $record));
        $this->assertSame(AttendanceStatus::CheckedIn, $record->status);
        $this->assertSame('10:00:00', $record->checked_in_at->format('H:i:s'));
        $this->assertTrue($record->checkedInBy->is($staff));
        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))
            ->assertSessionHasErrors('reference');

        $this->at('10:15');
        $this->post(route('attendance.check-in'), $this->checkInDetails($this->booking()))
            ->assertSessionHasErrors('reference');
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_staff_check_in_uses_the_booking_date_in_malaysian_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-06T16:02:00+00:00'));
        $tomorrow = $this->booking([
            'booking_code' => '009876',
            'starts_at' => '2030-01-08 00:00:00',
            'ends_at' => '2030-01-08 01:00:00',
        ]);
        $yesterday = $this->booking([
            'booking_code' => '009876',
            'starts_at' => '2030-01-06 00:00:00',
            'ends_at' => '2030-01-06 01:00:00',
        ]);
        $today = $this->booking([
            'booking_code' => '009876',
            'starts_at' => '2030-01-07 00:00:00',
            'ends_at' => '2030-01-07 01:00:00',
        ]);
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]));

        $response = $this->post(route('attendance.check-in'), ['reference' => '009876']);

        $response->assertRedirect(route('attendance.show', $today->attendanceRecord()->sole()));
        $this->assertNull($tomorrow->attendanceRecord);
        $this->assertNull($yesterday->attendanceRecord);
    }

    public function test_members_can_only_read_their_own_active_attendance(): void
    {
        $this->at('10:05');
        $own = AttendanceRecord::factory()->for($this->booking())->create();
        $other = AttendanceRecord::factory()->for($this->booking())->create();
        $archived = AttendanceRecord::factory()->for($this->booking([], $own->booking->user))->create();
        $archived->delete();

        $this->get(route('attendance.index'))->assertRedirect(route('login'));
        $this->actingAs($own->booking->user);
        $this->get(route('attendance.index', ['archived' => '1']))->assertOk()
            ->assertSee($own->booking->booking_code)
            ->assertDontSee($archived->booking->booking_code)
            ->assertDontSee($other->booking->booking_code)
            ->assertDontSee(route('attendance.check-in'), false);
        $this->get(route('attendance.show', $own))->assertOk()->assertSee($own->booking->booking_code);
        $this->get(route('attendance.show', $other))->assertNotFound();
        $this->get(route('attendance.show', $archived))->assertNotFound();
        $this->post(route('attendance.check-in'), $this->checkInDetails($own->booking))->assertForbidden();
        $this->patch(route('attendance.check-out', $own))->assertForbidden();
        $this->patch(route('attendance.correct', $own))->assertForbidden();
        $this->delete(route('attendance.destroy', $own), ['reason' => 'Attempted removal'])->assertForbidden();
        $this->patch(route('attendance.restore', $archived), ['reason' => 'Attempted restore'])->assertForbidden();
        $this->post(route('attendance.process-missed'))->assertForbidden();
    }

    public function test_staff_checkout_correction_archive_and_restore_keep_audit_history(): void
    {
        $this->at('10:05:17');
        $booking = $this->booking();
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff);
        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))->assertRedirect();
        $record = $booking->attendanceRecord()->sole();
        $show = route('attendance.show', $record);

        $this->at('10:42:25');
        $this->patch(route('attendance.check-out', $record))->assertRedirect($show);
        $record->refresh();
        $this->assertSame(AttendanceStatus::CheckedOut, $record->status);
        $this->assertSame(37, $record->usageMinutes());
        $this->assertTrue($record->checkedOutBy->is($staff));
        $this->from($show)->patch(route('attendance.check-out', $record))->assertSessionHasErrors('attendance');

        $this->at('10:50');
        $correct = [
            'checked_in_at' => '2030-01-07T10:05:17',
            'checked_out_at' => '2030-01-07T10:45:17',
        ];
        $this->from($show)->patch(route('attendance.correct', $record), $correct)
            ->assertSessionHasErrors('reason');
        $this->from($show)->patch(route('attendance.correct', $record), array_replace($correct, [
            'checked_out_at' => '2030-01-07T10:03:00',
            'reason' => 'Wrong ordering',
        ]))->assertSessionHasErrors('checked_out_at');
        $this->patch(route('attendance.correct', $record), $correct + ['reason' => 'Verified the departure time'])
            ->assertRedirect($show);
        $this->assertSame(40, $record->fresh()->usageMinutes());

        $this->from($show)->delete(route('attendance.destroy', $record))->assertSessionHasErrors('reason');
        $this->delete(route('attendance.destroy', $record), ['reason' => 'Archived during review'])
            ->assertRedirect(route('attendance.index'));
        $this->assertSoftDeleted($record);
        $this->get(route('attendance.index', [
            'date' => '2030-01-07',
            'status' => AttendanceStatus::CheckedOut->value,
            'facility_id' => $booking->facility_id,
            'q' => $booking->booking_code,
            'archived' => '1',
        ]))->assertOk()->assertSee($booking->booking_code);
        $this->get(route('attendance.index'))->assertOk()->assertDontSee($booking->booking_code);

        $this->patch(route('attendance.restore', $record), ['reason' => 'Review confirmed the record'])
            ->assertRedirect($show);
        $this->assertNotSoftDeleted($record);
        $this->assertTrue($booking->attendanceRecord()->sole()->is($record));

        $changes = $record->changes()->orderBy('id')->get();
        $this->assertSame(['checked_in', 'checked_out', 'corrected', 'deleted', 'restored'], $changes->pluck('action')->all());
        $this->assertSame('Verified the departure time', $changes[2]->reason);
        $this->assertSame('2030-01-07T10:42:25+08:00', $changes[2]->before['checked_out_at']);
        $this->assertSame($record->fresh()->checked_out_at->toIso8601String(), $changes[2]->after['checked_out_at']);
        $this->assertNotNull($changes[3]->after['deleted_at']);
        $this->assertNull($changes[4]->after['deleted_at']);
        $this->assertTrue($changes[4]->staff->is($staff));
        $this->get($show)->assertOk()->assertSee('Verified the departure time');
    }

    public function test_processing_missed_bookings_is_idempotent_and_releases_future_time(): void
    {
        config(['services.booking.no_show_url' => null]);
        $this->at('10:14:59');
        $facility = Facility::factory()->create();
        $facility->openingSchedules()->create(['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        $missed = Booking::factory()->for($facility)->create($this->bookingTimes());
        $present = AttendanceRecord::factory()->for($this->booking())->create();
        $cancelled = $this->booking(['status' => BookingStatus::Cancelled]);
        $future = $this->booking(['starts_at' => '2030-01-07 12:00:00', 'ends_at' => '2030-01-07 13:00:00']);

        $this->actingAs(User::factory()->create());
        $timeline = route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']);
        $this->assertSame('booked', collect($this->getJson($timeline)->assertOk()->json('slots'))->keyBy('start')['10:30']['status']);
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->at('10:15:00');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();

        $record = $missed->attendanceRecord()->sole();
        $this->assertSame(AttendanceStatus::NoShow, $record->status);
        $this->assertSame(BookingStatus::NoShow, $missed->fresh()->status);
        $this->assertTrue($record->missed_at->equalTo($missed->fresh()->no_show_at));
        $this->assertSame('available', collect($this->getJson($timeline)->assertOk()->json('slots'))->keyBy('start')['10:30']['status']);

        $this->at('10:20');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->assertTrue($missed->attendanceRecord()->sole()->is($record));
        $this->assertTrue($record->missed_at->equalTo($record->fresh()->missed_at));
        $this->assertSame(BookingStatus::Confirmed, $present->booking->fresh()->status);
        $this->assertNull($cancelled->attendanceRecord);
        $this->assertNull($future->attendanceRecord);
    }

    public function test_archived_check_in_becomes_a_missed_booking_and_retains_its_history(): void
    {
        config(['services.booking.no_show_url' => null]);
        $this->at('10:05');
        $facility = Facility::factory()->create();
        $facility->openingSchedules()->create(['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        $booking = Booking::factory()->for($facility)->create($this->bookingTimes());
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff);
        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))->assertRedirect();
        $original = $booking->attendanceRecord()->sole();
        $archiveReason = 'Check-in entered for the wrong booking';
        $this->delete(route('attendance.destroy', $original), ['reason' => $archiveReason])
            ->assertRedirect(route('attendance.index'));

        $this->at('10:14:59');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->at('10:15');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
        $missed = $booking->attendanceRecord()->sole();
        $this->assertSame(AttendanceStatus::NoShow, $missed->status);
        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
        $this->assertSoftDeleted($original);
        $this->assertSame($archiveReason, $original->changes()->where('action', 'deleted')->sole()->reason);
        $timeline = route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']);
        $this->actingAs(User::factory()->create());
        $this->assertSame('available', collect($this->getJson($timeline)->assertOk()->json('slots'))->keyBy('start')['10:30']['status']);
        $rebooked = $this->post(route('bookings.store'), [
            'facility_id' => $facility->id,
            'date' => '2030-01-07',
            'start_time' => '10:30',
            'end_time' => '11:00',
        ]);
        $replacement = $facility->bookings()->where('id', '!=', $booking->id)->sole();
        $rebooked->assertRedirect(route('bookings.show', $replacement));
        $this->assertSame(BookingStatus::Confirmed, $replacement->status);

        $this->actingAs($staff);
        $this->get(route('attendance.show', $original))->assertOk()
            ->assertSee($archiveReason)
            ->assertSee('its remaining time was released')
            ->assertDontSee('Restore record');
        $this->patch(route('attendance.restore', $original), ['reason' => 'Attempted to restore superseded check-in'])
            ->assertSessionHasErrors('attendance');
        $this->assertTrue($booking->attendanceRecord()->sole()->is($missed));
        $this->assertSoftDeleted($original);

        $this->delete(route('attendance.destroy', $missed), ['reason' => 'Archive missed attendance'])
            ->assertRedirect(route('attendance.index'));
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->assertNull($booking->attendanceRecord()->first());
        $this->assertSame(2, $booking->attendanceRecords()->onlyTrashed()->count());
        $this->patch(route('attendance.restore', $missed), ['reason' => 'Restore valid missed record'])
            ->assertRedirect(route('attendance.show', $missed));
        $this->assertTrue($booking->attendanceRecord()->sole()->is($missed));
        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
    }

    public function test_a_short_booking_becomes_no_show_when_the_booking_ends(): void
    {
        config(['services.booking.no_show_url' => null]);
        $this->at('10:04:59');
        $booking = $this->booking(['ends_at' => '2030-01-07 10:05:00']);
        $booking->policy()->update(['check_in_grace_minutes' => 15]);

        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->at('10:05:00');
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]));
        $this->from(route('attendance.index'))
            ->post(route('attendance.check-in'), $this->checkInDetails($booking))
            ->assertSessionHasErrors('reference');

        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
        $this->assertSame(AttendanceStatus::NoShow, $booking->attendanceRecord()->sole()->status);
    }

    public function test_demo_attendance_mode_keeps_check_in_open_until_the_booking_ends(): void
    {
        config(['app.demo_mode' => true, 'services.booking.no_show_url' => null]);
        $late = $this->booking();
        $absent = $this->booking();
        $staff = User::factory()->create(['is_facility_staff' => true, 'name' => 'Desk Officer']);
        $this->actingAs($staff);
        $outsidePeriod = 'Check-in must be between the start of the booking and the end of the check-in period.';

        $this->at('10:20');
        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Start demo attendance mode')->assertDontSeeText('Demo attendance mode is on');
        $this->post(route('attendance.check-in'), $this->checkInDetails($late))
            ->assertSessionHasErrors(['reference' => $outsidePeriod]);

        $this->post(route('attendance.demo-mode.start'))->assertRedirect(route('attendance.index'))
            ->assertSessionHas('status', 'Demo attendance mode is on. Staff can check bookings in at any time until they end.');
        $this->post(route('attendance.demo-mode.start'))->assertRedirect(route('attendance.index'));
        $this->assertTrue(AttendanceDemoSession::query()->sole()->startedBy->is($staff));
        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Demo attendance mode is on')
            ->assertSeeText('Turned on by Desk Officer on 7 Jan 2030, 10:20 (MYT).')
            ->assertSeeText('End demo attendance mode')->assertDontSeeText('Start demo attendance mode');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $response = $this->post(route('attendance.check-in'), $this->checkInDetails($late));
        $record = $late->attendanceRecord()->sole();
        $response->assertRedirect(route('attendance.show', $record));
        $this->assertSame('10:20:00', $record->checked_in_at->format('H:i:s'));

        $this->at('10:59:59');
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $absent->fresh()->status);

        $this->at('11:00');
        $this->post(route('attendance.check-in'), $this->checkInDetails($absent))
            ->assertSessionHasErrors(['reference' => $outsidePeriod]);
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
        $this->assertSame(BookingStatus::NoShow, $absent->fresh()->status);
        $this->assertSame(AttendanceStatus::NoShow, $absent->attendanceRecord()->sole()->status);
    }

    public function test_ending_demo_attendance_mode_brings_back_the_check_in_grace_period(): void
    {
        config(['app.demo_mode' => true, 'services.booking.no_show_url' => null]);
        $booking = $this->booking();
        $ender = User::factory()->create(['is_facility_staff' => true]);

        $this->at('10:20');
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]))
            ->post(route('attendance.demo-mode.start'))->assertRedirect(route('attendance.index'));
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 0.')->assertSuccessful();

        $this->at('10:30');
        $this->actingAs($ender)->delete(route('attendance.demo-mode.end'))->assertRedirect(route('attendance.index'))
            ->assertSessionHas('status', 'Demo attendance mode is off. The normal check-in grace period applies again.');
        $session = AttendanceDemoSession::query()->sole();
        $this->assertTrue($session->endedBy->is($ender));
        $this->assertSame('10:30:00', $session->ended_at->format('H:i:s'));
        $this->get(route('attendance.index'))->assertOk()
            ->assertSeeText('Start demo attendance mode')->assertDontSeeText('Demo attendance mode is on');

        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))
            ->assertSessionHasErrors(['reference' => 'Check-in must be between the start of the booking and the end of the check-in period.']);
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
    }

    public function test_demo_attendance_mode_is_only_for_staff_while_demo_mode_is_on(): void
    {
        config(['services.booking.no_show_url' => null]);
        $booking = $this->booking();
        $this->at('10:20');

        config(['app.demo_mode' => true]);
        $this->actingAs($booking->user)->get(route('attendance.index'))->assertOk()
            ->assertDontSeeText('Demo attendance mode')->assertDontSeeText('demo attendance mode');
        $this->post(route('attendance.demo-mode.start'))->assertForbidden();
        $this->delete(route('attendance.demo-mode.end'))->assertForbidden();

        config(['app.demo_mode' => false]);
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]))->get(route('attendance.index'))->assertOk()
            ->assertDontSeeText('Demo attendance mode')->assertDontSeeText('demo attendance mode');
        $this->post(route('attendance.demo-mode.start'))->assertNotFound();
        $this->delete(route('attendance.demo-mode.end'))->assertNotFound();
        $this->assertSame(0, AttendanceDemoSession::query()->count());

        AttendanceDemoSession::factory()->create();
        $this->post(route('attendance.check-in'), $this->checkInDetails($booking))
            ->assertSessionHasErrors(['reference' => 'Check-in must be between the start of the booking and the end of the check-in period.']);
        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
    }

    public function test_reports_api_is_protected_and_returns_only_matching_active_records(): void
    {
        config(['services.attendance.reports_token' => 'test-reports-token']);
        $this->at('11:00');
        $facility = Facility::factory()->create();
        $visible = AttendanceRecord::factory()->checkedOut()
            ->for(Booking::factory()->for($facility)->create($this->bookingTimes() + ['booking_code' => '004816']))
            ->create(['checked_in_at' => '2030-01-07 10:04:00', 'checked_out_at' => '2030-01-07 10:42:00']);
        $archived = AttendanceRecord::factory()
            ->for(Booking::factory()->for($facility)->create($this->bookingTimes()))
            ->create();
        $archived->delete();
        AttendanceRecord::factory()->for($this->booking())->create();
        AttendanceRecord::factory()->for(Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-06 10:00:00',
            'ends_at' => '2030-01-06 11:00:00',
        ]))->create();

        $route = ['from' => '2030-01-07', 'to' => '2030-01-07', 'facilityId' => $facility->id];
        $url = route('api.attendance.records', $route + ['requestId' => 'attendance-report']);
        $this->getXml($url)->assertUnauthorized();
        $this->withToken('incorrect-token')->getXml($url)->assertUnauthorized();
        $this->withToken($this->serviceToken('services.attendance.reports_token', 'api.attendance.records'))->getXml(route('api.attendance.records', $route))->assertUnprocessable();
        $this->getXml($url)->assertOk()
            ->assertXmlPath('status', 'S')
            ->assertXmlPath('requestId', 'attendance-report')
            ->assertXmlHas('timestamp')
            ->assertXmlCount(1, 'data.records')
            ->assertXmlPath('data.total', 1)
            ->assertXmlPath('data.hasMore', false)
            ->assertXmlPath('data.records.0.bookingId', $visible->booking->id)
            ->assertXmlPath('data.records.0.bookingReference', '004816')
            ->assertXmlPath('data.records.0.status', 'checked_out')
            ->assertXmlPath('data.records.0.missedAt', null)
            ->assertXmlPath('data.records.0.durationMinutes', 38)
            ->assertXmlMissing('data.records.0.email')
            ->assertDontSee($archived->booking->booking_code);
    }

    public function test_automated_processing_calls_configured_booking_service_with_authenticated_request(): void
    {
        $this->at('10:20');
        $booking = $this->booking();
        $endpoint = 'https://booking.example.test/api/v1/bookings/no-show';
        config(['services.booking.no_show_url' => $endpoint, 'services.booking.attendance_token' => 'test-booking-token']);
        Http::preventStrayRequests();
        Http::fake([$endpoint => fn (ClientRequest $request) => self::xmlResponse([
            'status' => 'S',
            'timestamp' => '2030-01-07T02:20:00+00:00',
            'requestId' => self::sentXml($request)['requestId'],
            'data' => [
                'bookingId' => $booking->id,
                'status' => 'no_show',
                'noShowAt' => '2030-01-07T10:20:00+08:00',
                'processed' => true,
            ],
        ])]);

        $this->artisan('attendance:process-missed')->expectsOutput('Missed bookings recorded: 1.')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === $endpoint
            && self::sentServiceToken($request, 'test-booking-token', 'api.bookings.no-show')
            && $request->hasHeader('Content-Type', 'application/xml')
            && self::sentXml($request)['bookingId'] === $booking->id
            && Str::isUuid(self::sentXml($request)['requestId']));
    }

    public function test_check_out_completes_the_booking_and_releases_the_remaining_time(): void
    {
        $this->at('10:05');
        $facility = Facility::factory()->create();
        $facility->openingSchedules()->create(['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '18:00']);
        $booking = Booking::factory()->for($facility)->create($this->bookingTimes());
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $member = User::factory()->create();
        $timeline = route('bookings.timeline', ['facility_id' => $facility->id, 'date' => '2030-01-07']);
        $slotAt1030 = fn (): string => collect($this->actingAs($member)->getJson($timeline)->assertOk()->json('slots'))
            ->keyBy('start')['10:30']['status'];

        $this->actingAs($staff)->post(route('attendance.check-in'), $this->checkInDetails($booking))->assertRedirect();
        $record = $booking->attendanceRecord()->sole();
        $this->assertSame('booked', $slotAt1030());

        $this->at('10:20');
        $this->actingAs($staff)->patch(route('attendance.check-out', $record))->assertRedirect();
        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertTrue($booking->completed_at->equalTo(CarbonImmutable::parse('2030-01-07 10:20', 'Asia/Kuala_Lumpur')));
        $this->assertSame('available', $slotAt1030());

        $show = route('attendance.show', $record);
        $this->actingAs($staff)->from($show)->patch(route('attendance.correct', $record), [
            'checked_in_at' => '2030-01-07T10:05:00', 'checked_out_at' => '', 'reason' => 'Still in the hall',
        ])->assertSessionHasErrors('checked_out_at');
        $this->patch(route('attendance.correct', $record), [
            'checked_in_at' => '2030-01-07T10:05:00', 'checked_out_at' => '2030-01-07T10:18:00', 'reason' => 'Left earlier',
        ])->assertRedirect($show);
        $this->assertSame(13, $record->fresh()->usageMinutes());
        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
        $this->assertSame(['checked_in', 'checked_out', 'corrected'], $record->changes()->orderBy('id')->pluck('action')->all());
    }

    public function test_check_out_succeeds_while_the_booking_service_is_down_and_completion_is_retried(): void
    {
        Exceptions::fake();
        $this->at('10:05');
        $booking = $this->booking();
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff)->post(route('attendance.check-in'), $this->checkInDetails($booking))->assertRedirect();
        $record = $booking->attendanceRecord()->sole();

        $endpoint = 'https://booking.example.test/api/v1/bookings/completed';
        config(['services.booking.completed_url' => $endpoint, 'services.booking.attendance_token' => 'test-booking-token']);
        Http::preventStrayRequests();
        $serviceIsUp = false;
        Http::fake([$endpoint => function (ClientRequest $request) use (&$serviceIsUp, $booking) {
            return $serviceIsUp
                ? self::xmlResponse([
                    'status' => 'S',
                    'timestamp' => '2030-01-07T02:30:00+00:00',
                    'requestId' => self::sentXml($request)['requestId'],
                    'data' => ['bookingId' => $booking->id, 'status' => 'completed', 'completedAt' => '2030-01-07T10:30:00+08:00', 'processed' => true],
                ])
                : self::xmlResponse(['status' => 'E', 'timestamp' => '2030-01-07T02:20:00+00:00', 'message' => 'Unavailable'], 503);
        }]);

        $this->at('10:20');
        $this->patch(route('attendance.check-out', $record))->assertRedirect(route('attendance.show', $record));
        $this->assertSame(AttendanceStatus::CheckedOut, $record->fresh()->status);
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The Booking completion service returned an unsuccessful response.');
        $this->artisan('attendance:sync-checked-out')->expectsOutput('Bookings to retry: 1.')->assertFailed();

        $serviceIsUp = true;
        $this->at('10:30');
        $this->artisan('attendance:sync-checked-out')->expectsOutput('Checked-out bookings completed: 1.')->assertSuccessful();
        Http::assertSentCount(3);
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === $endpoint
            && self::sentServiceToken($request, 'test-booking-token', 'api.bookings.completed')
            && self::sentXml($request)['bookingId'] === $booking->id
            && Str::isUuid(self::sentXml($request)['requestId']));
    }

    public function test_a_member_still_checked_in_is_checked_out_when_the_booking_ends(): void
    {
        $this->at('10:05');
        $booking = $this->booking();
        $staff = User::factory()->create(['is_facility_staff' => true]);
        $this->actingAs($staff)->post(route('attendance.check-in'), $this->checkInDetails($booking))->assertRedirect();
        $record = $booking->attendanceRecord()->sole();

        $this->at('10:59:59');
        $this->artisan('attendance:check-out-ended')->expectsOutput('Bookings checked out automatically: 0.')->assertSuccessful();
        $this->assertSame(AttendanceStatus::CheckedIn, $record->fresh()->status);

        $this->at('11:00:30');
        $this->artisan('attendance:check-out-ended')->expectsOutput('Bookings checked out automatically: 1.')->assertSuccessful();
        $record->refresh();
        $this->assertSame(AttendanceStatus::CheckedOut, $record->status);
        $this->assertSame('2030-01-07T11:00:00+08:00', $record->checked_out_at->toIso8601String());
        $this->assertNull($record->checked_out_by_id);
        $this->assertSame(55, $record->usageMinutes());
        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);

        $change = $record->changes()->latest('id')->first();
        $this->assertSame('checked_out', $change->action);
        $this->assertNull($change->staff_id);
        $this->assertSame('Checked out automatically when the booking ended.', $change->reason);
        $this->get(route('attendance.show', $record))->assertOk()
            ->assertSee('Recorded automatically when the booking ended')
            ->assertSeeInOrder(['Check-out recorded', 'System', 'Checked out automatically when the booking ended.']);

        $this->artisan('attendance:check-out-ended')->expectsOutput('Bookings checked out automatically: 0.')->assertSuccessful();
        $this->assertSame(2, $record->changes()->count());
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-07 '.$time, 'Asia/Kuala_Lumpur'));
    }

    /** @return array{starts_at: string, ends_at: string} */
    private function bookingTimes(): array
    {
        return ['starts_at' => '2030-01-07 10:00:00', 'ends_at' => '2030-01-07 11:00:00'];
    }

    /** @param array<string, mixed> $attributes */
    private function booking(array $attributes = [], ?User $member = null): Booking
    {
        return Booking::factory()->for($member ?? User::factory())->create($attributes + $this->bookingTimes());
    }

    /** @return array{reference: string} */
    private function checkInDetails(Booking $booking): array
    {
        return ['reference' => $booking->booking_code];
    }
}
