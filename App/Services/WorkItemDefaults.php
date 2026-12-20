<?php

namespace App\Services;

use App\Domains\Project\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\WorkflowStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkItemDefaults
{
    public const DEFAULT_TICKET_NUMBER_FORMAT = 'TCK-{YYYY}{MM}{DD}-{####}';
    public const DEFAULT_TASK_NUMBER_FORMAT = 'TSK-{YYYY}{MM}{DD}-{####}';
    public const DEFAULT_PROJECT_NUMBER_FORMAT = 'PRJ-{YYYY}{MM}{DD}-{####}';

    public const NUMBER_FORMAT = '/^[A-Za-z0-9-]*(?:(?:\{YYYY\}|\{MM\}|\{DD\})[A-Za-z0-9-]*)*\{#{3,8}\}[A-Za-z0-9-]*$/D';

    public function __construct(private SettingsService $settings) {}

    public function status(string $type): string
    {
        return WorkflowStatus::normalize($this->settings->get('defaults', $type.'_default_status', WorkflowStatus::default()));
    }

    public function priority(string $type): string
    {
        $value = $this->settings->get('defaults', 'default_priority', 'medium');
        if (! in_array($value, ['low', 'medium', 'high'], true)) {
            $value = 'medium';
        }

        return $value === 'medium' && $type === 'task' ? 'normal' : $value;
    }

    public function ticketDeadline(): string
    {
        return now(config('app.timezone'))->addHours((int) $this->settings->get('defaults', 'default_sla_hours', 24))->toDateString();
    }

    public function number(string $type, string $table): ?string
    {
        $format = $this->settings->get('defaults', $type.'_numbering_format');
        if (! is_string($format)) {
            return null;
        }

        return $this->allocateNumber($type, $table, $format, now(config('app.timezone')));
    }

    public function allocateNumber(string $type, string $table, string $format, CarbonInterface $date): ?string
    {
        if (! preg_match(self::NUMBER_FORMAT, $format) || ! Schema::hasTable('work_item_sequences')) {
            return null;
        }

        $format = strtr($format, ['{YYYY}' => $date->format('Y'), '{MM}' => $date->format('m'), '{DD}' => $date->format('d')]);
        preg_match('/\{(#+)\}/', $format, $token);
        [$prefix, $suffix] = explode($token[0], $format, 2);
        $column = $type.'_no';
        $key = hash('sha256', $type.'|'.$prefix.'|'.$suffix);
        $items = DB::table($table);
        $sequence = DB::table('work_item_sequences');
        $hasLegacyNumber = $type === 'ticket' && Schema::hasColumn($table, 'legacy_ticket_no');

        return DB::transaction(function () use ($items, $sequence, $column, $key, $prefix, $suffix, $token, $hasLegacyNumber) {
            $sequence->insertOrIgnore(['key' => $key, 'value' => 0]);
            $current = (int) (clone $sequence)->where('key', $key)->lockForUpdate()->value('value');
            if ($current === 0) {
                $pattern = '/^'.preg_quote($prefix, '/').'(\d+)'.preg_quote($suffix, '/').'$/iD';
                foreach ((clone $items)->where($column, 'like', $prefix.'%'.$suffix)->select($column)->cursor() as $item) {
                    if (preg_match($pattern, $item->{$column}, $matches)) {
                        $current = max($current, (int) $matches[1]);
                    }
                }
            }
            do {
                $current++;
                $number = $prefix.str_pad((string) $current, strlen($token[1]), '0', STR_PAD_LEFT).$suffix;
            } while ((clone $items)->where($column, $number)
                ->when($hasLegacyNumber, fn ($query) => $query->orWhere('legacy_ticket_no', $number))
                ->exists());
            $sequence->where('key', $key)->update(['value' => $current]);

            return $number;
        }, 3);
    }

    public function assignee(string $type, ?User $requester): ?int
    {
        $role = $this->settings->get('defaults', 'auto_assign_role');
        if (! $this->settings->get('defaults', 'auto_assign_enabled') || ! $role || ! $requester) {
            return null;
        }
        $users = User::query()->whereHas('roles', fn ($query) => $query->where('name', $role)->where('guard_name', 'web'))
            ->whereKeyNot($requester->id)
            ->where('unit', $requester->unit)
            ->orderBy('id');
        if ($this->settings->get('defaults', 'auto_assign_strategy') === 'least_load') {
            [$model, $column] = match ($type) {
                'ticket' => [Ticket::class, 'assigned_id'], 'task' => [Task::class, 'assignee_id'], 'project' => [Project::class, 'assigned_id'],
            };
            $load = $model::query()->selectRaw('count(*)')->whereColumn($column, 'users.id')
                ->whereNotIn('status', [...WorkflowStatus::equivalents(WorkflowStatus::DONE), ...WorkflowStatus::equivalents(WorkflowStatus::CANCELLED)]);

            return $users->reorder()->orderBy($load)->orderBy('id')->value('id');
        }
        $key = 'work-item-round-robin:'.hash('sha256', json_encode([$type, $role, $requester->unit]));

        return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $users) {
            $id = (clone $users)->where('id', '>', (int) Cache::get($key))->value('id') ?? $users->value('id');
            if ($id) {
                Cache::forever($key, $id);
            }

            return $id;
        });
    }
}
