<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:process-missed')->everyMinute()->withoutOverlapping(5);
Schedule::command('attendance:check-out-ended')->everyMinute()->withoutOverlapping(5);
Schedule::command('attendance:sync-checked-out')->everyMinute()->withoutOverlapping(5);
