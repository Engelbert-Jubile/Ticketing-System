<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\UnitVisibility;
use App\Support\WorkflowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkListService
{
    public function fetch(User $viewer, array $filters, bool $personal = false, bool $ranked = false)
    {
        return $this->query($viewer, $filters, $personal, $ranked)
            ->paginate(20)->withQueryString()->through(fn ($row) => $this->present($row, $filters['active_work'] ?? false));
    }

    public function suggest(User $viewer, array $filters): Collection
    {
        if (empty($filters['type']) && trim($filters['query'] ?? '') === '') {
            return collect();
        }

        return $this->query($viewer, $filters, false, true)->limit(7)->get()->map(function ($row) {
            $item = $this->present($row, false);

            return collect($item)->only(['id', 'type', 'number', 'title', 'status', 'status_label', 'url'])->all();
        });
    }

    private function query(User $viewer, array $filters, bool $personal, bool $ranked): QueryBuilder
    {
        $queries = [];
        $includeDescription = $filters['active_work'] ?? false;
        $keyword = trim($filters['query'] ?? '');
        $terms = $ranked ? $this->terms($keyword) : [];
        foreach (app(WorkspaceAccess::class)->visible($viewer) as $type) {
            if (($filters['type'] ?? '') && $filters['type'] !== $type) {
                continue;
            }
            $query = match ($type) {
                'ticket' => UnitVisibility::scopeTickets(Ticket::query(), $viewer),
                'task' => UnitVisibility::requiresRestriction($viewer)
                    ? UnitVisibility::scopeWorkflowTasks(Task::query(), $viewer)
                    : Task::query(),
                'project' => UnitVisibility::scopeProjects(Project::query(), $viewer),
            };
            $id = $viewer->id;
            $filterStatuses = function (array $statuses, bool $exclude = false) use ($query) {
                $exclude ? $query->whereNotIn('status', $statuses) : $query->whereIn('status', $statuses);
            };
            if ($personal) {
                if ($type === 'ticket') {
                    $query->where(fn ($q) => $q->where('requester_id', $id)->orWhere('agent_id', $id)->orWhere('assigned_id', $id)->orWhereHas('assignedUsers', fn ($u) => $u->where('users.id', $id)));
                } elseif ($type === 'task') {
                    $query->where(fn ($q) => $q->where('created_by', $id)->orWhere('assignee_id', $id)->orWhere(fn ($a) => $a->whereRaw('JSON_VALID(assigned_to)')->whereJsonContains('assigned_to', (int) $id)));
                } else {
                    $query->where(fn ($q) => $q->where('created_by', $id)->orWhere('requester_id', $id)->orWhere('agent_id', $id)->orWhere('assigned_id', $id)->orWhereHas('pics', fn ($p) => $p->where('user_id', $id)));
                }
            }
            $number = $type.'_no';
            if ($keyword !== '' && ! $ranked) {
                $query->where(fn ($b) => $b->where($number, 'like', '%'.$keyword.'%')->orWhere('title', 'like', '%'.$keyword.'%')->orWhere('description', 'like', '%'.$keyword.'%'));
            }
            if ($filters['status'] ?? '') {
                $filterStatuses(WorkflowStatus::equivalents($filters['status']));
            } elseif ($filters['active_work'] ?? false) {
                $filterStatuses(array_merge(WorkflowStatus::equivalents(WorkflowStatus::IN_PROGRESS), WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION)));
            } elseif ($personal) {
                $filterStatuses(['done', 'completed', 'complete', 'closed', 'cancelled', 'cancel', 'canc'], true);
            }
            $view = $filters['view'] ?? 'mine';
            if ($personal && $view === 'waiting') {
                $filterStatuses(WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION));
                $query->where(function ($b) use ($id, $type) {
                    $b->where($type === 'ticket' ? 'requester_id' : 'created_by', $id);
                    if ($type === 'project') {
                        $b->orWhere('requester_id', $id);
                    }
                });
            }
            $day = fn ($column) => $query->getConnection()->getDriverName() === 'sqlite'
                ? "datetime({$column}, 'start of day', '+1 day', '-1 second')"
                : "TIMESTAMP(DATE({$column}), '23:59:59')";
            $due = match ($type) {
                'ticket' => 'COALESCE(due_at, '.$day('due_date').')',
                'project' => $day('end_date'),
                default => 'due_at',
            };
            $dueBindings = [];
            if ($type === 'task') {
                $taskDates = ['tasks.due_at'];
                if (Schema::hasColumn('tasks', 'due_date')) {
                    $taskDates[] = $day('tasks.due_date');
                }
                $taskDates[] = $day('tasks.end_date');
                $due = 'COALESCE('.implode(', ', $taskDates).')';
            }
            if ($personal && in_array($view, ['due', 'overdue'], true)) {
                $query->whereRaw($view === 'overdue' ? "{$due} < ?" : "{$due} BETWEEN ? AND ?",
                    array_merge($dueBindings, $view === 'overdue' ? [now()->toDateTimeString()] : [now()->toDateTimeString(), now()->addDay()->toDateTimeString()]));
            }
            $slug = $type === 'ticket' ? 'NULL' : 'public_slug';
            $priority = $type === 'project' ? 'NULL' : 'priority';
            $query->selectRaw("id, '{$type}' AS type, {$number} AS number, title, status, {$priority} AS priority, {$due} AS due_at, updated_at, {$slug} AS slug", $dueBindings);
            if ($includeDescription) {
                $query->addSelect('description');
            }
            if ($terms !== []) {
                $this->addSearchScore($query, $number, $terms);
            } elseif ($ranked && $keyword !== '') {
                $query->whereRaw('1 = 0');
            }
            $queries[] = $query->toBase();
        }
        if ($queries === []) {
            return DB::query()->selectRaw('1')->whereRaw('1 = 0');
        }

        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        $items = DB::query()->fromSub($union, 'work_items');
        if ($terms !== []) {
            $items->where('search_score', '>', 0)->orderByDesc('search_score');
        }

        if ($ranked && $keyword === '' && ! empty($filters['type'])) {
            return $items->orderByDesc('updated_at')->orderByDesc('id');
        }

        return $items
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at')
            ->orderByDesc('updated_at')->orderBy('type')->orderBy('id');
    }

    private function terms(string $query): array
    {
        preg_match_all('/[\pL\pN]+/u', mb_strtolower($query), $matches);

        return array_slice($matches[0] ?? [], 0, 8);
    }

    private function addSearchScore(Builder $query, string $number, array $terms): void
    {
        $title = 'LOWER(title)';
        $code = "REPLACE(REPLACE(LOWER({$number}), '-', ''), ' ', '')";
        $phrase = implode(' ', $terms);
        $identifier = implode('', $terms);
        $scores = ["CASE WHEN {$code} = ? THEN 150 WHEN {$title} = ? THEN 120 WHEN {$code} LIKE ? THEN 55 WHEN {$title} LIKE ? THEN 35 ELSE 0 END"];
        $bindings = [$identifier, $phrase, '%'.$identifier.'%', '%'.$phrase.'%'];

        foreach (array_unique($terms) as $term) {
            $contains = '%'.$term.'%';
            $similar = $this->similarPatterns($term);
            $fuzzy = $similar ? ' WHEN ('.implode(' OR ', array_fill(0, count($similar), "{$title} LIKE ?")).') THEN 4' : '';
            $scores[] = "CASE WHEN {$title} LIKE ? THEN 22 WHEN {$title} LIKE ? THEN 18 WHEN {$code} LIKE ? THEN 14 WHEN LOWER(description) LIKE ? THEN 7{$fuzzy} ELSE 0 END";
            array_push($bindings, $term.'%', $contains, $contains, $contains, ...$similar);
        }

        $query->selectRaw('('.implode(' + ', $scores).') AS search_score', $bindings);
    }

    private function similarPatterns(string $term): array
    {
        $letters = mb_str_split($term);
        $length = count($letters);
        if ($length < 4 || $length > 16 || ! preg_match('/^\pL+$/u', $term)) {
            return [];
        }

        $patterns = [];
        for ($i = 0; $i < $length; $i++) {
            $prefix = implode('', array_slice($letters, 0, $i));
            $suffix = implode('', array_slice($letters, $i + 1));
            $patterns[] = '%'.$prefix.'_'.$suffix.'%';
            if ($length >= 5) {
                $patterns[] = '%'.$prefix.$suffix.'%';
            }
            if ($i + 1 < $length) {
                $patterns[] = '%'.$prefix.$letters[$i].'_'.$suffix.'%';
                $patterns[] = '%'.$prefix.$letters[$i + 1].$letters[$i].implode('', array_slice($letters, $i + 2)).'%';
            }
        }

        return array_values(array_unique($patterns));
    }

    private function present(object $row, bool $includeDescription): object
    {
        unset($row->search_score);
        $row->status = WorkflowStatus::normalize($row->status);
        $row->status_label = WorkflowStatus::label($row->status);
        if ($includeDescription) {
            $row->description = strip_tags((string) $row->description);
            $row->updated_diff = $row->updated_at ? \Illuminate\Support\Carbon::parse($row->updated_at)->diffForHumans() : null;
        }
        $locale = app()->getLocale();
        $row->url = match ($row->type) {
            'task' => $row->slug ? route('tasks.show', ['locale' => $locale, 'taskSlug' => $row->slug]) : route('tasks.show.legacy', ['locale' => $locale, 'task' => $row->id]),
            'project' => $row->slug ? route('projects.show', ['locale' => $locale, 'project' => $row->slug]) : route('projects.show.legacy', ['locale' => $locale, 'project' => $row->id]),
            default => route('tickets.show', ['locale' => $locale, 'ticket' => $row->id]),
        };
        $row->overdue = $row->due_at && $row->due_at < now()->toDateTimeString() && ! in_array($row->status, [WorkflowStatus::DONE, WorkflowStatus::CANCELLED], true);
        $row->due_at = $row->due_at ? \Illuminate\Support\Carbon::parse($row->due_at)->toIso8601String() : null;

        return $row;
    }
}
