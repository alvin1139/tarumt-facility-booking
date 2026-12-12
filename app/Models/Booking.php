<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['starts_at', 'ends_at'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => BookingStatus::Confirmed->value];

    /** @return array{starts_at: string, ends_at: string, status: class-string<BookingStatus>, cancelled_at: string, no_show_at: string, completed_at: string, deleted_at: string} */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'status' => BookingStatus::class,
            'cancelled_at' => 'immutable_datetime',
            'no_show_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function checkInDeadline(): CarbonImmutable
    {
        $graceEndsAt = $this->starts_at->addMinutes($this->policy->check_in_grace_minutes);

        return $graceEndsAt->min($this->ends_at);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class)->withTrashed();
    }

    /** @return BelongsTo<BookingPolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(BookingPolicy::class, 'booking_policy_id');
    }

    /** @return HasOne<AttendanceRecord, $this> */
    public function attendanceRecord(): HasOne
    {
        return $this->hasOne(AttendanceRecord::class);
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
