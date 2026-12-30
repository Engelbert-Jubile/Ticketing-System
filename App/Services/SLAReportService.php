<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\SlaClock;
use App\Support\UnitVisibility;
use App\Support\WorkflowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SLAReportService
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 100;

    private const EXPORT_LIMIT = 5000;

    public function fetch(string $type, array $filters, bool $paginate = true, bool $limitExport = true): array
    {
        $viewer = User::find($filters['viewer_id'] ?? 0);
        abort_unless($viewer, 403);
        $entity = $type;
        $query = $this->visibleQuery($entity, $viewer);
        $number = $entity.'_no';
        $this->applyCommonFilters($query, $filters, 'created_at', ['title', 'description', $number]);
        $expression = SlaClock::expression($query, $entity);
        $asOf = now()->startOfSecond();
        $clock = $asOf->toDateTimeString();
        $status = $filters['sla_status'] ?? '';
        if (in_array($status, ['missing', 'met', 'pending', 'breached'], true)) {
            $query->whereRaw("({$expression}) = ?", [$clock, $status]);
        }

        // Aggregate the complete filtered dataset before pagination or export limits.
        $aggregate = (clone $query)->withoutEagerLoads()->selectRaw("{$expression} AS sla_result", [$clock]);
        $counts = DB::query()->fromSub($aggregate->toBase(), 'sla_items')
            ->selectRaw('sla_result, COUNT(*) AS aggregate')->groupBy('sla_result')->pluck('aggregate', 'sla_result');
        $stats = ['total' => 0, 'met' => 0, 'pending' => 0, 'breached' => 0, 'missing' => 0];
        foreach ($counts as $key => $count) {
            $stats[$key] = (int) $count;
            $stats['total'] += (int) $count;
        }
        $stats['met_percent'] = $stats['total'] ? round($stats['met'] / $stats['total'] * 100, 1) : 0;
        $stats['export_limit'] = self::EXPORT_LIMIT;

        $recordsQuery = (clone $query)->orderByDesc('created_at')->orderByDesc('id');
        $mapper = fn ($item) => $this->mapItem($item, $entity, $asOf);
        $records = $paginate
            ? $recordsQuery->paginate($this->perPage($filters))->withQueryString()->through($mapper)
            : $recordsQuery->when($limitExport, fn ($query) => $query->limit(self::EXPORT_LIMIT))->get()->map($mapper);

        return [
            'records' => $records,
            'stats' => $stats,
            'organization' => $paginate && \App\Support\RoleHelpers::userIsSuperAdmin($viewer)
                ? app(WorkspaceDashboardData::class)->organization($query, $entity, slaAsOf: $clock) : null,
        ];
    }

    public function findDetail(string $type, int $id, User $viewer): ?array
    {
        $entity = $type;
        $item = $this->visibleQuery($entity, $viewer)->find($id);
        if (! $item) {
            return null;
        }
        $detail = [
            'type' => $entity,
            'summary' => $this->mapItem($item, $entity),
            'description' => app(WorkItemDescriptionImages::class)->forPdf((string) $item->description, $item),
        ];
        if ($entity === 'ticket') {
            return $detail + [
                'requester' => $this->displayUserName($item->requester),
                'assignee' => $detail['summary']['assignee'],
                'assigned' => $item->assignedUsers->map(fn ($user) => $this->displayUserName($user))->all(),
            ] + app(TicketLifecycle::class)->history($item, forPdf: true);
        }
        return $detail;
    }

    private function mapItem($item, string $type, ?Carbon $asOf = null): array
    {
        return match ($type) {
            'task' => $this->mapTask($item, $asOf),
            'project' => $this->mapProject($item, $asOf),
            default => $this->mapTicket($item, $asOf),
        };
    }

    private function visibleQuery(string $type, User $viewer): Builder
    {
        return match ($type) {
            'task' => UnitVisibility::scopeTasks(Task::query(), $viewer)->with('assignee'),
            'project' => UnitVisibility::scopeProjects(Project::query(), $viewer)->with('user'),
            default => UnitVisibility::scopeTickets(Ticket::query(), $viewer)->with('requester', 'assignee', 'assignedUsers'),
        };
    }

    protected function applyCommonFilters(Builder $query, array $filters, string $column = 'created_at', array $searchColumns = []): void
    {
        if (! empty($filters['from'])) {
            $from = $this->parseDate($filters['from'], true);
            if ($from) {
                $query->whereDate($column, '>=', $from);
            }
        }
        if (! empty($filters['to'])) {
            $to = $this->parseDate($filters['to'], false);
            if ($to) {
                $query->whereDate($column, '<=', $to);
            }
        }
        if ($searchColumns && filled($filters['q'] ?? null)) {
            $search = $filters['q'];
            $query->where(function (Builder $q) use ($search, $searchColumns) {
                foreach ($searchColumns as $index => $col) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $q->{$method}($col, 'like', "%{$search}%");
                }
            });
        }
    }

    protected function perPage(array $filters): int
    {
        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);

        return max(1, min(self::MAX_PER_PAGE, $perPage));
    }

    protected function mapTicket(Ticket $ticket, ?Carbon $asOf = null): array
    {
        $status = WorkflowStatus::normalize((string) $ticket->status);
        [$due, $finished] = SlaClock::dates($ticket, 'ticket');
        $sla = $this->evaluateSla($due, $finished, $ticket->created_at, $status, $asOf);
        $sla['label'] = match ($ticket->sla) {
            'ontime' => __('On Time'),
            'late' => __('Late'),
            default => '-',
        };
        if ($status === WorkflowStatus::CANCELLED) {
            $sla['status'] = 'missing';
            $sla['delta_human'] = '-';
            $sla['delta_minutes'] = null;
        }

        return [
            'id' => $ticket->id, 'number' => $ticket->ticket_no, 'title' => $ticket->title, 'status' => WorkflowStatus::label($status), 'status_code' => WorkflowStatus::code($status),
            'priority' => $ticket->priority, 'assignee' => $ticket->assignees_label ?: $this->displayUserName($ticket->assignee), 'requester' => $this->displayUserName($ticket->requester),
            'created_at' => $this->presentDateTime($ticket->created_at),
            'deadline' => $this->presentDateTime($due), 'completed_at' => $this->presentDateTime($finished), 'duration' => $this->formatDurationMinutes($this->calculateDurationMinutes($ticket->created_at, $finished)), 'sla' => $sla,
            'detail_pdf_url' => route('sla.detail.download', ['locale' => app()->getLocale(), 'type' => 'ticket', 'id' => $ticket->id]),
        ];
    }

    protected function mapTask(Task $task, ?Carbon $asOf = null): array
    {
        $status = WorkflowStatus::normalize((string) $task->status);
        [$due, $finished] = SlaClock::dates($task, 'task');
        $sla = $this->evaluateSla($due, $finished, $task->created_at, $status, $asOf);

        return [
            'id' => $task->id, 'number' => $task->task_no, 'title' => $task->title, 'status' => WorkflowStatus::label($status), 'status_code' => WorkflowStatus::code($status),
            'assignee' => $this->displayUserName($task->assignee),
            'created_at' => $this->presentDateTime($task->created_at), 'deadline' => $this->presentDateTime($due), 'completed_at' => $this->presentDateTime($finished),
            'duration' => $this->formatDurationMinutes($this->calculateDurationMinutes($task->created_at, $finished)), 'sla' => $sla,
            'detail_pdf_url' => route('tasks.sla.detail.download', ['locale' => request()->route('locale') ?? app()->getLocale(), 'type' => 'task', 'id' => $task->id]),
        ];
    }

    protected function mapProject($project, ?Carbon $asOf = null): array
    {
        $status = WorkflowStatus::normalize((string) $project->status);
        [$due, $finished] = SlaClock::dates($project, 'project');
        $sla = $this->evaluateSla($due, $finished, $project->created_at, $status, $asOf);

        return [
            'id' => $project->id, 'number' => $project->project_no, 'title' => $project->title, 'status' => WorkflowStatus::label($status), 'status_code' => WorkflowStatus::code($status),
            'owner' => $this->displayUserName($project->user),
            'created_at' => $this->presentDateTime($project->created_at), 'deadline' => $this->presentDateTime($due), 'completed_at' => $this->presentDateTime($finished),
            'duration' => $this->formatDurationMinutes($this->calculateDurationMinutes($project->created_at, $finished)), 'sla' => $sla,
            'detail_pdf_url' => route('projects.sla.detail.download', ['locale' => request()->route('locale') ?? app()->getLocale(), 'type' => 'project', 'id' => $project->id]),
        ];
    }

    protected function evaluateSla(?Carbon $target, ?Carbon $actual, ?Carbon $started, string $status, ?Carbon $asOf = null): array
    {
        $now = $asOf ?? now()->startOfSecond();
        $res = ['status' => 'missing', 'label' => __('SLA not set'), 'delta_minutes' => null, 'delta_human' => '—', 'target' => $this->presentDateTime($target), 'actual' => $this->presentDateTime($actual), 'duration' => $this->formatDurationMinutes($this->calculateDurationMinutes($started, $actual ?: $now))];
        if (! $target) {
            return $res;
        }
        $effActual = $actual;
        if ($effActual) {
            $diff = $effActual->diffInMinutes($target, false);
            $res['status'] = $diff >= 0 ? 'met' : 'breached';
            $res['label'] = $diff >= 0 ? __('SLA met') : __('Overdue by :duration', ['duration' => $this->formatDurationMinutes(abs($diff))]);
            $res['delta_minutes'] = $diff;
            $res['delta_human'] = $diff >= 0 ? __('Early by :duration', ['duration' => $this->formatDurationMinutes($diff)]) : __('Overdue by :duration', ['duration' => $this->formatDurationMinutes(abs($diff))]);

            return $res;
        }
        $diff = $now->diffInMinutes($target, false);
        $res['status'] = $diff >= 0 ? 'pending' : 'breached';
        $res['label'] = $diff >= 0 ? __(':duration remaining', ['duration' => $this->formatDurationMinutes($diff)]) : __('Overdue by :duration', ['duration' => $this->formatDurationMinutes(abs($diff))]);
        $res['delta_minutes'] = $diff;
        $res['delta_human'] = $res['label'];

        return $res;
    }

    protected function displayUserName($user): ?string
    {
        if (! $user) {
            return null;
        }

return trim($user->display_name ?: $user->first_name.' '.$user->last_name ?: $user->name ?: $user->username ?: $user->email) ?: 'User #'.$user->id;
    }

    protected function presentDateTime(?Carbon $v): array
    {
        if (! $v) {
            return ['raw' => null, 'display' => '—', 'diff' => null];
        }

        $localized = $v->copy()->locale(app()->getLocale());

        return ['raw' => $v->toDateTimeString(), 'display' => $localized->translatedFormat('d M Y H:i'), 'diff' => $localized->diffForHumans()];
    }

    protected function formatDurationMinutes(?float $m): string
    {
        if ($m === null) {
            return '—';
        } $m = (int) round(abs($m));
        $d = intdiv($m, 1440);
        $m %= 1440;
        $h = intdiv($m, 60);
        $m %= 60;
        $p = [];
        if ($d > 0) {
            $p[] = trans_choice('{1} :count day|[0,*] :count days', $d);
        } if ($h > 0) {
            $p[] = trans_choice('{1} :count hour|[0,*] :count hours', $h);
        } if ($m > 0 || empty($p)) {
            $p[] = trans_choice('{1} :count minute|[0,*] :count minutes', $m);
        }

return implode(' ', $p);
    }

    protected function calculateDurationMinutes(?Carbon $s, ?Carbon $e): ?int
    {
        if (! $s || ! $e) {
            return null;
        }

return (int) round($s->diffInMinutes($e));
    }

    protected function parseDate(?string $v, bool $start): ?string
    {
        if (empty($v)) {
            return null;
        } try {
            $c = Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }

return $start ? $c->startOfDay()->toDateString() : $c->endOfDay()->toDateString();
    }
}
