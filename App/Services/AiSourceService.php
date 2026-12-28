<?php

namespace App\Services;

use App\Models\KnowledgeEntry;
use App\Models\User;
use App\Support\WorkflowStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiSourceService
{
    public function __construct(private WorkspaceDashboardData $dashboard) {}

    public function find(User $user, string $message): array
    {
        $words = preg_split('/[^\pL\pN_-]+/u', Str::lower($message), -1, PREG_SPLIT_NO_EMPTY);
        $stopWords = ['ticket', 'tickets', 'tiket', 'task', 'tasks', 'tugas', 'project', 'projects', 'proyek', 'saya', 'yang', 'dan', 'apa', 'berapa',
            'tolong', 'untuk', 'dengan', 'bagaimana', 'ringkas', 'jelaskan', 'semua', 'pekerjaan', 'the', 'and', 'for', 'about', 'what', 'please',
            'show', 'status', 'summarize', 'summarise', 'summary', 'all', 'work'];
        $terms = array_slice(array_values(array_filter(array_unique($words), fn ($word) => mb_strlen($word) >= 3 && ! in_array($word, $stopWords, true))), 0, 8);
        if (! $terms) {
            return [];
        }
        $sources = [];
        foreach (app(WorkspaceAccess::class)->visible($user) as $workspace) {
            array_push($sources, ...$this->workItems($user, $workspace, $terms));
        }
        if (Schema::hasTable('knowledge_entries')) {
            $entries = KnowledgeEntry::visibleTo($user)->where('published', true)->where('kind', 'article')
                ->where(function ($query) use ($terms) {
                    foreach ($terms as $term) {
                        $query->orWhere('title', 'like', '%'.$term.'%')->orWhere('body', 'like', '%'.$term.'%');
                    }
                })->latest()->limit(3)->get();
            foreach ($entries as $entry) {
                $sources[] = [
                    'type' => 'guide',
                    'title' => $entry->title,
                    'text' => Str::limit(strip_tags((string) $entry->body), 2500),
                    'url' => route('knowledge.index', [
                        'locale' => request()->route('locale') ?? app()->getLocale(),
                        'q' => $entry->title,
                    ], false),
                ];
            }
        }

        return array_map(fn (array $source, int $i) => ['ref' => 'S'.($i + 1)] + $source, $sources, array_keys($sources));
    }

    private function workItems(User $user, string $workspace, array $terms): array
    {
        $number = $workspace.'_no';
        [$date, $timestamp] = $this->dashboard->deadlineColumns($workspace);
        $columns = ['id', $number, 'title', 'description', 'status', $date];
        if ($timestamp) {
            $columns[] = $timestamp;
        }
        if ($workspace !== 'ticket') {
            $columns[] = 'public_slug';
        }
        $references = array_values(array_filter($terms, fn ($term) => preg_match('/^(?:tck|tsk|prj)(?:-[\w-]+|\d+)$/iD', $term)));

        return $this->dashboard->query($workspace, $user)
            ->where(function ($query) use ($terms, $references, $number) {
                if ($references !== []) {
                    $query->whereIn(DB::raw('LOWER('.$number.')'), $references);

                    return;
                }
                foreach ($terms as $term) {
                    $query->orWhere($number, 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%');
                }
            })
            ->latest()
            ->orderByDesc('id')
            ->limit(3)
            ->get($columns)
            ->map(function (Model $item) use ($workspace, $number, $date, $timestamp): array {
                $dueAt = $timestamp ? $item->getAttribute($timestamp) : null;
                $due = $dueAt ?? $item->getAttribute($date);

                return [
                    'type' => $workspace,
                    'title' => $item->$number ? $item->$number.' · '.$item->title : $item->title,
                    'text' => Str::limit(strip_tags((string) $item->description), 1800),
                    'status' => WorkflowStatus::label($item->status),
                    'deadline' => $due ? CarbonImmutable::parse($due)->format($dueAt ? 'Y-m-d H:i' : 'Y-m-d') : null,
                    'url' => $this->dashboard->detailUrl($workspace, $item),
                ];
            })->all();
    }
}
