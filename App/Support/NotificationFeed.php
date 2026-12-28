<?php

namespace App\Support;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\WorkspaceAccess;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

final class NotificationFeed
{
    private const OBSOLETE_TITLES = [
        'Ticket berisi Task', 'Ticket berisi Project', 'Ticket berisi Task & Project', 'Ticket berisi Work Item',
        'Ticket contains Task', 'Ticket contains Project', 'Ticket contains Task & Project', 'Ticket contains Work Item',
    ];

    public static function query(User $user): MorphMany
    {
        $notifications = $user->notifications()->where(fn ($query) => $query
            ->whereNull('data->title')
            ->orWhereNotIn('data->title', self::OBSOLETE_TITLES));

        foreach (app(WorkspaceAccess::class)->restricted($user) as $workspace) {
            $notifications
                ->where('type', 'not like', $workspace.'.%')
                ->where(fn ($query) => $query
                    ->whereNull('data->subject_type')
                    ->orWhere('data->subject_type', '!=', $workspace))
                ->where(fn ($query) => $query
                    ->whereNull('data->url')
                    ->orWhere(fn ($url) => $url
                        ->where('data->url', 'not like', '%/'.$workspace.'/%')
                        ->where('data->url', 'not like', '%/'.$workspace.'s/%')));
        }

        return $notifications;
    }

    public static function for(User $user): array
    {
        return [
            'unread_count' => self::query($user)->unread()->count(),
            'items' => self::items(self::query($user)->limit(15)->get())->all(),
        ];
    }

    /** @param Collection<int, DatabaseNotification> $notifications */
    public static function items(Collection $notifications): Collection
    {
        $slugs = [];
        foreach (['task' => Task::class, 'project' => Project::class] as $type => $model) {
            $ids = $notifications->filter(fn ($notification) => ($notification->data['subject_type'] ?? null) === $type)
                ->map(fn ($notification) => $notification->data['subject_id'] ?? null)
                ->filter()->unique()->values();
            $slugs[$type] = $ids->isEmpty() ? collect() : $model::query()->whereKey($ids->all())->pluck('public_slug', 'id');
        }

        return $notifications->map(function (DatabaseNotification $notification) use ($slugs) {
            $data = $notification->data;
            $locale = app()->getLocale();
            $path = self::localPath($data['url'] ?? null);
            $type = match (true) {
                in_array($data['subject_type'] ?? null, ['ticket', 'task', 'project', 'account'], true) => $data['subject_type'],
                preg_match('~^/(?:en|id)/(?:dashboard/)?tickets?(?:/|$)~', $path ?? '') === 1 => 'ticket',
                preg_match('~^/(?:en|id)/(?:dashboard/)?tasks?(?:/|$)~', $path ?? '') === 1 => 'task',
                preg_match('~^/(?:en|id)/(?:dashboard/)?projects?(?:/|$)~', $path ?? '') === 1 => 'project',
                default => 'activity',
            };
            $id = $data['subject_id'] ?? null;
            $label = __("notifications.categories.{$type}");
            $event = $data['event'] ?? null;
            $status = $data['status'] ?? null;
            $from = $data['previous_status'] ?? null;
            $eventKey = $event === 'status_changed' && $status
                ? "notifications.status_events.{$status}"
                : "notifications.events.{$event}";
            $statusDetail = match (true) {
                $from !== null && $status !== null => __('notifications.status_transition', [
                    'from' => WorkflowStatus::label($from),
                    'to' => WorkflowStatus::label($status),
                ]),
                $event === 'created' && $status !== null => __('notifications.initial_status', ['status' => WorkflowStatus::label($status)]),
                $status !== null => __('notifications.status', ['status' => WorkflowStatus::label($status)]),
                default => null,
            };
            $created = $notification->created_at?->locale($locale);
            $slug = ($slugs[$type] ?? null)?->get($id);
            $showReport = $id && isset($slugs[$type]) && ! $slug;
            if ($path && $type !== 'activity') {
                $path = preg_replace('~^/(?:en|id)(?=/|$)~', '/'.$locale, $path);
            }

            return [
                'id' => $notification->id,
                'icon' => match ($type) {
                    'ticket' => 'confirmation_number',
                    'task' => 'checklist',
                    'project' => 'work_outline',
                    'account' => 'lock',
                    default => $data['icon'] ?? 'notifications',
                },
                'category' => $type,
                'category_label' => $label,
                'event' => $event,
                'title' => in_array($type, ['ticket', 'task', 'project'], true) && trans()->has($eventKey)
                    ? __($eventKey, ['type' => $label])
                    : NotificationText::display($data['title'] ?? 'Activity'),
                'message' => $from !== null ? ($data['message'] ?? null) : NotificationText::display($data['message'] ?? null),
                'reference' => $data['subject_reference'] ?? null,
                'actor' => $notification->type === 'ticket.follow-up' ? null : ($data['by'] ?? ($from !== null ? __('notifications.system') : null)),
                'status_detail' => $statusDetail,
                'open_label' => __('notifications.open.'.($showReport ? $type.'_report' : $type)),
                'url' => match (true) {
                    $showReport => route($type.'s.report', ['locale' => $locale], false),
                    $notification->type === 'ticket.mention' && $id => route('tickets.report', ['locale' => $locale, 'collaboration' => $id], false),
                    $type === 'ticket' && $id => route('tickets.show', ['locale' => $locale, 'ticket' => $id], false),
                    $type === 'task' && $slug => route('tasks.show', ['locale' => $locale, 'taskSlug' => $slug], false),
                    $type === 'project' && $slug => route('projects.show', ['locale' => $locale, 'project' => $slug], false),
                    default => $path,
                },
                'is_unread' => $notification->read_at === null,
                'read_at' => $notification->read_at?->toDateTimeString(),
                'created_at' => $created?->toIso8601String(),
                'date_label' => $created?->translatedFormat('d M Y, H:i'),
                'time_ago' => $created?->diffForHumans(),
            ];
        });
    }

    private static function localPath(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        foreach ([url('/'), rtrim((string) config('app.url'), '/')] as $origin) {
            if ($origin && str_starts_with($url, $origin.'/')) {
                $url = substr($url, strlen($origin));
                break;
            }
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')
            || str_contains($url, '\\') || preg_match('/[[:cntrl:]]/', $url)) {
            return null;
        }

        return $url;
    }
}
