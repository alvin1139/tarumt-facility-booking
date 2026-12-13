<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Observers\AttendanceRecordObserver;
use App\Observers\BookingCompletionObserver;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['checked_in_at', 'checked_out_at'])]
#[ObservedBy([AttendanceRecordObserver::class, BookingCompletionObserver::class])]
class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['status' => AttendanceStatus::CheckedIn->value];

    /** @var array{staff: ?User, action: string, reason: ?string, before: ?array<string, int|string|null>}|null */
    private ?array $pendingAudit = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'checked_in_at' => 'immutable_datetime',
            'checked_out_at' => 'immutable_datetime',
            'missed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by_id');
    }

    /** @return HasMany<AttendanceChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(AttendanceChange::class);
    }

    public function usageMinutes(): ?int
    {
        if ($this->checked_in_at === null || $this->checked_out_at === null) {
            return null;
        }

        return intdiv($this->checked_out_at->getTimestamp() - $this->checked_in_at->getTimestamp(), 60);
    }

    /** @return array<string, int|string|null> */
    public function snapshot(): array
    {
        return [
            'status' => $this->status->value,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'missed_at' => $this->missed_at?->toIso8601String(),
            'checked_in_by_id' => $this->checked_in_by_id,
            'checked_out_by_id' => $this->checked_out_by_id,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }

    /** @param  User|null  $staff  The staff member who made the change, or null when the system made it. */
    public function prepareAudit(?User $staff, string $action, ?string $reason = null): void
    {
        $this->pendingAudit = [
            'staff' => $staff,
            'action' => $action,
            'reason' => $reason,
            'before' => $this->exists ? $this->snapshot() : null,
        ];
    }

    /** @return array{staff: ?User, action: string, reason: ?string, before: ?array<string, int|string|null>}|null */
    public function takeAudit(string ...$actions): ?array
    {
        if ($this->pendingAudit === null || ! in_array($this->pendingAudit['action'], $actions, true)) {
            return null;
        }

        $audit = $this->pendingAudit;
        $this->pendingAudit = null;

        return $audit;
    }
}
