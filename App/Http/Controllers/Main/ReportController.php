<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\SlaClock;
use App\Support\UserUnitOptions;
use App\Support\WorkflowStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * Display the reports dashboard via Inertia.
     */
    public function index(Request $request): Response
    {
        abort_unless(RoleHelpers::userIsSuperAdmin($request->user()), 403, __('Organization-wide performance reports require superadmin access. Use Unit Reports for your unit or plant.'));

        $range = $this->normalizeRange((string) $request->query('range', '90'));
        $now = Carbon::now();
        $windowStart = $now->copy()->subDays($range['value'] - 1)->startOfDay();
        $windowEnd = $now->copy()->endOfDay();
        $unitNames = UserUnitOptions::assignableValues();
        $ticketStats = $this->aggregateTickets($windowStart, $windowEnd);
        $taskStats = $this->aggregateTasks($windowStart, $windowEnd);
        $projectStats = $this->aggregateProjects($windowStart, $windowEnd);

        $extraUnits = collect(array_unique(array_merge(
            array_keys($ticketStats),
            array_keys($taskStats),
            array_keys($projectStats),
        )))->filter(fn ($unit) => $unit && ! in_array($unit, $unitNames, true));

        $orderedUnits = collect($unitNames)->merge($extraUnits)->values();

        $unitMetrics = $orderedUnits->map(function (string $unitName) use ($ticketStats, $taskStats, $projectStats) {
            $ticket = $ticketStats[$unitName] ?? ['total' => 0, 'active' => 0, 'done' => 0, 'pending' => 0];
            $task = $taskStats[$unitName] ?? ['total' => 0, 'active' => 0, 'done' => 0, 'pending' => 0];
            $project = $projectStats[$unitName] ?? ['total' => 0, 'active' => 0, 'done' => 0, 'pending' => 0];

            $activityScore = $this->computeActivityScore($ticket, $task, $project);
            $totalWork = $ticket['total'] + $task['total'] + $project['total'];

            return [
                'name' => $unitName,
                'is_plant' => UserUnitOptions::isPlant($unitName),
                'tickets' => $ticket,
                'tasks' => $task,
                'projects' => $project,
                'activity_score' => $activityScore,
                'total_work' => $totalWork,
                'completion_rate' => $totalWork > 0 ? round((($ticket['done'] + $task['done'] + $project['done']) / $totalWork) * 100, 1) : 0,
            ];
        });

        $unitMetrics = $unitMetrics->sortByDesc('activity_score')->values();

        $overview = [
            'units' => $unitMetrics->where('is_plant', false)->where('name', '!=', 'LAINNYA')->where('total_work', '>', 0)->count(),
            'plants' => $unitMetrics->where('is_plant', true)->where('total_work', '>', 0)->count(),
            'tickets' => $this->sumStats($unitMetrics, 'tickets'),
            'tasks' => $this->sumStats($unitMetrics, 'tasks'),
            'projects' => $this->sumStats($unitMetrics, 'projects'),
        ];

        $highlights = [
            'topUnits' => $unitMetrics->where('total_work', '>', 0)->take(3)->values()->all(),
            'idleUnits' => $unitMetrics->filter(fn ($unit) => $unit['total_work'] === 0)->map(fn ($unit) => ['name' => $unit['name']])->values()->all(),
        ];

        $sla = $this->aggregateSla($windowStart, $windowEnd);

        $trend = $this->buildTrend($windowStart, $windowEnd);
        $statusMatrix = $this->buildStatusMatrix($windowStart, $windowEnd);
        $leaders = $this->buildLeaderboards($windowStart, $windowEnd);
        $alerts = $this->buildAlerts($overview, $sla, $windowStart, $windowEnd);

        return Inertia::render('Reports/Index', [
            'overview' => $overview,
            'units' => $unitMetrics->values()->all(),
            'highlights' => $highlights,
            'sla' => $sla,
            'filters' => [
                'range' => $range['value'],
                'options' => $range['options'],
                'window' => [
                    'start' => $windowStart->toDateString(),
                    'end' => $windowEnd->toDateString(),
                    'label' => sprintf('%s – %s', $windowStart->translatedFormat('d M Y'), $windowEnd->translatedFormat('d M Y')),
                ],
            ],
            'trend' => $trend,
            'statusMatrix' => $statusMatrix,
            'leaders' => $leaders,
            'alerts' => $alerts,
        ]);
    }

    /**
     * @return array<string,array{total:int,active:int,done:int,pending:int}>
     */
    private function aggregateTickets(Carbon $start, Carbon $end): array
    {
        return $this->aggregateLocations(
            Ticket::query()->leftJoin('users as u', 'tickets.requester_id', '=', 'u.id'),
            "COALESCE(NULLIF(TRIM(u.unit), ''), 'LAINNYA')", $start, $end,
        );
    }

    private function aggregateTasks(Carbon $start, Carbon $end): array
    {
        return $this->aggregateLocations(
            Task::query()->leftJoin('users as u', 'tasks.created_by', '=', 'u.id'),
            "COALESCE(NULLIF(TRIM(u.unit), ''), 'LAINNYA')", $start, $end,
        );
    }

    private function aggregateProjects(Carbon $start, Carbon $end): array
    {
        return $this->aggregateLocations(
            Project::query()
                ->leftJoin('users as ru', 'projects.requester_id', '=', 'ru.id')
                ->leftJoin('users as cu', 'projects.created_by', '=', 'cu.id'),
            "COALESCE(NULLIF(TRIM(ru.unit), ''), NULLIF(TRIM(cu.unit), ''), 'LAINNYA')", $start, $end,
        );
    }

    private function aggregateLocations(Builder $query, string $location, Carbon $start, Carbon $end): array
    {
        $status = $query->qualifyColumn('status');
        $rows = $query->select($status)->selectRaw($location.' as unit, COUNT(*) as total')
            ->whereBetween($query->qualifyColumn('created_at'), [$start, $end])
            ->groupByRaw($location.', '.$status)->toBase()->get();

        $stats = [];
        foreach ($rows as $row) {
            $unit = $row->unit;
            $stats[$unit] ??= ['total' => 0, 'active' => 0, 'done' => 0, 'pending' => 0];
            $stats[$unit]['total'] += (int) $row->total;
            $bucket = match (WorkflowStatus::normalize($row->status)) {
                WorkflowStatus::DONE => 'done',
                WorkflowStatus::NEW, WorkflowStatus::ON_HOLD => 'pending',
                WorkflowStatus::CANCELLED => null,
                default => 'active',
            };
            if ($bucket !== null) {
                $stats[$unit][$bucket] += (int) $row->total;
            }
        }

        return $stats;
    }

    private function computeActivityScore(array $ticket, array $task, array $project): float
    {
        $score = ($ticket['active'] * 1.5) + ($ticket['done'] * 1)
            + ($task['active'] * 1.2) + ($task['done'] * 0.8)
            + ($project['active'] * 2.5) + ($project['done'] * 1.5);

        return round($score, 2);
    }

    private function sumStats(Collection $units, string $key): array
    {
        return [
            'total' => (int) $units->sum(fn ($unit) => $unit[$key]['total']),
            'active' => (int) $units->sum(fn ($unit) => $unit[$key]['active']),
            'done' => (int) $units->sum(fn ($unit) => $unit[$key]['done']),
            'pending' => (int) $units->sum(fn ($unit) => $unit[$key]['pending']),
        ];
    }

    private function normalizeRange(?string $input): array
    {
        $allowed = [30, 60, 90, 180, 365];
        $value = is_numeric($input) ? (int) $input : 90;
        if (! in_array($value, $allowed, true)) {
            $value = 90;
        }

        $options = collect($allowed)->map(fn (int $days) => [
            'value' => $days,
            'label' => match ($days) {
                30 => '30 Hari',
                60 => '60 Hari',
                90 => '90 Hari',
                180 => '6 Bulan',
                365 => '12 Bulan',
                default => $days.__(' Hari'),
            },
        ])->values()->all();

        return [
            'value' => $value,
            'options' => $options,
        ];
    }

    private function generateWeeklyBuckets(Carbon $start, Carbon $end): array
    {
        $buckets = [];
        $cursor = $start->copy()->startOfWeek(Carbon::MONDAY);
        $limit = $end->copy()->endOfWeek(Carbon::SUNDAY);

        while ($cursor <= $limit) {
            $weekEnd = $cursor->copy()->endOfWeek(Carbon::SUNDAY);
            if ($weekEnd->greaterThan($end)) {
                $weekEnd = $end->copy();
            }

            $buckets[] = [
                'key' => $cursor->format('oW'),
                'label' => sprintf('%s – %s', $cursor->translatedFormat('d M'), $weekEnd->translatedFormat('d M')),
                'start' => $cursor->copy(),
                'end' => $weekEnd,
            ];

            $cursor->addWeek();
        }

        return $buckets;
    }

    private function timelineSeries(string $table, string $column, Carbon $start, Carbon $end, ?callable $constraint = null): array
    {
        $thursday = "date({$column}, '-3 days', 'weekday 4')";
        $bucket = DB::getDriverName() === 'sqlite'
            ? "(CAST(strftime('%Y', {$thursday}) AS INTEGER) * 100 + (CAST(strftime('%j', {$thursday}) AS INTEGER) - 1) / 7 + 1)"
            : "YEARWEEK({$column}, 3)";
        $query = $this->workspaceQuery($table)
            ->selectRaw($bucket.' as bucket')
            ->selectRaw('COUNT(*) as total')
            ->whereRaw($column.' BETWEEN ? AND ?', [$start, $end]);

        if ($constraint) {
            $constraint($query);
        }

        return $query
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->bucket => (int) $row->total])
            ->all();
    }

    private function duration(string $unit, string $start, string $end): string
    {
        if (DB::getDriverName() === 'sqlite') {
            $scale = $unit === 'DAY' ? 1 : 24;

            return "CAST((julianday({$end}) - julianday({$start})) * {$scale} AS INTEGER)";
        }

        return "TIMESTAMPDIFF({$unit}, {$start}, {$end})";
    }

    private function buildTrend(Carbon $start, Carbon $end): array
    {
        $buckets = $this->generateWeeklyBuckets($start, $end);

        $done = fn ($query) => $query->whereIn('status', WorkflowStatus::equivalents(WorkflowStatus::DONE));
        $ticketCreated = $this->timelineSeries('tickets', 'created_at', $start, $end);
        $ticketCompleted = $this->timelineSeries('tickets', 'COALESCE(completed_at, updated_at)', $start, $end, $done);

        $taskCreated = $this->timelineSeries('tasks', 'created_at', $start, $end);
        $taskCompleted = $this->timelineSeries('tasks', 'COALESCE(completed_at, updated_at)', $start, $end, $done);

        $projectCreated = $this->timelineSeries('projects', 'created_at', $start, $end);
        $projectCompleted = $this->timelineSeries('projects', 'updated_at', $start, $end, $done);

        $labels = [];
        $ticketsCreatedSeries = [];
        $ticketsCompletedSeries = [];
        $tasksCreatedSeries = [];
        $tasksCompletedSeries = [];
        $projectsCreatedSeries = [];
        $projectsCompletedSeries = [];

        foreach ($buckets as $bucket) {
            $key = $bucket['key'];
            $labels[] = $bucket['label'];
            $ticketsCreatedSeries[] = $ticketCreated[$key] ?? 0;
            $ticketsCompletedSeries[] = $ticketCompleted[$key] ?? 0;
            $tasksCreatedSeries[] = $taskCreated[$key] ?? 0;
            $tasksCompletedSeries[] = $taskCompleted[$key] ?? 0;
            $projectsCreatedSeries[] = $projectCreated[$key] ?? 0;
            $projectsCompletedSeries[] = $projectCompleted[$key] ?? 0;
        }

        $summary = [
            'tickets' => [
                'created' => array_sum($ticketsCreatedSeries),
                'completed' => array_sum($ticketsCompletedSeries),
            ],
            'tasks' => [
                'created' => array_sum($tasksCreatedSeries),
                'completed' => array_sum($tasksCompletedSeries),
            ],
            'projects' => [
                'created' => array_sum($projectsCreatedSeries),
                'completed' => array_sum($projectsCompletedSeries),
            ],
        ];

        $peaks = $this->buildTrendPeaks($buckets, [
            ['label' => 'Tickets Created', 'series' => $ticketsCreatedSeries],
            ['label' => 'Tickets Completed', 'series' => $ticketsCompletedSeries],
            ['label' => 'Tasks Created', 'series' => $tasksCreatedSeries],
            ['label' => 'Tasks Completed', 'series' => $tasksCompletedSeries],
            ['label' => 'Projects Created', 'series' => $projectsCreatedSeries],
            ['label' => 'Projects Completed', 'series' => $projectsCompletedSeries],
        ]);

        return [
            'labels' => $labels,
            'tickets' => [
                'created' => $ticketsCreatedSeries,
                'completed' => $ticketsCompletedSeries,
            ],
            'tasks' => [
                'created' => $tasksCreatedSeries,
                'completed' => $tasksCompletedSeries,
            ],
            'projects' => [
                'created' => $projectsCreatedSeries,
                'completed' => $projectsCompletedSeries,
            ],
            'summary' => $summary,
            'peaks' => $peaks,
            'window' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
        ];
    }

    private function buildTrendPeaks(array $buckets, array $seriesList): array
    {
        $labels = array_map(fn ($bucket) => $bucket['label'], $buckets);

        return collect($seriesList)->map(function (array $entry) use ($labels) {
            $series = $entry['series'];
            $maxValue = 0;
            $maxIndex = null;

            foreach ($series as $index => $value) {
                if ($value > $maxValue) {
                    $maxValue = $value;
                    $maxIndex = $index;
                }
            }

            return [
                'label' => $entry['label'],
                'value' => $maxValue,
                'period' => $maxIndex !== null ? ($labels[$maxIndex] ?? null) : null,
            ];
        })->values()->all();
    }

    private function buildStatusMatrix(Carbon $start, Carbon $end): array
    {
        return [
            'tickets' => [
                'status' => $this->groupCounts('tickets', 'status', $start, $end),
                'priority' => $this->groupCounts('tickets', 'priority', $start, $end),
            ],
            'tasks' => [
                'status' => $this->groupCounts('tasks', 'status', $start, $end),
            ],
            'projects' => [
                'status' => $this->groupCounts('projects', 'status', $start, $end),
            ],
        ];
    }

    private function groupCounts(string $table, string $column, Carbon $start, Carbon $end, ?callable $constraint = null): array
    {
        $query = $this->workspaceQuery($table)
            ->selectRaw($column.' as label')
            ->selectRaw('COUNT(*) as total')
            ->whereBetween('created_at', [$start, $end]);

        if ($constraint) {
            $constraint($query);
        }

        $rows = $query
            ->groupBy($column)
            ->orderByDesc('total')
            ->get();
        if ($column === 'status') {
            $rows = $rows->groupBy(fn ($row) => WorkflowStatus::normalize($row->label))
                ->map(fn (Collection $items, string $status) => (object) ['label' => $status, 'total' => $items->sum('total')])
                ->sortByDesc('total')->values();
        }

        $total = (int) $rows->sum('total');

        $items = $rows->map(function ($row) use ($total) {
            $label = $row->label ?? __('Tidak Diketahui');
            $value = (int) $row->total;

            return [
                'label' => $this->formatLabel((string) $label),
                'value' => $value,
                'percentage' => $total > 0 ? round(($value / $total) * 100, 1) : 0,
            ];
        })->values()->all();

        return [
            'total' => $total,
            'items' => $items,
        ];
    }

    private function workspaceQuery(string $table): \Illuminate\Database\Query\Builder
    {
        return match ($table) {
            'tickets' => Ticket::query()->toBase(),
            'tasks' => Task::query()->toBase(),
            'projects' => Project::query()->toBase(),
        };
    }

    private function formatLabel(?string $label): string
    {
        if ($label === null || $label === '') {
            return __('Tidak Diketahui');
        }

        $normalized = strtolower($label);

        return match ($normalized) {
            'in_progress' => 'In Progress',
            'on_progress' => 'On Progress',
            'new' => 'New',
            'done' => 'Done',
            'revision' => 'Revision',
            'confirmation' => 'Confirmation',
            'pending' => 'Pending',
            default => ucwords(str_replace(['_', '-'], ' ', $label)),
        };
    }

    private function buildLeaderboards(Carbon $start, Carbon $end): array
    {
        return [
            'tickets' => [
                'agents' => $this->topTicketAgents($start, $end),
                'requesters' => $this->topTicketRequesters($start, $end),
            ],
            'tasks' => [
                'assignees' => $this->topTaskAssignees($start, $end),
            ],
            'projects' => [
                'owners' => $this->topProjectOwners($start, $end),
            ],
        ];
    }

    private function topTicketAgents(Carbon $start, Carbon $end): array
    {
        $rows = Ticket::query()
            ->selectRaw('agent_id as user_id')
            ->selectRaw('COUNT(*) as resolved_total')
            ->selectRaw('AVG('.$this->duration('HOUR', 'created_at', 'COALESCE(completed_at, updated_at)').') as avg_resolution_hours')
            ->whereNotNull('agent_id')
            ->where('status', WorkflowStatus::DONE)
            ->whereBetween('updated_at', [$start, $end])
            ->groupBy('agent_id')
            ->orderByDesc('resolved_total')
            ->limit(5)
            ->get();

        return $this->mapUsersWithMetrics($rows, 'resolved_total', 'avg_resolution_hours', 'jam');
    }

    private function topTicketRequesters(Carbon $start, Carbon $end): array
    {
        $rows = Ticket::query()
            ->selectRaw('requester_id as user_id')
            ->selectRaw('COUNT(*) as requested_total')
            ->whereNotNull('requester_id')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('requester_id')
            ->orderByDesc('requested_total')
            ->limit(5)
            ->get();

        return $this->mapUsersWithMetrics($rows, 'requested_total', null, null);
    }

    private function topTaskAssignees(Carbon $start, Carbon $end): array
    {
        $doneStatuses = array_unique(array_merge(
            WorkflowStatus::equivalents(WorkflowStatus::DONE),
            ['done', 'completed']
        ));

        $rows = Task::query()
            ->selectRaw('assignee_id as user_id')
            ->selectRaw('COUNT(*) as resolved_total')
            ->selectRaw('AVG('.$this->duration('HOUR', 'created_at', 'COALESCE(completed_at, updated_at)').') as avg_resolution_hours')
            ->whereNotNull('assignee_id')
            ->whereIn('status', $doneStatuses)
            ->whereBetween('updated_at', [$start, $end])
            ->groupBy('assignee_id')
            ->orderByDesc('resolved_total')
            ->limit(5)
            ->get();

        return $this->mapUsersWithMetrics($rows, 'resolved_total', 'avg_resolution_hours', 'jam');
    }

    private function topProjectOwners(Carbon $start, Carbon $end): array
    {
        $rows = Project::query()
            ->selectRaw('created_by as user_id')
            ->selectRaw('COUNT(*) as delivered_total')
            ->selectRaw('AVG('.$this->duration('DAY', 'created_at', 'updated_at').') as avg_cycle_days')
            ->whereNotNull('created_by')
            ->where('status', WorkflowStatus::DONE)
            ->whereBetween('updated_at', [$start, $end])
            ->groupBy('created_by')
            ->orderByDesc('delivered_total')
            ->limit(5)
            ->get();

        return $this->mapUsersWithMetrics($rows, 'delivered_total', 'avg_cycle_days', 'hari');
    }

    private function mapUsersWithMetrics(Collection $rows, string $countKey, ?string $avgKey, ?string $avgUnit): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $userIds = $rows->pluck('user_id')->filter()->unique()->map(fn ($id) => (int) $id)->all();

        $users = User::query()
            ->whereIn('id', $userIds)
            ->get($this->availableUserColumns())
            ->keyBy('id');

        return $rows->map(function ($row) use ($users, $countKey, $avgKey, $avgUnit) {
            $userId = (int) $row->user_id;
            $user = $users->get($userId);

            return [
                'id' => $userId,
                'name' => $this->formatUserName($user),
                'value' => (int) $row->{$countKey},
                'avg' => $avgKey !== null && $row->{$avgKey} !== null ? round((float) $row->{$avgKey}, 1) : null,
                'avg_unit' => $avgUnit,
            ];
        })->values()->all();
    }

    private function availableUserColumns(): array
    {
        static $columns;

        if ($columns !== null) {
            return $columns;
        }

        $table = (new User)->getTable();
        $columns = ['id'];
        $preferredColumns = ['first_name', 'last_name', 'username', 'email'];
        $fallbackColumns = ['username', 'email'];

        try {
            foreach ($preferredColumns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $columns[] = $column;
                }
            }
        } catch (\Throwable $exception) {
            // Abaikan kegagalan introspeksi schema, gunakan kolom fallback minimal.
        }

        foreach ($fallbackColumns as $column) {
            if (! in_array($column, $columns, true)) {
                $columns[] = $column;
            }
        }

        return array_values(array_unique($columns));
    }

    private function formatUserName(?User $user): string
    {
        if (! $user) {
            return 'Tanpa Nama';
        }

        $parts = array_filter([
            $user->first_name ?? null,
            $user->last_name ?? null,
        ], fn ($value) => filled($value));

        if (! empty($parts)) {
            return trim(implode(' ', $parts));
        }

        foreach (['name', 'full_name', 'username', 'email'] as $attribute) {
            if (! empty($user->{$attribute})) {
                return (string) $user->{$attribute};
            }
        }

        return 'User #'.$user->id;
    }

    private function buildAlerts(array $overview, array $sla, Carbon $start, Carbon $end): array
    {
        $now = Carbon::now();
        $dueSoonThreshold = $now->copy()->addDays(3)->endOfDay();

        $dueSoonBase = Ticket::query()
            ->where('status', '!=', WorkflowStatus::DONE)
            ->where(function ($query) use ($now, $dueSoonThreshold) {
                $query->whereBetween('due_at', [$now, $dueSoonThreshold])
                    ->orWhereBetween('due_date', [$now->toDateString(), $dueSoonThreshold->toDateString()]);
            });

        $dueSoonCount = (clone $dueSoonBase)->count();

        $recentBreaches = Ticket::query()
            ->select(['id', 'ticket_no', 'title', 'due_at', 'due_date', 'status'])
            ->where('status', '!=', WorkflowStatus::DONE)
            ->where(function ($query) use ($now) {
                $query->where(function ($inner) use ($now) {
                    $inner->whereNotNull('due_at')->where('due_at', '<', $now);
                })->orWhere(function ($inner) use ($now) {
                    $inner->whereNotNull('due_date')->where('due_date', '<', $now->toDateString());
                });
            })
            ->orderByRaw('COALESCE(due_at, due_date) ASC')
            ->limit(5)
            ->get()
            ->map(function ($ticket) use ($now) {
                $dueDateTime = $ticket->due_at ? $ticket->due_at->copy() : ($ticket->due_date ? $ticket->due_date->copy()->endOfDay() : null);
                $overdueHours = null;
                if ($dueDateTime) {
                    $overdueHours = round($dueDateTime->diffInMinutes($now, false) / 60, 1);
                }

                return [
                    'id' => $ticket->id,
                    'title' => $ticket->title ?? ($ticket->ticket_no ?? ('Ticket #'.$ticket->id)),
                    'due_at' => $ticket->due_at?->toIso8601String(),
                    'due_date' => $ticket->due_date?->toDateString(),
                    'status' => $this->formatLabel($ticket->status ?? '-'),
                    'overdue_hours' => $overdueHours,
                    'link' => routeLocale('tickets.show', ['ticket' => $ticket->id]),
                ];
            })->values()->all();

        $avgDelay = Ticket::query()
            ->where('status', '!=', WorkflowStatus::DONE)
            ->where(function ($query) use ($now) {
                $query->where(function ($inner) use ($now) {
                    $inner->whereNotNull('due_at')->where('due_at', '<', $now);
                })->orWhere(function ($inner) use ($now) {
                    $inner->whereNotNull('due_date')->where('due_date', '<', $now->toDateString());
                });
            })
            ->selectRaw('AVG('.$this->duration('HOUR', 'COALESCE(due_at, due_date)', '?').') as avg_delay', [$now])
            ->value('avg_delay');

        $avgDelay = $avgDelay !== null ? round((float) $avgDelay, 1) : 0.0;

        $dueSoonList = $dueSoonBase->limit(5)->get()->map(function ($ticket) {
            return [
                'id' => $ticket->id,
                'title' => $ticket->title ?? ($ticket->ticket_no ?? ('Ticket #'.$ticket->id)),
                'due_at' => $ticket->due_at?->toIso8601String(),
                'due_date' => $ticket->due_date?->toDateString(),
                'link' => routeLocale('tickets.show', ['ticket' => $ticket->id]),
            ];
        })->values()->all();

        $tasksDueSoon = Task::query()
            ->select(['id', 'task_no', 'title', 'due_at', 'status'])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [$now, $dueSoonThreshold])
            ->orderBy('due_at')
            ->limit(5)
            ->get()
            ->map(fn ($task) => [
                'id' => $task->id,
                'title' => $task->title ?? ($task->task_no ?? ('Task #'.$task->id)),
                'due_at' => $task->due_at?->toIso8601String(),
                'status' => $this->formatLabel($task->status ?? '-'),
                'link' => routeLocale('tasks.show', ['taskSlug' => $task->public_slug]),
            ])->values()->all();

        $projectsDueSoon = Project::query()
            ->select(['id', 'public_slug', 'project_no', 'title', 'end_date', 'status'])
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [$now->toDateString(), $dueSoonThreshold->toDateString()])
            ->orderBy('end_date')
            ->limit(5)
            ->get()
            ->map(fn ($project) => [
                'id' => $project->id,
                'title' => $project->title ?? ($project->project_no ?? ('Project #'.$project->id)),
                'due_date' => $project->end_date?->toDateString(),
                'status' => $this->formatLabel($project->status ?? '-'),
                'link' => routeLocale('projects.show', ['project' => $project->public_slug]),
            ])->values()->all();

        return [
            'sla' => [
                'metrics' => [
                    'breached' => $sla['breached'] ?? 0,
                    'dueSoon' => $dueSoonCount,
                    'avgDelayHours' => $avgDelay,
                    'onTrack' => $sla['on_track'] ?? 0,
                    'withDeadline' => $sla['with_deadline'] ?? 0,
                ],
                'dueSoon' => $dueSoonList,
                'breached' => $recentBreaches,
            ],
            'workload' => [
                'tickets' => $overview['tickets'] ?? ['total' => 0, 'active' => 0, 'pending' => 0],
                'tasks' => $overview['tasks'] ?? ['total' => 0, 'active' => 0, 'pending' => 0],
                'projects' => $overview['projects'] ?? ['total' => 0, 'active' => 0, 'pending' => 0],
            ],
            'focus' => [
                'tasks_due_soon' => $tasksDueSoon,
                'projects_due_soon' => $projectsDueSoon,
            ],
        ];
    }

    private function aggregateSla(Carbon $start, Carbon $end): array
    {
        $query = Ticket::query()->whereBetween('created_at', [$start, $end]);
        $classified = $query->selectRaw(SlaClock::expression($query, 'ticket').' as result', [now()->toDateTimeString()]);
        $counts = DB::query()->fromSub($classified->toBase(), 'sla_items')
            ->selectRaw('result, COUNT(*) as total')->groupBy('result')->pluck('total', 'result');
        $met = (int) ($counts['met'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);
        $breached = (int) ($counts['breached'] ?? 0);
        $evaluated = $met + $breached;

        return [
            'total' => (int) $counts->sum(),
            'with_deadline' => $evaluated + $pending,
            'completed' => $met,
            'pending' => $pending,
            'breached' => $breached,
            'on_track' => $met + $pending,
            'evaluated' => $evaluated,
            'compliance_rate' => $evaluated > 0 ? round($met / $evaluated * 100, 1) : 0,
            'breach_rate' => $evaluated > 0 ? round($breached / $evaluated * 100, 1) : 0,
        ];
    }
}
