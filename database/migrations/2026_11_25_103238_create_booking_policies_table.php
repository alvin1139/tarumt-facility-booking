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
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('booking_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_category_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('max_duration_minutes')->default(120);
            $table->unsignedSmallInteger('max_advance_days')->default(14);
            $table->unsignedSmallInteger('max_active_bookings')->default(3);
            $table->unsignedSmallInteger('check_in_grace_minutes')->default(15);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_policies');
    }
};
