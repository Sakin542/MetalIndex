<?php

use App\Models\LoginHistory;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs one cron entry on the server: * * * * * php artisan schedule:run
// Transfers that are not accepted or late, and gaps in the custody
Schedule::command('metalindex:custody-watch')->everyFiveMinutes()->withoutOverlapping();

// Calibrations, authorizations and accreditation that end soon or are over
Schedule::command('metalindex:laboratory-watch')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('metalindex:lift-suspensions')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('metalindex:spatial-recover')->everyMinute()->withoutOverlapping();
Schedule::command('metalindex:end-support-visits')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [LoginHistory::class]])->daily();
