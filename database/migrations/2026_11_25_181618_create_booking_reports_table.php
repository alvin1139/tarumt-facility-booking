<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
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
        Schema::create('booking_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->foreignId('facility_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('booking_status', 16)->nullable();
            $table->dateTime('generated_at');
            $table->json('results');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_reports');
    }
};
