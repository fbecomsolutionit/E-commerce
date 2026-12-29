<?php

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. The server runs ONE cron line every minute:
|   * * * * * cd /var/www/fbecomsolutionit && php artisan schedule:run >> /dev/null 2>&1
| (see docs/DEPLOYMENT.md). Keep tasks light — the server has 1 GB RAM.
|
| Laravel starts each task as its own program (proc_open). Many shared hosts switch that off, and then
| the cron looks fine while nothing runs, so there the tasks run inside the cron's own program.
*/
$task = static fn (string $command): Event|CallbackEvent => function_exists('proc_open')
    ? Schedule::command($command)
    : Schedule::call(fn () => Artisan::call($command))->name($command);

// Keeps Laravel's speed caches fresh (first run after setup, and after .env or the code changes).
$task('fbecomsolutionit:warm')->everyMinute()->withoutOverlapping(5);
// Chatbot: rebuild the shop-knowledge snapshot (products, prices, stock, pages, owner Q&A)
// so the agent's answers stay current without manual work. No model is retrained.
$task('fbecomsolutionit:chatbot-sync')->hourly()->withoutOverlapping();
$task('fbecomsolutionit:prune')->hourly()->withoutOverlapping();
$task('fbecomsolutionit:sync-shipments')->everyThirtyMinutes()->withoutOverlapping();
$task('fbecomsolutionit:reconcile-payments')->everyTenMinutes()->withoutOverlapping();
$task('fbecomsolutionit:reconcile-refunds')->everyThirtyMinutes()->withoutOverlapping();
$task('fbecomsolutionit:due-follow-ups')->everyFiveMinutes()->withoutOverlapping();
// Promo SMS campaigns (Phase B1): send scheduled campaigns whose time has come.
$task('sms:send-due-campaigns')->everyFiveMinutes()->withoutOverlapping();
// EcomDrive (if connected): pick up any order status change the webhook missed.
$task('fbecomsolutionit:order-sync-catch-up')->hourly()->withoutOverlapping();

// In-app updates: continue a scheduled update every minute; look for new versions once a night
// (minute spread per shop so not everyone asks GitHub at once). See App\Domain\Updates\Updater.
// Also in maintenance mode: the update switches that on itself, and its last step switches it off.
$task('fbecomsolutionit:update --work')->everyMinute()->withoutOverlapping(60)->evenInMaintenanceMode();
$task('fbecomsolutionit:update --check --auto')
    ->dailyAt(sprintf('03:%02d', abs(crc32((string) config('app.key'))) % 60))->withoutOverlapping();

// Shared hosting (no always-running worker): send queued SMS, emails and tracking events from cron.
// Last on purpose: it may use most of the minute.
if (config('fbecomsolutionit.queue_via_cron')) {
    $task('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(2);
}
