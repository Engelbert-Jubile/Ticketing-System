<?php

namespace App\Http\Middleware;

use App\Domains\Project\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\TicketLifecycle;
use App\Support\NotificationFeed;
use App\Support\RoleHelpers;
use App\Support\UnitVisibility;
use App\Support\WorkflowStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $announcement = $this->resolveAnnouncement();
        $maintenance = $this->resolveMaintenance();
        $resolvedLocale = \App\Support\UserLocale::resolve($user);

        if ($resolvedLocale && $resolvedLocale !== app()->getLocale()) {
            app()->setLocale($resolvedLocale);
        }

        if (config('app.debug')) {
            Log::info('inertia.locale.share', [
                'path' => $request->path(),
                'route' => $request->route()?->getName(),
                'app_locale' => app()->getLocale(),
                'resolved_locale' => $resolvedLocale,
                'route_locale' => $request->route('locale'),
                'session_locale' => $request->session()->get('app.locale'),
            ]);
        }

        return array_merge(parent::share($request), [
            'branding' => \App\Support\Branding::shared(),
            'status' => fn () => $request->session()->get('status'),
            'locale' => $resolvedLocale ?? app()->getLocale(),
            'portalUrl' => fn () => portalEntryUrl($resolvedLocale ?? app()->getLocale(), absolute: false),
            'globalLocale' => \App\Support\UserLocale::globalDefault(),
            'announcement' => $announcement,
            'maintenance' => $maintenance,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name ?? null,
                    'username' => $user->username ?? null,
                    'email' => $user->email ?? null,
                    'display_name' => $user->display_name ?? null,
                    'full_name' => $user->full_name ?? null,
                    'first_name' => $user->first_name ?? null,
                    'last_name' => $user->last_name ?? null,
                    'unit' => $user->unit ?? null,
                    'header_color' => $user->header_color ?? null,
                    'theme_preferences' => \App\Support\UserTheme::forUser($user),
                    'photo_url' => $user->photo_url,
                    'avatar_template' => $user->avatar_template ?? 'male',
                    'preferred_locale' => $user->preferred_locale ?? null,
                    'roles' => $this->resolveRoles($user),
                    'is_super_admin' => RoleHelpers::userIsSuperAdmin($user),
                    'can_view_workflows' => $user->can('view workflows'),
                ] : null,
            ],
            'notifications' => $user ? $this->mapNotifications($user) : [
                'unread_count' => 0,
                'items' => [],
            ],
            'sidebarMetrics' => $user ? $this->resolveSidebarMetrics($request, $user) : null,
            'requiredTicketReviews' => fn () => $user ? app(TicketLifecycle::class)->requiredReviews($user) : [],
            'ticketReviewTags' => $user ? TicketFeedback::QUICK_TAGS : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'impersonation' => [
                'active' => $request->session()->has('impersonator_id'),
                'impersonator_id' => $request->session()->get('impersonator_id'),
            ],
        ]);
    }

    private function resolveSidebarMetrics(Request $request, $user): array
    {
        $counters = [
            'ticket' => $this->countTicketsInProgress(...),
            'task' => $this->countTasksInProgress(...),
            'project' => $this->countProjectsInProgress(...),
        ];
        $workspace = match (true) {
            $request->routeIs('dashboard.unit-reports') => match ($request->query('workspace')) {
                'task' => 'task',
                'project' => 'project',
                default => 'ticket',
            },
            $request->routeIs('tickets.*', 'workflows.*', 'dashboard.sla', 'sla.*') => 'ticket',
            $request->routeIs('tasks.*') => 'task',
            $request->routeIs('projects.*') => 'project',
            default => $request->route('workspaceDashboard'),
        };
        $metrics = ['can_manage_users' => $user->can('viewAny', User::class)];

        foreach ($counters as $type => $count) {
            if ($workspace === null || $workspace === $type) {
                $metrics[$type.'s_in_progress_count'] = $count($request);
            }
        }

        return $metrics;
    }

    private function inProgressStatusScope(): array
    {
        return array_values(array_unique(array_merge(
            WorkflowStatus::equivalents(WorkflowStatus::IN_PROGRESS),
            WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION)
        )));
    }

    private function countTicketsInProgress(Request $request): int
    {
        try {
            $query = Ticket::query();
            $query = UnitVisibility::scopeTickets($query, $request->user());

            return $query
                ->whereIn('status', $this->inProgressStatusScope())
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function countTasksInProgress(Request $request): int
    {
        try {
            $query = Task::query();
            $query = UnitVisibility::scopeTasks($query, $request->user());

            return $query
                ->whereIn('status', $this->inProgressStatusScope())
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function countProjectsInProgress(Request $request): int
    {
        try {
            $query = Project::query();
            $query = UnitVisibility::scopeProjects($query, $request->user());

            return $query
                ->whereIn('status', $this->inProgressStatusScope())
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function parseDateFilter(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $value)->format('Y-m-d');
        } catch (\Throwable) {
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
        }

        return null;
    }

    private function sanitizeQuery(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function mapNotifications($user): array
    {
        try {
            return NotificationFeed::for($user);
        } catch (\Throwable $e) {
            return [
                'unread_count' => 0,
                'items' => [],
            ];
        }
    }

    private function resolveRoles($user): array
    {
        try {
            if (method_exists($user, 'getRoleNames')) {
                return $user->getRoleNames()->toArray();
            }

            if (method_exists($user, 'roles')) {
                return $user->roles->pluck('name')->all();
            }
        } catch (\Throwable $e) {
            // ignore role resolution errors
        }

        return [];
    }

    private function resolveAnnouncement(): array
    {
        $empty = [
            'enabled' => false,
            'title' => null,
            'body' => null,
            'message' => null,
            'start_at' => null,
            'end_at' => null,
            'starts_at' => null,
            'ends_at' => null,
        ];

        try {
            /** @var SettingsService $settings */
            $settings = app(SettingsService::class);
            $general = $settings->getGroup('general');

            $enabled = (bool) ($general['announcement_enabled'] ?? false);
            if (! $enabled) {
                return $empty;
            }

            $start = $general['announcement_starts_at'] ?? null;
            $end = $general['announcement_ends_at'] ?? null;
            $now = Carbon::now();

            $startsAt = $start ? Carbon::parse($start)->startOfDay() : null;
            $endsAt = $end ? Carbon::parse($end)->endOfDay() : null;

            if ($startsAt && $now->lt($startsAt)) {
                return $empty;
            }
            if ($endsAt && $now->gt($endsAt)) {
                return $empty;
            }

            $body = $general['announcement_body'] ?? null;

            return [
                'enabled' => true,
                'title' => $general['announcement_title'] ?? null,
                'body' => $body,
                'message' => $body,
                'start_at' => $start,
                'end_at' => $end,
                'starts_at' => $start,
                'ends_at' => $end,
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    private function resolveMaintenance(): array
    {
        try {
            /** @var SettingsService $settings */
            $settings = app(SettingsService::class);
            $enabled = (bool) $settings->getRaw('general', 'maintenance_enabled', false);
            $message = $settings->getRaw('general', 'maintenance_message', null);

            return [
                'enabled' => $enabled,
                'message' => $message ?: null,
            ];
        } catch (\Throwable $e) {
            return [
                'enabled' => false,
                'message' => null,
            ];
        }
    }
}


