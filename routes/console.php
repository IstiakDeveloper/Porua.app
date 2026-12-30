<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Attendance machines: user lists, waiting punches, absences
Schedule::command('attendance:maintain')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('sms:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('attendance:maintain --clean')->dailyAt('02:00');

// Auto-generate monthly fee records on the 1st of each month
Schedule::command('fees:generate-monthly')->monthlyOn(1, '00:05');

// Daily: mark overdue any pending fees whose due date has passed
Schedule::command('fees:update-overdue')->dailyAt('00:10');

// Daily: sync exam statuses (upcoming -> ongoing -> completed) from start/end dates
Schedule::command('exams:sync-statuses')->dailyAt('00:01');

// Daily: open results on the date the school set
Schedule::command('exams:publish-due')->dailyAt('00:20');

// Daily: prune expired Sanctum personal access tokens
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:00');
