<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Models;

use Database\Factories\OpeningScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['day_of_week', 'opens_at', 'closes_at'])]
class OpeningSchedule extends Model
{
    /** @use HasFactory<OpeningScheduleFactory> */
    use HasFactory;

    public const DAYS_OF_WEEK = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** @return array{day_of_week: string} */
    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }
}
