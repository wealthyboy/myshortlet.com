<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->job(new \App\Jobs\SendAbandonedBookingNotifications)->everyMinute();
        $schedule->job(new \App\Jobs\ProcessChannexAriOutbox)->everyMinute();
        $schedule->command('ota-payments:expire')->everyMinute()->withoutOverlapping();
        // Only enable after confirming the vendor's authenticated iframe and paging protocol.
        $schedule->command('power-stats:sync')->dailyAt('03:20')->withoutOverlapping()->when(function () {
            if (!config('power_stats.sync_enabled', false)) return false;
            $last = \Illuminate\Support\Facades\DB::table('power_sync_runs')->where('status', 'completed')->max('finished_at');
            return !$last || \Carbon\Carbon::parse($last)->lte(now()->subDays(14));
        });
        $schedule->command('service-charge:sync --scheduled')->dailyAt('03:40')->withoutOverlapping()->when(function () {
            if (!config('power_stats.service_charge_sync_enabled', false)) return false;
            $last = \Illuminate\Support\Facades\DB::table('service_charge_sync_runs')->where('status', 'completed')->max('finished_at');
            return !$last || \Carbon\Carbon::parse($last)->lte(now()->subDays((int) config('power_stats.sync_days', 14)));
        });
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
