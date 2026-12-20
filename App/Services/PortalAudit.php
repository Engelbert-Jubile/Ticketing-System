<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\SettingsAuditLog;
use App\Models\User;
use App\Support\UserUnitOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PortalAudit
{
    public const GROUPS = [
        'tickets' => 'Tickets', 'tasks' => 'Tasks', 'projects' => 'Projects',
        'units' => 'Unit / Plant', 'workflows' => 'Workflows', 'users' => 'Users',
        'account' => 'Account', 'authentication' => 'Authentication', 'reports' => 'Reports',
        'attachments' => 'Attachments', 'knowledge' => 'Guides & Templates',
        'notifications' => 'Notifications', 'portal' => 'Workspace Portal', 'roles' => 'Roles & Permissions',
        'general' => 'General Settings', 'security' => 'Security', 'defaults' => 'Work Item Defaults',
        'settings' => 'Settings', 'impersonation' => 'Impersonation', 'system' => 'Data & System',
        'audit' => 'Audit Log', 'dashboards' => 'Dashboards',
    ];

    public static function identify(Request $request): void
    {
        if (! $request->attributes->has('portal_audit_id')) {
            $request->attributes->set('portal_audit_id', (string) Str::uuid());
        }
    }

    public function enrich(SettingsAuditLog $log): void
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        if (! $this->available()) {
            return;
        }

        $effective = $request?->attributes->get('portal_audit_actor') ?? $request?->user();
        $impersonator = $request?->attributes->get('portal_audit_impersonator')
            ?? ($request?->hasSession() ? $request->session()->get('impersonator_id') : null);
        $actor = $log->user_id === $effective?->id ? $effective : ($log->user_id ? User::find($log->user_id) : null);
        $log->request_id ??= $request?->attributes->get('portal_audit_id');
        $log->source ??= $request ? 'application' : 'system';
        $log->context = array_filter(array_merge([
            'actor_id' => $log->user_id,
            'actor_name' => $actor?->name,
            'actor_email' => $actor?->email,
            'actor_unit' => $actor?->unit,
            'actor_plant' => UserUnitOptions::isPlant($actor?->unit) ? $actor->unit : null,
            'actor_roles' => $actor?->getRoleNames()->values()->all(),
            'actor_scope' => $actor ? (\App\Support\RoleHelpers::userIsSuperAdmin($actor) ? 'superadmin' : 'member') : 'system',
            'effective_user_id' => $impersonator ? $effective?->id : null,
            'effective_user_email' => $impersonator ? $effective?->email : null,
            'impersonator_id' => $impersonator,
            'route' => $request?->route()?->getName(),
            'method' => $request?->route() ? $request->method() : null,
            'path' => $request?->route()?->uri(),
        ], $log->context ?? []), fn ($value) => $value !== null && $value !== []);
    }

    public function available(): bool
    {
        if (app()->bound('portal.audit.schema')) {
            return true;
        }
        if (Schema::hasColumn('audit_logs', 'context')) {
            app()->instance('portal.audit.schema', true);

            return true;
        }

        return false;
    }

    public function request(Request $request, int $status, int $duration, array $context = []): void
    {
        $actor = $request->attributes->get('portal_audit_actor') ?? $request->user();
        $route = $request->route();
        $name = $route?->getName() ?? $route?->getActionName() ?? 'unmatched';
        $isPoll = $request->header('X-Background-Poll') === '1'
            && $status < 400
            && $request->routeIs('notifications.index', 'tickets.collaboration', 'settings.audit');
        if ($isPoll || (! $actor && $status < 400 && ! $request->routeIs('login*', 'register*', 'password.*') && ! $request->is('livewire/update'))) {
            return;
        }
        if ($request->routeIs('branding.logo', 'inertia.health', 'up')) {
            return;
        }

        $parameters = [];
        foreach ($route?->parameters() ?? [] as $key => $value) {
            if (! in_array($key, ['locale', 'path'], true) && ! $this->secret($key)) {
                $parameters[$key] = $value instanceof Model ? $value->getRouteKey() : $value;
            }
        }
        $query = $this->clean(Arr::except($request->query(), ['_token', 'signature']));
        $fields = array_values(array_filter(array_keys($request->request->all() + $request->allFiles()), fn ($key) => ! $this->secret($key)));
        $errors = $request->session()->get('errors');
        $changes = $errors instanceof \Illuminate\Support\ViewErrorBag && $errors !== $request->attributes->get('portal_audit_previous_errors')
            ? $errors->getBag('default')->keys() : [];
        if ($status >= 300 && $status < 500 && $changes !== []) {
            $context['validation_fields'] = array_values(array_filter($changes, fn ($key) => ! $this->secret($key)));
            $context['outcome'] = 'validation_failed';
        }

        $this->record($request, [
            'action' => $status >= 500 ? 'request.error' : ($status >= 400 ? 'request.rejected' : ($request->isMethodSafe() ? 'page.view' : 'request.action')),
            'group' => $this->group(($route?->uri() ?? '').' '.$name),
            'key' => $name,
            'source' => 'http',
            'http_status' => $status,
            'context' => $context + ['duration_ms' => $duration, 'parameters' => $parameters, 'query' => $query, 'submitted_fields' => $fields, 'locale' => app()->getLocale()],
        ], $actor);
    }

    public function model(string $event, Model $model): void
    {
        if ($model instanceof SettingsAuditLog || $model instanceof AppSetting) {
            return;
        }

        $original = $model->getRawOriginal();
        $attributes = $model->getAttributes();
        if ($event === 'updated') {
            $attributes = Arr::except($model->getChanges(), [$model->getUpdatedAtColumn()]);
            $original = Arr::only($original, array_keys($attributes));
            if ($attributes === []) {
                return;
            }
            if (array_key_exists('deleted_at', $attributes) && $attributes['deleted_at'] === null) {
                $event = 'restored';
            }
        }
        $hidden = array_fill_keys($model->getHidden(), '[redacted]');
        $original = $this->clean(array_replace($original, array_intersect_key($hidden, $original)), preserveKeys: true);
        $attributes = $this->clean(array_replace($attributes, array_intersect_key($hidden, $attributes)), preserveKeys: true);
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $subjectType = $model->getAttribute('attachable_type') ?? $model->getAttribute('subject_type');
        $group = $this->group($model->getTable().' '.$subjectType);
        $this->record($request, [
            'action' => 'record.'.$event,
            'group' => $group,
            'key' => class_basename($model).' #'.($model->getKey() ?? $model->getAttribute('ticket_id').'/'.$model->getAttribute('user_id')),
            'old_value' => $event === 'created' ? null : $this->encode($original),
            'new_value' => $event === 'deleted' ? ($model->exists ? $this->encode(Arr::only($model->getAttributes(), ['deleted_at'])) : null) : $this->encode($attributes),
            'source' => 'model',
            'context' => [
                'table' => $model->getTable(), 'record_id' => $model->getKey(), 'subject_type' => $subjectType,
                'subject_id' => $model->getAttribute('attachable_id') ?? $model->getAttribute('subject_id') ?? $model->getAttribute('ticket_id') ?? $model->getAttribute('project_id') ?? $model->getAttribute('task_id'),
                'reference' => $model->getAttribute('ticket_no') ?? $model->getAttribute('task_no') ?? $model->getAttribute('project_no'),
                'unit' => $model->getAttribute('unit'), 'plant' => $model->getAttribute('plant'),
                'changed_fields' => $event === 'updated' ? array_keys($attributes) : [],
            ],
        ]);
        if ($model instanceof User && $event === 'updated') {
            $location = Arr::only($attributes, ['unit', 'plant']);
            if ($location !== []) {
                $this->change($request, 'units', 'User #'.$model->getKey(), Arr::only($original, array_keys($location)), $location, ['subject_id' => $model->getKey()]);
            }
        }
    }

    public function change(?Request $request, string $group, string $key, ?array $before, ?array $after, array $context = []): void
    {
        if ($before === $after) {
            return;
        }
        $this->record($request, [
            'action' => $before === null ? 'record.created' : ($after === null ? 'record.deleted' : 'record.updated'),
            'group' => $group, 'key' => $key, 'source' => 'model', 'context' => $context,
            'old_value' => $before === null ? null : $this->encode($this->clean($before, preserveKeys: true)),
            'new_value' => $after === null ? null : $this->encode($this->clean($after, preserveKeys: true)),
        ]);
    }

    public function record(?Request $request, array $attributes, ?User $actor = null): void
    {
        try {
            if (! $this->available()) {
                return;
            }

            $actor ??= $request?->attributes->get('portal_audit_actor') ?? $request?->user();
            $attributes['key'] = mb_substr($attributes['key'] ?? '', 0, 120);
            SettingsAuditLog::create($attributes + [
                'user_id' => $actor?->id,
                'ip_address' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 2048) ?: null,
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function group(string $name): string
    {
        return match (true) {
            (bool) preg_match('/settings[\/.]audit/i', $name) => 'audit',
            (bool) preg_match('/settings[\/.](?:export|health|system)/i', $name) => 'system',
            (bool) preg_match('/settings[\/.](?:roles|rbac)|permissions|^roles\b/i', $name) => 'roles',
            (bool) preg_match('/impersonat/i', $name) => 'impersonation',
            (bool) preg_match('/settings[\/.](general|security|notifications|defaults)\b/i', $name, $module) => strtolower($module[1]),
            (bool) preg_match('/settings/i', $name) => 'settings',
            (bool) preg_match('/unit[\/_-]|plant|^units\b/i', $name) => 'units',
            (bool) preg_match('/workflow/i', $name) => 'workflows',
            (bool) preg_match('/(?:\.|\s)dashboard$/i', $name) => 'dashboards',
            (bool) preg_match('/ticket/i', $name) => 'tickets',
            (bool) preg_match('/task/i', $name) => 'tasks',
            (bool) preg_match('/project/i', $name) => 'projects',
            (bool) preg_match('/login|logout|register|verification|password|livewire/i', $name) => 'authentication',
            (bool) preg_match('/account|profile/i', $name) => 'account',
            (bool) preg_match('/users/i', $name) => 'users',
            (bool) preg_match('/report|sla/i', $name) => 'reports',
            (bool) preg_match('/attachment/i', $name) => 'attachments',
            (bool) preg_match('/knowledge|guides/i', $name) => 'knowledge',
            (bool) preg_match('/notification/i', $name) => 'notifications',
            default => 'portal',
        };
    }

    private function clean(array $input, bool $preserveKeys = false): array
    {
        $output = [];
        foreach ($input as $key => $value) {
            if ($this->secret((string) $key)) {
                if ($preserveKeys) {
                    $output[$key] = '[redacted]';
                }
                continue;
            }
            $output[$key] = is_array($value) ? $this->clean($value, $preserveKeys) : $value;
        }

        return $output;
    }

    private function secret(string $key): bool
    {
        return (bool) preg_match('/password|passwd|secret|token|signature|credential|authorization|cookie|recovery_code|(^|[_.-])otp($|[_.-])/i', $key);
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
