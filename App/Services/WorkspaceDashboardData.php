<?php

namespace App\Services;

use App\Domains\Project\Models\Project;
use App\Domains\Task\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\SlaClock;
use App\Support\UnitVisibility;
use App\Support\UserUnitOptions;
use App\Support\WorkflowStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkspaceDashboardData
{
    public const TYPES = ['ticket', 'task', 'project'];

    public function query(string $type, User $viewer): Builder
    {
        return match ($type) {
            'ticket' => UnitVisibility::scopeTickets(Ticket::query(), $viewer),
            'task' => UnitVisibility::scopeTasks(Task::query(), $viewer),
            'project' => UnitVisibility::scopeProjects(Project::query(), $viewer),
        };
    }

    public function deadlineColumns(string $type): array
    {
        return match ($type) {
            'ticket' => ['due_date', 'due_at'],
            'task' => [Schema::hasColumn('tasks', 'due_date') ? 'due_date' : 'end_date', 'due_at'],
            'project' => ['end_date', null],
        };
    }

    public function forWorkspace(string $type, User $viewer, bool $includeRecentRatings = true): array
    {
        $query = $this->query($type, $viewer);
        [$date, $timestamp] = $this->deadlineColumns($type);

        $now = CarbonImmutable::now();
        $counts = WorkflowStatus::countStatuses($query);
        $total = array_sum($counts);
        $done = $counts[WorkflowStatus::DONE];
        $active = $total - $done - $counts[WorkflowStatus::CANCELLED];
        $activeQuery = $this->activeQuery($query);
        $schedule = $this->schedule($activeQuery, $type, $type.'_no', $date, $timestamp, $now);
        $statuses = [];
        foreach (WorkflowStatus::labels() as $status => $label) {
            $statuses[] = ['key' => $status, 'label' => $label, 'count' => $counts[$status]];
        }

        $details = $type === 'ticket' ? [
            'priorities' => $this->ticketPriorities($activeQuery),
            'resolutionSla' => $this->ticketResolutionSla($query, $now),
            'ratings' => $this->ticketRatings($query, $includeRecentRatings),
        ] : [
            'timeline' => [
                'overdue' => $schedule['overdue'],
                'soon' => $schedule['soon'],
                'later' => $schedule['scheduled'] - $schedule['overdue'] - $schedule['soon'],
                'unscheduled' => $active - $schedule['scheduled'],
            ],
        ];

        return [
            'workspace' => $type,
            'dateLabel' => $now->translatedFormat('D, d M Y'),
            'summary' => ['total' => $total, 'active' => $active, 'done' => $done, 'overdue' => $schedule['overdue']],
            'statuses' => $statuses,
            'deadlines' => $schedule['items'],
            'activity' => $this->activity($query, $now, includeCompleted: $type !== 'project'),
            'organization' => RoleHelpers::userIsSuperAdmin($viewer) ? $this->organization($query, $type, $counts) : null,
            ...$details,
        ];
    }

    public function organization(Builder $query, string $type, ?array $counts = null, ?string $slaAsOf = null): array
    {
        $owner = match ($type) {
            'ticket' => 'requester_id',
            'task' => 'created_by',
            'project' => 'COALESCE(requester_id, created_by)',
        };
        $scope = (clone $query)->reorder()->select('status')->selectRaw($owner.' as owner_id');
        if ($slaAsOf !== null) {
            $scope->selectRaw(SlaClock::expression($scope, $type).' as sla_result', [$slaAsOf]);
        }
        $location = "COALESCE(NULLIF(TRIM(report_owner.unit), ''), '')";
        $rows = DB::query()->fromSub($scope->toBase(), 'work_items')
            ->leftJoin('users as report_owner', 'report_owner.id', '=', 'work_items.owner_id')
            ->selectRaw($location.' as location, work_items.status, COUNT(*) as total')
            ->groupByRaw($location.', work_items.status')
            ->when($slaAsOf !== null, fn ($rows) => $rows->addSelect('sla_result')->groupBy('sla_result'))->get();
        $locations = [];
        $useGroupedStatuses = $counts === null;
        $counts ??= array_fill_keys(WorkflowStatus::all(), 0);
        foreach ($rows as $row) {
            $name = $row->location;
            $locations[$name] ??= [
                'name' => $name !== '' ? $name : __('No unit or plant assigned'),
                'kind' => $name === '' ? 'unknown' : (UserUnitOptions::isPlant($name) ? 'plant' : 'unit'),
                'total' => 0, 'done' => 0, 'active' => 0,
            ];
            $locations[$name]['total'] += (int) $row->total;
            $status = WorkflowStatus::normalize($row->status);
            if ($useGroupedStatuses) {
                $counts[$status] += (int) $row->total;
            }
            if ($slaAsOf !== null) {
                $result = $row->sla_result;
                $locations[$name]['sla'][$result] = ($locations[$name]['sla'][$result] ?? 0) + (int) $row->total;
            }
            if ($status === WorkflowStatus::DONE) {
                $locations[$name]['done'] += (int) $row->total;
            } elseif ($status !== WorkflowStatus::CANCELLED) {
                $locations[$name]['active'] += (int) $row->total;
            }
        }
        return [
            'sla' => $slaAsOf !== null,
            'locations' => collect($locations)->sortByDesc('total')->values()->all(),
            'statuses' => collect(WorkflowStatus::labels())->map(fn ($label, $key) => [
                'key' => $key, 'label' => $label, 'count' => $counts[$key] ?? 0,
            ])->values()->all(),
        ];
    }

    private function activeQuery(Builder $query): Builder
    {
        return (clone $query)->where(fn (Builder $rows) => $rows->whereNull('status')
            ->orWhereNot(fn (Builder $closed) => WorkflowStatus::filterStatus($closed, WorkflowStatus::DONE)
                ->orWhere(fn (Builder $cancelled) => WorkflowStatus::filterStatus($cancelled, WorkflowStatus::CANCELLED))));
    }

    private function schedule(
        Builder $query,
        string $type,
        string $number,
        string $date,
        ?string $timestamp,
        CarbonImmutable $now,
    ): array {
        $limit = $now->startOfDay()->addDays(7);
        $before = (clone $query)->where(fn (Builder $rows) => $this->deadlineBefore($rows, $date, $timestamp, $limit));
        $overdue = (clone $before)->where(fn (Builder $rows) => $this->deadlineBefore($rows, $date, $timestamp, $now))->count();
        $soon = $type !== 'ticket' ? (clone $before)->count() - $overdue : null;
        $scheduled = $type !== 'ticket'
            ? (clone $query)->where(function (Builder $rows) use ($date, $timestamp) {
                $rows->whereNotNull($date);
                if ($timestamp) {
                    $rows->orWhereNotNull($timestamp);
                }
            })->count()
            : null;

        // Date-only deadlines expire at the end of the day.
        if ($timestamp) {
            $before->orderByRaw("DATE(COALESCE($timestamp, $date))")
                ->orderByRaw("CASE WHEN $timestamp IS NULL THEN 1 ELSE 0 END")
                ->orderBy($timestamp);
        } else {
            $before->orderBy($date);
        }

        $columns = ['id', $number, 'title', 'status', $date];
        if ($timestamp) {
            $columns[] = $timestamp;
        }
        if ($type !== 'ticket') {
            $columns[] = 'public_slug';
        }

        $items = $before->orderBy('id')->limit(5)->get($columns)
            ->map(function (Model $item) use ($type, $number, $date, $timestamp, $now) {
                $time = $timestamp ? $item->getAttribute($timestamp) : null;
                $deadline = $time ? CarbonImmutable::parse($time) : CarbonImmutable::parse($item->getAttribute($date))->endOfDay();
                $status = $item->status;

                return [
                    'id' => $item->getKey(),
                    'number' => $item->getAttribute($number),
                    'title' => $item->title,
                    'statusLabel' => WorkflowStatus::label($status),
                    'date' => $deadline->translatedFormat($time ? 'd M Y, H:i' : 'd M Y'),
                    'overdue' => $deadline->lt($now),
                    'url' => $this->detailUrl($type, $item),
                ];
            });

        return [
            'overdue' => $overdue,
            'soon' => $soon,
            'scheduled' => $scheduled,
            'items' => $items,
        ];
    }

    private function deadlineBefore(Builder $query, string $date, ?string $timestamp, CarbonImmutable $limit): Builder
    {
        if (! $timestamp) {
            return $query->where($date, '<', $limit->toDateString());
        }

        return $query->where($timestamp, '<', $limit)
            ->orWhere(fn (Builder $fallback) => $fallback->whereNull($timestamp)->where($date, '<', $limit->toDateString()));
    }

    public function detailUrl(string $type, Model $item): string
    {
        $locale = ['locale' => request()->route('locale') ?? app()->getLocale()];

        return match ($type) {
            'ticket' => $item->ticket_no
                ? route('tickets.report.detail.view', $locale + ['ticket' => $item->ticket_no], false)
                : route('tickets.show', $locale + ['ticket' => $item->getKey()], false),
            'task' => $item->public_slug
                ? route('tasks.show', $locale + ['taskSlug' => $item->public_slug], false)
                : route('tasks.view', $locale + ['task' => $item->getKey()], false),
            'project' => route('projects.show', $locale + ['project' => $item->public_slug ?: $item->getKey()], false),
        };
    }

    private function ticketPriorities(Builder $query): array
    {
        $counts = ['high' => 0, 'medium' => 0, 'low' => 0, 'other' => 0];
        $rows = (clone $query)->select('priority')->selectRaw('COUNT(*) AS aggregate')->groupBy('priority')->toBase()->get();
        foreach ($rows as $row) {
            $priority = strtolower((string) $row->priority);
            $counts[array_key_exists($priority, $counts) ? $priority : 'other'] += (int) $row->aggregate;
        }

        return $counts;
    }

    private function ticketRatings(Builder $tickets, bool $includeRecent): array
    {
        if (! Schema::hasTable('ticket_feedback')) {
            return ['count' => 0, 'average' => null, ...($includeRecent ? ['recent' => []] : [])];
        }

        $rated = (clone $tickets)
            ->join('ticket_feedback', 'ticket_feedback.ticket_id', '=', 'tickets.id')
            ->whereBetween('ticket_feedback.rating', [1, 5]);
        $summary = (clone $rated)->selectRaw('COUNT(*) AS total, AVG(ticket_feedback.rating) AS average')->toBase()->first();
        $ratings = [
            'count' => (int) $summary->total,
            'average' => $summary->average === null ? null : round((float) $summary->average, 1),
        ];
        if (! $includeRecent) {
            return $ratings;
        }

        $recent = $rated->leftJoin('users as reviewers', 'reviewers.id', '=', 'ticket_feedback.user_id')
            ->select([
                'tickets.id', 'tickets.ticket_no', 'tickets.title', 'ticket_feedback.rating',
                'reviewers.first_name as reviewer_first_name', 'reviewers.last_name as reviewer_last_name',
            ])
            ->selectRaw('COALESCE(ticket_feedback.updated_at, ticket_feedback.created_at) AS rated_at');
        if (Schema::hasColumn('ticket_feedback', 'hide_name')) {
            $recent->addSelect('ticket_feedback.hide_name');
        }

        $recent = $recent->orderByDesc('rated_at')
            ->orderByDesc('tickets.id')
            ->limit(12)
            ->get()
            ->map(function (Ticket $ticket): array {
                $date = $ticket->rated_at ? CarbonImmutable::parse($ticket->rated_at) : null;
                $anonymous = (bool) $ticket->hide_name;
                $name = trim($ticket->reviewer_first_name.' '.$ticket->reviewer_last_name);

                return [
                    'id' => $ticket->id,
                    'number' => $ticket->ticket_no ?: '#'.$ticket->id,
                    'title' => $ticket->title,
                    'reviewer' => $anonymous || $name === '' ? null : $name,
                    'anonymous' => $anonymous,
                    'rating' => (int) $ticket->rating,
                    'date' => $date?->translatedFormat('d M Y, H:i'),
                    'datetime' => $date?->toIso8601String(),
                    'url' => $this->detailUrl('ticket', $ticket).'#ticket-review',
                ];
            });

        return $ratings + ['recent' => $recent];
    }

    private function ticketResolutionSla(Builder $query, CarbonImmutable $now): array
    {
        $sla = SlaClock::expression($query, 'ticket');
        $rows = WorkflowStatus::filterStatus(clone $query, WorkflowStatus::DONE)
            ->selectRaw("CASE WHEN completed_at IS NULL THEN 'missing' ELSE ($sla) END AS sla_status, COUNT(*) AS aggregate", [$now])
            ->selectRaw('COUNT(CASE WHEN closed_without_work = 1 THEN 1 END) AS closed_without_work')
            ->groupBy('sla_status')->toBase()->get()->keyBy('sla_status');

        return [
            'met' => (int) ($rows['met']->aggregate ?? 0),
            'breached' => (int) ($rows['breached']->aggregate ?? 0),
            'missing' => (int) ($rows['missing']->aggregate ?? 0),
            'closedWithoutWork' => (int) $rows->sum('closed_without_work'),
        ];
    }

    private function activity(Builder $query, CarbonImmutable $now, bool $includeCompleted): array
    {
        $start = $now->startOfMonth()->subMonths(5);
        $months = array_map(fn (int $offset) => $start->addMonths($offset), range(0, 5));
        $created = $this->monthlyCounts(clone $query, 'created_at', $months, $now);
        $completed = $includeCompleted
            ? $this->monthlyCounts(WorkflowStatus::filterStatus(clone $query, WorkflowStatus::DONE), 'completed_at', $months, $now)
            : null;

        return array_map(fn (CarbonImmutable $month, int $index) => [
            'key' => $month->format('Y-m'),
            'month' => $month->translatedFormat('M'),
            'label' => $month->translatedFormat('F Y'),
            'created' => (int) $created->{"month_$index"},
            ...($completed ? ['completed' => (int) $completed->{"month_$index"}] : []),
        ], $months, array_keys($months));
    }

    private function monthlyCounts(Builder $query, string $column, array $months, CarbonImmutable $now): object
    {
        $query = $query->toBase()->whereBetween($column, [$months[0], $now]);
        foreach ($months as $index => $month) {
            $query->selectRaw(
                "SUM(CASE WHEN $column >= ? AND $column < ? THEN 1 ELSE 0 END) AS month_$index",
                [$month, $month->addMonth()],
            );
        }

        return $query->first();
    }
}
