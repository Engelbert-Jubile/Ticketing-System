<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\UnitVisibility;
use App\Support\UserUnitOptions;
use App\Support\WorkflowStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class UnitReportsController extends Controller
{
    private const PAGE_SIZE = 15;

    private const MEMBERS_PAGE = 'members_page';

    public function index(Request $request): Response|JsonResponse
    {
        $workspace = $request->query('workspace');
        $model = match ($workspace) {
            'task' => Task::class,
            'project' => Project::class,
            default => Ticket::class,
        };
        $workspace = $model === Ticket::class ? 'ticket' : $workspace;
        $number = $workspace.'_no';
        $table = (new $model)->getTable();
        $viewer = $request->user();
        abort_unless($viewer, 401);
        app(\App\Services\WorkspaceAccess::class)->ensure($viewer, $workspace);
        $participantColumns = $this->participantColumns($model::query(), $workspace);
        $allUnitsAllowed = RoleHelpers::userIsSuperAdmin($viewer);
        $unit = $allUnitsAllowed ? trim($request->string('unit')->toString()) : trim((string) $viewer->unit);
        $showUnitSummary = $allUnitsAllowed && $unit === '';

        $items = $model::query()->leftJoin('users as report_requester', function ($join) use ($workspace, $table) {
            if ($workspace === 'project') {
                $join->whereRaw('report_requester.id = COALESCE(projects.requester_id, projects.created_by)');
            } else {
                $join->on('report_requester.id', '=', $table.($workspace === 'ticket' ? '.requester_id' : '.created_by'));
            }
            $join->whereNull('report_requester.deleted_at');
        })->select($table.'.*');

        if ($unit !== '') {
            $items->whereExists(function (QueryBuilder $members) use ($unit, $workspace, $participantColumns) {
                $members->selectRaw('1')->from('users as report_member')
                    ->where('report_member.unit', $unit)->whereNull('report_member.deleted_at');
                $this->matchParticipant($members, 'report_member.id', $workspace, $participantColumns);
            });
        } elseif (! $showUnitSummary) {
            $items->whereRaw('1 = 0');
        }

        $tablePage = $request->expectsJson() ? $request->header('X-Report-Page') : null;
        if ($tablePage !== 'items') {
            $units = $allUnitsAllowed
                ? User::query()->whereNotNull('unit')->where('unit', '<>', '')
                    ->select('unit')->selectRaw('COUNT(*) as total')->groupBy('unit')->pluck('total', 'unit')
                : collect();
            $unitOptions = $allUnitsAllowed
                ? collect([...UserUnitOptions::assignableValues(), ...$units->keys(), $unit])->filter()->unique()->sort()->values()
                : collect();

            $breakdown = ($showUnitSummary
                ? $this->paginateBreakdown($this->unitBreakdown($items, $unitOptions->all(), $units->all(), $workspace, $participantColumns))
                : $this->memberBreakdown($items, $unit, $workspace, $participantColumns))->withQueryString();
            $breakdownProps = [
                'breakdown' => $breakdown->items(),
                'breakdownPagination' => array_diff_key($breakdown->toArray(), ['data' => true]),
                'usersCount' => $showUnitSummary ? $units->sum() : $breakdown->total(),
            ];

            if ($tablePage === 'members') {
                return response()->json($breakdownProps);
            }
        }

        $q = trim($request->string('q')->toString());
        $status = $request->query('status');
        $status = in_array($status, WorkflowStatus::all(), true) ? $status : '';
        $list = (clone $items)->with('requester')
            ->when($workspace !== 'task', fn (Builder $query) => $query->with(['assignee', 'agent']));

        if ($workspace === 'ticket') {
            $list->with('assignedUsers');
        } elseif ($workspace === 'project') {
            $list->with(['user', 'pics.user'])->withCount('deliverables');
        }

        if ($q !== '') {
            $list->where(fn (Builder $query) => $query->where($table.'.title', 'like', "%{$q}%")
                ->orWhere($table.'.'.$number, 'like', "%{$q}%"));
        }
        if ($status !== '') {
            WorkflowStatus::filterStatus($list, $status);
        }

        $recentItems = $list->orderByDesc($table.'.created_at')->orderByDesc($table.'.id')
            ->paginate(self::PAGE_SIZE)->withQueryString();
        $taskAssignees = $workspace === 'task'
            ? User::query()->whereKey($recentItems->getCollection()->flatMap(fn (Task $task) => $task->assignedUserIds())->unique()->all())
                ->get(['id', 'first_name', 'last_name', 'username', 'email', 'unit'])->keyBy('id')
            : collect();
        $visibleIds = UnitVisibility::scopeWorkflowSubjects($model::query(), $viewer, $model)
            ->whereKey($recentItems->getCollection()->modelKeys())->pluck($table.'.id')->flip();
        $recentItems->through(fn ($item) => $this->presentItem($item, $workspace, $number, $request->fullUrl(), $taskAssignees, $visibleIds->has($item->id)));

        if ($tablePage === 'items') {
            return response()->json(['items' => $recentItems]);
        }

        return Inertia::render('UnitReports/Index', [
            'reportWorkspace' => $workspace,
            'unitName' => $unit !== '' ? $unit : __($showUnitSummary ? 'All units and plants' : 'No unit or plant assigned'),
            'unitFilter' => $unit,
            'canFilterUnits' => $allUnitsAllowed,
            'unitOptions' => [
                'unit' => $unitOptions->reject(UserUnitOptions::isPlant(...))->values(),
                'plant' => $unitOptions->filter(UserUnitOptions::isPlant(...))->values(),
            ],
            'showUnitSummary' => $showUnitSummary,
            'statusCounts' => WorkflowStatus::countStatuses($items),
            'statusLabels' => WorkflowStatus::labels(),
            'activity' => $this->monthlyActivity($items, $table.'.created_at'),
            ...$breakdownProps,
            'items' => $recentItems,
            'filters' => ['q' => $q, 'status' => $status],
        ]);
    }

    private function monthlyActivity(Builder $items, string $column): array
    {
        $first = now()->startOfMonth()->subMonths(5);
        $query = (clone $items)->select([])->where($column, '>=', $first);
        $months = [];

        for ($index = 0; $index < 6; $index++) {
            $start = $first->copy()->addMonths($index);
            $query->selectRaw("COUNT(CASE WHEN {$column} >= ? AND {$column} < ? THEN 1 END) AS month_{$index}", [
                $start,
                $start->copy()->addMonth(),
            ]);
            $months[] = $start->locale(app()->getLocale())->translatedFormat('M Y');
        }

        $totals = $query->toBase()->first();

        return array_map(fn (string $label, int $index) => [
            'label' => $label,
            'count' => (int) $totals->{"month_{$index}"},
        ], $months, array_keys($months));
    }

    private function groupedCounts(Builder $items, string $column): array
    {
        $status = $items->qualifyColumn('status');
        $itemId = $items->qualifyColumn('id');
        $rows = (clone $items)->select($column.' as bucket', $status)
            ->selectRaw("COUNT(DISTINCT {$itemId}) as total")->groupBy($column, $status)->toBase()->get();

        $groups = [];
        foreach ($rows as $row) {
            $bucket = $row->bucket ?? '';
            $groups[$bucket] ??= ['total' => 0, 'done' => 0];
            $groups[$bucket]['total'] += (int) $row->total;
            if (WorkflowStatus::normalize($row->status) === WorkflowStatus::DONE) {
                $groups[$bucket]['done'] += (int) $row->total;
            }
        }

        return $groups;
    }

    private function unitBreakdown(Builder $items, array $units, array $members, string $workspace, array $participantColumns): Collection
    {
        $byUnit = (clone $items)->leftJoin('users as report_member', function (QueryBuilder $members) use ($workspace, $participantColumns) {
            $members->whereNull('report_member.deleted_at')->where('report_member.unit', '<>', '');
            $this->matchParticipant($members, 'report_member.id', $workspace, $participantColumns);
        });
        $counts = $this->groupedCounts($byUnit, 'report_member.unit');
        $units = isset($counts['']) ? [...$units, ''] : $units;

        return collect($units)->map(fn (string $unit) => [
            'id' => $unit,
            'name' => $unit !== '' ? $unit : __('Unit tidak tersedia'),
            'is_plant' => UserUnitOptions::isPlant($unit),
            'members' => (int) ($members[$unit] ?? 0),
            'total' => $counts[$unit]['total'] ?? 0,
            'done' => $counts[$unit]['done'] ?? 0,
        ])->sortByDesc('total')->values();
    }

    private function paginateBreakdown(Collection $rows): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage(self::MEMBERS_PAGE);

        return new LengthAwarePaginator($rows->forPage($page, self::PAGE_SIZE)->values(), $rows->count(), self::PAGE_SIZE, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => self::MEMBERS_PAGE,
        ]);
    }

    private function memberBreakdown(Builder $items, string $unit, string $workspace, array $participantColumns): LengthAwarePaginator
    {
        if ($unit === '') {
            return $this->paginateBreakdown(collect());
        }

        $submissions = (clone $items)->select('report_requester.id as member_id')->selectRaw('COUNT(*) as total')
            ->groupBy('report_requester.id');

        $members = User::query()->where('users.unit', $unit)
            ->leftJoinSub($submissions, 'report_submissions', 'report_submissions.member_id', '=', 'users.id')
            ->select(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.email'])
            ->selectRaw('COALESCE(report_submissions.total, 0) as submitted_count')
            ->addSelect(['involved' => $this->memberParticipation($items, $workspace, $participantColumns)])
            ->orderByDesc('submitted_count')->orderBy('users.first_name')->orderBy('users.last_name')
            ->orderBy('users.username')->orderBy('users.id')->paginate(self::PAGE_SIZE, ['*'], self::MEMBERS_PAGE);

        if ($members->isEmpty()) {
            return $members;
        }

        $counts = $this->groupedCounts((clone $items)->whereIn('report_requester.id', $members->getCollection()->pluck('id')), 'report_requester.id');

        return $members->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->display_name,
            'email' => $user->email,
            'total' => (int) $user->submitted_count,
            'done' => $counts[$user->id]['done'] ?? 0,
            'involved' => (int) $user->involved,
        ]);
    }

    private function memberParticipation(Builder $items, string $workspace, array $participantColumns): Builder
    {
        $query = (clone $items)->select([])->selectRaw('COUNT(*)');
        $this->matchParticipant($query->getQuery(), 'users.id', $workspace, $participantColumns);

        return $query;
    }

    private function participantColumns(Builder $items, string $workspace): array
    {
        return match ($workspace) {
            'ticket' => ['tickets.requester_id', 'tickets.agent_id', 'tickets.assigned_id'],
            'task' => ['tasks.created_by', 'tasks.assignee_id'],
            'project' => array_map(fn (string $column) => 'projects.'.$column, array_intersect(
                ['requester_id', 'created_by', 'agent_id', 'assigned_id'],
                $items->getConnection()->getSchemaBuilder()->getColumnListing('projects'),
            )),
        };
    }

    private function matchParticipant(QueryBuilder $query, string $memberId, string $workspace, array $participantColumns): void
    {
        $query->where(function (QueryBuilder $matches) use ($memberId, $workspace, $participantColumns) {
            foreach ($participantColumns as $column) {
                $matches->orWhereColumn($column, $memberId);
            }

            if ($workspace !== 'task') {
                [$pivot, $pivotKey, $itemKey] = $workspace === 'ticket'
                    ? ['ticket_assignees', 'ticket_assignees.ticket_id', 'tickets.id']
                    : ['project_pics', 'project_pics.project_id', 'projects.id'];

                $matches->orWhereExists(fn (QueryBuilder $assigned) => $assigned->selectRaw('1')->from($pivot)
                    ->whereColumn($pivotKey, $itemKey)->whereColumn($pivot.'.user_id', $memberId));

                return;
            }

            $driver = $matches->getConnection()->getDriverName();
            if ($driver === 'sqlite') {
                $matches->orWhereRaw("EXISTS (SELECT 1 FROM json_each(CASE WHEN json_valid(tasks.assigned_to) THEN tasks.assigned_to ELSE '[]' END)
                    WHERE json_each.value IN ({$memberId}, CAST({$memberId} AS TEXT)))");
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $assignees = "IF(JSON_VALID(tasks.assigned_to), tasks.assigned_to, '[]')";
                $matches->orWhereRaw("(JSON_CONTAINS({$assignees}, CAST({$memberId} AS CHAR))
                    OR JSON_CONTAINS({$assignees}, JSON_QUOTE(CAST({$memberId} AS CHAR))))");
            }
        });
    }

    private function presentItem(Ticket|Task|Project $item, string $workspace, string $number, string $from, Collection $taskAssignees, bool $canViewDetails): array
    {
        $requester = $item->requester ?? ($item instanceof Project ? $item->user : null);
        $assignees = (match ($workspace) {
            'ticket' => $item->assignedUsers->concat([$item->assignee, $item->agent]),
            'project' => $item->pics->pluck('user')->concat([$item->assignee, $item->agent]),
            default => collect($item->assignedUserIds())->map(fn (int $id) => $taskAssignees->get($id)),
        })->filter()->unique('id');
        $deadline = match ($workspace) {
            'ticket' => $item->deadline(),
            'task' => $item->due_at ?? $item->due_date ?? $item->end_date,
            default => $item->end_date,
        };
        $link = $canViewDetails ? match ($workspace) {
            'ticket' => $item->ticket_no
                ? routeLocale('tickets.report.detail.view', ['ticket' => $item->ticket_no, 'from' => $from])
                : routeLocale('tickets.show', ['ticket' => $item->id, 'from' => $from]),
            'task' => $item->public_slug
                ? routeLocale('tasks.show', ['taskSlug' => $item->public_slug, 'from' => $from])
                : routeLocale('tasks.show.legacy', ['task' => $item->id, 'from' => $from]),
            'project' => $item->public_slug
                ? routeLocale('projects.show', ['project' => $item->public_slug, 'from' => $from])
                : null,
        } : null;

        return [
            'id' => $item->id,
            'number' => $item->{$number},
            'title' => $item->title,
            'status' => WorkflowStatus::normalize($item->status),
            'requester' => $requester?->display_name,
            'unit' => $requester?->unit,
            'assignees' => $assignees->pluck('display_name')->values(),
            'assignee_units' => $assignees->pluck('unit')->filter()->unique()->values(),
            'created' => $item->created_at?->locale(app()->getLocale())->translatedFormat('d M Y'),
            'deadline' => $deadline ? Carbon::parse($deadline)->locale(app()->getLocale())->translatedFormat(
                $workspace !== 'project' && $item->due_at ? 'd M Y H:i' : 'd M Y'
            ) : null,
            'link' => $link,
        ] + match ($workspace) {
            'ticket' => ['priority' => $item->priority, 'sla' => $item->sla],
            'task' => ['priority' => $item->priority],
            'project' => ['deliverables' => $item->deliverables_count],
        };
    }
}
