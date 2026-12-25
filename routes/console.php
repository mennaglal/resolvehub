<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| Something has to run `php artisan schedule:run` every minute (in Docker, the
| `scheduler` service in compose.yaml does it). Laravel then decides which of these
| are due. withoutOverlapping() stops a slow run from starting twice, and
| onOneServer() makes sure that, with several servers, only one of them runs it.
| Both rely on a lock in the cache (Redis).
|
*/

Schedule::command('tickets:remind-overdue')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('tickets:close-idle')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();
