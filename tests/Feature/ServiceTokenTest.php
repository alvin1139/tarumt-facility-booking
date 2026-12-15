<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ServiceTokenStatus;
use App\Models\Booking;
use App\Models\Facility;
use App\Services\ServiceToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTokenTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'shared-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.token_lifetime_seconds' => 300]);
        $this->freezeSecond();
    }

    public function test_a_token_carries_no_secret_and_is_accepted_only_until_its_lifetime_ends(): void
    {
        $token = ServiceToken::issue(self::SECRET, 'api.reports.show');

        $this->assertMatchesRegularExpression('/\Av1\.\d+\.[0-9a-f]{64}\z/', (string) $token);
        $this->assertStringNotContainsString(self::SECRET, (string) $token);
        $this->assertSame(ServiceTokenStatus::Valid, ServiceToken::check($token, self::SECRET, 'api.reports.show'));

        $this->travel(299)->seconds();
        $this->assertSame(ServiceTokenStatus::Valid, ServiceToken::check($token, self::SECRET, 'api.reports.show'));

        $this->travel(1)->seconds();
        $this->assertSame(ServiceTokenStatus::Expired, ServiceToken::check($token, self::SECRET, 'api.reports.show'));
    }

    public function test_the_lifetime_follows_the_configuration(): void
    {
        config(['services.token_lifetime_seconds' => 60]);
        $token = ServiceToken::issue(self::SECRET, 'api.reports.show');

        $this->travel(59)->seconds();
        $this->assertSame(ServiceTokenStatus::Valid, ServiceToken::check($token, self::SECRET, 'api.reports.show'));

        $this->travel(1)->seconds();
        $this->assertSame(ServiceTokenStatus::Expired, ServiceToken::check($token, self::SECRET, 'api.reports.show'));
    }

    public function test_a_changed_copied_or_misused_token_is_refused(): void
    {
        $token = (string) ServiceToken::issue(self::SECRET, 'api.bookings.no-show');
        [$version, $expiresAt, $signature] = explode('.', $token);
        $changedSignature = substr($signature, 0, -1).($signature[63] === '0' ? '1' : '0');

        $refused = [
            'for another web service' => [$token, self::SECRET, 'api.bookings.completed'],
            'checked with another secret' => [$token, 'another-secret', 'api.bookings.no-show'],
            'that is the secret itself' => [self::SECRET, self::SECRET, 'api.bookings.no-show'],
            'with its expiry moved later' => [$version.'.'.((int) $expiresAt + 60).'.'.$signature, self::SECRET, 'api.bookings.no-show'],
            'with a changed signature' => [$version.'.'.$expiresAt.'.'.$changedSignature, self::SECRET, 'api.bookings.no-show'],
            'of another version' => ['v2.'.$expiresAt.'.'.$signature, self::SECRET, 'api.bookings.no-show'],
            'that is missing' => [null, self::SECRET, 'api.bookings.no-show'],
            'checked without a secret' => [$token, '', 'api.bookings.no-show'],
        ];
        foreach ($refused as $case => [$candidate, $secret, $service]) {
            $this->assertSame(ServiceTokenStatus::Invalid, ServiceToken::check($candidate, $secret, $service), "A token {$case} was accepted.");
        }

        $this->assertNull(ServiceToken::issue('', 'api.bookings.no-show'));
        $this->assertNull(ServiceToken::issue(null, 'api.bookings.no-show'));
    }

    public function test_a_token_made_to_last_longer_than_the_lifetime_is_refused_but_a_small_clock_difference_is_allowed(): void
    {
        config(['services.token_lifetime_seconds' => 86400]);
        $longLived = ServiceToken::issue(self::SECRET, 'api.reports.show');
        config(['services.token_lifetime_seconds' => 300]);
        $this->assertSame(ServiceTokenStatus::Invalid, ServiceToken::check($longLived, self::SECRET, 'api.reports.show'));

        // The calling module's clock may run up to 30 seconds ahead of the providing module's clock.
        $token = ServiceToken::issue(self::SECRET, 'api.reports.show');
        $this->travel(-30)->seconds();
        $this->assertSame(ServiceTokenStatus::Valid, ServiceToken::check($token, self::SECRET, 'api.reports.show'));

        $this->travel(-1)->seconds();
        $this->assertSame(ServiceTokenStatus::Invalid, ServiceToken::check($token, self::SECRET, 'api.reports.show'));
    }

    public function test_web_services_that_share_a_secret_refuse_each_others_tokens(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-07 08:00', 'Asia/Kuala_Lumpur'));
        config(['services.booking.token' => self::SECRET]);
        $facility = Facility::factory()->create();
        $booking = Booking::factory()->for($facility)->create([
            'starts_at' => '2030-01-07 10:00', 'ends_at' => '2030-01-07 11:00', 'booking_code' => '222222',
        ]);
        $closure = [
            'facilityId' => $facility->id, 'startsAt' => '2030-01-07T09:00:00+08:00', 'endsAt' => '2030-01-07T12:00:00+08:00',
            'reason' => 'Burst water pipe', 'requestId' => 'scope-1',
        ];
        $bearer = fn (string $service): array => ['Authorization' => 'Bearer '.$this->serviceToken('services.booking.token', $service)];

        // A token for reading the confirmed slots cannot cancel bookings, although both web services use one secret.
        $this->postXml(route('api.bookings.closure-cancellations'), $closure, $bearer('api.bookings.confirmed-slots'))
            ->assertUnauthorized()
            ->assertXmlPath('message', 'Authentication is required.');
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->getXml(route('api.bookings.confirmed-slots', ['facilityId' => $facility->id, 'requestId' => 'scope-2']), $bearer('api.bookings.confirmed-slots'))
            ->assertOk()
            ->assertXmlPath('status', 'S');
        $this->postXml(route('api.bookings.closure-cancellations'), $closure, $bearer('api.bookings.closure-cancellations'))
            ->assertOk()
            ->assertXmlPath('data.cancelled', [['bookingId' => $booking->id, 'bookingReference' => '222222']]);
    }
}
