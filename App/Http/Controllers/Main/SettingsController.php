<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\SettingsAuditLog;
use App\Models\User;
use App\Services\ReportExportService;
use App\Services\SettingsService;
use App\Services\SettingsMail;
use App\Services\ExcelExportService;
use App\Support\RoleHelpers;
use App\Support\WorkflowStatus;
use App\Domains\Project\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Support\Branding;
use App\Support\SecurityPolicy;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SettingsController extends Controller
{
    /**
     * Tampilkan halaman Settings berbasis Inertia.
     */
    public function index(Request $request, SettingsService $settings): Response
    {
        $general = $settings->getGroupWithMeta('general');
        $security = $settings->getGroupWithMeta('security');
        $notifications = $settings->getGroupWithMeta('notifications');
        $defaults = $settings->getGroupWithMeta('defaults');

        $logoUrl = Branding::customLogoUrl();

        $rolesPayload = [];
        $permissionsPayload = [];

        try {
            $roles = Role::query()->where('guard_name', 'web')->with('permissions')->withCount('users')->orderBy('name')->get();
            $permissions = Permission::query()->where('guard_name', 'web')->orderBy('name')->get();
            $builtInRoles = ['superadmin', 'admin', 'user'];

            $rolesPayload = $roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => RoleHelpers::displayLabel($role->name),
                'is_builtin' => in_array(RoleHelpers::canonical($role->name), $builtInRoles, true),
                'protected' => RoleHelpers::canonical($role->name) === 'superadmin',
                'users_count' => $role->users_count,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ])->values()->all();

            $permissionsPayload = $permissions->map(fn (Permission $permission) => [
                'id' => $permission->id,
                'name' => $permission->name,
                'label' => Str::of($permission->name)->replace('_', ' ')->title()->toString(),
                'module' => $this->permissionModule($permission->name),
            ])->values()->all();
        } catch (\Throwable) {
            $rolesPayload = [];
            $permissionsPayload = [];
        }

        $now = Carbon::now();
        $dateFormats = [
            ['value' => 'd/m/Y', 'label' => $now->format('d/m/Y')],
            ['value' => 'Y-m-d', 'label' => $now->format('Y-m-d')],
            ['value' => 'd M Y', 'label' => $now->format('d M Y')],
            ['value' => 'M d, Y', 'label' => $now->format('M d, Y')],
        ];

        $statusOptions = collect(WorkflowStatus::all())->map(fn (string $status) => [
            'value' => $status,
            'label' => WorkflowStatus::label($status),
        ])->values()->all();

        // This control edits the global default, independent of personal preferences.
        $general['values']['locale'] = \App\Support\UserLocale::globalDefault();

        return Inertia::render('Settings/Index', [
            'settings' => [
                'general' => $general['values'],
                'portal_access' => $settings->getGroup('portal_access'),
                'security' => $security['values'],
                'notifications' => $notifications['values'],
                'defaults' => $defaults['values'],
            ],
            'settingsMeta' => [
                'general' => $general['meta'],
                'security' => $security['meta'],
                'notifications' => $notifications['meta'],
                'defaults' => $defaults['meta'],
                'logo_url' => $logoUrl,
                'default_logo_url' => asset(Branding::LOGO),
                'portal_access_url' => route('settings.portal-access.update', ['locale' => $request->route('locale')], false),
            ],
            'options' => [
                'timezones' => \DateTimeZone::listIdentifiers(),
                'dateFormats' => $dateFormats,
                'locales' => [
                    ['value' => 'id', 'label' => __('Bahasa Indonesia')],
                    ['value' => 'en', 'label' => 'English'],
                ],
                'statusOptions' => $statusOptions,
                'priorityOptions' => [
                    ['value' => 'high', 'label' => 'High'],
                    ['value' => 'medium', 'label' => 'Medium'],
                    ['value' => 'low', 'label' => 'Low'],
                ],
                'autoAssignRoles' => $rolesPayload,
            ],
            'roleMatrix' => [
                'roles' => $rolesPayload,
                'permissions' => $permissionsPayload,
            ],
            'features' => [
                'current_ip' => $request->ip(),
                'email_verification' => (bool) config('features.email_verification', true),
                'impersonation' => (bool) config('features.impersonation', false),
                'ip_restrictions' => (bool) config('features.ip_restrictions', false),
                'maintenance_controls' => (bool) config('features.maintenance_controls', true),
                'cache_actions' => (bool) config('features.cache_actions', true),
                'rebuild_indexes' => (bool) config('features.rebuild_indexes', false),
                'system_actions_in_production' => (bool) config('features.system_actions_in_production', false),
                'environment' => config('app.env'),
            ],
        ]);
    }

    public function updateGeneral(Request $request, SettingsService $settings): RedirectResponse
    {
        $request->validate([
            'app_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
            'app_logo_clear' => ['nullable', 'boolean'],
            'announcement_starts_at' => ['nullable', 'date_format:Y-m-d'],
            'announcement_ends_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $announcement = array_replace($settings->getGroup('general'), $request->only(['announcement_starts_at', 'announcement_ends_at']));
        if ($announcement['announcement_starts_at'] && $announcement['announcement_ends_at'] && $announcement['announcement_starts_at'] > $announcement['announcement_ends_at']) {
            throw ValidationException::withMessages(['announcement_ends_at' => __('The announcement end date must be on or after its start date.')]);
        }
        $payload = $request->except(['app_logo', 'app_logo_path']);
        $disk = Storage::disk('public');
        $path = null;
        $oldLogo = Branding::storedLogo();
        if ($request->boolean('app_logo_clear')) {
            $payload['app_logo_path'] = null;
        }
        if ($file = $request->file('app_logo')) {
            $path = $file->store('settings', 'public');
            if (! $path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['app_logo' => __('Unable to save the logo.')]);
            }
            $payload['app_logo_path'] = $path;
        }

        try {
            $result = $settings->updateGroup('general', $payload, $request->user(), $request);
        } catch (\Throwable $exception) {
            if ($path) {
                $disk->delete($path);
            }
            throw $exception;
        }
        if ($oldLogo && isset($result['changes']['app_logo_path']) && $oldLogo !== $path) {
            $disk->delete($oldLogo);
        }

        if (! empty($result['changes']['maintenance_enabled']) && config('features.maintenance_controls', true)) {
            $this->applyMaintenanceMode($settings);
        }

        $supportedLocales = config('app.supported_locales', ['en', 'id']);
        $selectedLocale = $request->input('locale');
        if (is_string($selectedLocale) && in_array($selectedLocale, $supportedLocales, true)) {
            $request->session()->put('app.locale', $selectedLocale);
        }

        if (is_string($selectedLocale) && in_array($selectedLocale, $supportedLocales, true)) {
            $targetLocale = \App\Support\UserLocale::resolve($request->user());
        } elseif (is_string($request->route('locale')) && in_array($request->route('locale'), $supportedLocales, true)) {
            $targetLocale = $request->route('locale');
        } else {
            $targetLocale = $supportedLocales[0];
        }

        return redirect()->route('settings', ['locale' => $targetLocale])->with('success', 'General settings updated.');
    }

    public function updatePortalAccess(Request $request, SettingsService $settings): RedirectResponse
    {
        $settings->updateGroup('portal_access', $request->only('locked_workspaces'), $request->user(), $request);

        return redirect()->route('settings', ['locale' => $request->route('locale')])
            ->with('success', __('Portal access saved.'));
    }

    public function updateSecurity(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validate([
            'ip_allowlist' => ['sometimes', 'nullable', 'array', 'max:200'],
            'ip_blocklist' => ['sometimes', 'nullable', 'array', 'max:200'],
            'ip_allowlist.*' => ['bail', 'string', fn ($key, $value, $fail) => SecurityPolicy::validNetwork($value) ?: $fail(__('Enter an IPv4 or IPv6 address or CIDR range.'))],
            'ip_blocklist.*' => ['bail', 'string', fn ($key, $value, $fail) => SecurityPolicy::validNetwork($value) ?: $fail(__('Enter an IPv4 or IPv6 address or CIDR range.'))],
            'allowed_email_domains.*' => ['string', 'regex:/^@?(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]+$/iD'],
        ]);
        $candidate = array_replace($settings->getGroup('security'), $request->only(['enforce_ip_restrictions', 'allow_superadmin_ip_bypass']), $data);
        if (config('features.ip_restrictions') && filter_var($candidate['enforce_ip_restrictions'], FILTER_VALIDATE_BOOL)
            && ! filter_var($candidate['allow_superadmin_ip_bypass'], FILTER_VALIDATE_BOOL)
            && ! SecurityPolicy::ipMatchesPolicy($request->ip(), $candidate['ip_allowlist'] ?? [], $candidate['ip_blocklist'] ?? [])) {
            throw ValidationException::withMessages(['ip_allowlist' => __('The policy must allow your current address or enable superadmin bypass.')]);
        }
        $payload = $request->except('require_2fa');
        if (! config('features.email_verification', true)) {
            unset($payload['email_otp_enabled']);
        }
        $settings->updateGroup('security', $payload, $request->user(), $request);

        return back()->with('success', 'Security settings updated.');
    }

    public function updateNotifications(Request $request, SettingsService $settings): RedirectResponse
    {
        $request->validate([
            'smtp_host' => ['bail', 'nullable', 'string', function ($key, $value, $fail) {
                if (! filter_var($value, FILTER_VALIDATE_IP) && ! filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                    $fail(__('Enter an SMTP hostname or IP address.'));
                }
            }],
        ]);
        $settings->updateGroup('notifications', $request->all(), $request->user(), $request);

        return back()->with('success', 'Notification settings updated.');
    }

    public function updateDefaults(Request $request, SettingsService $settings): RedirectResponse
    {
        $request->validate([
            'ticket_default_status' => ['sometimes', \Illuminate\Validation\Rule::in(WorkflowStatus::all())],
            'task_default_status' => ['sometimes', \Illuminate\Validation\Rule::in(WorkflowStatus::all())],
            'project_default_status' => ['sometimes', \Illuminate\Validation\Rule::in(WorkflowStatus::all())],
            'default_priority' => ['sometimes', 'in:low,medium,high'],
            'auto_assign_role' => ['nullable', 'required_if:auto_assign_enabled,true,1', \Illuminate\Validation\Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'ticket_numbering_format' => ['bail', 'sometimes', 'string', $this->numberLengthRule(40)],
            'task_numbering_format' => ['bail', 'sometimes', 'string', $this->numberLengthRule(20)],
            'project_numbering_format' => ['bail', 'sometimes', 'string', $this->numberLengthRule(20)],
        ]);
        $settings->updateGroup('defaults', $request->all(), $request->user(), $request);

        return back()->with('success', 'Defaults updated.');
    }

    private function numberLengthRule(int $limit): \Closure
    {
        return function ($attribute, $value, $fail) use ($limit) {
            $rendered = preg_replace('/[{}]/', '', $value);
            if (mb_strlen($rendered) > $limit) {
                $fail(__('The generated reference may contain up to :limit characters.', ['limit' => $limit]));
            }
        };
    }

    public function updateRoles(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*.id' => ['required', 'integer', 'distinct', \Illuminate\Validation\Rule::exists('roles', 'id')->where('guard_name', 'web')],
            'roles.*.permissions' => ['nullable', 'array'],
            'roles.*.permissions.*' => ['string', \Illuminate\Validation\Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $incoming = collect($data['roles']);
        DB::transaction(function () use ($incoming, $request) {
            $roles = Role::query()->whereIn('id', $incoming->pluck('id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($incoming as $roleData) {
                $this->saveRolePermissions($request, $roles[$roleData['id']], $roleData['permissions'] ?? []);
            }
        });

        return back()->with('success', 'Role permissions updated.');
    }

    public function rbac(): JsonResponse
    {
        $roles = Role::query()->where('guard_name', 'web')->with('permissions')->withCount('users')->orderBy('name')->get();
        $permissions = Permission::query()->where('guard_name', 'web')->orderBy('name')->get();
        $builtInRoles = ['superadmin', 'admin', 'user'];

        return response()->json([
            'roles' => $roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => RoleHelpers::displayLabel($role->name),
                'is_builtin' => in_array(RoleHelpers::canonical($role->name), $builtInRoles, true),
                'protected' => RoleHelpers::canonical($role->name) === 'superadmin',
                'users_count' => $role->users_count,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ])->values()->all(),
            'permissions' => $permissions->map(fn (Permission $permission) => [
                'id' => $permission->id,
                'name' => $permission->name,
                'label' => Str::of($permission->name)->replace('_', ' ')->title()->toString(),
                'module' => $this->permissionModule($permission->name),
            ])->values()->all(),
        ]);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', \Illuminate\Validation\Rule::exists('permissions', 'name')->where('guard_name', $role->guard_name)],
        ]);
        $changed = DB::transaction(fn () => $this->saveRolePermissions($request, Role::query()->lockForUpdate()->findOrFail($role->id), $data['permissions'] ?? []));

        return response()->json(['message' => $changed ? 'Role permissions updated.' : 'No changes detected.']);
    }

    private function permissionModule(string $permission): string
    {
        foreach (['tickets', 'tasks', 'projects', 'workflows', 'reports', 'users', 'settings', 'notifications', 'units'] as $module) {
            if (str_contains(strtolower($permission), $module)) {
                return ucfirst($module);
            }
        }

        return 'Portal';
    }

    private function saveRolePermissions(Request $request, Role $role, array $permissions): bool
    {
        $previous = $role->permissions->pluck('name')->sort()->values()->all();
        $next = collect($permissions)->unique()->sort()->values()->all();
        if ($previous === $next) {
            return false;
        }
        abort_if(RoleHelpers::canonical($role->name) === 'superadmin', 403, __('Superadmin permissions are protected.'));

        $role->syncPermissions($next);

        SettingsAuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'roles.update',
            'group' => 'roles',
            'key' => $role->name,
            'old_value' => json_encode($previous, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'new_value' => json_encode($next, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return true;
    }

    public function testEmail(Request $request, SettingsMail $smtp): JsonResponse
    {
        $validated = $request->validate([
            'recipient' => ['nullable', 'email'],
        ]);

        $recipient = $validated['recipient'] ?? $request->user()?->email;
        if (! $recipient) {
            return response()->json(['message' => 'Recipient email is required.'], 422);
        }

        try {
            $mailer = $smtp->configure();
            if (! $mailer) {
                return response()->json(['message' => 'Save an SMTP host before sending a test email.'], 422);
            }
            $locale = (User::where('email', $recipient)->first() ?? $request->user())?->preferredLocale();
            $brand = ['app' => Branding::name()];
            Mail::mailer($mailer)->raw(__('Test email from :app Settings.', $brand, $locale), function ($message) use ($recipient, $brand, $locale) {
                $message->to($recipient)->subject(__(':app SMTP Test', $brand, $locale));
            });
        } catch (\Throwable $e) {
            return response()->json(['message' => __('SMTP delivery failed. Check the saved host, transport security, credentials, and sender.')], 502);
        }

        return response()->json(['message' => 'Test email sent successfully.']);
    }

    public function health(): JsonResponse
    {
        $checks = [];
        $deadlineRun = null;
        $queue = config('queue.default');
        $storage = config('filesystems.default');
        $disk = config("filesystems.disks.{$storage}", []);
        foreach ([
            'Database' => function () {
                DB::select('select 1');

                return ['Driver' => DB::getDriverName(), 'Server version' => DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION)];
            },
            'Cache' => function () use (&$deadlineRun) {
                $cache = \Illuminate\Support\Facades\Cache::store();
                $key = 'health:probe:'.Str::uuid();
                try {
                    if (! $cache->put($key, 'ok', 15) || $cache->get($key) !== 'ok') {
                        throw new \RuntimeException('Cache read/write probe failed.');
                    }
                    $deadlineRun = $cache->get('health:deadline-notifier:last-success');
                } finally {
                    $cache->forget($key);
                }

                return ['Driver' => config('cache.default'), 'Probe' => 'Read and write verified'];
            },
            'Storage' => function () use ($storage, $disk) {
                $driver = $disk['driver'] ?? $storage;
                if ($driver !== 'local') {
                    return ['Driver' => $driver];
                }
                $root = $disk['root'] ?? storage_path('app');
                if (! is_readable($root) || ! is_writable($root)) {
                    throw new \RuntimeException('Storage is unavailable.');
                }
                $free = @disk_free_space($root);

                return ['Driver' => $driver, 'Writable' => true, 'Free space (GiB)' => $free === false ? null : round($free / (1024 ** 3), 2)];
            },
            'Audit' => function () {
                if (! app(\App\Services\PortalAudit::class)->available()) {
                    throw new \RuntimeException('Audit schema is unavailable.');
                }

                return ['Latest event ID' => SettingsAuditLog::query()->max('id')];
            },
            'Queue' => function () use ($queue) {
                $config = config("queue.connections.{$queue}", []);
                if (($config['driver'] ?? null) !== 'database') {
                    return ['Driver' => $config['driver'] ?? $queue];
                }
                $jobs = DB::connection($config['connection'] ?? null)->table($config['table'] ?? 'jobs');
                $counts = $jobs->selectRaw('COUNT(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 END) as ready', [time()])
                    ->selectRaw('COUNT(CASE WHEN reserved_at IS NOT NULL THEN 1 END) as reserved')
                    ->selectRaw('COUNT(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 END) as delayed', [time()])->first();
                $failed = config('queue.failed');
                $failedDb = DB::connection($failed['database'] ?? null);
                $failedTable = $failed['table'] ?? 'failed_jobs';

                return [
                    'Driver' => $config['driver'], 'Ready jobs' => (int) $counts->ready,
                    'Reserved jobs' => (int) $counts->reserved, 'Delayed jobs' => (int) $counts->delayed,
                    'Failed jobs' => $failedDb->getSchemaBuilder()->hasTable($failedTable) ? $failedDb->table($failedTable)->count() : null,
                ];
            },
        ] as $key => $probe) {
            $start = hrtime(true);
            try {
                $details = $probe();
                $status = count($details) === 1 && in_array($key, ['Storage', 'Queue'], true) ? 'configured' : 'ok';
                $checks[$key] = ['status' => $status, 'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 2), 'details' => $details];
            } catch (\Throwable $exception) {
                report($exception);
                $checks[$key] = ['status' => 'error', 'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 2)];
            }
        }
        return response()->json([
            'app_name' => Branding::name(),
            'environment' => config('app.env'),
            'timezone' => config('app.timezone'),
            'framework_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'queue_connection' => config('queue.default'),
            'deadline_notifier_last_success' => $deadlineRun,
            'cache_driver' => config('cache.default'),
            'storage_driver' => config('filesystems.default'),
            'timestamp' => now()->toIsoString(),
            'checks' => $checks,
        ]);
    }

    public function clearCaches(Request $request): JsonResponse
    {
        if (! config('features.cache_actions', true)) {
            abort(404);
        }

        if (app()->environment('production')) {
            if (! config('features.system_actions_in_production', false)) {
                return response()->json(['message' => 'System actions are disabled in production.'], 403);
            }
            if (! $request->boolean('confirmed')) {
                return response()->json(['message' => 'Production confirmation required.'], 422);
            }
        }

        try {
            foreach (['cache:clear', 'config:clear', 'route:clear', 'view:clear'] as $command) {
                if (Artisan::call($command) !== 0) {
                    throw new \RuntimeException($command.' failed');
                }
            }
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Cache clearing failed. Review system logs for the failed command.'], 500);
        }

        SettingsAuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'system.cache.clear',
            'group' => 'system',
            'key' => 'cache',
            'old_value' => null,
            'new_value' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['message' => 'Caches cleared successfully.']);
    }

    public function rebuildIndexes(Request $request): JsonResponse
    {
        if (! config('features.rebuild_indexes', false)) {
            abort(404);
        }

        if (app()->environment('production')) {
            if (! config('features.system_actions_in_production', false)) {
                return response()->json(['message' => 'System actions are disabled in production.'], 403);
            }
            if (! $request->boolean('confirmed')) {
                return response()->json(['message' => 'Production confirmation required.'], 422);
            }
        }

        try {
            if (Artisan::call('optimize') !== 0) {
                throw new \RuntimeException('Optimization failed.');
            }
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Optimization failed. Review system logs for the failed command.'], 500);
        }

        SettingsAuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'system.index.rebuild',
            'group' => 'system',
            'key' => 'indexes',
            'old_value' => null,
            'new_value' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['message' => 'Application caches rebuilt successfully.']);
    }

    public function export(Request $request, ReportExportService $reports, ExcelExportService $excel)
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:tickets,tasks,projects,users,units,workflows,knowledge'],
            'format' => ['required', 'string', 'in:csv,pdf,xlsx'],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:60'],
            'role' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        $limit = $validated['limit'] ?? 1000;
        $type = $validated['type'];
        $format = $validated['format'];
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $q = $validated['q'] ?? null;
        $status = $validated['status'] ?? null;
        $role = $validated['role'] ?? null;

        [$columns, $rows, $title, $filename] = $this->buildExportPayload(
            $type,
            $q,
            $status,
            $role,
            $from,
            $to,
            $limit
        );

        if ($format === 'pdf') {
            $filters = [
                __('report_pdf.keyword') => $q ?: '—',
                __('report_pdf.status') => $status ? WorkflowStatus::label($status) : __('report_pdf.all'),
                __('Role') => $role ? __(RoleHelpers::displayLabel($role)) : __('report_pdf.all'),
                __('report_pdf.period') => $reports->periodLabel($from ? Carbon::parse($from) : null, $to ? Carbon::parse($to) : null),
            ];
            $columns = array_map(fn (array $column) => ['label' => __($column['label'])] + $column, $columns);
            $rows = $this->localizePdfExportRows($type, $rows);

            return $reports->downloadPdf(__($title), $columns, $rows, ['filters' => $filters], $filename.'.pdf');
        }
        if ($format === 'xlsx') {
            return $excel->download(array_column($columns, 'label'), $rows, $filename.'.xlsx');
        }

        $outputName = $filename.'.csv';

        return response()->streamDownload(function () use ($columns, $rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [Branding::name(), config('app.tagline')], escape: '');
            fputcsv($handle, array_column($columns, 'label'), escape: '');
            foreach ($rows as $row) {
                $safe = array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]|^[\t\r\n]/', $value) ? "'".$value : $value, $row);
                fputcsv($handle, $safe, escape: '');
            }
            fclose($handle);
        }, $outputName);
    }

    public function impersonate(Request $request, string $locale, SettingsService $settings, ?User $user = null): SymfonyResponse
    {
        if (! config('features.impersonation', false)) {
            abort(403);
        }

        abort_if($request->session()->has('impersonator_id'), 409);
        $reasonRule = $user || $request->boolean('allow_impersonation') ? 'nullable' : 'required';
        $details = $request->validate(['reason' => [$reasonRule, 'string', 'max:300']]);
        $enablePolicy = ! $settings->get('security', 'allow_impersonation', false);
        if ($enablePolicy) {
            if (! $request->boolean('allow_impersonation')) {
                abort(403);
            }
        }

        $target = $user;
        if (! $target) {
            $data = $request->validate([
                'user_id' => ['required', 'integer', 'exists:users,id'],
            ]);
            $target = User::query()->findOrFail($data['user_id']);
        }

        if (RoleHelpers::userIsSuperAdmin($target) || $target->is($request->user())) {
            throw ValidationException::withMessages(['user_id' => __('Tidak dapat impersonate superadmin lain.')]);
        }
        if ($enablePolicy) {
            $settings->updateGroup('security', ['allow_impersonation' => true], $request->user(), $request);
        }

        $expires = now()->addMinutes((int) $settings->get('security', 'impersonation_minutes', 30));
        $request->session()->put('impersonator_id', $request->user()?->id);
        $request->session()->put('impersonation_expires_at', $expires->timestamp);
        Auth::guard('web')->login($target);

        SettingsAuditLog::create([
            'user_id' => $request->session()->get('impersonator_id'),
            'action' => 'impersonation.start',
            'group' => 'impersonation',
            'key' => (string) $target->id,
            'old_value' => null,
            'new_value' => json_encode(['user_id' => $target->id, 'email' => $target->email]),
            ...($this->impersonationContext(['target_user_id' => $target->id, 'reason' => $details['reason'] ?? null, 'expires_at' => $expires->toIso8601String()])),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $request->session()->flash('success', 'Impersonation started.');

        $dashboardUrl = route('dashboard', ['locale' => $locale]);

        if ($request->expectsJson()) {
            return response()->json(['redirect' => $dashboardUrl]);
        }

        return Inertia::location($dashboardUrl);
    }

    public function stopImpersonate(Request $request): SymfonyResponse
    {
        $impersonatorId = $request->session()->pull('impersonator_id');
        if (! $impersonatorId) {
            return back()->withErrors(['impersonation' => __('Tidak ada sesi impersonasi aktif.')]);
        }

        $target = $request->user();
        $request->session()->forget('impersonation_expires_at');
        $impersonator = User::find($impersonatorId);
        if (! RoleHelpers::userIsSuperAdmin($impersonator)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login', ['locale' => $request->route('locale') ?? app()->getLocale()]);
        }
        Auth::guard('web')->login($impersonator);

        SettingsAuditLog::create([
            'user_id' => $impersonatorId,
            'action' => 'impersonation.stop',
            'group' => 'impersonation',
            'key' => (string) $impersonatorId,
            'old_value' => json_encode(['user_id' => $target?->id, 'email' => $target?->email]),
            'new_value' => null,
            ...($this->impersonationContext(['target_user_id' => $target?->id, 'reason' => $request->attributes->get('impersonation_stop_reason', 'manual')])),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $locale = $request->route('locale') ?? app()->getLocale();

        $request->session()->flash('success', 'Impersonation stopped.');

        $url = route('settings', ['locale' => $locale, 'section' => 'security']);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['redirect' => $url], 409);
        }

        return Inertia::location($url);
    }

    private function impersonationContext(array $context): array
    {
        return app(\App\Services\PortalAudit::class)->available() ? ['context' => $context] : [];
    }

    public function impersonationUsers(Request $request): JsonResponse
    {
        abort_unless(config('features.impersonation'), 404);
        $term = $request->validate(['q' => 'nullable|string|max:120'])['q'] ?? '';
        $users = User::query()->with('roles')
            ->where(fn ($query) => $query->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')->orWhere('username', 'like', '%'.$term.'%'))
            ->orderBy('first_name')->limit(30)->get()
            ->reject(fn (User $user) => RoleHelpers::userIsSuperAdmin($user))
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->display_name, 'email' => $user->email, 'unit' => $user->unit])->values();

        return response()->json(['data' => $users]);
    }

    private function applyMaintenanceMode(SettingsService $settings): void
    {
        if (! config('features.maintenance_controls', true)) {
            return;
        }

        try {
            // Keep Laravel's native maintenance mode off; enforcement is handled
            // via CheckMaintenanceMode to allow role-based bypass + allowlists.
            if (app()->isDownForMaintenance()) {
                Artisan::call('up');
            }
        } catch (\Throwable) {
        }
    }

    private function localizePdfExportRows(string $type, array $rows): array
    {
        $labels = match ($type) {
            'tickets', 'tasks' => [3],
            'users' => [2],
            'units' => [1],
            'workflows' => [2, 4],
            'knowledge' => [1, 2],
            default => [],
        };

        return array_map(function (array $row) use ($type, $labels) {
            if (in_array($type, ['tickets', 'tasks', 'projects'], true) && filled($row[2]) && $row[2] !== '-') {
                $row[2] = WorkflowStatus::label($row[2]);
            }
            foreach ($labels as $column) {
                if (filled($row[$column])) {
                    $row[$column] = __(ucfirst($row[$column]));
                }
            }

            return $row;
        }, $rows);
    }

    private function buildExportPayload(
        string $type,
        ?string $q,
        ?string $status,
        ?string $role,
        ?string $from,
        ?string $to,
        int $limit
    ): array {
        $fromDate = $from ? Carbon::parse($from)->startOfDay() : null;
        $toDate = $to ? Carbon::parse($to)->endOfDay() : null;

        if ($type === 'tickets') {
            $query = Ticket::query();
            if ($q) {
                $query->where(function ($builder) use ($q) {
                    $builder->where('title', 'like', '%'.$q.'%')
                        ->orWhere('ticket_no', 'like', '%'.$q.'%');
                });
            }
            if ($status) {
                WorkflowStatus::filterStatus($query, $status);
            }
            if ($fromDate) {
                $query->where('created_at', '>=', $fromDate);
            }
            if ($toDate) {
                $query->where('created_at', '<=', $toDate);
            }

            $rows = $query->latest()->limit($limit)->get();

            $columns = [
                ['label' => 'Ticket No'],
                ['label' => 'Title'],
                ['label' => 'Status'],
                ['label' => 'Priority'],
                ['label' => 'Created At'],
            ];

            $data = $rows->map(function (Ticket $ticket) {
                return [
                    $ticket->ticket_no ?? $ticket->id,
                    $ticket->title,
                    $ticket->status,
                    $ticket->priority,
                    optional($ticket->created_at)->format('Y-m-d H:i'),
                ];
            })->values()->all();

            return [$columns, $data, 'Tickets Export', 'tickets-export'];
        }

        if ($type === 'tasks') {
            $query = Task::query();
            if ($q) {
                $query->where(fn ($builder) => $builder->where('title', 'like', '%'.$q.'%')->orWhere('task_no', 'like', '%'.$q.'%'));
            }
            if ($status) {
                WorkflowStatus::filterStatus($query, $status);
            }
            if ($fromDate) {
                $query->where('created_at', '>=', $fromDate);
            }
            if ($toDate) {
                $query->where('created_at', '<=', $toDate);
            }

            $rows = $query->latest()->limit($limit)->get();

            $columns = [
                ['label' => 'Task No'],
                ['label' => 'Title'],
                ['label' => 'Status'],
                ['label' => 'Priority'],
                ['label' => 'Due'],
                ['label' => 'Created At'],
            ];

            $data = $rows->map(function (Task $task) {
                return [
                    $task->task_no ?? $task->id,
                    $task->title,
                    $task->status,
                    $task->priority ?? '-',
                    $task->due_at ?? $task->due_date,
                    optional($task->created_at)->format('Y-m-d H:i'),
                ];
            })->values()->all();

            return [$columns, $data, 'Tasks Export', 'tasks-export'];
        }

        if ($type === 'projects') {
            $query = Project::query();
            if ($q) {
                $query->where('title', 'like', '%'.$q.'%')
                    ->orWhere('project_no', 'like', '%'.$q.'%');
            }
            if ($status) {
                WorkflowStatus::filterStatus($query, $status);
            }
            if ($fromDate) {
                $query->where('created_at', '>=', $fromDate);
            }
            if ($toDate) {
                $query->where('created_at', '<=', $toDate);
            }

            $rows = $query->latest()->limit($limit)->get();

            $columns = [
                ['label' => 'Project No'],
                ['label' => 'Title'],
                ['label' => 'Status'],
                ['label' => 'Start Date'],
                ['label' => 'End Date'],
                ['label' => 'Updated At'],
            ];

            $data = $rows->map(function (Project $project) {
                return [
                    $project->project_no ?? $project->id,
                    $project->title,
                    $project->status ?? '-',
                    $project->start_date,
                    $project->end_date,
                    optional($project->updated_at)->format('Y-m-d H:i'),
                ];
            })->values()->all();

            return [$columns, $data, 'Projects Export', 'projects-export'];
        }

        if ($type === 'units') {
            $data = User::query()
                ->when($q, fn ($query) => $query->where('unit', 'like', '%'.$q.'%'))
                ->when($fromDate, fn ($query) => $query->where('created_at', '>=', $fromDate))
                ->when($toDate, fn ($query) => $query->where('created_at', '<=', $toDate))
                ->select('unit')->selectRaw('count(*) as members')->groupBy('unit')->orderBy('unit')->limit($limit)->get()
                ->map(fn ($row) => [$row->unit ?? '—', $row->unit ? (\App\Support\UserUnitOptions::isPlant($row->unit) ? 'Plant' : 'Unit') : '—', $row->members])->all();

            return [[['label' => 'Unit / Plant'], ['label' => 'Type'], ['label' => 'Users']], $data, 'Unit / Plant Export', 'units-export'];
        }

        if (in_array($type, ['workflows', 'knowledge'], true)) {
            $workflow = $type === 'workflows';
            $titleColumn = $workflow ? 'name' : 'title';
            $model = $workflow ? \App\Models\Workflow::class : \App\Models\KnowledgeEntry::class;
            $records = $model::query()
                ->when($q, fn ($query) => $query->where($titleColumn, 'like', '%'.$q.'%'))
                ->when($fromDate, fn ($query) => $query->where('created_at', '>=', $fromDate))
                ->when($toDate, fn ($query) => $query->where('created_at', '<=', $toDate))
                ->latest()->limit($limit)->get();
            $columns = $workflow ? ['Name', 'Code', 'Module', 'Version', 'Active', 'Description', 'Updated at']
                : ['Title', 'Kind', 'Published', 'Author ID', 'Content', 'Updated at'];
            $rows = $records->map(fn ($record) => $workflow
                ? [$record->name, $record->code, $record->entity_type, $record->version, $record->is_active ? 'Yes' : 'No', $record->description, $record->updated_at?->toIso8601String()]
                : [$record->title, $record->kind, $record->published ? 'Yes' : 'No', $record->author_id, strip_tags((string) $record->body), $record->updated_at?->toIso8601String()]);

            return [array_map(fn ($label) => ['label' => $label], $columns), $rows->all(), $workflow ? 'Workflows Export' : 'Guides & Templates Export', $type.'-export'];
        }

        $query = User::query()->with('roles');
        if ($q) {
            $query->where(function ($builder) use ($q) {
                $builder->where('first_name', 'like', '%'.$q.'%')
                    ->orWhere('last_name', 'like', '%'.$q.'%')
                    ->orWhere('email', 'like', '%'.$q.'%')
                    ->orWhere('username', 'like', '%'.$q.'%');
            });
        }
        if ($role) {
            $query->whereHas('roles', fn ($builder) => $builder->where('name', $role));
        }
        if ($fromDate) {
            $query->where('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $query->where('created_at', '<=', $toDate);
        }

        $rows = $query->latest()->limit($limit)->get();

        $columns = [
            ['label' => 'Name'],
            ['label' => 'Email'],
            ['label' => 'Role'],
            ['label' => 'Unit'],
            ['label' => 'Created At'],
        ];

        $data = $rows->map(function (User $user) {
            $roleName = $user->getRoleNames()->first();

            return [
                $user->name ?? $user->full_name ?? $user->username ?? $user->email,
                $user->email,
                RoleHelpers::displayLabel($roleName),
                $user->unit ?? '-',
                optional($user->created_at)->format('Y-m-d H:i'),
            ];
        })->values()->all();

        return [$columns, $data, 'Users Export', 'users-export'];
    }
}
