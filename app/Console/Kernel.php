<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('portal:work')->everyMinute()->withoutOverlapping();
        /* spaced by time since their last run, not by clock time: a host whose cron fires once an hour at its own minute (OVH) still runs them */
        $spaced = fn (string $key, int $minutes) => fn () => \Illuminate\Support\Facades\Cache::add("schedule:{$key}", true, now()->addMinutes($minutes));
        $schedule->call(fn () => \App\Portal\Alerts::scanExpiries())->everyMinute()->when($spaced('expiries', 350));
        $schedule->call(fn () => \App\Portal\Retention::run())->everyMinute()->when($spaced('retention', 1380));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
