<?php

namespace App\Support;

use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class UnitVisibility
{
    public static function requiresRestriction(?User $user): bool
    {
        return ! RoleHelpers::userIsSuperAdmin($user);
    }

    public static function scopeTickets(Builder $query, ?User $user): Builder
    {
        if (! self::requiresRestriction($user)) {
            return $query;
        }

        $id = (int) $user?->id;

        return $id > 0 ? $query->where(fn (Builder $items) => $items
            ->where('requester_id', $id)
            ->orWhere('agent_id', $id)
            ->orWhere('assigned_id', $id)
            ->orWhereHas('assignedUsers', fn (Builder $users) => $users->where('users.id', $id)))
            : $query->whereRaw('1 = 0');
    }

    public static function scopeTasks(Builder $query, ?User $user): Builder
    {
        if (! self::requiresRestriction($user)) {
            return $query;
        }

        $id = (int) $user?->id;
        if ($id <= 0) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $items) use ($id) {
            $items->where('assignee_id', $id)->orWhere('created_by', $id);
            $column = $items->qualifyColumn('assigned_to');
            $driver = $items->getConnection()->getDriverName();

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $items->orWhereRaw("JSON_CONTAINS(IF(JSON_VALID({$column}), {$column}, '[]'), ?) OR JSON_CONTAINS(IF(JSON_VALID({$column}), {$column}, '[]'), ?)", [
                    json_encode($id), json_encode((string) $id),
                ]);
            } elseif ($driver === 'sqlite') {
                $items->orWhereRaw("EXISTS (SELECT 1 FROM json_each(CASE WHEN json_valid({$column}) THEN {$column} ELSE '[]' END) WHERE json_each.value IN (?, ?))", [$id, (string) $id]);
            } else {
                $items->orWhereJsonContains($column, $id)->orWhereJsonContains($column, (string) $id);
            }
        });
    }

    public static function scopeProjects(Builder $query, ?User $user): Builder
    {
        if (! self::requiresRestriction($user)) {
            return $query;
        }

        $id = (int) $user?->id;
        if ($id <= 0) {
            return $query->whereRaw('1 = 0');
        }

        static $columns = null;
        $columns ??= Schema::getColumnListing('projects');

        return $query->where(fn (Builder $items) => $items
            ->where('created_by', $id)
            ->orWhere('requester_id', $id)
            ->when(in_array('agent_id', $columns, true), fn (Builder $items) => $items->orWhere('agent_id', $id))
            ->when(in_array('assigned_id', $columns, true), fn (Builder $items) => $items->orWhere('assigned_id', $id))
            ->orWhereHas('pics', fn (Builder $pics) => $pics->where('user_id', $id)));
    }

    public static function scopeWorkflowTickets(Builder $query, ?User $user): Builder
    {
        return self::scopeTickets($query, $user);
    }

    public static function scopeWorkflowTasks(Builder $query, ?User $user): Builder
    {
        return self::scopeTasks($query, $user);
    }

    public static function scopeWorkflowSubjects(Builder $query, ?User $user, string $model): Builder
    {
        return match ($model) {
            Ticket::class => self::scopeTickets($query, $user),
            Task::class => self::scopeTasks($query, $user),
            Project::class => self::scopeProjects($query, $user),
        };
    }

    public static function ensureTicketAccess(?User $user, Ticket $ticket): void
    {
        self::ensureAccess($user, $ticket, Ticket::class);
    }

    public static function ensureTaskAccess(?User $user, Task $task): void
    {
        self::ensureAccess($user, $task, Task::class);
    }

    public static function ensureProjectAccess(?User $user, Project $project): void
    {
        self::ensureAccess($user, $project, Project::class);
    }

    private static function ensureAccess(?User $user, Model $item, string $model): void
    {
        if (! self::requiresRestriction($user)) {
            return;
        }

        // Route-bound archived records still use the same participant checks.
        abort_unless(self::scopeWorkflowSubjects($item->newModelQuery()->whereKey($item->getKey()), $user, $model)->exists(),
            403, __('Only the requester, owner or assigned team can open this item. Use Unit Reports to view your unit or plant.'));
    }
}
