<?php

namespace App\Console;

use App\Console\Commands\SendWorkItemReminders;
use App\Services\ReminderService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        SendWorkItemReminders::class,
    ];

    protected function schedule(Schedule $schedule): void
    {
        // Hapus notifikasi yang sudah dibaca > 7 hari, jalan tiap malam
        $schedule->command('notifications:prune-read --days=7')->dailyAt('01:30');

        // Bersihkan tmp attachments (orphaned files + stale records), setiap jam
        $hours = (int) (env('TMP_UPLOAD_RETENTION_HOURS', 24));
        $schedule->command("attachments:cleanup-tmp --hours={$hours}")->hourly();

        $schedule->command('reminders:send')->dailyAt('08:00')->withoutOverlapping();
        foreach (array_keys(ReminderService::TICKET_SLOTS) as $slot) {
            $schedule->command('reminders:send', ['--ticket-slot' => $slot])
                ->dailyAt($slot)->timezone(ReminderService::TICKET_TIMEZONE)->withoutOverlapping();
        }
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}
