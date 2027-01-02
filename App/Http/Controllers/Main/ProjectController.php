<?php

namespace App\Http\Controllers\Main;

use App\Domains\Project\Models\Project;
use App\Domains\Project\Models\Status;
use App\Http\Controllers\Controller;
use App\Models\ProjectAction;
use App\Models\ProjectCost;
use App\Models\ProjectDeliverable;
use App\Models\ProjectPic;
use App\Models\ProjectRiskAnalysis;
use App\Models\ProjectSubAction;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\ReportExportService;
use App\Services\WorkItemDescriptionImages;
use App\Services\WorkItemNotifier;
use App\Support\RoleHelpers;
use App\Support\UnitVisibility;
use App\Support\UserUnitOptions;
use App\Support\WorkflowStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    private const PDF_RELATIONS = [
        'pics.user:id,first_name,last_name,username,email',
        'actions.pic.user',
        'actions.subactions.pic.user',
        'costs',
        'risks.mitigationOwner',
        'deliverables.verifier',
        'attachments:id,attachable_id,attachable_type,original_name,size',
        'requester',
        'user',
    ];

    public function __construct(
        private AttachmentService $attachments,
        private ReportExportService $reportExport,
        private WorkItemDescriptionImages $descriptionImages
    ) {}

    /** Semua project */
    public function index(Request $request): RedirectResponse
    {
        $locale = $request->route('locale') ?? app()->getLocale();
        return redirect()->route('projects.report', ['locale' => $locale]);
    }

    /** Project in_progress */
    public function onProgress(Request $request): Response
    {
        $statusScope = array_unique(array_merge(
            WorkflowStatus::equivalents(WorkflowStatus::IN_PROGRESS),
            WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION)
        ));

        $perPage = (int) $request->integer('per_page', 12);
        $perPage = min(max($perPage, 6), 200);

        $actor = $request->user();

        $projectsQuery = Project::query()
            ->select(['id', 'public_slug', 'title', 'description', 'status', 'status_id', 'project_no', 'end_date', 'updated_at'])
            ->whereIn('status', $statusScope);

        $projectsQuery = UnitVisibility::scopeProjects($projectsQuery, $actor);

        $projects = $this->sortProjectList($projectsQuery)
            ->paginate($perPage)
            ->appends(['per_page' => $perPage])
            ->through(fn (Project $project) => $this->transformProjectSummary($project));

        return Inertia::render('Projects/OnProgress', [
            'projects' => $projects,
            'filters' => [
                'per_page' => $perPage,
            ],
        ]);
    }

    public function report(Request $request): Response|JsonResponse
    {
        $rawStatus = $request->query('status');
        $normalizedStatus = $rawStatus ? WorkflowStatus::normalize($rawStatus) : null;

        $formFilters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => $rawStatus ? (string) $rawStatus : '',
            'from' => $request->query('from', ''),
            'to' => $request->query('to', ''),
        ];

        $fromDate = $this->parseReportDate($formFilters['from'], true);
        $toDate = $this->parseReportDate($formFilters['to'], false);

        $queryFilters = [
            'q' => $formFilters['q'],
            'status' => $normalizedStatus,
            'from' => $fromDate,
            'to' => $toDate,
        ];

        $actor = $request->user();

        $projects = $this->projectReportPaginator($queryFilters, $request, $actor);
        if ($request->expectsJson() && $request->header('X-Report-Page') === 'items') {
            return response()->json(['items' => $projects]);
        }

        $standaloneSummary = $this->projectReportSummary($queryFilters, $actor);

        $statusOptions = collect(WorkflowStatus::all())
            ->map(fn (string $status) => [
                'value' => $status,
                'label' => WorkflowStatus::label($status),
                'badge' => WorkflowStatus::badgeClass($status),
            ])->values();

        return Inertia::render('WorkItemReport', [
            'kind' => 'project',
            'filters' => $formFilters,
            'statusOptions' => $statusOptions,
            'summary' => $standaloneSummary,
            'items' => $projects,
        ]);
    }

    public function downloadReport(Request $request)
    {
        $rawStatus = $request->query('status');
        $normalizedStatus = $rawStatus ? WorkflowStatus::normalize($rawStatus) : null;
        if ($normalizedStatus && ! in_array($normalizedStatus, WorkflowStatus::all(), true)) {
            $normalizedStatus = null;
        }

        $formFilters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => $rawStatus ? (string) $rawStatus : '',
            'from' => $request->query('from', ''),
            'to' => $request->query('to', ''),
        ];

        $fromDate = $this->parseReportDate($formFilters['from'], true);
        $toDate = $this->parseReportDate($formFilters['to'], false);

        $queryFilters = [
            'q' => $formFilters['q'],
            'status' => $normalizedStatus,
            'from' => $fromDate,
            'to' => $toDate,
        ];
        $actor = $request->user();

        $tz = config('app.timezone');
        $projects = $this->sortProjectList($this->baseProjectReportQuery($queryFilters, $actor))
            ->with(self::PDF_RELATIONS)
            ->get();
        $rows = $projects->map(fn (Project $project) => $this->mapProjectForPdf($project, $tz))->all();

        $columns = [
            ['label' => __('report_pdf.number'), 'width' => 15, 'reference' => true],
            ['label' => __('Judul'), 'width' => 26],
            ['label' => __('report_pdf.status'), 'width' => 10],
            ['label' => __('report_pdf.start'), 'width' => 11],
            ['label' => __('report_pdf.end'), 'width' => 12],
            ['label' => __('report_pdf.created'), 'width' => 13],
            ['label' => __('report_pdf.updated'), 'width' => 13],
        ];

        $meta = [
            'summary' => $this->projectReportSummary($queryFilters, $actor),
            'filters' => [
                __('report_pdf.period') => $this->reportExport->periodLabel($fromDate, $toDate),
                __('report_pdf.status') => $normalizedStatus ? WorkflowStatus::label($normalizedStatus) : __('report_pdf.all'),
                __('report_pdf.keyword') => $formFilters['q'] !== '' ? $formFilters['q'] : __('report_pdf.all'),
            ],
        ];

        $filename = sprintf('projects-report-%s.pdf', now()->format('Ymd-His'));

        return $this->reportExport->downloadPdf(
            __('Laporan Project'),
            $columns,
            $rows,
            $meta,
            $filename,
            detailView: 'reports.pdf.project-record',
            details: $projects->lazy()->map(fn (Project $project) => $this->projectPdfData($project)),
        );
    }

    public function downloadDetail(Request $request, string $locale, Project $project)
    {
        UnitVisibility::ensureProjectAccess($request->user(), $project);
        $project->load(self::PDF_RELATIONS);
        $filename = sprintf('project-%s-detail.pdf', $project->project_no ? Str::slug($project->project_no) : $project->id);

        return $this->reportExport->downloadViewPdf('reports.pdf.project-detail', $this->projectPdfData($project), $filename);
    }

    private function projectPdfData(Project $project): array
    {
        $detail = $this->transformProjectDetail($project);

        $description = $this->descriptionImages->forPdf((string) $project->description, $project);
        if (trim(strip_tags($description)) === '' && ! str_contains($description, '<img ')) {
            $description = '<p>'.e(__('ticket_report.no_description')).'</p>';
        }

        $costs = collect($detail['costs'] ?? [])->map(function (array $cost) {
            return [
                'item' => $cost['item'] ?? '—',
                'category' => $cost['category'] ?? '—',
                'estimated' => $this->formatCurrency($cost['estimated'] ?? null),
                'actual' => $this->formatCurrency($cost['actual'] ?? null),
            ];
        })->values()->all();

        $attachments = collect($detail['attachments'] ?? [])->map(function (array $attachment) {
            return [
                'name' => $attachment['name'] ?? '—',
                'size' => $this->formatFileSize($attachment['size'] ?? null),
                'download_url' => $attachment['download_url'] ?? null,
            ];
        })->values()->all();

        return [
            'title' => $detail['title'] ?? __('report_pdf.project_detail'),
            'project' => $detail,
            'description' => $description,
            'timeline' => $detail['timeline'] ?? [],
            'pics' => $detail['pics'] ?? [],
            'actions' => $detail['actions'],
            'costs' => $costs,
            'risks' => $detail['risks'] ?? [],
            'deliverables' => $detail['deliverables'],
            'attachments' => $attachments,
            'planning' => $this->normalizePlanning($project->planning),
            'requester' => $project->requester?->display_name,
            'owner' => $project->user?->display_name,
        ];
    }

    public function show(Request $request, string $locale, Project|string $project): Response
    {
        $project = $project instanceof Project
            ? $project
            : Project::where('public_slug', $project)->orWhere('id', $project)->firstOrFail();

        return $this->renderProjectDetailPage($request, $project);
    }

    public function showLegacy(Request $request, string $locale, Project $project): RedirectResponse
    {
        return redirect()->route('projects.show', ['locale' => $locale, 'project' => $project->public_slug]);
    }

    private function renderProjectDetailPage(Request $request, Project $project): Response
    {
        UnitVisibility::ensureProjectAccess($request->user(), $project);
        $project->load([
            'pics.user:id,first_name,last_name,username,email',
            'actions.pic.user',
            'actions.subactions.pic.user',
            'costs',
            'risks.mitigationOwner',
            'deliverables.verifier',
            'attachments',
        ]);

        $detail = $this->transformProjectDetail($project);

        return Inertia::render('Projects/Show', [
            'project' => $detail,
            'meta' => [
                'backUrl' => $this->resolveBackUrl($request, routeLocale('projects.report')),
            ],
        ]);
    }

    /* â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ CREATE & STORE â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */

    public function create(Request $request): Response
    {
        $viewer = $request->user();

        $users = $this->getUserOptions();
        $unitOptions = $this->unitOptionsForUser($users, $viewer);
        $statuses = $this->orderedStatuses();

        if ($statuses->isEmpty()) {
            // Status::ensureDefaults();
            $statuses = $this->orderedStatuses();
        }

        $impactOptions = ['low', 'medium', 'high'];
        $likelihoodOptions = ['rare', 'possible', 'likely', 'almost_certain'];
        $verifiedByOptions = ['identified', 'monitored', 'mitigated', 'occurred'];

        $defaultStatus = app(\App\Services\WorkItemDefaults::class)->status('project');
        $defaultStatusId = WorkflowStatus::code($defaultStatus);

        $projectPayload = [
            'title' => '',
            'project_no' => null,
            'status' => $defaultStatus,
            'status_label' => WorkflowStatus::label($defaultStatus),
            'status_id' => $defaultStatusId,
            'description' => null,
            'start_date' => null,
            'end_date' => null,
            'public_slug' => null,
            'agent_id' => null,
            'assigned_id' => null,
            'pics' => [],
            'actions' => [],
            'costs' => [],
            'risks' => [],
            'deliverables' => [],
            'attachments' => [],
        ];

        return Inertia::render('Projects/Create', [
            'project' => $projectPayload,
            'options' => [
                'users' => $users->map(fn ($user) => [
                    'id' => $user->id,
                    'label' => $user->label,
                    'unit' => $user->unit ?? null,
                    'email' => $user->email ?? null,
                    'username' => $user->username ?? null,
                ])->values()->all(),
                'statuses' => $statuses->map(fn ($statusModel) => [
                    'id' => $statusModel->id,
                    'name' => $statusModel->name ?? $statusModel->id,
                ])->values()->all(),
                'workflow_statuses' => collect(WorkflowStatus::labels())
                    ->map(fn ($label, $slug) => [
                        'id' => (string) $slug,
                        'name' => $label,
                    ])->values()->all(),
                'impact' => array_values($impactOptions),
                'likelihood' => array_values($likelihoodOptions),
                'verified_by' => array_values($verifiedByOptions),
            ],
            'meta' => [
                'mode' => 'create',
                'lockStatus' => true,
                'autoAssignEnabled' => (bool) app(\App\Services\SettingsService::class)->get('defaults', 'auto_assign_enabled'),
                'descriptionMaxLength' => WorkItemDescriptionImages::MAX_NEW_TICKET_DESCRIPTION_LENGTH,
                'today' => now(config('app.timezone'))->toDateString(),
                'requesterId' => $viewer?->id,
                'canSelectRequester' => $this->userCanSelectRequester($viewer),
                'requesterLabel' => $viewer ? $this->userDisplayName($viewer) : null,
                'backUrl' => $this->resolveBackUrl($request, routeLocale('projects.report')),
                'submitUrl' => routeLocale('projects.store'),
                'submitMethod' => 'post',
                'unitOptions' => $unitOptions,
                'plantOptions' => UserUnitOptions::groups()['plant'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $workflowStatuses = WorkflowStatus::all();
        $statusIds = Status::pluck('id')->all();

        $defaults = app(\App\Services\WorkItemDefaults::class);
        $workflowStatus = $defaults->status('project');
        $validated = $request->merge(['status' => $workflowStatus])
            ->validate($this->projectFormRules($workflowStatuses, $statusIds));

        if (empty($validated['project_pics'])) {
            $requester = $this->userCanSelectRequester($request->user()) && ! empty($validated['requester_id'])
                ? User::find($validated['requester_id']) : $request->user();
            if ($assignee = $defaults->assignee('project', $requester)) {
                $validated['project_pics'] = [['user_id' => $assignee, 'position' => 'PIC', 'role_type' => 'pic', 'is_primary' => true]];
            }
        }
        $this->ensurePicPresence($validated['project_pics'] ?? []);
        $team = $this->resolveProjectTeam($validated['project_pics'] ?? []);
        $validated['project_pics'] = $team['entries'];
        $this->validatePlanningAssignees($validated);

        $viewer = $request->user();

        $planningRows = [];
        $hasPlanningColumn = Schema::hasColumn((new Project)->getTable(), 'planning');
        if ($hasPlanningColumn) {
            $planningPayload = $request->input('planning', $request->input('planning_json'));
            $planningRows = $this->normalizePlanning($planningPayload);
        }

        $projectStatusId = WorkflowStatus::code($workflowStatus);


        $projectData = [
            'title' => $validated['title'],
            'status' => $workflowStatus,
            'status_id' => $projectStatusId,
            'project_no' => ($validated['project_no'] ?? null) ?: $this->generateProjectNo(),
            'start_date' => $this->parseDate($validated['start_date'] ?? data_get($validated, 'timeline.start')),
            'end_date' => $this->parseDate($validated['end_date'] ?? data_get($validated, 'timeline.end')),
            'created_by' => auth()->id(),
            'agent_id' => $team['agent_id'],
            'assigned_id' => $team['assigned_id'],
        ];

        $canPickRequester = $this->userCanSelectRequester($viewer);
        $projectData['requester_id'] = $canPickRequester
            ? ($validated['requester_id'] ?? $viewer?->id)
            : ($viewer?->id);

        if ($hasPlanningColumn) {
            $projectData['planning'] = ! empty($planningRows) ? $planningRows : null;
        }

        $project = $this->descriptionImages->transaction(function ($trackWrite) use ($projectData, $validated, $projectStatusId) {
            $project = Project::create($projectData);
            if (isset($validated['description'])) {
                $project->description = $this->descriptionImages->save(
                    $validated['description'], $project, $trackWrite, WorkItemDescriptionImages::MAX_NEW_TICKET_DESCRIPTION_LENGTH,
                );
                $project->save();
            }
            $this->syncProjectRelations($project, $validated, $projectStatusId);

            return $project;
        });

        $this->attachments->adoptFromServerIds($request->input('attachments'), $project);

        app(WorkItemNotifier::class)->notifyProjectCreated($project, Auth::user());

        return redirect()->route('projects.create', [
            'locale' => $request->route('locale') ?? app()->getLocale(),
        ])
            ->with('success', __('Project berhasil dibuat.'));
    }

    public function edit(Request $request, string $locale, Project|string $project): Response
    {
        $project = $project instanceof Project ? $project : Project::where('public_slug', $project)->firstOrFail();

        UnitVisibility::ensureProjectAccess($request->user(), $project);
        $project->load([
            'pics.user:id,first_name,last_name,username,email',
            'actions.pic',
            'actions.subactions.pic',
            'costs',
            'risks',
            'deliverables',
            'attachments:id,attachable_id,attachable_type,original_name,size,path',
        ]);

        $viewer = $request->user();
        $users = $this->getUserOptions(includeDeleted: true);
        $unitOptions = $this->unitOptionsForUser($users, $viewer);
        $statuses = $this->orderedStatuses();

        if ($statuses->isEmpty()) {
            // Status::ensureDefaults();
            $statuses = $this->orderedStatuses();
        }

        $impactOptions = ['low', 'medium', 'high'];
        $likelihoodOptions = ['rare', 'possible', 'likely', 'almost_certain'];
        $verifiedByOptions = ['identified', 'monitored', 'mitigated', 'occurred'];

        $allowedStatuses = $this->allowedProjectStatuses($viewer, $project);
        $statusLock = empty($allowedStatuses);
        $tz = config('app.timezone');
        $status = $this->normalizeStatus($project->status ?? null);

        $projectPayload = [
            'id' => $project->id,
            'title' => $project->title,
            'project_no' => $project->project_no,
            'status' => $status,
            'status_label' => WorkflowStatus::label($status),
            'status_id' => $project->status_id,
            'status_badge' => WorkflowStatus::badgeClass($status),
            'description' => $this->descriptionImages->forWeb((string) $project->description, $project),
            'start_date' => $project->start_date ? $this->formatDate($project->start_date, 'd/m/Y', $tz) : null,
            'end_date' => $project->end_date ? $this->formatDate($project->end_date, 'd/m/Y', $tz) : null,
            'public_slug' => $project->public_slug,
            'agent_id' => $project->agent_id,
            'assigned_id' => $project->assigned_id,
            'pics' => $project->pics->map(function (ProjectPic $pic) {
                $fullName = trim(implode(' ', array_filter([
                    $pic->user?->first_name,
                    $pic->user?->last_name,
                ])));

                return [
                    'id' => $pic->id,
                    'user_id' => $pic->user_id,
                    'position' => $pic->position,
                    'user_label' => $pic->user?->name
                        ?? ($fullName !== '' ? $fullName : null)
                        ?? $pic->user?->username
                        ?? $pic->user?->email
                        ?? 'User #'.$pic->user_id,
                    'role_type' => $pic->role_type ?? 'pic',
                    'is_primary' => (bool) $pic->is_primary,
                ];
            })->values()->all(),
            'actions' => $project->actions->map(fn (ProjectAction $action) => [
                ...$this->projectActionForm($action, $tz),
                'subactions' => $action->subactions->map(fn (ProjectSubAction $sub) => $this->projectActionForm($sub, $tz))->values()->all(),
            ])->values()->all(),
            'costs' => $project->costs->map(fn (ProjectCost $cost) => [
                'id' => $cost->id,
                'cost_item' => $cost->cost_item,
                'category' => $cost->category,
                'estimated_cost' => $cost->estimated_cost,
                'actual_cost' => $cost->actual_cost,
                'notes' => $cost->notes,
            ])->values()->all(),
            'risks' => $project->risks->map(fn (ProjectRiskAnalysis $risk) => [
                'id' => $risk->id,
                'name' => $risk->name,
                'status_id' => $risk->status_id,
                'impact' => $risk->impact,
                'likelihood' => $risk->likelihood,
                'description' => $risk->description,
                'mitigation_plan' => $risk->mitigation_plan,
                'mitigation_owner_id' => $risk->mitigation_owner_id,
                'mitigation_due_date' => $risk->mitigation_due_date?->format('Y-m-d'),
            ])->values()->all(),
            'deliverables' => $project->deliverables->map(fn (ProjectDeliverable $deliverable) => [
                'id' => $deliverable->id,
                'name' => $deliverable->name,
                'status_id' => $deliverable->status_id,
                'verified_by' => $deliverable->verified_by,
                'verifier_user_id' => $deliverable->verifier_user_id,
                'due_date' => $deliverable->due_date?->format('Y-m-d'),
                'acceptance_criteria' => $deliverable->acceptance_criteria,
                'completed_at' => $deliverable->completed_at ? $this->formatDate($deliverable->completed_at, 'd/m/Y H:i', $tz) : null,
                'verified_at' => $deliverable->verified_at ? $this->formatDate($deliverable->verified_at, 'd/m/Y H:i', $tz) : null,
                'description' => $deliverable->description,
            ])->values()->all(),
            'attachments' => $project->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
            ])->values()->all(),
        ];

        $backUrl = $this->resolveBackUrl($request, route('projects.report', ['locale' => app()->getLocale()]));

        return Inertia::render('Projects/Edit', [
            'project' => $projectPayload,
            'options' => [
                'users' => $users->map(fn ($user) => [
                    'id' => $user->id,
                    'label' => $user->label,
                    'unit' => $user->unit ?? null,
                    'email' => $user->email ?? null,
                    'username' => $user->username ?? null,
                ])->values()->all(),
                'statuses' => $statuses->map(fn ($statusModel) => [
                    'id' => $statusModel->id,
                    'name' => $statusModel->name ?? $statusModel->id,
                ])->values()->all(),
                'workflow_statuses' => collect(WorkflowStatus::labels())
                    ->map(fn ($label, $slug) => [
                        'id' => (string) $slug,
                        'name' => $label,
                    ])->values()->all(),
                'impact' => array_values($impactOptions),
                'likelihood' => array_values($likelihoodOptions),
                'verified_by' => array_values($verifiedByOptions),
            ],
            'meta' => [
                'mode' => 'edit',
                'today' => now(config('app.timezone'))->toDateString(),
                'backUrl' => $backUrl,
                'submitUrl' => route('projects.update', ['locale' => app()->getLocale(), 'project' => $project->id]),
                'submitMethod' => 'put',
                'statusGuide' => $this->statusGuidance(),
                'lockStatus' => $statusLock,
                'allowedStatuses' => $allowedStatuses,
                'unitOptions' => $unitOptions,
                'plantOptions' => UserUnitOptions::groups()['plant'],
            ],
        ]);
    }

    private function viewerCanAccessAllUnits(?User $viewer): bool
    {
        return RoleHelpers::userIsSuperAdmin($viewer);
    }

    private function requesterSelectColumns(): array
    {
        return ['id', 'first_name', 'last_name', 'username', 'email', 'unit'];
    }

    private function projectActionForm(ProjectAction|ProjectSubAction $action, string $timezone): array
    {
        return [
            'id' => $action->id,
            'title' => $action->title,
            'status_id' => $action->status_id,
            'pic_user_id' => $action->pic?->user_id,
            'progress' => $action->progress,
            'start_date' => $action->start_date ? $this->formatDate($action->start_date, 'd/m/Y H:i', $timezone) : null,
            'end_date' => $action->end_date ? $this->formatDate($action->end_date, 'd/m/Y H:i', $timezone) : null,
            'description' => $action->description,
        ];
    }

    public function update(Request $request, string $locale, Project|string $project): RedirectResponse
    {
        $project = $project instanceof Project
            ? $project
            : Project::where('public_slug', $project)->orWhere('id', $project)->firstOrFail();

        UnitVisibility::ensureProjectAccess($request->user(), $project);
        $workflowStatuses = WorkflowStatus::all();
        $statusIds = Status::pluck('id')->all();

        $validated = $request->validate([
            ...$this->projectFormRules($workflowStatuses, $statusIds, true),
            'update_pic_only' => ['sometimes', 'boolean'],
        ]);
        $updatePicOnly = (bool) ($validated['update_pic_only'] ?? false);
        $members = $validated['project_pics'] ?? [];
        if ($updatePicOnly) {
            $members = array_filter($members, fn ($member) => ($member['role_type'] ?? 'pic') !== 'agent');
        }
        $this->ensurePicPresence($members);
        $team = $this->resolveProjectTeam($members);
        $validated['project_pics'] = $team['entries'];
        $this->validatePlanningAssignees($validated);

        $planningPayload = $request->input('planning', $request->input('planning_json'));
        $planningProvided = $request->has('planning') || $request->has('planning_json');
        $hasPlanningColumn = Schema::hasColumn($project->getTable(), 'planning');
        $planningRows = [];

        $workflowStatus = WorkflowStatus::normalize($validated['status']);


        if ($planningProvided && $hasPlanningColumn) {
            $planningRows = $this->normalizePlanning($planningPayload);
            if (! empty($planningRows)) {
                $workflowStatus = $this->statusFromPlanning($planningRows, $workflowStatus);
            }
        }

        $projectStatusId = WorkflowStatus::code($workflowStatus);

        $startRaw = $validated['start_date'] ?? data_get($validated, 'timeline.start');
        $endRaw = $validated['end_date'] ?? data_get($validated, 'timeline.end');

        $projectData = [
            'title' => $validated['title'],
            'status' => $workflowStatus,
            'status_id' => $projectStatusId,
            'project_no' => $validated['project_no'],
            'start_date' => $this->parseDate($startRaw),
            'end_date' => $this->parseDate($endRaw),
            'assigned_id' => $team['assigned_id'],
        ];
        if (! $updatePicOnly) {
            $projectData['agent_id'] = $team['agent_id'];
        }

        if ($planningProvided && $hasPlanningColumn) {
            $projectData['planning'] = ! empty($planningRows) ? $planningRows : null;
        }

        $viewer = $request->user();
        $update = $this->descriptionImages->transaction(function ($trackWrite) use ($project, $projectData, $validated, $projectStatusId, $viewer, $updatePicOnly): ?array {
            $current = Project::lockForUpdate()->findOrFail($project->id);
            $previousStatus = WorkflowStatus::normalize($current->status);
            if ($projectData['status'] !== $previousStatus && ! $current->canUserSetStatus($viewer, $projectData['status'])) {
                return null;
            }
            if ($this->userCanSelectRequester($viewer)) {
                $projectData['requester_id'] = $validated['requester_id'] ?? $current->requester_id;
            }
            if (array_key_exists('description', $validated)) {
                $projectData['description'] = $this->descriptionImages->save($validated['description'], $current, $trackWrite);
            }

            $current->update($projectData);
            $this->syncProjectRelations($current, $validated, $projectStatusId, $updatePicOnly);

            return [$current->unsetRelations(), $previousStatus];
        });
        if ($update === null) {
            return back()->withInput()->with('error', __('Anda tidak memiliki izin untuk mengubah status project ini.'));
        }

        [$project, $previousStatus] = $update;
        app(WorkItemNotifier::class)->notifyStatusChanged($project, $previousStatus, $viewer);
        $this->attachments->adoptFromServerIds($request->input('attachments'), $project);

        return $this->redirectBackTo($request, 'projects.on-progress')
            ->with('success', __('Project berhasil diperbarui.'));
    }

    public function destroy(Request $request, string $locale, Project $project): RedirectResponse
    {
        UnitVisibility::ensureProjectAccess($request->user(), $project);

        DB::transaction(function () use ($project) {
            $project->delete();
        });
        $this->descriptionImages->deleteFor($project);

        return $this->redirectBackTo($request, 'projects.on-progress')
            ->with('success', __('Project berhasil dihapus.'));
    }

    /* â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ Helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */

    private function orderedStatuses()
    {
        $codeOrder = array_values(WorkflowStatus::codes());
        if (empty($codeOrder)) {
            return Status::query()->orderBy('name')->get(['id', 'name']);
        }

        $placeholders = implode(', ', array_fill(0, count($codeOrder), '?'));

        return Status::query()
            ->select(['id', 'name'])
            ->orderByRaw('FIELD(id, '.$placeholders.')', $codeOrder)
            ->orderBy('name')
            ->get();
    }

    private function projectFormRules(array $workflowStatuses, array $statusIds, bool $requireProjectNo = false): array
    {
        $projectNoRule = $requireProjectNo
            ? ['required', 'string', 'max:20']
            : ['nullable', 'string', 'max:20'];

        $impactOptions = ['low', 'medium', 'high'];
        $likelihoodOptions = ['rare', 'possible', 'likely', 'almost_certain'];
        $verifiedByOptions = ['identified', 'monitored', 'mitigated', 'occurred'];

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:'.WorkItemDescriptionImages::MAX_REQUEST_LENGTH],
            'status' => ['required', Rule::in($workflowStatuses)],
            'project_no' => $projectNoRule,
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'requester_id' => ['nullable', 'integer', 'exists:users,id'],
            'planning' => ['nullable'],
            'planning_json' => ['nullable', 'string'],
            'timeline' => ['nullable', 'array'],
            'timeline.start' => ['nullable', 'string'],
            'timeline.end' => ['nullable', 'string'],

            'project_pics' => ['array', 'min:1'],
            'project_pics.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'project_pics.*.position' => ['required', 'string', 'max:30'],
            'project_pics.*.role_type' => ['nullable', 'string', Rule::in(['agent', 'pic'])],
            'project_pics.*.is_primary' => ['nullable', 'boolean'],

            'project_actions' => ['nullable', 'array'],
            'project_actions.*.title' => ['required_with:project_actions', 'string', 'max:60'],
            'project_actions.*.description' => ['nullable', 'string'],
            'project_actions.*.status_id' => ['nullable', 'string', Rule::in($statusIds)],
            'project_actions.*.progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'project_actions.*.pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_actions.*.start_date' => ['nullable', 'date'],
            'project_actions.*.end_date' => ['nullable', 'date', 'after_or_equal:project_actions.*.start_date'],
            'project_actions.*.subactions' => ['nullable', 'array'],
            'project_actions.*.subactions.*.title' => ['required_with:project_actions.*.subactions', 'string', 'max:60'],
            'project_actions.*.subactions.*.description' => ['nullable', 'string'],
            'project_actions.*.subactions.*.status_id' => ['nullable', 'string', Rule::in($statusIds)],
            'project_actions.*.subactions.*.progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'project_actions.*.subactions.*.pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_actions.*.subactions.*.start_date' => ['nullable', 'date'],
            'project_actions.*.subactions.*.end_date' => ['nullable', 'date', 'after_or_equal:project_actions.*.subactions.*.start_date'],

            'project_costs' => ['nullable', 'array'],
            'project_costs.*.cost_item' => ['required_with:project_costs', 'string', 'max:60'],
            'project_costs.*.category' => ['required_with:project_costs', 'string', 'max:60'],
            'project_costs.*.estimated_cost' => ['required_with:project_costs', 'numeric', 'min:0', 'max:999999999999.99'],
            'project_costs.*.actual_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'project_costs.*.notes' => ['nullable', 'string'],

            'project_risks' => ['nullable', 'array'],
            'project_risks.*.name' => ['required_with:project_risks', 'string', 'max:60'],
            'project_risks.*.description' => ['nullable', 'string'],
            'project_risks.*.impact' => ['required_with:project_risks', Rule::in($impactOptions)],
            'project_risks.*.likelihood' => ['required_with:project_risks', Rule::in($likelihoodOptions)],
            'project_risks.*.mitigation_plan' => ['nullable', 'string'],
            'project_risks.*.status_id' => ['nullable', 'string', Rule::in($statusIds)],
            'project_risks.*.mitigation_owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_risks.*.mitigation_due_date' => ['nullable', 'date'],

            'project_deliverables' => ['nullable', 'array'],
            'project_deliverables.*.name' => ['required_with:project_deliverables', 'string', 'max:60'],
            'project_deliverables.*.description' => ['nullable', 'string'],
            'project_deliverables.*.status_id' => ['nullable', 'string', Rule::in($statusIds)],
            'project_deliverables.*.completed_at' => ['nullable', 'date'],
            'project_deliverables.*.verified_at' => ['nullable', 'date', 'after_or_equal:project_deliverables.*.completed_at'],
            'project_deliverables.*.verified_by' => ['nullable', Rule::in($verifiedByOptions)],
            'project_deliverables.*.verifier_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_deliverables.*.due_date' => ['nullable', 'date'],
            'project_deliverables.*.acceptance_criteria' => ['nullable', 'string', 'max:2000'],

            'attachments' => ['nullable', 'array'],
        ];
    }

    private function validatePlanningAssignees(array $validated): void
    {
        $picIds = collect($validated['project_pics'])->where('role_type', 'pic')->pluck('user_id')->all();
        validator($validated, [
            'project_actions.*.pic_user_id' => ['nullable', Rule::in($picIds)],
            'project_actions.*.subactions.*.pic_user_id' => ['nullable', Rule::in($picIds)],
            'project_risks.*.mitigation_owner_id' => ['nullable', Rule::in($picIds)],
        ], ['in' => __('Pilih pengguna yang terdaftar dalam tim proyek.')])->validate();
    }

    private function syncProjectRelations(Project $project, array $validated, string $projectStatusId, bool $updatePicOnly = false): void
    {
        $picMap = $project->pics()
            ->where('role_type', 'pic')
            ->pluck('id', 'user_id')
            ->mapWithKeys(fn ($id, $userId) => [(string) $userId => $id])
            ->all();

        if (array_key_exists('project_pics', $validated)) {
            $members = $project->pics();
            if ($updatePicOnly) {
                $members->where(fn ($query) => $query->whereNull('role_type')->orWhere('role_type', '!=', 'agent'));
            }
            $members->eachById(fn (ProjectPic $member) => $member->delete());
            $picMap = [];

            foreach ($validated['project_pics'] ?? [] as $picData) {
                if (empty($picData['user_id']) || empty($picData['position'])) {
                    continue;
                }

                $pic = ProjectPic::create([
                    'project_id' => $project->id,
                    'user_id' => $picData['user_id'],
                    'position' => $picData['position'],
                    'role_type' => $picData['role_type'] ?? 'pic',
                    'is_primary' => (bool) ($picData['is_primary'] ?? false),
                ]);

                if (($picData['role_type'] ?? 'pic') === 'pic') {
                    $picMap[(string) $picData['user_id']] = $pic->id;
                }
            }
        }

        if (array_key_exists('project_actions', $validated)) {
            $actionIds = $project->actions()->pluck('id');

            if ($actionIds->isNotEmpty()) {
                ProjectSubAction::whereIn('action_id', $actionIds)->eachById(fn (ProjectSubAction $item) => $item->delete());
                ProjectAction::whereIn('id', $actionIds)->eachById(fn (ProjectAction $item) => $item->delete());
            }

            foreach ($validated['project_actions'] ?? [] as $actionData) {
                if (empty($actionData['title'])) {
                    continue;
                }

                $picId = null;
                if (! empty($actionData['pic_user_id']) && isset($picMap[(string) $actionData['pic_user_id']])) {
                    $picId = $picMap[(string) $actionData['pic_user_id']];
                }

                $actionStatus = $actionData['status_id'] ?? $projectStatusId;

                $action = ProjectAction::create([
                    'project_id' => $project->id,
                    'title' => $actionData['title'],
                    'description' => $actionData['description'] ?? null,
                    'status_id' => $actionStatus,
                    'progress' => $actionData['progress'] ?? 0,
                    'pic_id' => $picId,
                    'start_date' => $this->parseDate($actionData['start_date'] ?? null, true),
                    'end_date' => $this->parseDate($actionData['end_date'] ?? null, true),
                ]);

                foreach ($actionData['subactions'] ?? [] as $subData) {
                    if (empty($subData['title'])) {
                        continue;
                    }

                    $subPicId = null;
                    if (! empty($subData['pic_user_id']) && isset($picMap[(string) $subData['pic_user_id']])) {
                        $subPicId = $picMap[(string) $subData['pic_user_id']];
                    }

                    $subStatus = $subData['status_id'] ?? $actionStatus;

                    ProjectSubAction::create([
                        'action_id' => $action->id,
                        'title' => $subData['title'],
                        'description' => $subData['description'] ?? null,
                        'status_id' => $subStatus,
                        'progress' => $subData['progress'] ?? 0,
                        'pic_id' => $subPicId,
                        'start_date' => $this->parseDate($subData['start_date'] ?? null, true),
                        'end_date' => $this->parseDate($subData['end_date'] ?? null, true),
                    ]);
                }
            }
        }

        if (array_key_exists('project_costs', $validated)) {
            $project->costs()->eachById(fn (ProjectCost $item) => $item->delete());

            foreach ($validated['project_costs'] ?? [] as $costData) {
                if (empty($costData['cost_item'])) {
                    continue;
                }

                ProjectCost::create([
                    'project_id' => $project->id,
                    'cost_item' => $costData['cost_item'],
                    'category' => $costData['category'],
                    'estimated_cost' => isset($costData['estimated_cost']) ? (float) $costData['estimated_cost'] : 0,
                    'actual_cost' => isset($costData['actual_cost']) ? (float) $costData['actual_cost'] : null,
                    'notes' => $costData['notes'] ?? null,
                ]);
            }
        }

        if (array_key_exists('project_risks', $validated)) {
            $project->risks()->eachById(fn (ProjectRiskAnalysis $item) => $item->delete());

            foreach ($validated['project_risks'] ?? [] as $riskData) {
                if (empty($riskData['name'])) {
                    continue;
                }

                ProjectRiskAnalysis::create([
                    'project_id' => $project->id,
                    'name' => $riskData['name'],
                    'description' => $riskData['description'] ?? null,
                    'impact' => $riskData['impact'] ?? 'medium',
                    'likelihood' => $riskData['likelihood'] ?? 'possible',
                    'mitigation_plan' => $riskData['mitigation_plan'] ?? null,
                    'mitigation_owner_id' => $riskData['mitigation_owner_id'] ?? null,
                    'mitigation_due_date' => $this->parseDate($riskData['mitigation_due_date'] ?? null),
                    'status_id' => $riskData['status_id'] ?? $projectStatusId,
                ]);
            }
        }

        if (array_key_exists('project_deliverables', $validated)) {
            $project->deliverables()->eachById(fn (ProjectDeliverable $item) => $item->delete());

            foreach ($validated['project_deliverables'] ?? [] as $deliverableData) {
                if (empty($deliverableData['name'])) {
                    continue;
                }

                ProjectDeliverable::create([
                    'project_id' => $project->id,
                    'name' => $deliverableData['name'],
                    'description' => $deliverableData['description'] ?? null,
                    'status_id' => $deliverableData['status_id'] ?? $projectStatusId,
                    'completed_at' => $this->parseDate($deliverableData['completed_at'] ?? null, true),
                    'verified_at' => $this->parseDate($deliverableData['verified_at'] ?? null, true),
                    'verified_by' => $deliverableData['verified_by'] ?? 'identified',
                    'verifier_user_id' => $deliverableData['verifier_user_id'] ?? null,
                    'due_date' => $this->parseDate($deliverableData['due_date'] ?? null),
                    'acceptance_criteria' => $deliverableData['acceptance_criteria'] ?? null,
                ]);
            }
        }
    }

    /** Hitung status dari planning (semua selesai -> Done, lainnya In Progress). */
    private function statusFromPlanning(array $planning, ?string $fallback): string
    {
        if (empty($planning)) {
            return WorkflowStatus::normalize($fallback ?? WorkflowStatus::IN_PROGRESS);
        }

        $doneWords = ['done', __('selesai'), 'complete', 'completed', 'finish', 'finished', 'ok', 'success', 'selasai'];
        foreach ($planning as $row) {
            $statusValue = strtolower(trim((string) ($row['status'] ?? '')));
            if ($statusValue === '' || ! in_array($statusValue, $doneWords, true)) {
                return WorkflowStatus::IN_PROGRESS;
            }
        }

        return WorkflowStatus::DONE;
    }

    private function ensurePicPresence(array $entries): void
    {
        if ($this->countPicMembers($entries) === 0) {
            throw ValidationException::withMessages([
                'project_pics' => __('Minimal satu PIC wajib dipilih untuk project.'),
            ]);
        }
    }

    private function countPicMembers(array $entries): int
    {
        $count = 0;
        foreach ($entries as $entry) {
            $role = strtolower($entry['role_type'] ?? 'pic');
            if ($role === 'pic') {
                $count++;
            }
        }

        return $count;
    }

    private function resolveProjectTeam(array $entries): array
    {
        $normalized = collect($entries)
            ->filter(fn ($entry) => ! empty($entry['user_id']) && ! empty($entry['position']))
            ->map(function ($entry) {
                $role = strtolower($entry['role_type'] ?? 'pic');

                return [
                    'user_id' => (int) $entry['user_id'],
                    'position' => trim((string) $entry['position']),
                    'role_type' => $role === 'agent' ? 'agent' : 'pic',
                    'is_primary' => (bool) ($entry['is_primary'] ?? false),
                ];
            })->values();

        $agents = $normalized->where('role_type', 'agent')->values();
        $pics = $normalized->where('role_type', 'pic')->values();

        $primaryAgent = $agents->firstWhere('is_primary', true)['user_id'] ?? ($agents->first()['user_id'] ?? null);
        $primaryPic = $pics->firstWhere('is_primary', true)['user_id'] ?? ($pics->first()['user_id'] ?? null);

        return [
            'entries' => $normalized->all(),
            'agent_id' => $primaryAgent,
            'assigned_id' => $primaryPic,
        ];
    }

    private function parseDate(?string $value, bool $withTime = false): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            if ($withTime) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
                    return Carbon::createFromFormat('Y-m-d\TH:i', $value)->format('Y-m-d H:i:s');
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    return Carbon::createFromFormat('Y-m-d', $value)->startOfDay()->format('Y-m-d H:i:s');
                }
                if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
                    return Carbon::createFromFormat('d/m/Y', $value)->startOfDay()->format('Y-m-d H:i:s');
                }
                if (preg_match('/^\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}$/', $value)) {
                    return Carbon::createFromFormat('d/m/Y H:i', $value)->format('Y-m-d H:i:s');
                }

                return Carbon::parse($value)->format('Y-m-d H:i:s');
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return $value;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
                return Carbon::createFromFormat('Y-m-d\TH:i', $value)->format('Y-m-d');
            }
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
                return Carbon::createFromFormat('d/m/Y', $value)->format('Y-m-d');
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function transformProjectSummary(Project $project): array
    {
        $status = $this->normalizeStatus($project->status ?? null);
        $tz = config('app.timezone');

        return [
            'id' => $project->id,
            'slug' => $project->public_slug,
            'title' => $project->title,
            'description' => strip_tags((string) $project->description),
            'project_no' => $project->project_no,
            'status' => $status,
            'status_label' => WorkflowStatus::label($status),
            'status_id' => $project->status_id,
            'due_display' => $this->formatDate($project->end_date, 'd/m/Y', $tz),
            'updated_diff' => $project->updated_at?->diffForHumans() ?? '—',
            'links' => $this->buildProjectLinks($project),
        ];
    }

    private function buildProjectLinks(Project $project): array
    {
        return [
            'show' => route('projects.show', ['locale' => app()->getLocale(), 'project' => $project->public_slug]),
            'edit' => route('projects.edit', ['locale' => app()->getLocale(), 'project' => $project->public_slug]),
            'delete' => route('projects.destroy', ['locale' => app()->getLocale(), 'project' => $project->id]),
        ];
    }

    private function transformProjectDetail(Project $project): array
    {
        $tz = config('app.timezone');
        $status = $this->normalizeStatus($project->status ?? null);

        $teamMembers = $project->relationLoaded('pics')
            ? $project->pics->map(function (ProjectPic $pic) {
                $name = $pic->relationLoaded('user') && $pic->user
                    ? $this->userDisplayName($pic->user)
                    : 'User #' . $pic->user_id;

                return [
                    'id' => $pic->id,
                    'user_id' => $pic->user_id,
                    'name' => $name,
                    'position' => $pic->position,
                    'role_type' => $pic->role_type ?? 'pic',
                    'is_primary' => (bool) $pic->is_primary,
                ];
            })
            : collect();

        $actions = $project->relationLoaded('actions')
            ? $project->actions->map(fn ($action) => [
                'id' => $action->id,
                'title' => $action->title,
                'status_id' => $action->status_id,
                'progress' => $action->progress,
                'start' => $this->formatDate($action->start_date, 'd/m/Y H:i', $tz),
                'end' => $this->formatDate($action->end_date, 'd/m/Y H:i', $tz),
                'owner' => $action->pic?->user ? $this->userDisplayName($action->pic->user) : null,
                'description' => $action->description,
                'subactions' => $action->relationLoaded('subactions')
                    ? $action->subactions->map(fn ($sub) => [
                        'id' => $sub->id,
                        'title' => $sub->title,
                        'status_id' => $sub->status_id,
                        'progress' => $sub->progress,
                        'start' => $this->formatDate($sub->start_date, 'd/m/Y H:i', $tz),
                        'end' => $this->formatDate($sub->end_date, 'd/m/Y H:i', $tz),
                        'owner' => $sub->pic?->user ? $this->userDisplayName($sub->pic->user) : null,
                        'description' => $sub->description,
                    ])->values()->all()
                    : [],
            ])->values()->all()
            : [];

        $costs = $project->relationLoaded('costs')
            ? $project->costs->map(fn (ProjectCost $cost) => [
                'id' => $cost->id,
                'item' => $cost->cost_item,
                'category' => $cost->category,
                'estimated' => $cost->estimated_cost,
                'actual' => $cost->actual_cost,
                'notes' => $cost->notes,
            ])->values()->all()
            : [];

        $risks = $project->relationLoaded('risks')
            ? $project->risks->map(fn (ProjectRiskAnalysis $risk) => [
                'id' => $risk->id,
                'name' => $risk->name,
                'status_id' => $risk->status_id,
                'impact' => $risk->impact,
                'likelihood' => $risk->likelihood,
                'description' => $risk->description,
                'mitigation' => $risk->mitigation_plan,
                'mitigation_owner' => $risk->mitigationOwner ? $this->userDisplayName($risk->mitigationOwner) : null,
                'mitigation_due' => $risk->mitigation_due_date?->format('d/m/Y'),
            ])->values()->all()
            : [];

        $deliverables = $project->relationLoaded('deliverables')
            ? $project->deliverables->map(fn (ProjectDeliverable $deliverable) => [
                'id' => $deliverable->id,
                'name' => $deliverable->name,
                'status_id' => $deliverable->status_id,
                'verified_by' => $deliverable->verified_by,
                'verified_by_label' => $deliverable->verified_by
                    ? Str::of($deliverable->verified_by)->replace('_', ' ')->title()->value()
                    : null,
                'verifier' => $deliverable->verifier ? $this->userDisplayName($deliverable->verifier) : null,
                'due' => $deliverable->due_date?->format('d/m/Y'),
                'completed' => $this->formatDate($deliverable->completed_at, 'd/m/Y H:i', $tz),
                'verified' => $this->formatDate($deliverable->verified_at, 'd/m/Y H:i', $tz),
                'description' => $deliverable->description,
                'acceptance_criteria' => $deliverable->acceptance_criteria,
            ])->values()->all()
            : [];

        $attachments = $project->relationLoaded('attachments')
            ? $project->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
            ])->values()->all()
            : [];
        return [
            'id' => $project->id,
            'slug' => $project->public_slug,
            'title' => $project->title,
            'project_no' => $project->project_no,
            'status' => $status,
            'status_label' => WorkflowStatus::label($status),
            'status_id' => $project->status_id,
            'description' => $this->descriptionImages->forWeb((string) $project->description, $project),
            'timeline' => [
                'start' => $this->formatDate($project->start_date, 'd/m/Y', $tz),
                'end' => $this->formatDate($project->end_date, 'd/m/Y', $tz),
                'created' => $this->formatDate($project->created_at, 'd M Y H:i', $tz),
                'updated' => $this->formatDate($project->updated_at, 'd M Y H:i', $tz),
            ],
            'team' => [
                'agents' => $teamMembers->where('role_type', 'agent')->values()->all(),
                'pics' => $teamMembers->where('role_type', 'pic')->values()->all(),
            ],
            'pics' => $teamMembers->values()->all(),
            'actions' => $actions,
            'costs' => $costs,
            'risks' => $risks,
            'deliverables' => $deliverables,
            'attachments' => $attachments,
            'links' => array_merge(
                $this->buildProjectLinks($project),
                ['pdf' => route('projects.report.detail', ['locale' => app()->getLocale(), 'project' => $project->id])]
            ),
        ];
    }

    private function projectReportSummary(array $filters, ?User $viewer = null): array
    {
        $query = $this->baseProjectReportQuery($filters, $viewer);
        $counts = WorkflowStatus::countStatuses($query);

        return [
            'total' => array_sum($counts),
            'in_progress' => $counts[WorkflowStatus::IN_PROGRESS],
            'done' => $counts[WorkflowStatus::DONE],
            'organization' => \App\Support\RoleHelpers::userIsSuperAdmin($viewer)
                ? app(\App\Services\WorkspaceDashboardData::class)->organization($query, 'project', $counts) : null,
        ];
    }

    private function projectReportPaginator(array $filters, Request $request, ?User $viewer = null)
    {
        $perPage = min(max($request->integer('per_page', app(\App\Services\SettingsService::class)->get('general', 'default_page_size', 15)), 5), 200);

        return $this->buildProjectReportQuery($filters, true, $viewer)
            ->paginate($perPage)->appends($this->reportQueryParams($filters))
            ->through(fn (Project $project) => $this->transformProjectReportRow($project));
    }

    private function baseProjectReportQuery(array $filters, ?User $viewer = null): Builder
    {
        $query = Project::query();
        $query = UnitVisibility::scopeProjects($query, $viewer);


        if (! empty($filters['q'])) {
            $search = $filters['q'];
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('project_no', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->whereIn('status', WorkflowStatus::equivalents($filters['status']));
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        return $query;
    }

    private function buildProjectReportQuery(array $filters, bool $withRelations = false, ?User $viewer = null): Builder
    {
        $query = $this->baseProjectReportQuery($filters, $viewer)
            ->select([
                'id',
                'title',
                'project_no',
                'status',
                'status_id',
                'public_slug',
                'description',
                'planning',
                'start_date',
                'end_date',
                'created_by',
                'created_at',
                'updated_at',
            ]);

        if ($withRelations) {
            $userMeta = $this->resolveUserColumnInfo();
            $userColumnList = implode(',', $userMeta['selectable']);

            $query->with([
                'attachments:id,attachable_id,attachable_type,original_name,size,path',
                'user' => fn ($userQuery) => $userQuery->select($userMeta['selectable']),
            ]);
        }

        return $this->sortProjectList($query);
    }

    private function sortProjectList(Builder $query): Builder
    {
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->orderByRaw("(SUBSTRING_INDEX(title,' ', -1) REGEXP '^[0-9]+$') DESC")
                ->orderByRaw("CAST(SUBSTRING_INDEX(title,' ', -1) AS UNSIGNED) ASC");
        }

        return $query->orderBy('title')->orderBy('id');
    }

    private function transformProjectReportRow(Project $project): array
    {
        $status = $this->normalizeStatus($project->status ?? null);
        $tz = config('app.timezone');

        return [
            'id' => $project->id,
            'title' => $project->title,
            'project_no' => $project->project_no,
            'status' => $status,
            'status_label' => WorkflowStatus::label($status),
            'status_badge' => WorkflowStatus::badgeClass($status),
            'status_project' => $status,
            'status_project_label' => WorkflowStatus::label($status),
            'status_project_badge' => WorkflowStatus::badgeClass($status),
            'status_id' => $project->status_id,
            'due_display' => $this->formatDate($project->end_date, 'd/m/Y', $tz),
            'created_display' => $this->formatDate($project->created_at, 'd M Y H:i', $tz),
            'updated_display' => $this->formatDate($project->updated_at, 'd M Y H:i', $tz),
            'start_display' => $this->formatDate($project->start_date, 'd/m/Y', $tz),
            'description' => $project->description,
            'planning' => $project->planning,
            'attachments' => $project->relationLoaded('attachments')
                ? $project->attachments->map(fn ($attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'size' => $attachment->size,
                    'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                    'download_url' => $this->attachmentRoute('attachments.download', $attachment),
                ])->values()->all()
                : [],
            'creator' => $project->relationLoaded('user') && $project->user
                ? [
                    'id' => $project->user->id,
                    'name' => $this->userDisplayName($project->user),
                ]
                : null,
            'links' => $this->buildProjectLinks($project),
        ];
    }

    private function reportQueryParams(array $filters): array
    {
        return array_filter([
            'q' => $filters['q'] ?? null,
            'status' => $filters['status'] ?? null,
            'from' => isset($filters['from']) && $filters['from'] instanceof Carbon
                ? $filters['from']->format('d/m/Y')
                : null,
            'to' => isset($filters['to']) && $filters['to'] instanceof Carbon
                ? $filters['to']->format('d/m/Y')
                : null,
        ], fn ($value) => filled($value));
    }

    private function parseReportDate(?string $value, bool $startOfDay = true): ?Carbon
    {
        if (! $value) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $formats = ['d/m/Y', 'Y-m-d'];
        foreach ($formats as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $value);

                return $startOfDay ? $dt->startOfDay() : $dt->endOfDay();
            } catch (\Throwable) {
            }
        }

        try {
            $dt = Carbon::parse($value);

            return $startOfDay ? $dt->startOfDay() : $dt->endOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeStatus($status): string
    {
        if ($status instanceof \BackedEnum) {
            $status = $status->value;
        }

        return WorkflowStatus::normalize($status ?? WorkflowStatus::NEW);
    }

    private function mapProjectForPdf(Project $project, string $tz): array
    {
        $status = $this->normalizeStatus($project->status ?? null);

        $startDate = $this->formatDate($project->start_date, 'd M Y', $tz);
        $endSource = $project->end_date;

        return [
            $project->project_no ?? '—',
            $project->title ?? '—',
            WorkflowStatus::label($status),
            $startDate,
            $this->formatDate($endSource, 'd M Y', $tz),
            $this->formatDate($project->created_at, 'd M Y H:i', $tz),
            $this->formatDate($project->updated_at, 'd M Y H:i', $tz),
        ];
    }

    private function formatDate($value, string $format, ?string $tz = null): string
    {
        if (empty($value)) {
            return '—';
        }

        try {
            $dt = $value instanceof Carbon ? $value : Carbon::parse($value);
            if ($tz) {
                $dt = $dt->timezone($tz);
            }

            return $dt->locale(app()->getLocale())->translatedFormat($format);
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function formatFileSize($bytes): string
    {
        if (! is_numeric($bytes)) {
            return '—';
        }

        $bytes = (int) $bytes;
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $exp = (int) floor(log($bytes, 1024));
        $exp = min($exp, count($units) - 1);

        $value = $bytes / (1024 ** $exp);
        $precision = $value >= 100 ? 0 : 1;

        return number_format($value, $precision).' '.$units[$exp];
    }

    private function formatCurrency($value): string
    {
        if (! is_numeric($value)) {
            return '—';
        }

        $number = (float) $value;

        $indonesian = app()->getLocale() === 'id';

        return 'Rp '.number_format($number, 0, $indonesian ? ',' : '.', $indonesian ? '.' : ',');
    }

    private function generateProjectNo(): string
    {
        return Project::nextNumber();
    }

    private function resolveBackUrl(Request $request, string $fallback): string
    {
        $from = $request->query('from', $request->input('from'));
        if ($from && $this->isSafeRedirect($from)) {
            return $this->normalizeInternalUrl($from);
        }

        return $this->normalizeInternalUrl($fallback);
    }

    private function redirectBackTo(Request $request, string $fallbackRoute): RedirectResponse
    {
        $from = $request->input('from') ?: $request->query('from');
        if ($from && $this->isSafeRedirect($from)) {
            return redirect()->to($this->normalizeInternalUrl($from));
        }

        return redirect()->route($fallbackRoute);
    }

    private function isSafeRedirect(string $url): bool
    {
        try {
            $app = rtrim((string) config('app.url'), '/');

            return str_starts_with($url, '/')
                || ($app !== '' && str_starts_with($url, $app));
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function userHasStatusOverride(?User $user): bool
    {
        return RoleHelpers::userIsSuperAdmin($user);
    }

    private function statusGuidance(): array
    {
        return [
            'default' => __('Initial status').' · '.WorkflowStatus::label(app(\App\Services\WorkItemDefaults::class)->status('project')),
            'agent' => __('Status In Progress dan Confirmation hanya dapat diubah oleh agent/assigned agent/PIC.'),
            'requester' => __('Status Revision, Done, Cancelled, dan On Hold hanya dapat diubah oleh Requester.'),
            'admin' => __('Hanya Super Admin yang dapat mengubah seluruh status.'),
        ];
    }

    private function allowedProjectStatuses(?User $viewer, ?Project $project = null): array
    {
        if (! $viewer) {
            return [];
        }

        if (RoleHelpers::userIsSuperAdmin($viewer)) {
            return WorkflowStatus::all();
        }

        if (! $project) {
            return [WorkflowStatus::NEW];
        }
        $allowed = array_filter(
            WorkflowStatus::all(),
            fn (string $status) => $project->canUserSetStatus($viewer, $status)
        );

        return array_values($allowed);
    }

    private function normalizeInternalUrl(string $url): string
    {
        if (str_starts_with($url, '/')) {
            return $url;
        }

        try {
            $app = rtrim((string) config('app.url'), '/');
            if ($app !== '' && str_starts_with($url, $app)) {
                $relative = substr($url, strlen($app));

                return $relative !== '' ? $relative : '/';
            }
        } catch (\Throwable $e) {
        }

        return $url;
    }

    /** Ambil informasi kolom tabel user yang tersedia & aman dipilih */
    private function resolveUserColumnInfo(): array
    {
        $default = [
            'table' => null,
            'columns' => [],
            'selectable' => ['id'],
        ];

        try {
            $userModel = config('auth.providers.users.model') ?? \App\Models\User::class;
            $instance = new $userModel;
            $table = $instance->getTable();
            $columns = Schema::getColumnListing($table);

            $preferred = collect(['id', 'first_name', 'last_name', 'name', 'full_name', 'username', 'email']);
            $selectable = $preferred
                ->filter(fn (string $column) => in_array($column, $columns, true))
                ->values()
                ->all();

            if (! in_array('id', $selectable, true)) {
                array_unshift($selectable, 'id');
            }

            $selectable = array_values(array_unique($selectable));

            return [
                'table' => $table,
                'columns' => $columns,
                'selectable' => $selectable,
            ];
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /** Ambil opsi user secara generik (ikuti auth provider) */
    private function getUserOptions(bool $includeDeleted = false)
    {
        try {
            $userMeta = $this->resolveUserColumnInfo();
            $table = $userMeta['table'];

            if (! $table) {
                return collect();
            }

            $selectable = $userMeta['selectable'];
            $columns = $userMeta['columns'];

            $orderColumn = collect(['name', 'full_name', 'username', 'email', 'first_name', 'last_name'])
                ->first(fn (string $column) => in_array($column, $columns, true)) ?? 'id';

            if (! in_array($orderColumn, $selectable, true)) {
                $selectable[] = $orderColumn;
            }

            foreach (['unit', 'email', 'username'] as $column) {
                if (in_array($column, $columns, true) && ! in_array($column, $selectable, true)) {
                    $selectable[] = $column;
                }
            }

            $selectable = array_values(array_unique($selectable));

            $userModel = config('auth.providers.users.model') ?? User::class;
            $query = $userModel::query();
            if ($includeDeleted) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            $rows = $query
                ->select($selectable)
                ->orderBy($orderColumn)
                ->get();

            return $rows->map(function ($row) {
                $label = $this->userDisplayName($row);

                return (object) [
                    'id' => $row->id,
                    'label' => $label,
                    'unit' => data_get($row, 'unit'),
                    'email' => data_get($row, 'email'),
                    'username' => data_get($row, 'username'),
                ];
            });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    private function unitOptionsForUser($users, ?User $viewer): array
    {
        $units = [];
        $seen = [];

        $collector = function (?string $label) use (&$seen, &$units) {
            $value = is_string($label) ? trim($label) : '';
            if ($value === '') {
                return;
            }

            $key = $this->normalizedUnitKey($value);
            if (! $key || isset($seen[$key])) {
                return;
            }

            $seen[$key] = true;
            $units[] = $value;
        };

        foreach (UserUnitOptions::values() as $predefined) {
            $collector($predefined);
        }

        foreach ($users as $user) {
            $collector($user->unit ?? null);
        }

        $collector($viewer?->unit ?? null);

        if (empty($units)) {
            return UserUnitOptions::values();
        }

        natcasesort($units);

        return array_values($units);
    }

    private function normalizedUnitKey(?string $unit): ?string
    {
        if (! is_string($unit)) {
            return null;
        }

        $value = trim(Str::ascii($unit));
        if ($value === '') {
            return null;
        }

        $value = preg_replace('/\([^)]*\)/', ' ', $value);
        $value = preg_replace('/^UNIT[\s_\-]*/i', '', $value);
        $value = preg_replace('/[^A-Z0-9]+/i', '', $value);
        $value = mb_strtoupper($value, 'UTF-8');

        return $value !== '' ? $value : null;
    }

    private function userDisplayName($user): string
    {
        if (! $user) {
            return 'User';
        }

        $first = data_get($user, 'first_name');
        $last = data_get($user, 'last_name');
        $full = trim(implode(' ', array_filter([$first, $last])));
        if ($full !== '') {
            return $full;
        }

        foreach (['name', 'full_name', 'username', 'email'] as $attribute) {
            $value = data_get($user, $attribute);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $id = data_get($user, 'id');

        return $id ? 'User #'.$id : 'User';
    }

    private function userCanSelectRequester($user): bool
    {
        return RoleHelpers::userIsSuperAdmin($user);
    }

    /** Rapikan planning: terima ARRAY atau JSON string */
    private function normalizePlanning($rows): array
    {
        if (is_string($rows) && $rows !== '') {
            $decoded = json_decode($rows, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $rows = $decoded;
            }
        }
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $r) {
            $title = trim($r['title'] ?? '');
            $week = trim($r['week'] ?? '');
            $status = trim($r['status'] ?? '');
            $note = trim($r['note'] ?? '');
            if ($title === '' && $week === '' && $status === '' && $note === '') {
                continue;
            }
            $clean[] = compact('title', 'week', 'status', 'note');
        }

        return array_values($clean);
    }

}
