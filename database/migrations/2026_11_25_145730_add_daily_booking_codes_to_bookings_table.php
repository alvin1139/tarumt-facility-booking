<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CODE_COUNT = 1_000_000;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'booking_date')) {
                $table->date('booking_date')->virtualAs('date(starts_at)');
            }
            if (! Schema::hasColumn('bookings', 'booking_code')) {
                $table->char('booking_code', 6)->nullable();
            }
        });

        if (! Schema::hasIndex('bookings', 'bookings_date_code_unique', 'unique')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->unique(['booking_date', 'booking_code'], 'bookings_date_code_unique');
            });
        }

        DB::table('bookings')->select('id')->whereNull('booking_code')->chunkById(500, function (Collection $bookings) {
            foreach ($bookings as $booking) {
                $this->assignCode($booking->id);
            }
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->char('booking_code', 6)->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('bookings_date_code_unique');
            $table->dropColumn(['booking_code', 'booking_date']);
        });
    }

    private function assignCode(int $bookingId): void
    {
        $firstCode = random_int(0, self::CODE_COUNT - 1);
        for ($offset = 0; $offset < self::CODE_COUNT; $offset++) {
            $code = sprintf('%06d', ($firstCode + $offset) % self::CODE_COUNT);

            try {
                DB::table('bookings')->where('id', $bookingId)->whereNull('booking_code')->update(['booking_code' => $code]);

                return;
            } catch (UniqueConstraintViolationException) {
                // The database owns daily uniqueness, including existing soft-deleted bookings.
            }
        }

        throw new RuntimeException("All booking codes are in use for booking {$bookingId}'s date.");
    }
};
