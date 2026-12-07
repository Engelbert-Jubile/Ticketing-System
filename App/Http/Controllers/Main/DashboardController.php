<?php

namespace App\Http\Controllers\Main;

use App\Domains\Project\Models\Project;
use App\Domains\Task\Models\Task;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\UsageMetrics;
use App\Support\SlaClock;
use App\Support\UnitVisibility;
use App\Support\WorkflowStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('portal', ['locale' => $request->route('locale')]);
    }

    public function workspace(Request $request, UsageMetrics $usage): Response
    {
        $type = $request->route('workspaceDashboard');
        $viewer = $request->user();
        [$query, $number, $date, $timestamp] = match ($type) {
            'ticket' => [UnitVisibility::scopeTickets(Ticket::query(), $viewer), 'ticket_no', 'due_date', 'due_at'],
            'task' => [
                UnitVisibility::scopeTasks(Task::query(), $viewer),
                'task_no',
                Schema::hasColumn('tasks', 'due_date') ? 'due_date' : 'end_date',
                'due_at',
            ],
            'project' => [UnitVisibility::scopeProjects(Project::query(), $viewer), 'project_no', 'end_date', null],
        };

        $now = CarbonImmutable::now();
        $counts = WorkflowStatus::countStatuses($query);
        $total = array_sum($counts);
        $done = $counts[WorkflowStatus::DONE];
        $active = $total - $done - $counts[WorkflowStatus::CANCELLED];
        $activeQuery = $this->activeQuery($query);
        $schedule = $this->schedule($activeQuery, $type, $number, $date, $timestamp, $now);
        $statuses = [];
        foreach (WorkflowStatus::labels() as $status => $label) {
            $statuses[] = ['key' => $status, 'label' => $label, 'count' => $counts[$status]];
        }

        $details = $type === 'ticket' ? [
            'priorities' => $this->ticketPriorities($activeQuery),
            'resolutionSla' => $this->ticketResolutionSla($query, $now),
            'ratings' => $this->ticketRatings($query),
        ] : [
            'timeline' => [
                'overdue' => $schedule['overdue'],
                'soon' => $schedule['soon'],
                'later' => $schedule['scheduled'] - $schedule['overdue'] - $schedule['soon'],
                'unscheduled' => $active - $schedule['scheduled'],
            ],
        ];

        $usage->recordDashboardVisit($request);

        return Inertia::render('Dashboard/Index', [
            'workspace' => $type,
            'dateLabel' => $now->translatedFormat('D, d M Y'),
            'summary' => ['total' => $total, 'active' => $active, 'done' => $done, 'overdue' => $schedule['overdue']],
            'statuses' => $statuses,
            'deadlines' => $schedule['items'],
            'activity' => $this->activity($query, $now, includeCompleted: $type !== 'project'),
            ...$details,
        ]);
    }

    public function portal(): Response
    {
        $labels = __('server_room.portal');
        $locale = request()->route('locale') ?? app()->getLocale();
        $labels = is_array($labels) ? $labels : [];
        $serverRoom = [
            'title' => $labels['title'] ?? ($locale === 'id' ? 'Suhu Ruang Server' : 'Server Room Temp'),
            'description' => $labels['description'] ?? ($locale === 'id'
                ? 'Catat suhu harian beserta foto bukti pengecekan.'
                : 'Log daily temperature checks with photo evidence.'),
            'open' => $labels['open'] ?? ($locale === 'id' ? 'Buka laporan' : 'Open report'),
            'href' => routeLocale('server-room.index', absolute: false),
        ];

        return Inertia::render('Portal', ['serverRoom' => $serverRoom]);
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

    private function detailUrl(string $type, Model $item): string
    {
        return match ($type) {
            'ticket' => $item->ticket_no
                ? routeLocale('tickets.report.detail.view', ['ticket' => $item->ticket_no], false)
                : routeLocale('tickets.show', ['ticket' => $item->getKey()], false),
            'task' => $item->public_slug
                ? routeLocale('tasks.show', ['taskSlug' => $item->public_slug], false)
                : routeLocale('tasks.view', ['task' => $item->getKey()], false),
            'project' => routeLocale('projects.show', ['project' => $item->public_slug ?: $item->getKey()], false),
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

    private function ticketRatings(Builder $tickets): array
    {
        if (! Schema::hasTable('ticket_feedback')) {
            return ['count' => 0, 'average' => null, 'recent' => []];
        }

        $rated = (clone $tickets)
            ->join('ticket_feedback', 'ticket_feedback.ticket_id', '=', 'tickets.id')
            ->whereBetween('ticket_feedback.rating', [1, 5]);
        $summary = (clone $rated)->selectRaw('COUNT(*) AS total, AVG(ticket_feedback.rating) AS average')->toBase()->first();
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

        return [
            'count' => (int) $summary->total,
            'average' => $summary->average === null ? null : round((float) $summary->average, 1),
            'recent' => $recent,
        ];
    }

    private function ticketResolutionSla(Builder $query, CarbonImmutable $now): array
    {
        $sla = SlaClock::expression($query, 'ticket');
        $rows = WorkflowStatus::filterStatus(clone $query, WorkflowStatus::DONE)
            ->selectRaw("CASE WHEN completed_at IS NULL THEN 'missing' ELSE ($sla) END AS sla_status, COUNT(*) AS aggregate", [$now])
            ->groupBy('sla_status')->toBase()->pluck('aggregate', 'sla_status');

        return [
            'met' => (int) ($rows['met'] ?? 0),
            'breached' => (int) ($rows['breached'] ?? 0),
            'missing' => (int) ($rows['missing'] ?? 0),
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
