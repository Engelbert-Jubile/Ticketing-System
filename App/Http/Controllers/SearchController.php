<?php

namespace App\Http\Controllers;

use App\Services\WorkListService;
use App\Support\WorkflowStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SearchController extends Controller
{
    public function index(Request $request, WorkListService $service): Response|JsonResponse
    {
        if ($request->expectsJson() && $request->boolean('suggest')) {
            $filters = $this->filters($request);
            $query = trim($filters['query'] ?? '');

            return response()->json([
                'items' => mb_strlen($query) >= 2 ? $service->suggest($request->user(), $this->categoryFilters($filters)) : [],
            ]);
        }

        return $this->render($request, $service, false);
    }

    public function work(Request $request, WorkListService $service): Response
    {
        return $this->render($request, $service, true);
    }

    private function render(Request $request, WorkListService $service, bool $personal): Response
    {
        $filters = $this->filters($request);
        if (! $personal) {
            $filters = $this->categoryFilters($filters);
        }

        return Inertia::render('Search/Results', [
            'personal' => $personal, 'filters' => $filters,
            'canViewWorkflows' => $request->user()->can('view workflows'),
            'statuses' => WorkflowStatus::labels(),
            'results' => $service->fetch($request->user(), $filters, $personal, ranked: ! $personal),
        ]);
    }

    private function categoryFilters(array $filters): array
    {
        $category = match (mb_strtolower(trim($filters['query'] ?? ''))) {
            'ticket', 'tickets', 'tiket' => 'ticket',
            'task', 'tasks', 'tugas' => 'task',
            'project', 'projects', 'proyek' => 'project',
            default => null,
        };

        if ($category !== null) {
            $filters['type'] = $category;
            $filters['query'] = '';
        }

        return $filters;
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'query' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', Rule::in(['ticket', 'task', 'project'])],
            'status' => ['nullable', Rule::in(WorkflowStatus::all())],
            'view' => ['nullable', Rule::in(['mine', 'waiting', 'due', 'overdue'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}
