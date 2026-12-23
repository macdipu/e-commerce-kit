<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. The server runs ONE cron line every minute:
|   * * * * * cd /var/www/hellosquare && php artisan schedule:run >> /dev/null 2>&1
| (see docs/DEPLOYMENT.md). Keep tasks light — the server has 1 GB RAM.
*/

Schedule::command('hellosquare:prune')->hourly()->withoutOverlapping();
Schedule::command('hellosquare:sync-shipments')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('hellosquare:reconcile-payments')->everyTenMinutes()->withoutOverlapping();
Schedule::command('hellosquare:resource-sample')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('hellosquare:ask-for-reviews')->hourly()->between('9:00', '21:00')->withoutOverlapping();
Schedule::command('hellosquare:due-follow-ups')->everyFiveMinutes()->withoutOverlapping();
// EcomDrive (if connected): pick up any order status change the webhook missed.
Schedule::command('hellosquare:order-sync-catch-up')->hourly()->withoutOverlapping();

// In-app updates: continue a scheduled update every minute; look for new versions once a night
// (minute spread per shop so not everyone asks GitHub at once). See App\Domain\Updates\Updater.
Schedule::command('hellosquare:update --work')->everyMinute()->withoutOverlapping(60);
// Shared hosting (no always-running worker): send queued SMS, emails and tracking events from cron.
if (config('hellosquare.queue_via_cron')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(2);
}
Schedule::command('hellosquare:update --check --auto')
    ->dailyAt(sprintf('03:%02d', crc32((string) config('app.key')) % 60))->withoutOverlapping();
