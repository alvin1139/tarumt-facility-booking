<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Models;

use Database\Factories\AttendanceChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['action', 'reason', 'before', 'after'])]
class AttendanceChange extends Model
{
    /** @use HasFactory<AttendanceChangeFactory> */
    use HasFactory;

    /** @return array{before: string, after: string} */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
