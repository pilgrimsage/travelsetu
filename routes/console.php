<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Schedule
|--------------------------------------------------------------------------
| Needs one cron line on the server:
|   * * * * * cd /path/to/travelsetu && php artisan schedule:run >> /dev/null 2>&1
| Each command puts one job per agency on the queue, so a worker must run too.
*/

Schedule::command('agencies:run minutes')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('agencies:run hourly')->hourlyAt(3)->withoutOverlapping()->onOneServer();
Schedule::command('queue:prune-failed --hours=336')->daily();
Schedule::command('auth:clear-resets')->daily();
