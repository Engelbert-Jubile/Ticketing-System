<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectPic;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\WorkItemNotification;
use App\Support\WorkflowStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

class WorkItemNotifier
{
    private string $tz;

    public function __construct()
    {
        $this->tz = config('app.timezone') ?: 'UTC';
    }

    public function notifyTicketCreated(Ticket $ticket, ?User $actor = null): void
    {
        $ticket->loadMissing('assignedUsers:id,first_name,last_name,username,email', 'requester:id,first_name,last_name,username,email', 'agent:id,first_name,last_name,username,email');

        $recipients = $this->collectTicketRecipients($ticket, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildTicketPayload($ticket, 'created', $actor);
        $this->dispatch($recipients, 'created', $payload, $actor);
    }

    public function notifyTicketReminder(Ticket $ticket, Collection $recipients, ?User $actor = null): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildTicketPayload($ticket, 'reminder', $actor);
        $this->dispatch($recipients, 'reminder', $payload, $actor);
    }

    public function notifyStatusChanged(Ticket|Task|Project $item, string $previousStatus, ?User $actor = null, bool $sendCancellationMail = true): void
    {
        $previousStatus = WorkflowStatus::normalize($previousStatus);
        $status = WorkflowStatus::normalize($item->status);
        if ($previousStatus === $status) {
            return;
        }

        try {
            $recipients = match (true) {
                $item instanceof Ticket => $this->collectTicketRecipients($item, $actor),
                $item instanceof Task => $this->collectTaskRecipients($item, [], $actor),
                default => $this->collectProjectRecipients($item, $actor),
            };
            if ($recipients->isEmpty()) {
                return;
            }

            $event = $status === WorkflowStatus::CANCELLED ? 'cancelled' : 'status_changed';
            $sendMail = $event === 'cancelled' && $sendCancellationMail;
            $payload = $sendMail ? match (true) {
                $item instanceof Ticket => $this->buildTicketPayload($item, $event, $actor),
                $item instanceof Task => $this->buildTaskPayload($item, $event, $actor),
                default => $this->buildProjectPayload($item, $event, $actor),
            } : [
                ...$this->workItemContext($item),
                'db_title' => 'Status updated',
            ];

            $this->dispatch($recipients, $event, [
                ...$payload,
                'db_message' => $item->title,
                'status' => $status,
                'previous_status' => $previousStatus,
            ], $actor, $sendMail);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function notifyTicketAssigned(Ticket $ticket, array $userIds, ?User $actor = null): void
    {
        if (empty($userIds)) {
            return;
        }

        $users = User::whereIn('id', array_unique($userIds))->get();
        if ($users->isEmpty()) {
            return;
        }

        $ticket->loadMissing('requester:id,first_name,last_name,username,email');
        $payload = $this->buildTicketPayload($ticket, 'assigned', $actor);
        $this->dispatch($users, 'assigned', $payload, $actor);
    }

    public function notifyTicketDeadlineChanged(Ticket $ticket, string $reason, User $actor): void
    {
        $requester = User::find($ticket->requester_id ?: $ticket->created_by);
        if (! $requester || (int) $requester->id === (int) $actor->id) {
            return;
        }

        $this->dispatch(collect([$requester]), 'deadline_changed', [
            ...$this->workItemContext($ticket),
            'icon' => 'schedule',
            'db_title' => __('Deadline tiket diubah'),
            'db_message' => __(':title · :deadline · :reason', [
                'title' => $ticket->title,
                'deadline' => $this->formatDateTime($ticket->deadline()),
                'reason' => $reason,
            ]),
        ], $actor, false);
    }

    public function notifyTaskCreated(Task $task, array $assigneeIds = [], ?User $actor = null, bool $sendMail = true): void
    {
        $task->loadMissing(
            'requester:id,first_name,last_name,username,email',
        );

        $recipients = $this->collectTaskRecipients($task, $assigneeIds, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildTaskPayload($task, 'created', $actor);
        $this->dispatch($recipients, 'created', $payload, $actor, $sendMail);
    }

    public function notifyTaskAssigned(Task $task, array $userIds, ?User $actor = null): void
    {
        if (empty($userIds)) {
            return;
        }

        $users = User::whereIn('id', array_unique($userIds))->get();
        if ($users->isEmpty()) {
            return;
        }

        $task->loadMissing(
        );
        $payload = $this->buildTaskPayload($task, 'assigned', $actor);
        $this->dispatch($users, 'assigned', $payload, $actor);
    }

    public function notifyTaskReminder(Task $task, Collection $recipients, ?User $actor = null): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildTaskPayload($task, 'reminder', $actor);
        $this->dispatch($recipients, 'reminder', $payload, $actor);
    }

    public function notifyProjectCreated(Project $project, ?User $actor = null, bool $sendMail = true): void
    {
        $project->loadMissing(
            'pics.user:id,first_name,last_name,username,email',
            'requester:id,first_name,last_name,username,email'
        );

        $recipients = $this->collectProjectRecipients($project, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildProjectPayload($project, 'created', $actor);
        $this->dispatch($recipients, 'created', $payload, $actor, $sendMail);
    }

    public function notifyProjectReminder(Project $project, Collection $recipients, ?User $actor = null): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->buildProjectPayload($project, 'reminder', $actor);
        $this->dispatch($recipients, 'reminder', $payload, $actor);
    }

    public function notifyPasswordChanged(User $user, ?User $actor = null): void
    {
        $payload = $this->buildAccountPayload($user, 'password_changed', $actor);
        $this->dispatch(collect([$user]), 'password_changed', $payload, $actor);
    }

    public function ticketRecipients(Ticket $ticket): Collection
    {
        return $this->collectTicketRecipients($ticket);
    }

    public function taskRecipients(Task $task): Collection
    {
        return $this->collectTaskRecipients($task);
    }

    public function projectRecipients(Project $project): Collection
    {
        return $this->collectProjectRecipients($project);
    }

    /**
     * Dispatch notification to recipients.
     *
     * @param  Collection<int,User>  $recipients
     * @param  array<string,mixed>  $payload
     */
    private function dispatch(Collection $recipients, string $event, array $payload, ?User $actor = null, bool $sendMail = true): void
    {
        $type = $payload['subject_type'] ?? null;
        $ruleEvent = $event === 'cancelled' ? 'status_changed' : $event;
        if (in_array($type, ['ticket', 'task', 'project'], true)
            && ! app(SettingsService::class)->get('notifications', 'notify_'.$type.'_'.$ruleEvent, true)) {
            return;
        }
        $actorName = $actor?->display_name ?? $actor?->name ?? null;
        $actorUnit = $actor?->unit ? trim((string) $actor->unit) : null;
        $deferMail = $sendMail && app()->bound('request') && request()->route() !== null;

        foreach ($recipients->unique('id') as $user) {
            $allowMail = $sendMail && $this->shouldSendMail($user);
            $data = $payload;
            $data['actor'] = $actorName;
            $data['actor_unit'] = $actorUnit;

            try {
                $notification = new WorkItemNotification($event, $data, $allowMail);
                if (! $allowMail || ! $deferMail) {
                    $user->notifyNow($notification);
                    continue;
                }

                $user->notifyNow($notification, ['database']);
                defer(static function () use ($user, $notification): void {
                    try {
                        $user->notifyNow($notification, ['mail']);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }, always: true);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function shouldSendMail(User $user): bool
    {
        $email = strtolower((string) $user->email);
        if ($email === '') {
            return false;
        }

        $rawDomains = config('services.workitems.mail_domains', '*');
        $domains = is_array($rawDomains)
            ? $rawDomains
            : preg_split('/[\s,;|]+/', (string) $rawDomains, -1, PREG_SPLIT_NO_EMPTY);

        $domains = collect($domains)
            ->map(fn($value) => ltrim(strtolower(trim((string) $value))))
            ->filter()
            ->values();

        if ($domains->isEmpty() || $domains->contains('*')) {
            return true;
        }

        foreach ($domains as $domain) {
            $domain = ltrim($domain, '@');
            if ($domain === '') {
                continue;
            }

            if (Str::endsWith($email, '@' . $domain)) {
                return true;
            }
        }

        return false;
    }

    private function collectTicketRecipients(Ticket $ticket, ?User $actor = null): Collection
    {
        $ids = [];

        foreach ($ticket->assignedUsers ?? [] as $user) {
            $ids[] = $user->id;
        }

        if ($ticket->assigned_id) {
            $ids[] = (int) $ticket->assigned_id;
        }

        if ($ticket->requester) {
            $ids[] = $ticket->requester->id;
        }

        if ($ticket->agent) {
            $ids[] = $ticket->agent->id;
        }

        if ($actor && $actor->id) {
            $ids[] = (int) $actor->id;
        }

        return User::whereIn('id', array_unique($ids))->get();
    }

    private function collectTaskRecipients(Task $task, array $assigneeIds = [], ?User $actor = null): Collection
    {
        $ids = [];

        if ($task->assignee_id) {
            $ids[] = (int) $task->assignee_id;
        }

        $fromJson = $this->decodeJsonIds($task->assigned_to ?? null);
        $ids = array_merge($ids, $fromJson, $assigneeIds);

        if ($task->created_by) {
            $ids[] = (int) $task->created_by;
        }

        $rawRequesterId = $task->getAttribute('requester_id');
        if ($rawRequesterId) {
            $ids[] = (int) $rawRequesterId;
        }

        if ($task->requester) {
            $ids[] = $task->requester->id;
        }


        if ($actor && $actor->id) {
            $ids[] = (int) $actor->id;
        }

        return User::whereIn('id', array_unique($ids))->get();
    }

    private function collectProjectRecipients(Project $project, ?User $actor = null): Collection
    {
        $ids = array_filter([$project->agent_id, $project->assigned_id]);

        foreach ($project->pics as $pic) {
            if ($pic instanceof ProjectPic && $pic->user_id) {
                $ids[] = (int) $pic->user_id;
            }
        }

        if ($project->created_by) {
            $ids[] = (int) $project->created_by;
        }

        $rawRequesterId = $project->getAttribute('requester_id');
        if ($rawRequesterId) {
            $ids[] = (int) $rawRequesterId;
        }

        if ($project->requester) {
            $ids[] = (int) $project->requester->id;
        }


        if ($actor && $actor->id) {
            $ids[] = (int) $actor->id;
        }

        return User::whereIn('id', array_unique($ids))->get();
    }

    /**
     * @return array<int>
     */
    private function decodeJsonIds(?string $value): array
    {
        if (! $value) {
            return [];
        }

        $decoded = json_decode($value, true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), fn($v) => $v > 0)));
    }

    private function workItemContext(Ticket|Task|Project $item): array
    {
        $locale = app()->getLocale();
        [$type, $parameter, $key] = match (true) {
            $item instanceof Ticket => ['ticket', 'ticket', $item->id],
            $item instanceof Task => ['task', 'taskSlug', $item->public_slug ?? 'task-tsk'.base_convert((string) $item->id, 10, 36)],
            default => ['project', 'project', $item->public_slug],
        };
        $route = $type.($key ? 's.show' : 's.report');
        $parameters = $key ? [$parameter => $key] : [];

        return [
            'type_label' => ucfirst($type),
            'title' => $item->title,
            'url' => route($route, ['locale' => $locale] + $parameters),
            'mail_route' => $route,
            'mail_route_parameters' => $parameters,
            'subject_type' => $type,
            'subject_id' => $item->id,
            'subject_reference' => $item->getAttribute($type.'_no'),
            'status' => WorkflowStatus::normalize($item->status),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildTicketPayload(Ticket $ticket, string $event, ?User $actor = null): array
    {
        $details = [
            'title' => $ticket->title,
            'number' => $ticket->ticket_no ?? '—',
            'status' => $ticket->status,
            'priority' => $ticket->priority ?? 'normal',
            'deadline' => $ticket->deadline(),
        ];

        if ($ticket->requester) {
            $details['requester'] = $ticket->requester->display_name;
        }
        if ($ticket->agent) {
            $details['agent'] = $ticket->agent->display_name;
        }
        $ticketPics = $ticket->assignedUsers
            ? $ticket->assignedUsers
                ->map(fn($user) => $user->display_name)
                ->filter()
                ->unique()
                ->values()
                ->all()
            : [];
        if (! empty($ticketPics)) {
            $details['assignees'] = implode(', ', $ticketPics);
        } else {
            $details['assignees'] = '-';
        }

        $dbTitle = match ($event) {
            'assigned' => 'Ticket Assigned',
            'reminder' => 'Ticket Reminder',
            'cancelled' => 'Ticket Cancelled',
            default => 'Ticket Baru',
        };

        $dbMessage = match ($event) {
            'assigned' => 'Anda ditugaskan pada ticket: ' . $ticket->title,
            'reminder' => 'Pengingat ticket: ' . $ticket->title,
            'cancelled' => 'Ticket "' . $ticket->title . '" dibatalkan.',
            default => 'Ticket "' . $ticket->title . '" telah dibuat.',
        };

        return [
            ...$this->workItemContext($ticket),
            'icon' => $event === 'assigned' ? 'assignment_ind' : 'confirmation_number',
            'db_title' => $dbTitle,
            'db_message' => $dbMessage,
            'mail_fields' => $details,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildTaskPayload(Task $task, string $event, ?User $actor = null): array
    {
        $details = [
            'title' => $task->title,
            'number' => $task->task_no ?? '-',
            'status' => $task->status,
            'priority' => $task->priority ?? 'normal',
            'deadline' => $task->due_at,
        ];

        if ($task->requester) {
            $details['requester'] = $task->requester->display_name;
        }
        if ($task->assignee) {
            $details['agent'] = $task->assignee->display_name;
        }
        $picNames = collect();

        $assignedIds = $this->decodeJsonIds($task->assigned_to ?? null);
        if (! empty($assignedIds)) {
            $assignedUsers = User::whereIn('id', $assignedIds)->get()->keyBy('id');
            foreach ($assignedIds as $id) {
                $user = $assignedUsers->get($id);
                if ($user) {
                    $picNames->push($user->display_name ?? $user->email);
                }
            }
        }


        if ($picNames->isEmpty() && $task->assignee) {
            $picNames->push($task->assignee->display_name ?? $task->assignee->email);
        }

        $picList = $picNames
            ->filter()
            ->map(fn($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $details['assignees'] = ! empty($picList) ? implode(', ', $picList) : '-';

        $dbTitle = match ($event) {
            'assigned' => 'Task Assigned',
            'reminder' => 'Task Reminder',
            'cancelled' => 'Task Cancelled',
            default => 'Task Baru',
        };

        $dbMessage = match ($event) {
            'assigned' => 'Anda ditugaskan pada task: ' . $task->title,
            'reminder' => 'Pengingat task: ' . $task->title,
            'cancelled' => 'Task "' . $task->title . '" dibatalkan.',
            default => 'Task "' . $task->title . '" telah dibuat.',
        };

        return [
            ...$this->workItemContext($task),
            'icon' => $event === 'assigned' ? 'assignment' : 'checklist',
            'db_title' => $dbTitle,
            'db_message' => $dbMessage,
            'mail_fields' => $details,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildProjectPayload(Project $project, string $event, ?User $actor = null): array
    {
        $details = [
            'title' => $project->title,
            'number' => $project->project_no ?? '—',
            'status' => $project->status,
            'start' => $project->start_date,
            'end' => $project->end_date,
        ];

        $projectPics = collect($project->pics ?? []);
        $agentName = $projectPics
            ->first(fn($pic) => strtolower((string) ($pic->role_type ?? '')) === 'agent')
            ?->user?->display_name;
        $picNames = $projectPics
            ->map(fn($pic) => $pic->user?->display_name)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $details['agent'] = $agentName ?: '-';
        if (! empty($picNames)) {
            $details['assignees'] = implode(', ', $picNames);
        } else {
            $details['assignees'] = '-';
        }

        $dbTitle = match ($event) {
            'assigned' => 'Project Assigned',
            'reminder' => 'Project Reminder',
            'cancelled' => 'Project Cancelled',
            default => 'Project Baru',
        };

        $dbMessage = match ($event) {
            'assigned' => 'Anda ditetapkan pada project: ' . $project->title,
            'reminder' => 'Pengingat project: ' . $project->title,
            'cancelled' => 'Project "' . $project->title . '" dibatalkan.',
            default => 'Project "' . $project->title . '" telah dibuat.',
        };

        return [
            ...$this->workItemContext($project),
            'icon' => $event === 'assigned' ? 'work' : 'work_outline',
            'db_title' => $dbTitle,
            'db_message' => $dbMessage,
            'mail_fields' => $details,
        ];
    }

    private function buildAccountPayload(User $user, string $event, ?User $actor = null): array
    {
        $display = $user->display_name
            ?? trim(implode(' ', array_filter([$user->first_name ?? null, $user->last_name ?? null])))
            ?: $user->username
            ?: $user->email
            ?: ('User #' . $user->id);

        $details = [
            'username' => $user->username ?? $user->email ?? $display,
            'changed_at' => now($this->tz),
        ];

        return [
            'type_label' => 'Akun',
            'title' => 'Perubahan Password',
            'url' => route('account.change-password', ['locale' => $user->preferredLocale()]),
            'mail_route' => 'account.change-password',
            'icon' => 'lock',
            'db_title' => 'Password Diperbarui',
            'db_message' => 'Password akun Anda telah diperbarui.',
            'subject_type' => 'account',
            'subject_id' => $user->id,
            'mail_fields' => $details,
        ];
    }

    private function mergeRecipients(Collection ...$groups): Collection
    {
        $merged = collect();

        foreach ($groups as $group) {
            if (! $group instanceof Collection) {
                continue;
            }

            $merged = $merged->merge($group);
        }

        return $merged->unique('id')->values();
    }

    private function formatDateTime($value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            if ($value instanceof Carbon) {
                return $value->copy()->timezone($this->tz)->format('d M Y H:i');
            }

            return Carbon::parse($value)->timezone($this->tz)->format('d M Y H:i');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

}
