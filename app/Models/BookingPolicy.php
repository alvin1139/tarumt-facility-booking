<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Models;

use Database\Factories\BookingPolicyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'facility_category_id',
    'max_duration_minutes',
    'max_advance_days',
    'max_active_bookings',
    'check_in_grace_minutes',
])]
class BookingPolicy extends Model
{
    /** @use HasFactory<BookingPolicyFactory> */
    use HasFactory;

    public const DEFAULT_RULES = [
        'max_duration_minutes' => 120,
        'max_advance_days' => 14,
        'max_active_bookings' => 3,
        'check_in_grace_minutes' => 15,
    ];

    protected $attributes = self::DEFAULT_RULES;

    /** @return array{max_duration_minutes: string, max_advance_days: string, max_active_bookings: string, check_in_grace_minutes: string} */
    protected function casts(): array
    {
        return [
            'max_duration_minutes' => 'integer',
            'max_advance_days' => 'integer',
            'max_active_bookings' => 'integer',
            'check_in_grace_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<FacilityCategory, $this> */
    public function facilityCategory(): BelongsTo
    {
        return $this->belongsTo(FacilityCategory::class);
    }
}
