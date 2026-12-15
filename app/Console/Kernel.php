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
        // $schedule->command('inspire')->hourly();
        $schedule->command('backup:discord-db')->weeklyOn(1, '08:00'); // Every Monday at 08:00
        // Calendar reminders: due rows are picked up within a minute of their time.
        $schedule->command('calendar:send-reminders')->everyMinute()->withoutOverlapping();
        $schedule->call(function () {
            if (\Illuminate\Support\Facades\Schema::hasTable('sp2dk_imports')) {
                \App\Models\Sp2dkImport::where('expires_at', '<=', now())->eachById(fn ($draft) => $draft->discard());
            }
        })->name('sp2dk-cleanup')->hourly()->withoutOverlapping();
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
