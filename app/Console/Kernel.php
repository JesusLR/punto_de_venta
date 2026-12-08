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
        $schedule->command('facebook:reels')->everyMinute()->withoutOverlapping(10)->runInBackground();
        $schedule->command('facebook:videos')->everyMinute()->withoutOverlapping(15)->runInBackground();
        $schedule->command('facebook:dispatch')->everyMinute()->timezone('America/Mexico_City')->withoutOverlapping(5);
        $schedule->command('facebook:monitor')->dailyAt('08:00')->timezone('America/Mexico_City')->withoutOverlapping(5);
        $schedule->command('facebook:monitor --weekly')->weeklyOn(1, '08:05')->timezone('America/Mexico_City')->withoutOverlapping(5);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
