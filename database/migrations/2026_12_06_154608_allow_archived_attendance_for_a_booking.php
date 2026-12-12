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
        Schema::table('attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_records', 'active_booking_id')) {
                $table->unsignedBigInteger('active_booking_id')->nullable()
                    ->virtualAs('case when deleted_at is null then booking_id else null end');
            }
            if (! Schema::hasIndex('attendance_records', 'attendance_records_active_booking_unique', 'unique')) {
                $table->unique('active_booking_id', 'attendance_records_active_booking_unique');
            }
            if (! Schema::hasIndex('attendance_records', 'attendance_records_booking_id_index')) {
                $table->index('booking_id');
            }
            if (Schema::hasIndex('attendance_records', 'attendance_records_booking_id_unique', 'unique')) {
                $table->dropUnique('attendance_records_booking_id_unique');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            // Recreating this constraint first makes rollback fail safely if any booking has multiple records.
            if (! Schema::hasIndex('attendance_records', 'attendance_records_booking_id_unique', 'unique')) {
                $table->unique('booking_id');
            }
            if (Schema::hasIndex('attendance_records', 'attendance_records_active_booking_unique', 'unique')) {
                $table->dropUnique('attendance_records_active_booking_unique');
            }
            if (Schema::hasIndex('attendance_records', 'attendance_records_booking_id_index')) {
                $table->dropIndex('attendance_records_booking_id_index');
            }
            if (Schema::hasColumn('attendance_records', 'active_booking_id')) {
                $table->dropColumn('active_booking_id');
            }
        });
    }
};
