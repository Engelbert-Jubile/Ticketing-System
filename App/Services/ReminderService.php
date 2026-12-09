<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ReminderLog;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\WorkflowStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReminderService
{
    public const TICKET_TIMEZONE = 'Asia/Jakarta';

    public const TICKET_SLOTS = [
        '07:30' => ['low', 'medium', 'high'],
        '11:30' => ['high'],
        '15:30' => ['medium', 'high'],
    ];

    public function __construct(private readonly WorkItemNotifier $notifier) {}

    public function run(?string $ticketSlot = null): void
    {
        $now = Carbon::now();

        if ($ticketSlot !== null) {
            $this->processTickets($now, $ticketSlot);

            return;
        }

        $this->processTasks($now);
        $this->processProjects($now);
    }

    private function processTickets(Carbon $now, string $slot): void
    {
        $date = $now->copy()->setTimezone(self::TICKET_TIMEZONE)->toDateString();

        Ticket::query()
            ->where(fn ($query) => WorkflowStatus::filterStatus($query, WorkflowStatus::CONFIRMATION)
                ->orWhere(fn ($revision) => WorkflowStatus::filterStatus($revision, WorkflowStatus::REVISION)))
            ->whereIn('priority', self::TICKET_SLOTS[$slot])
            ->with([
                'assignedUsers:id,first_name,last_name,username,email',
                'assignee:id,first_name,last_name,username,email',
                'requester:id,first_name,last_name,username,email',
                'agent:id,first_name,last_name,username,email',
            ])
            ->chunkById(50, function ($tickets) use ($date, $slot) {
                foreach ($tickets as $ticket) {
                    $attemptedAt = Carbon::now();
                    if ($ticket->deadline()?->lte($attemptedAt)) {
                        continue;
                    }

                    $recipients = collect([
                        $ticket->requester,
                        $ticket->assignee,
                        ...$ticket->assignedUsers,
                    ])->filter()->unique('id');

                    $eligible = $recipients->filter(fn (User $user) => ReminderLog::query()->insertOrIgnore([
                        'user_id' => $user->id,
                        'item_type' => 'ticket',
                        'item_id' => $ticket->id,
                        'event' => 'reminder',
                        'delivery_key' => "ticket:{$ticket->id}:{$user->id}:{$date}:{$slot}",
                        'sent_at' => $attemptedAt,
                        'created_at' => $attemptedAt,
                        'updated_at' => $attemptedAt,
                    ]) === 1);

                    $this->notifier->notifyTicketReminder($ticket, $eligible);
                }
            });
    }

    private function processTasks(Carbon $now): void
    {
        $statusScope = $this->reminderStatuses();

        Task::query()
            ->whereIn('status', $statusScope)
            ->with([
                'ticket.assignedUsers:id,first_name,last_name,username,email',
                'ticket.requester:id,first_name,last_name,username,email',
                'project.pics',
                'requester:id,first_name,last_name,username,email',
            ])
            ->chunkById(50, function ($tasks) use ($now) {
                foreach ($tasks as $task) {
                    if (! $this->hasActiveDeadline($task, $now)) {
                        continue;
                    }

                    $recipients = $this->notifier->taskRecipients($task);
                    $eligible = $this->filterEligibleRecipients(
                        $recipients,
                        'task',
                        $task->id,
                        $task->created_at ?? $task->updated_at ?? $now,
                        $now
                    );

                    if ($eligible->isEmpty()) {
                        continue;
                    }

                    $this->notifier->notifyTaskReminder($task, $eligible);
                    $this->logRecipients($eligible, 'task', $task->id, $now);
                }
            });
    }

    private function processProjects(Carbon $now): void
    {
        $statusScope = $this->reminderStatuses();

        Project::query()
            ->whereIn('status', $statusScope)
            ->with([
                'pics.user:id,first_name,last_name,username,email',
                'ticket.assignedUsers:id,first_name,last_name,username,email',
                'ticket.requester:id,first_name,last_name,username,email',
            ])
            ->chunkById(50, function ($projects) use ($now) {
                foreach ($projects as $project) {
                    if (! $this->hasActiveDeadline($project, $now)) {
                        continue;
                    }

                    $recipients = $this->notifier->projectRecipients($project);
                    $eligible = $this->filterEligibleRecipients(
                        $recipients,
                        'project',
                        $project->id,
                        $project->created_at ?? $project->updated_at ?? $now,
                        $now
                    );

                    if ($eligible->isEmpty()) {
                        continue;
                    }

                    $this->notifier->notifyProjectReminder($project, $eligible);
                    $this->logRecipients($eligible, 'project', $project->id, $now);
                }
            });
    }

    private function filterEligibleRecipients(Collection $users, string $type, int $itemId, Carbon $baseline, Carbon $now): Collection
    {
        if ($users->isEmpty()) {
            return collect();
        }

        $userIds = $users->pluck('id')->all();

        $logs = ReminderLog::query()
            ->where('item_type', $type)
            ->where('item_id', $itemId)
            ->whereIn('user_id', $userIds)
            ->orderByDesc('sent_at')
            ->get()
            ->groupBy('user_id');

        return $users->filter(function (User $user) use ($logs, $baseline, $now, $itemId) {
            $history = $logs->get($user->id) ?? collect();

            /** @var ReminderLog|null $last */
            $last = $history->first();

            if ($last && $last->sent_at && $last->sent_at->isSameDay($now)) {
                return false;
            }

            $weeklyCount = $history
                ->filter(fn (ReminderLog $log) => $log->sent_at && $log->sent_at->isSameWeek($now))
                ->count();

            if ($weeklyCount >= 2) {
                return false;
            }

            $anchor = $last?->sent_at ?? $baseline;
            if (! $anchor instanceof Carbon) {
                $anchor = Carbon::parse($anchor ?? $now->copy()->subDays(6));
            }

            $days = $anchor->diffInDays($now);
            $threshold = $this->randomizedThreshold($itemId, $user->id);

            return $days >= $threshold;
        })->values();
    }

    private function logRecipients(Collection $users, string $type, int $itemId, Carbon $now): void
    {
        foreach ($users as $user) {
            ReminderLog::create([
                'user_id' => $user->id,
                'item_type' => $type,
                'item_id' => $itemId,
                'event' => 'reminder',
                'sent_at' => $now,
            ]);
        }
    }

    private function reminderStatuses(): array
    {
        return array_unique(array_merge(
            WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION),
            WorkflowStatus::equivalents(WorkflowStatus::REVISION)
        ));
    }

    private function hasActiveDeadline(Task|Project $item, Carbon $now): bool
    {
        $deadline = $item instanceof Task
            ? $item->due_at ?? $item->due_date ?? $item->end_date
            : $item->end_date ?? $item->due_at ?? $item->due_date;

        if (! $deadline) {
            return true;
        }

        try {
            $deadlineDate = $deadline instanceof Carbon ? $deadline->copy() : Carbon::parse($deadline);
        } catch (\Throwable) {
            return true;
        }

        return $deadlineDate->isFuture() || $deadlineDate->isSameDay($now);
    }

    private function randomizedThreshold(int $itemId, int $userId): int
    {
        $minDays = 3;
        $maxDays = 5;

        try {
            return random_int($minDays, $maxDays);
        } catch (\Throwable) {
            $seed = abs(crc32($itemId.'-'.$userId.'-'.microtime(true)));

            return $minDays + ($seed % ($maxDays - $minDays + 1));
        }
    }
}
