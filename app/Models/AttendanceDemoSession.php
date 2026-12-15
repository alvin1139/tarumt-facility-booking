<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Models;

use Database\Factories\AttendanceDemoSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period of demo attendance mode, from the moment a staff member turns it on until it is turned off.
 */
#[Fillable(['started_at', 'ended_at'])]
class AttendanceDemoSession extends Model
{
    /** @use HasFactory<AttendanceDemoSessionFactory> */
    use HasFactory;

    /** @return array{started_at: string, ended_at: string} */
    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id');
    }
}
