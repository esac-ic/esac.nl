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
        $schedule->command('remove:oldUsers')->weekly();
        $schedule->command('remove:oldApplications')->weekly();
        $schedule->command('auth:clear-resets')->weekly();
        // Dont create links, isnt run in production yet
        $schedule->command('eboekhouden:sync --apply --only-linked')->daily();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
