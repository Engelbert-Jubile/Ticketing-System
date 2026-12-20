<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\SettingsAuditLog;
use App\Services\ExcelExportService;
use App\Services\PortalAudit;
use App\Services\ReportExportService;
use App\Services\SettingsService;
use App\Support\UserUnitOptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PortalAuditController extends Controller
{
    private ?array $general = null;

    public function __construct(private SettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);
        $fields = ['id', 'user_id', 'action', 'group', 'key', 'ip_address', 'created_at'];
        if (app(PortalAudit::class)->available()) {
            $fields = [...$fields, 'http_status', 'source', 'request_id', 'context'];
        }
        $extended = in_array('http_status', $fields, true);
        $recent = (clone $query)->reorder()->where('created_at', '>=', now()->subDay())
            ->selectRaw('COUNT(*) as events, COUNT(DISTINCT user_id) as actors')
            ->selectRaw($extended ? 'COUNT(CASE WHEN http_status >= 400 THEN 1 END) as failures' : '0 as failures')->first();
        $logs = $query->paginate($filters['per_page'] ?? 25, $fields);

        return response()->json([
            'data' => $logs->getCollection()->map(fn ($log) => $this->entry($log, false)),
            'meta' => ['current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(), 'total' => $logs->total(), 'from' => $logs->firstItem(), 'to' => $logs->lastItem()],
            'groups' => PortalAudit::GROUPS,
            'recent' => ['events' => (int) $recent->events, 'actors' => (int) $recent->actors, 'failures' => (int) $recent->failures],
        ]);
    }

    public function show(string $locale, int $log): JsonResponse
    {
        $entry = SettingsAuditLog::with('user')->findOrFail($log);

        return response()->json([
            'data' => $this->entry($entry),
            'related' => $entry->request_id ? SettingsAuditLog::where('request_id', $entry->request_id)
                ->whereKeyNot($entry->id)->orderBy('id')->limit(100)->get(['id', 'action', 'group', 'key']) : [],
        ]);
    }

    public function export(Request $request, string $locale, string $format, ReportExportService $pdf, ExcelExportService $excel, ?int $log = null)
    {
        $filters = $log === null ? $this->filters($request) : [];
        $query = $this->query($filters);
        if ($log !== null) {
            $query->whereKey($log)->firstOrFail();
        }
        $query->where('id', '<=', SettingsAuditLog::max('id') ?? 0);
        $entries = $query->lazyByIdDesc(250)->map(fn ($entry) => $this->entry($entry));
        $filename = 'audit-log-'.($log ?? now()->format('Ymd-His'));

        if ($format === 'xlsx') {
            $headers = ['ID', 'Timestamp', 'Module', 'Action', 'Record / Route', 'Actor ID', 'Actor', 'Email', 'Unit', 'Plant', 'IP', 'User agent', 'Source', 'HTTP status', 'Request ID', 'Field', 'Part', 'Value'];

            return $excel->download($headers, $this->excelRows($entries), $filename.'.xlsx');
        }

        return $pdf->downloadViewPdf('reports.pdf.audit', [
            'title' => $log === null ? __('Audit Log') : __('Audit Log').' #'.$log,
            'entries' => $entries,
            'filters' => array_filter($filters),
            'total' => $query->count(),
        ], $filename.'.pdf');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:190', 'group' => 'nullable|string|max:60', 'action' => 'nullable|string|max:60',
            'actor' => 'nullable|string|max:190', 'request_id' => 'nullable|uuid', 'http_status' => 'nullable|integer|between:100,599',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'per_page' => 'nullable|integer|in:15,25,50,100',
            'actor_scope' => 'nullable|in:member,superadmin,system',
        ]);
    }

    private function query(array $filters): Builder
    {
        $extended = Schema::hasColumn('audit_logs', 'context');
        $query = SettingsAuditLog::query()->with('user');
        $scope = $filters['actor_scope'] ?? null;
        if ($scope === 'system') {
            $query->whereNull('user_id');
            if ($extended) {
                $query->whereNull('context->actor_id');
            }
        } elseif (in_array($scope, ['superadmin', 'member'], true)) {
            $superRoles = fn (Builder $roles) => $roles->whereIn('name', ['superadmin', 'Super Admin']);
            $query->where(function (Builder $actors) use ($scope, $extended, $superRoles) {
                $actors->where(function (Builder $legacy) use ($scope, $extended, $superRoles) {
                    $legacy->whereNotNull('user_id');
                    if ($extended) {
                        $legacy->whereNull('context->actor_scope');
                    }
                    $scope === 'superadmin'
                        ? $legacy->whereHas('user.roles', $superRoles)
                        : $legacy->whereDoesntHave('user.roles', $superRoles);
                });
                if ($extended) {
                    $actors->orWhere('context->actor_scope', $scope);
                }
            });
        }
        foreach (['group', 'action', ...($extended ? ['request_id', 'http_status'] : [])] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, $filters[$column]);
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (! empty($filters[$key])) {
                $date = CarbonImmutable::parse($filters[$key], $this->preferences()['timezone'] ?? config('app.timezone'));
                $boundary = $key === 'from' ? $date->startOfDay() : $date->endOfDay();
                $query->where('created_at', $operator, $boundary->timezone(config('app.timezone')));
            }
        }
        if (filled($filters['actor'] ?? null)) {
            $actor = trim($filters['actor']);
            $query->where(function (Builder $query) use ($actor, $extended) {
                $query->whereHas('user', fn (Builder $users) => $this->searchUsers($users, '%'.$actor.'%'));
                if (ctype_digit($actor)) {
                    $query->orWhere('user_id', $actor);
                }
                if ($extended) {
                    foreach (['actor_id', 'actor_name', 'actor_email', 'effective_user_email'] as $key) {
                        $query->orWhere('context->'.$key, 'like', '%'.$actor.'%');
                    }
                }
            });
        }
        if (filled($filters['q'] ?? null)) {
            $term = '%'.trim($filters['q']).'%';
            $query->where(function (Builder $query) use ($term, $extended) {
                foreach (['action', 'group', 'key', 'ip_address', 'old_value', 'new_value', ...($extended ? ['context', 'request_id'] : [])] as $column) {
                    $query->orWhere($column, 'like', $term);
                }
                $query->orWhereHas('user', fn (Builder $users) => $this->searchUsers($users, $term));
            });
        }

        return $query->orderByDesc('id');
    }

    private function searchUsers(Builder $query, string $term): void
    {
        $query->where(fn (Builder $users) => $users->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('email', 'like', $term));
    }

    private function entry(SettingsAuditLog $log, bool $details = true): array
    {
        $context = $log->context ?? [];
        $actorId = $context['actor_id'] ?? $log->user_id;
        $preferences = $this->preferences();
        $date = $log->created_at?->timezone($preferences['timezone'] ?? config('app.timezone'));
        $entry = [
            'id' => $log->id, 'action' => $log->action, 'group' => $log->group,
            'module' => PortalAudit::GROUPS[$log->group] ?? $log->group,
            'key' => $log->key, 'ip_address' => $log->ip_address, 'http_status' => $log->http_status,
            'source' => $log->source ?? 'legacy', 'request_id' => $log->request_id,
            'created_at' => $date?->toIso8601String(),
            'display_time' => $date?->format(($preferences['date_format'] ?? 'd/m/Y').' H:i:s \U\T\CP'),
            'actor' => $actorId ? [
                'id' => $actorId, 'name' => $context['actor_name'] ?? $log->user?->name,
                'email' => $context['actor_email'] ?? $log->user?->email,
                'unit' => $context['actor_unit'] ?? $log->user?->unit,
                'plant' => $context['actor_plant'] ?? (UserUnitOptions::isPlant($log->user?->unit) ? $log->user->unit : null),
                'roles' => $context['actor_roles'] ?? ($details ? ($log->user?->getRoleNames()->all() ?? []) : []),
            ] : null,
        ];

        return $details ? $entry + [
            'old_value' => $log->old_value, 'new_value' => $log->new_value,
            'user_agent' => $log->user_agent, 'context' => $context,
        ] : $entry;
    }

    private function preferences(): array
    {
        if ($this->general === null) {
            $this->general = $this->settings->getGroup('general');
            if (! in_array($this->general['timezone'] ?? null, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
                $this->general['timezone'] = config('app.timezone');
            }
        }

        return $this->general;
    }

    private function excelRows(iterable $entries): iterable
    {
        foreach ($entries as $entry) {
            $base = [$entry['id'], $entry['created_at'], $entry['module'], $entry['action'], $entry['key'], $entry['actor']['id'] ?? null,
                $entry['actor']['name'] ?? null, $entry['actor']['email'] ?? null, $entry['actor']['unit'] ?? null, $entry['actor']['plant'] ?? null,
                $entry['ip_address'], $entry['user_agent'], $entry['source'], $entry['http_status'], $entry['request_id']];
            foreach (['Before' => $entry['old_value'], 'After' => $entry['new_value'], 'Context' => json_encode($entry['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)] as $field => $value) {
                foreach (mb_str_split((string) ($value ?? '—'), 16000) as $part => $chunk) {
                    yield [...$base, $field, $part + 1, $chunk];
                }
            }
        }
    }
}
