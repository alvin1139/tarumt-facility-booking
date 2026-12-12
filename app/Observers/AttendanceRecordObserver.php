<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Observers;

use App\Models\AttendanceChange;
use App\Models\AttendanceRecord;

final class AttendanceRecordObserver
{
    public function created(AttendanceRecord $attendanceRecord): void
    {
        $this->appendChange($attendanceRecord, 'checked_in');
    }

    public function updated(AttendanceRecord $attendanceRecord): void
    {
        $this->appendChange($attendanceRecord, 'checked_out', 'corrected');
    }

    public function deleted(AttendanceRecord $attendanceRecord): void
    {
        $this->appendChange($attendanceRecord, 'deleted');
    }

    public function restored(AttendanceRecord $attendanceRecord): void
    {
        $this->appendChange($attendanceRecord, 'restored');
    }

    private function appendChange(AttendanceRecord $attendanceRecord, string ...$actions): void
    {
        $audit = $attendanceRecord->takeAudit(...$actions);
        if ($audit === null) {
            return;
        }

        $change = new AttendanceChange([
            'action' => $audit['action'],
            'reason' => $audit['reason'],
            'before' => $audit['before'],
            'after' => $attendanceRecord->snapshot(),
        ]);
        $change->staff()->associate($audit['staff']);
        $attendanceRecord->changes()->save($change);
    }
}
