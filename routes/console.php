<?php

use Illuminate\Support\Facades\Schedule;

/*
| Shared hosting has no long-running workers. Hostinger's cron runs `php artisan schedule:run`
| every minute, and this works through queued jobs for up to 50 seconds, then stops.
*/
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('model:prune')->daily();
