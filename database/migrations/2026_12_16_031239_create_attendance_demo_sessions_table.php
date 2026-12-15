<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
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
        Schema::create('attendance_demo_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('started_by_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at');
            $table->foreignId('ended_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_demo_sessions');
    }
};
