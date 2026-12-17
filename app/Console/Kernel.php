<?php

namespace App\Console;

use App\Models\Notification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('daily-records:process')->everyMinute()->withoutOverlapping(10);
        $schedule->command('presence:sweep')->everyMinute()->withoutOverlapping(5);
        $schedule->command('presence:prune-history')->daily()->withoutOverlapping(60);

        $schedule->command('app-security:refresh-attestation-status')->everySixHours()->withoutOverlapping();
        $schedule->command('app-security:cleanup')->dailyAt('02:20')->withoutOverlapping();

        $schedule->command('community:optimize-videos')->everyMinute()->withoutOverlapping(35)->runInBackground();

        $schedule->call(function () {
            Notification::query()
                ->whereNotNull('notification_publish_date')
                ->whereDate('created_at', '<=', now()->subDays(90))
                ->delete();
        })->daily();

        $schedule->command('command:create-fiscal-year')
            ->dailyAt('05:00');

        $schedule->command('command:update-transferred-user')
            ->dailyAt('05:15');
        $schedule->command('command:update-promoted-user')
            ->dailyAt('05:30');

        $schedule->command('command:disable-user')
            ->dailyAt('06:15');

        $schedule->command('command:disable-terminated-user')
            ->dailyAt('06:20');

        $schedule->command('command:holiday-notification')
            ->dailyAt('07:00');

        $schedule->command('command:birthday-notification')
            ->dailyAt('07:05')
            ->withoutOverlapping();

        $schedule->command('command:award-notification')
            ->dailyAt('07:10');

        $schedule->command('command:update-project-status')
            ->dailyAt('07:40');

        // HR database backup to Telegram
        // Daily at 02:00, 09:00, 14:00, 17:00, 21:00
        $schedule->command('backup:database-telegram')
            ->cron('0 3,10,15,22 * * *')
            ->withoutOverlapping();

        // Daily digest of the previous 24h of errors + a server health summary.
        $schedule->command('errors:telegram-digest')
            ->dailyAt('08:00')
            ->withoutOverlapping();

        // Daily morning attendance summary digest at 09:30 AM
        $schedule->command('telegram:attendance-summary')
            ->dailyAt('09:30')
            ->withoutOverlapping();

        // Server health watchdog: silent while healthy, alerts when not.
        // Alerts are throttled to once per hour inside the command.
        $schedule->command('errors:telegram-digest --health-only')
            ->everyFifteenMinutes()
            ->withoutOverlapping();

        // Dynamic Telegram scheduled reports (timing per row in telegram_report_schedules).
        // Lock expires after 10 min so a crashed run cannot block reports for the default 24h.
        $schedule->command('telegram:run-scheduled-reports')
            ->everyMinute()
            ->withoutOverlapping(10);

        // Daily contract expiration & HR appointment reminders at 08:30 AM
        $schedule->command('contract-renewals:send-reminders')
            ->dailyAt('08:30')
            ->withoutOverlapping();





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
