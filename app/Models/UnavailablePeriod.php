<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Models;

use Database\Factories\UnavailablePeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['starts_at', 'ends_at', 'reason'])]
class UnavailablePeriod extends Model
{
    /** @use HasFactory<UnavailablePeriodFactory> */
    use HasFactory;

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** @return array{starts_at: string, ends_at: string} */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}
