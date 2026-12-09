<?php

namespace App\Console\Commands;

use App\Services\ReminderService;
use Illuminate\Console\Command;

class SendWorkItemReminders extends Command
{
    protected $signature = 'reminders:send {--ticket-slot= : Jam pengingat tiket dalam WIB}';

    protected $description = 'Kirim pengingat berkala untuk ticket, task, dan project aktif';

    public function __construct(private readonly ReminderService $reminderService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $ticketSlot = $this->option('ticket-slot');
        if ($ticketSlot !== null && ! isset(ReminderService::TICKET_SLOTS[$ticketSlot])) {
            $this->error('Jam pengingat tiket tidak valid.');

            return self::INVALID;
        }

        $this->info('Memproses pengingat work item...');

        $this->reminderService->run($ticketSlot);

        $this->info('Pengingat selesai diproses.');

        return self::SUCCESS;
    }
}
