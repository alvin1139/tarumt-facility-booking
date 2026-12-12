<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * completed_at: when a checked-out booking became Completed and released its remaining time.
     * cancellation_reason: why facility staff cancelled the booking (empty when the member cancelled it).
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('cancellation_reason', 255)->nullable()->after('cancelled_at');
            $table->dateTime('completed_at')->nullable()->after('no_show_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn(['cancellation_reason', 'completed_at']);
        });
    }
};
