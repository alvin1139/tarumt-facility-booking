<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Enums;

enum AttendanceStatus: string
{
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::CheckedIn => 'Checked in',
            self::CheckedOut => 'Checked out',
            self::NoShow => 'No-show',
        };
    }
}
