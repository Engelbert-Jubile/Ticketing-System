<?php

use App\Models\Ticket;
use App\Services\ReminderService;
use App\Services\TicketLifecycle;
use App\Support\WorkflowStatus;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('notifications:prune-read --days=7')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('attachments:cleanup-tmp --hours='.max(1, (int) env('TMP_UPLOAD_RETENTION_HOURS', 24)))->hourly()->withoutOverlapping();
Schedule::command('reminders:send')->dailyAt('08:00')->withoutOverlapping();
foreach (array_keys(ReminderService::TICKET_SLOTS) as $slot) {
    Schedule::command('reminders:send', ['--ticket-slot' => $slot])
        ->dailyAt($slot)->timezone(ReminderService::TICKET_TIMEZONE)->withoutOverlapping();
}
Schedule::command('deadlines:notify')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tickets:close-expired')->everyMinute()->withoutOverlapping();

Artisan::command('tickets:close-expired {--ticket= : Only close an expired confirmation for this ticket number}', function (TicketLifecycle $lifecycle) {
    $ticketNo = $this->option('ticket');
    if ($this->input->hasParameterOption('--ticket') && blank($ticketNo)) {
        $this->error('Provide a ticket number with --ticket.');

        return 1;
    }

    $scope = $ticketNo === null ? null : WorkflowStatus::filterStatus(Ticket::query()->where('ticket_no', $ticketNo), WorkflowStatus::CONFIRMATION);
    $this->info('Tickets closed: '.$lifecycle->closeExpired($scope));

    return 0;
})->purpose('Complete tickets after the deadline or confirmation window');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Debug: check superadmin record & password
Artisan::command('check:superadmin {email?} {password?}', function (?string $email = null, ?string $password = null) {
    $email = $email ?: 'superadmin@gmail.com';
    $password = $password ?: 'password12345';

    $user = \App\Models\User::where('email', $email)->first();
    if (! $user) {
        $this->error("User not found: {$email}");

        return 1;
    }

    $this->line('id: '.$user->id);
    $this->line('email: '.$user->email);
    $this->line('username: '.($user->username ?? ''));
    $this->line('email_verified_at: '.($user->email_verified_at ?? 'null'));
    $roles = method_exists($user, 'getRoleNames') ? implode(',', $user->getRoleNames()->toArray()) : '-';
    $this->line('roles: '.$roles);

    $ok = \Illuminate\Support\Facades\Hash::check($password, (string) $user->password);
    $this->line('Hash::check(password) => '.($ok ? 'true' : 'false'));

    // Validate via Auth provider
    $valid = \Illuminate\Support\Facades\Auth::validate(['email' => $email, 'password' => $password]);
    $this->line('Auth::validate(credentials) => '.($valid ? 'true' : 'false'));

    return 0;
})->purpose('Debug superadmin password and roles');
