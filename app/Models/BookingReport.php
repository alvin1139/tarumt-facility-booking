<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Models;

use App\Enums\BookingStatus;
use Database\Factories\BookingReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'starts_on', 'ends_on', 'facility_id', 'booking_status'])]
class BookingReport extends Model
{
    /** @use HasFactory<BookingReportFactory> */
    use HasFactory;

    /** @return array{starts_on: string, ends_on: string, booking_status: class-string<BookingStatus>, generated_at: string, results: string} */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'booking_status' => BookingStatus::class,
            'generated_at' => 'immutable_datetime',
            'results' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class)->withTrashed();
    }
}
