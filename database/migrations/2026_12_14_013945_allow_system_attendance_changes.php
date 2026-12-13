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
     * staff_id is empty when the system recorded the change itself,
     * for example the automatic check-out of a member who was still checked in when the booking ended.
     */
    public function up(): void
    {
        Schema::table('attendance_changes', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_changes', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_id')->nullable(false)->change();
        });
    }
};
