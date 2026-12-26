<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. The server runs ONE cron line every minute:
|   * * * * * cd /var/www/ecom && php artisan schedule:run >> /dev/null 2>&1
| (see docs/DEPLOYMENT.md). Keep tasks light — the server has 1 GB RAM.
*/

Schedule::command('ecom:prune')->hourly()->withoutOverlapping();
Schedule::command('ecom:sync-shipments')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('ecom:reconcile-payments')->everyTenMinutes()->withoutOverlapping();
Schedule::command('ecom:resource-sample')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('ecom:ask-for-reviews')->hourly()->between('9:00', '21:00')->withoutOverlapping();
Schedule::command('ecom:send-waiting')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('ecom:due-follow-ups')->everyFiveMinutes()->withoutOverlapping();
// EcomDrive (if connected): pick up any order status change the webhook missed.
Schedule::command('ecom:order-sync-catch-up')->hourly()->withoutOverlapping();

// In-app updates: continue a scheduled update every minute; look for new versions once a night
// (minute spread per shop so not everyone asks GitHub at once). See App\Domain\Updates\Updater.
Schedule::command('ecom:update --work')->everyMinute()->withoutOverlapping(60);
// Shared hosting (no always-running worker): send queued SMS, emails and tracking events from cron.
if (config('ecom.queue_via_cron')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(2);
}
Schedule::command('ecom:update --check --auto')
    ->dailyAt(sprintf('03:%02d', crc32((string) config('app.key')) % 60))->withoutOverlapping();
