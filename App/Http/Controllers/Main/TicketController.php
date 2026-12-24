<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\ReportExportService;
use App\Services\TicketLifecycle;
use App\Services\WorkItemDescriptionImages;
use App\Services\WorkItemNotifier;
use App\Support\RoleHelpers;
use App\Support\UnitVisibility;
use App\Support\UserUnitOptions;
use App\Support\SlaClock;
use App\Support\WorkflowStatus;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function __construct(
        private AttachmentService $attachments,
        private ReportExportService $reportExport,
        private TicketLifecycle $lifecycle,
        private WorkItemDescriptionImages $descriptionImages,
    ) {}

    private function statuses(): array
    {
        return WorkflowStatus::all();
    }

    private function ticketReportDetailUrl(Ticket $ticket, ?string $from = null): string
    {
        $locale = request()->route('locale') ?? app()->getLocale();
        $ticketNo = is_string($ticket->ticket_no ?? null) ? trim((string) $ticket->ticket_no) : '';
        if ($ticketNo !== '') {
            return route('tickets.report.detail.view', ['locale' => $locale, 'ticket' => $ticketNo, 'from' => $from]);
        }

        return route('tickets.show', ['locale' => $locale, 'ticket' => $ticket->id, 'from' => $from]);
    }

    private function priorities(): array
    {
        return ['high', 'medium', 'low'];
    }

    private function hasUserCode(): bool
    {
        return Schema::hasColumn('users', 'code');
    }

    /** Daftar users dengan label defensif (selalu terisi) */
    private function usersList(?User $viewer = null)
    {
        $cols = ['id'];
        foreach (['first_name', 'last_name', 'name', 'full_name', 'username', 'email'] as $c) {
            if (Schema::hasColumn('users', $c)) {
                $cols[] = $c;
            }
        }

        $hasCodeColumn = $this->hasUserCode();
        if ($hasCodeColumn) {
            $cols[] = 'code';
        }

        $hasUnitColumn = Schema::hasColumn('users', 'unit');
        if ($hasUnitColumn) {
            $cols[] = 'unit';
        }

        $hasRoleColumn = Schema::hasColumn('users', 'role');
        if ($hasRoleColumn) {
            $cols[] = 'role';
        }

        $orderCol = collect(['name', 'full_name', 'first_name', 'username', 'email'])
            ->first(fn ($c) => Schema::hasColumn('users', $c)) ?? 'id';

        $query = User::query()
            ->select(array_values(array_unique($cols)))
            ->orderBy($orderCol)
            ->with('roles:id,name');

        return $query->get()
            ->map(function ($u) {
                $full = trim(implode(' ', array_filter([$u->first_name ?? null, $u->last_name ?? null])));
                $u->label = $full ?: ($u->name ?? $u->full_name ?? $u->username ?? $u->email ?? ('User #'.$u->id));
                $u->primary_role = $this->primaryRoleFromLoadedUser($u);

                return $u;
            });
    }

    private function filterUsersByUnit($users, ?User $viewer)
    {
        if (! UnitVisibility::requiresRestriction($viewer)) {
            return $users;
        }

        $viewerUnitKey = $this->normalizedUnitKey($viewer?->unit ?? null);
        if (! $viewerUnitKey) {
            return $users;
        }

        return $users
            ->filter(function ($user) use ($viewerUnitKey) {
                $candidateKey = $this->normalizedUnitKey($user->unit ?? null);

                return $candidateKey && $candidateKey === $viewerUnitKey;
            })
            ->values();
    }

    private function unitOptionsForUser($users, ?User $viewer): array
    {
        $units = [];
        $seen = [];

        $collector = function (?string $label) use (&$seen, &$units) {
            $label = is_string($label) ? trim($label) : '';
            if ($label === '') {
                return;
            }

            $key = $this->normalizedUnitKey($label);
            if (! $key || isset($seen[$key])) {
                return;
            }

            $seen[$key] = true;
            $units[] = $label;
        };

        foreach (UserUnitOptions::values() as $predefinedUnit) {
            $collector($predefinedUnit);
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

        $value = preg_replace('/\([^)]*\)/', ' ', $value); // remove text inside parentheses
        $value = preg_replace('/^UNIT[\s_\-]*/i', '', $value);
        $value = preg_replace('/[^A-Z0-9]+/i', '', $value);
        $value = mb_strtoupper($value, 'UTF-8');

        return $value !== '' ? $value : null;
    }

    private function allowedTicketStatuses(?User $viewer, ?Ticket $ticket = null): array
    {
        if (! $viewer || $ticket?->status === WorkflowStatus::DONE) {
            return [];
        }

        if ($this->userHasStatusOverride($viewer)) {
            return WorkflowStatus::all();
        }

        if (! $ticket) {
            return [];
        }

        $ticket->loadMissing('assignedUsers', 'requester', 'agent', 'assignee');

        $isAgent = $ticket->isAgent($viewer);
        $isRequester = $ticket->isRequester($viewer);

        $allowed = [];
        if ($isAgent) {
            $allowed = array_merge($allowed, WorkflowStatus::agentAllowed());
        }
        if ($isRequester) {
            $allowed = array_merge($allowed, WorkflowStatus::requesterAllowed());
        }

        return array_values(array_unique(array_map([WorkflowStatus::class, 'normalize'], $allowed)));
    }

    private function formatUserOptions($users): array
    {
        return $users
            ->map(function ($user) {
                $roleName = $user->primary_role ?? $this->primaryRoleFromLoadedUser($user);

                return [
                    'id' => $user->id,
                    'label' => $user->label,
                    'email' => $user->email ?? null,
                    'unit' => $user->unit ?? null,
                    'agent_label' => RoleHelpers::displayLabel($roleName),
                    'agent_code' => RoleHelpers::canonical($roleName),
                ];
            })
            ->values()
            ->all();
    }

    private function primaryRoleFromLoadedUser(User $user): ?string
    {
        if ($user->relationLoaded('roles') && $user->roles->isNotEmpty()) {
            return $user->roles->first()?->name;
        }

        return $user->role ?? null;
    }

    private function userCanSelectRequester(?User $user): bool
    {
        return RoleHelpers::userIsSuperAdmin($user);
    }

    private function userHasStatusOverride(?User $user): bool
    {
        return RoleHelpers::userIsSuperAdmin($user);
    }

    private function statusGuidance(): array
    {
        return [
            'default' => __('Initial status').' · '.WorkflowStatus::label(app(\App\Services\WorkItemDefaults::class)->status('ticket')),
            'agent' => __('Status In Progress dan Confirmation hanya dapat diubah oleh agent atau assigned user.'),
            'requester' => __('Status Revision, Done, Cancelled, dan On Hold hanya dapat diubah oleh Requester.'),
            'admin' => __('Hanya Super Admin yang dapat mengubah seluruh status di luar aturan di atas.'),
        ];
    }

    private function userSelectColumns(): array
    {
        $fallback = ['id'];

        try {
            $available = Schema::getColumnListing('users');
        } catch (\Throwable) {
            return $fallback;
        }

        $preferred = ['id', 'first_name', 'last_name', 'name', 'full_name', 'username', 'email'];

        $columns = collect($preferred)
            ->filter(fn (string $column) => in_array($column, $available, true))
            ->values()
            ->all();

        return $columns ?: $fallback;
    }

    /** Map status_id -> label dari tabel statuses bila ada */
    private function statusMap(): array
    {
        if (! Schema::hasTable('statuses')) {
            $labels = WorkflowStatus::labels();

            return array_combine(array_keys($labels), array_values($labels));
        }

        $codeCol = collect(['code', 'id', 'status_id'])->first(fn ($c) => Schema::hasColumn('statuses', $c));
        if (! $codeCol) {
            return [];
        }

        $labelCol = collect(['name', 'label', 'title', 'status', 'status_name'])
            ->first(fn ($c) => Schema::hasColumn('statuses', $c));

        $rows = $labelCol
            ? DB::table('statuses')->select([$codeCol.' as code', $labelCol.' as label'])->orderBy($labelCol)->get()
            : DB::table('statuses')->select([$codeCol.' as code'])->orderBy($codeCol)->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->code] = $labelCol ? $r->label : $r->code;
        }

        return $map;
    }


    public function index(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();
        $target = route('tickets.create', ['locale' => $request->route('locale') ?? app()->getLocale()]);

        if ($query) {
            $target .= '?'.$query;
        }

        return redirect()->to($target);
    }

    public function create(Request $request): Response
    {
        $statusOptions = collect($this->statuses())
            ->map(fn (string $status) => [
                'value' => $status,
                'label' => WorkflowStatus::label($status),
            ])
            ->values();

        $priorityOptions = collect($this->priorities())
            ->map(fn (string $priority) => [
                'value' => $priority,
                'label' => $this->reportValueLabel($priority),
            ])
            ->values();

        $viewer = $request->user();
        $users = $this->usersList($viewer);
        $userOptions = $this->formatUserOptions($users);
        $canSelectRequester = $this->userCanSelectRequester($viewer);
        $unitOptions = $this->unitOptionsForUser($users, $viewer);
        $allowedStatuses = $this->allowedTicketStatuses($viewer);
        $lockStatus = empty($allowedStatuses);

        $workDefaults = app(\App\Services\WorkItemDefaults::class);
        $defaults = [
            'status' => $workDefaults->status('ticket'),
            'requester_id' => $viewer?->id,
        ];

        if ($request->filled('template')) {
            $request->validate(['template' => ['integer']]);
            $template = \App\Models\KnowledgeEntry::visibleTo($viewer)->where('kind', 'template')->where('published', true)->findOrFail($request->integer('template'));
            $defaults['template_id'] = $template->id;
            $defaults['title'] = $template->title;
            $defaults['description'] = '<p>'.nl2br(e($template->body)).'</p>';
            if ($template->default_assignee_id && $users->contains('id', $template->default_assignee_id)) {
                $defaults['assigned_user_ids'] = [(int) $template->default_assignee_id];
                $defaults['assignment_reason'] = __('PIC disarankan oleh template :template. Anda dapat mengubahnya.', ['template' => $template->title]);
            }
        }

        return Inertia::render('Tickets/Create', [
            'statusOptions' => $statusOptions,
            'priorityOptions' => $priorityOptions,
            'descriptionMaxLength' => WorkItemDescriptionImages::MAX_NEW_TICKET_DESCRIPTION_LENGTH,
            'defaults' => $defaults,
            'userOptions' => $userOptions,
            'meta' => [
                'canSelectRequester' => $canSelectRequester,
                'requesterLabel' => $this->userDisplayName($viewer),
                'statusGuide' => $this->statusGuidance(),
                'statusDefault' => WorkflowStatus::label($defaults['status']),
                'lockStatus' => $lockStatus,
                'unitOptions' => $unitOptions,
                'plantOptions' => UserUnitOptions::groups()['plant'],
                'allowedStatuses' => $allowedStatuses,
                'minTicketDate' => now(config('app.timezone'))->toDateString(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $workDefaults = app(\App\Services\WorkItemDefaults::class);
        $currentStatus = $workDefaults->status('ticket');
        $today = now(config('app.timezone'))->startOfDay()->toDateString();
        $request->merge([
            'agent_id' => null,
            'due_at' => $request->input('due_at') ?? $workDefaults->ticketDeadline(),
            'description' => (string) $request->input('description', ''),
            'reason' => mb_substr((string) $request->input('reason', ''), 0, 255),
            'letter_no' => mb_substr((string) $request->input('letter_no', ''), 0, 255),
        ]);

        // The create form and assigned_user_ids both submit the database user ID.
        // Validating assigned_id against users.code made every selected PIC fail
        // validation on installations that also have a code column.
        $submittedAssignedId = filter_var($request->input('assigned_id'), FILTER_VALIDATE_INT);
        $request->merge([
            'assigned_id' => $submittedAssignedId && User::whereKey($submittedAssignedId)->exists()
                ? (int) $submittedAssignedId
                : null,
        ]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:'.WorkItemDescriptionImages::MAX_REQUEST_LENGTH],
            'reason' => ['nullable', 'string', 'max:255'],
            'letter_no' => ['nullable', 'string', 'max:255'],
            'priority' => ['required', Rule::in($this->priorities())],
            'status' => ['nullable', Rule::in($this->statuses())],
            'requester_id' => ['nullable', 'integer', 'min:1', Rule::exists('users', 'id')],
            'agent_id' => ['nullable'],
            'assigned_id' => ['nullable', 'integer', 'min:1'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', 'min:1', 'exists:users,id'],
            'due_at' => ['required', 'date', 'after_or_equal:'.$today],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['string'],
            'submission_token' => ['required', 'uuid'],
        ]);

        $template = null;
        if ($request->filled('template_id')) {
            $request->validate(['template_id' => ['integer']]);
            $template = \App\Models\KnowledgeEntry::visibleTo($request->user())->where('kind', 'template')->where('published', true)->findOrFail($request->integer('template_id'));
        }
        $actingUser = $request->user();
        $submissionToken = $data['submission_token'];
        unset($data['submission_token']);
        $canPickRequester = $this->userCanSelectRequester($actingUser);

        if ($canPickRequester) {
            $data['requester_id'] = $data['requester_id'] ?? ($actingUser?->id);
        } else {
            $data['requester_id'] = $actingUser?->id;
        }

        $data['requester_id'] = $data['requester_id'] ? (int) $data['requester_id'] : null;
        $data['agent_id'] = null;
        $deadline = $this->parseDeadline($data['due_at']);
        if ($deadline->lt(now())) {
            throw ValidationException::withMessages(['due_at' => __('Deadline harus berada di masa mendatang.')]);
        }
        $data['due_at'] = $deadline;
        $data['due_date'] = $deadline->toDateString();

        $data['status'] = $currentStatus;
        $data['status_id'] = WorkflowStatus::code($currentStatus);

        $assigneesInput = $request->input('assigned_user_ids', []);
        if (! is_array($assigneesInput)) {
            $assigneesInput = [$assigneesInput];
        }
        $assigneesInput = array_values(array_unique(array_filter(array_map('intval', $assigneesInput), fn ($v) => $v > 0)));
        $validIds = User::whereIn('id', $assigneesInput)->pluck('id')->all();

        $data['assigned_id'] = $data['assigned_id'] ?? ($validIds[0] ?? null);

        $idempotencyKey = sprintf('tickets:store:%d:%s', (int) ($actingUser?->id ?? 0), $submissionToken);
        $lock = Cache::lock($idempotencyKey.':lock', 30);
        if (! $lock->get()) {
            return back()->with('error', __('Penyimpanan ticket sedang diproses.'));
        }

        try {
            $existingTicketId = Cache::get($idempotencyKey);
            if ($existingTicketId && ($existingTicket = Ticket::find($existingTicketId))) {
                return redirect()->route('tickets.create', ['locale' => app()->getLocale()])
                    ->with('success', __('Ticket sudah tersimpan.'));
            }

            $ticket = $this->descriptionImages->transaction(function ($trackWrite) use ($data, $validIds, $template, $workDefaults) {
                if ($validIds === [] && empty($data['assigned_id'])
                    && ($assignee = $workDefaults->assignee('ticket', User::find($data['requester_id'])))) {
                    $validIds = [$assignee];
                    $data['assigned_id'] = $assignee;
                }
                $ticket = new Ticket($data);
                if ($ticket->description !== null) {
                    $ticket->description = $this->descriptionImages->save($ticket->description, $ticket, $trackWrite);
                }
                $ticket->save();
                $ticket->assignedUsers()->sync($validIds);
                foreach ($template?->checklist ?? [] as $title) {
                    DB::table('ticket_checklist_items')->insert(['ticket_id' => $ticket->id, 'title' => $title, 'done' => false, 'created_at' => now(), 'updated_at' => now()]);
                }

                return $ticket;
            });

            Cache::put($idempotencyKey, $ticket->id, now()->addMinutes(10));
        } finally {
            $lock->release();
        }

        $attachIds = $request->input('attachments');
        if (empty($attachIds)) {
            $attachIds = $request->input('attachment_ids');
        }
        try {
            Log::info('tickets.store.attachments_input', ['attachments' => $attachIds]);
        } catch (\Throwable) {
        }
        $this->attachments->adoptFromServerIds($attachIds, $ticket);
        try {
            Log::info('tickets.store.attachments_adopted', ['ticket_id' => $ticket->id]);
        } catch (\Throwable) {
        }

        app(WorkItemNotifier::class)->notifyTicketCreated($ticket, $request->user());

        return redirect()->route('tickets.create', ['locale' => app()->getLocale()])
            ->with('success', 'Ticket created successfully.');
    }

    public function show(Request $request, string $locale, Ticket|string $ticket): RedirectResponse|Response
    {
        $ticket = $ticket instanceof Ticket
            ? $ticket
            : Ticket::withTrashed()->whereTicketReference($ticket)
                ->when(ctype_digit($ticket), fn (Builder $query) => $query->orWhere('id', $ticket))
                ->firstOrFail();

        if (blank($ticket->ticket_no)) {
            return $this->renderTicketDetailPage($request, $ticket);
        }

        return redirect()->to($this->ticketReportDetailUrl($ticket));
    }

    public function reportDetailView(Request $request, string $locale, Ticket $ticket): Response
    {
        return $this->renderTicketDetailPage($request, $ticket);
    }

    private function renderTicketDetailPage(Request $request, Ticket $ticket): Response
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        $this->closeExpiredForDetail($ticket);
        $this->loadTicketDetailRelations($ticket);

        $reportUrl = routeLocale($ticket->trashed() ? 'tickets.report.deleted' : 'tickets.report');
        $backUrl = $this->resolveBackUrl($request, $reportUrl);
        $detail = [
            ...$this->transformTicketDetail($ticket, $request->user()),
            ...$this->lifecycle->history($ticket),
            'priority_changes' => $this->lifecycle->priorityHistory($ticket),
        ];

        return Inertia::render('Tickets/Show', [
            'ticket' => $detail,
            'meta' => [
                'backUrl' => $backUrl,
                'timeZone' => config('app.timezone'),
            ],
        ]);
    }

    public function edit(Request $request, string $locale, Ticket $ticket): RedirectResponse|Response
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        if ($request->boolean('collaboration')) {
            return redirect()->route($ticket->trashed() ? 'tickets.report.deleted' : 'tickets.report', [
                'locale' => $locale,
                'collaboration' => $ticket->id,
            ]);
        }
        abort_if($ticket->trashed(), 404);
        $showUrl = $this->ticketReportDetailUrl($ticket);
        $ticket->ensureEditable($request->user());
        $ticket->load([
            'attachments',
            'assignedUsers',
            'requester',
            'agent',
            'assignee',
        ]);

        $statusOptions = collect($this->statuses())
            ->map(fn (string $status) => [
                'value' => $status,
                'label' => WorkflowStatus::label($status),
            ])
            ->values();

        $priorityOptions = collect($this->priorities())
            ->map(fn (string $priority) => [
                'value' => $priority,
                'label' => $this->reportValueLabel($priority),
            ])
            ->values();

        $viewer = $request->user();
        $lockCoreFields = $viewer
            && ! RoleHelpers::userIsSuperAdmin($viewer)
            && ($ticket->isRequester($viewer) || $ticket->isAgent($viewer));
        $normalizedStatus = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
        $users = $this->usersList($viewer);
        $userOptions = $this->formatUserOptions($users);
        $canSelectRequester = $this->userCanSelectRequester($viewer);
        $unitOptions = $this->unitOptionsForUser($users, $viewer);
        $allowedStatuses = $this->allowedTicketStatuses($viewer, $ticket);

        $ticketPayload = [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'title' => $ticket->title,
            'description' => $this->renderDescription($ticket),
            'reason' => $ticket->reason,
            'letter_no' => $ticket->letter_no,
            'priority' => $ticket->priority,
            'status' => $normalizedStatus,
            'status_id' => $ticket->status_id,
            'status_id_label' => WorkflowStatus::label($normalizedStatus),
            'due_at' => $ticket->deadline()?->toDateString(),
            'worked_on_at' => $this->toIsoString($ticket->worked_on_at),
            'created_at' => $this->toIsoString($ticket->created_at),
            'requester_id' => $ticket->requester_id,
            'agent_id' => $ticket->agent_id,
            'assigned_id' => $ticket->assigned_id,
            'assigned_user_ids' => $ticket->assignedUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'attachments' => $ticket->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
                'delete_url' => $attachment->ticket_confirmation_id ? null : $this->attachmentRoute('attachments.destroy', $attachment),
            ])->values()->all(),
        ];

        return Inertia::render('Tickets/Edit', [
            'ticket' => $ticketPayload,
            'statusOptions' => $statusOptions,
            'priorityOptions' => $priorityOptions,
            'userOptions' => $userOptions,
            'meta' => [
                'showUrl' => $showUrl,
                'canSelectRequester' => $canSelectRequester,
                'requesterLabel' => $this->userDisplayName($ticket->requester) ?? $this->userDisplayName($viewer),
                'from' => $request->query('from'),
                'statusGuide' => $this->statusGuidance(),
                'statusDefault' => WorkflowStatus::label(WorkflowStatus::default()),
                'lockStatus' => empty($allowedStatuses),
                'lockCoreFields' => $lockCoreFields,
                'canEditDeadline' => $this->lifecycle->canEditDeadline($ticket, $viewer),
                'minTicketDate' => now()->toDateString(),
                'allowedStatuses' => $allowedStatuses,
                'unitOptions' => $unitOptions,
                'plantOptions' => UserUnitOptions::groups()['plant'],
            ],
        ]);
    }

    public function manageAttachments(Request $request, string $locale, Ticket $ticket): Response
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        $ticket->ensureEditable($request->user());
        $ticket->load('attachments');

        $ticketPayload = [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'title' => $ticket->title,
            'attachments' => $ticket->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
                'delete_url' => $attachment->ticket_confirmation_id ? null : $this->attachmentRoute('attachments.destroy', $attachment),
            ])->values()->all(),
        ];

        return Inertia::render('Tickets/Attachments/Manage', [
            'ticket' => $ticketPayload,
        ]);
    }

    public function updateAttachments(Request $request, string $locale, Ticket $ticket)
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        $attachIds = $request->input('attachments');
        if (empty($attachIds)) {
            $attachIds = $request->input('attachment_ids');
        }
        DB::transaction(function () use ($attachIds, $ticket, $request) {
            $current = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $current->ensureEditable($request->user());
            $this->attachments->adoptFromServerIds($attachIds, $current);
        });

        return redirect()->route('tickets.attachments.manage', $ticket)->with('success', __('Lampiran diperbarui.'));
    }

    public function update(Request $request, string $locale, Ticket $ticket)
    {
        $actor = $request->user();
        UnitVisibility::ensureTicketAccess($actor, $ticket);
        $ticket->ensureEditable($actor);
        $backTo = $this->resolveBackUrl($request, routeLocale('tickets.report'));
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
            'letter_no' => ['nullable', 'string', 'max:255'],
            'priority' => ['sometimes', 'required', Rule::in($this->priorities())],
            'status' => ['sometimes', 'required', Rule::in($this->statuses())],
            'requester_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', 'exists:users,id'],
            'due_at' => ['sometimes', 'required', 'date'],
            'deadline_reason' => ['nullable', 'string', 'max:1000'],
            ...TicketLifecycle::statusUpdateRules(),
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['string'],
        ]);

        $attachIds = $data['attachments'] ?? $request->input('attachment_ids');
        [$ticket, $previousStatus, $previousAssigned, $deadlineChange] = DB::transaction(function () use ($ticket, $data, $actor, $attachIds) {
            $current = Ticket::lockForUpdate()->findOrFail($ticket->id);
            UnitVisibility::ensureTicketAccess($actor, $current);
            $current->ensureEditable($actor);
            $current->load('assignedUsers');
            $previousStatus = $current->status;
            $previousAssigned = $this->collectTicketAssignedIds($current);
            $fields = \Illuminate\Support\Arr::only($data, ['title', 'reason', 'letter_no', 'requester_id', 'agent_id', 'assigned_id']);
            if (! $this->userCanSelectRequester($actor)) {
                unset($fields['requester_id']);
                if ($current->isRequester($actor) || $current->isAgent($actor)) {
                    unset($fields['title']);
                }
            }
            $deadlineChange = isset($data['due_at'])
                ? $this->lifecycle->changeDeadline($current, $actor, $this->parseDeadline($data['due_at']), $data['deadline_reason'] ?? null)
                : null;
            if (isset($data['priority'])) {
                $this->lifecycle->changePriority($current, $actor, $data['priority']);
            }
            if (isset($data['status'])) {
                $this->lifecycle->changeStatus($current, $actor, $data['status'], $data);
            }

            if (array_key_exists('assigned_user_ids', $data)) {
                $ids = array_values(array_unique($data['assigned_user_ids'] ?? []));
                $fields['assigned_id'] = in_array($fields['assigned_id'] ?? null, $ids) ? $fields['assigned_id'] : ($ids[0] ?? null);
                $current->assignedUsers()->sync($ids);
            }
            $current->fill($fields)->save();
            $this->attachments->adoptFromServerIds($attachIds, $current);

            return [$current->load('assignedUsers'), $previousStatus, $previousAssigned, $deadlineChange];
        });

        $notifier = app(WorkItemNotifier::class);
        $notifier->notifyStatusChanged($ticket, $previousStatus, $actor);
        if ($deadlineChange && ! $ticket->isRequester($actor)) {
            $notifier->notifyTicketDeadlineChanged($ticket, $deadlineChange->reason, $actor);
        }
        $assignedDiff = array_values(array_diff($this->collectTicketAssignedIds($ticket), $previousAssigned));
        if ($assignedDiff) {
            $notifier->notifyTicketAssigned($ticket, $assignedDiff, $actor);
        }

        if ($ticket->review_required && $ticket->canBeRatedBy($actor)) {
            $backTo = $this->ticketReportDetailUrl($ticket, $request->query('from') !== null ? $backTo : null).'#ticket-review';
        }

        return redirect()->to($backTo)->with('success', __('Ticket updated successfully.'));
    }

    private function parseDeadline(string $value): Carbon
    {
        $date = Carbon::parse($value)->setTimezone(config('app.timezone'));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? $date->endOfDay()->setMicrosecond(0) : $date;
    }

    public function destroy(Request $request, string $locale, Ticket $ticket)
    {
        $actor = $request->user();
        UnitVisibility::ensureTicketAccess($actor, $ticket);
        $reason = $request->validate([
            'deletion_reason' => ['required', 'string', 'max:2000'],
        ], [
            'deletion_reason.required' => __('Isi alasan penghapusan.'),
        ])['deletion_reason'];

        DB::transaction(function () use ($ticket, $actor, $reason) {
            $current = Ticket::lockForUpdate()->findOrFail($ticket->id);
            UnitVisibility::ensureTicketAccess($actor, $current);
            $current->forceFill([
                'deleted_by' => $actor->id,
                'deleted_by_name' => $this->userDisplayName($actor),
                'deletion_reason' => trim($reason),
            ])->saveQuietly();
            $current->delete();
        });

        $backTo = $this->resolveBackUrl($request, routeLocale('tickets.report'));

        return redirect()->to($backTo)->with('success', __('Tiket berhasil dihapus.'));
    }

    public function changeStatus(Request $request, string $locale, Ticket $ticket, string $status)
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        abort_unless(in_array($status, WorkflowStatus::all(), true), 422, __('Status tidak valid.'));
        $input = $request->validate(TicketLifecycle::statusUpdateRules());
        [$ticket, $previousStatus] = DB::transaction(function () use ($ticket, $status, $request, $input): array {
            $current = Ticket::lockForUpdate()->findOrFail($ticket->id);
            UnitVisibility::ensureTicketAccess($request->user(), $current);
            $previous = $current->status;
            $this->lifecycle->changeStatus($current, $request->user(), $status, $input);
            $current->save();

            return [$current, $previous];
        });
        app(WorkItemNotifier::class)->notifyStatusChanged($ticket, $previousStatus, $request->user());

        $backTo = $this->resolveBackUrl($request, route('tickets.report', ['locale' => app()->getLocale()]));
        $label = WorkflowStatus::label($status);

        return redirect()->to($backTo)->with('success', 'Ticket status updated to '.$label.'.');
    }

    public function onProgress(Request $request): Response
    {
        $statusScope = array_unique(array_merge(
            WorkflowStatus::equivalents(WorkflowStatus::IN_PROGRESS),
            WorkflowStatus::equivalents(WorkflowStatus::CONFIRMATION)
        ));

        $origin = $this->pageOrigin($request, 'tickets.on-progress');
        $actor = $request->user();

        /** @var Builder $ticketsQuery */
        $ticketsQuery = UnitVisibility::scopeTickets(Ticket::query(), $actor);
        $confirmationScope = WorkflowStatus::filterStatus(clone $ticketsQuery, WorkflowStatus::CONFIRMATION);
        $this->lifecycle->closeExpired($confirmationScope, onlyUnworkedOrConfirmation: true);

        $tickets = $ticketsQuery
            ->select(['id', 'ticket_no', 'title', 'description', 'status', 'updated_at', 'requester_id', 'agent_id', 'assigned_id'])
            ->with('assignedUsers:id')
            ->whereIn('status', $statusScope)
            ->latest('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (Ticket $ticket) => $this->transformTicketOnProgress($ticket, $origin, $actor))
            ->values();

        return Inertia::render('Tickets/OnProgress', [
            'tickets' => $tickets,
        ]);
    }

    public function report(Request $request)
    {
        if ($request->boolean('deleted')) {
            return redirect()->route('tickets.report.deleted', ['locale' => $request->route('locale')] + $request->except('deleted'));
        }

        $filters = $this->resolveTicketReportFilters($request);
        $actor = $request->user();
        $archived = $filters['deleted'];
        $reportRoute = $archived ? 'tickets.report.deleted' : 'tickets.report';
        $this->closeExpiredForReport($filters, $actor);

        $tickets = $this->ticketReportPaginator($filters, $request, $actor);
        if ($request->expectsJson() && $request->header('X-Report-Page') === 'items') {
            return response()->json(['items' => $tickets]);
        }

        $statusOptions = collect($this->statuses())
            ->map(fn (string $status) => [
                'value' => $status,
                'label' => WorkflowStatus::label($status),
            ])
            ->values()
            ->all();

        $summary = $this->ticketReportSummary($filters, $actor);
        $collaborationTicket = null;
        if ($request->integer('collaboration') > 0) {
            $selectedTicket = UnitVisibility::scopeTickets(Ticket::withTrashed(), $actor)
                ->when($archived, fn (Builder $query) => $query->onlyTrashed())
                ->find($request->integer('collaboration'), ['id', 'ticket_no', 'title', 'status', 'deleted_at']);
            if ($selectedTicket?->trashed() && ! $archived) {
                return redirect()->route('tickets.report.deleted', [
                    'locale' => $request->route('locale'),
                    'collaboration' => $selectedTicket->id,
                ]);
            }
            $collaborationTicket = $selectedTicket?->only('id', 'ticket_no', 'title', 'status');
        }

        return Inertia::render('WorkItemReport', [
            'kind' => 'ticket',
            'archived' => $archived,
            'reportLinks' => [
                'index' => routeLocale($reportRoute, absolute: false),
                'download' => routeLocale($reportRoute.'.download', $this->ticketReportQueryParams($filters), false),
                'toggleArchive' => routeLocale($archived ? 'tickets.report' : 'tickets.report.deleted', absolute: false),
            ],
            'filters' => [
                'q' => $filters['q'],
                'status' => $filters['status'],
                'from' => $filters['from'],
                'to' => $filters['to'],
            ],
            'statusOptions' => $statusOptions,
            'priorityOptions' => collect($this->priorities())->map(fn (string $priority) => [
                'value' => $priority,
                'label' => $this->reportValueLabel($priority),
            ])->all(),
            'minDeadline' => now()->toDateString(),
            'collaborationTicket' => $collaborationTicket,
            'summary' => $summary,
            'items' => $tickets,
        ]);
    }

    public function downloadReport(Request $request)
    {
        if ($request->boolean('deleted')) {
            return redirect()->route('tickets.report.deleted.download', ['locale' => $request->route('locale')] + $request->except('deleted'));
        }

        $filters = $this->resolveTicketReportFilters($request);
        $statusNormalized = $filters['normalized_status'];
        $viewer = $request->user();
        $this->closeExpiredForReport($filters, $viewer);
        $tickets = $this->buildTicketReportQuery($filters, false, $viewer)
            ->with('requester')
            ->get();
        $feedback = $this->ticketFeedbackForPdf($tickets->modelKeys(), $viewer);

        $tz = config('app.timezone');
        $statusLabel = $statusNormalized ? WorkflowStatus::label($statusNormalized) : __('Semua');

        $rows = $tickets->map(function (Ticket $ticket) use ($tz, $feedback) {
            $status = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
            $stars = $feedback->get($ticket->id)['stars'] ?? null;

            return [
                $ticket->ticket_no ?? '—',
                $ticket->title ?? '—',
                WorkflowStatus::label($status),
                $this->reportValueLabel($ticket->priority),
                $this->formatDate($ticket->deadline(), 'd M Y H:i', $tz),
                $this->workedOnDisplay($ticket, $tz),
                $this->formatDate($ticket->created_at, 'd M Y H:i', $tz),
                $this->formatDate($ticket->updated_at, 'd M Y H:i', $tz),
                $stars ?? ($status === WorkflowStatus::DONE ? __('Belum dinilai') : '—'),
                $this->formatSlaLabel($ticket->sla) ?? '—',
                $this->userDisplayName($ticket->requester),
            ];
        })->toArray();

        $columns = [
            ['label' => __('ticket_report.number'), 'width' => 13, 'reference' => true],
            ['label' => __('Judul'), 'width' => 16],
            ['label' => __('report_pdf.status'), 'width' => 10],
            ['label' => __('report_pdf.priority'), 'width' => 6],
            ['label' => __('ticket_report.due'), 'width' => 9],
            ['label' => __('Mulai dikerjakan'), 'width' => 8],
            ['label' => __('report_pdf.created'), 'width' => 8],
            ['label' => __('report_pdf.updated'), 'width' => 8],
            ['label' => __('Penilaian'), 'width' => 7],
            ['label' => 'SLA', 'width' => 6],
            ['label' => __('report_pdf.requester'), 'width' => 9],
        ];

        $meta = [
            'summary' => $this->ticketReportSummary($filters, $viewer),
            'filters' => [
                __('report_pdf.period') => $this->reportExport->periodLabel($filters['from_date'], $filters['to_date']),
                __('report_pdf.status') => $statusLabel,
                __('report_pdf.keyword') => $filters['q'] !== '' ? $filters['q'] : __('report_pdf.all'),
            ],
        ];

        $reportName = $filters['deleted'] ? __('Tiket Dihapus') : __('Laporan Tiket');
        $filename = sprintf('tickets-%s-%s.pdf', $filters['deleted'] ? 'deleted' : 'report', now()->format('Ymd-His'));

        return $this->reportExport->downloadPdf(
            $reportName,
            $columns,
            $rows,
            $meta,
            $filename,
            detailView: 'reports.pdf.ticket-record',
            details: $this->ticketPdfEntries($tickets, $feedback, $viewer),
        );
    }

    private function closeExpiredForReport(array $filters, ?User $viewer): void
    {
        if (! $filters['deleted']) {
            $filters['normalized_status'] = null;
            $this->lifecycle->closeExpired($this->buildTicketReportQuery($filters, false, $viewer)->reorder(), onlyUnworkedOrConfirmation: true);
        }
    }

    private function ticketReportSummary(array $filters, ?User $viewer = null): array
    {
        $query = $this->buildTicketReportQuery($filters, false, $viewer);
        $counts = WorkflowStatus::countStatuses($query);

        return [
            'total' => array_sum($counts),
            'in_progress' => $counts[WorkflowStatus::IN_PROGRESS],
            'done' => $counts[WorkflowStatus::DONE],
            'organization' => \App\Support\RoleHelpers::userIsSuperAdmin($viewer)
                ? app(\App\Services\WorkspaceDashboardData::class)->organization($query, 'ticket', $counts) : null,
        ];
    }

    private function ticketReportPaginator(array $filters, Request $request, ?User $viewer = null)
    {
        $perPageParam = 'per_page';
        $pageName = 'page';

        $perPage = $request->integer($perPageParam, app(\App\Services\SettingsService::class)->get('general', 'default_page_size', 15));
        $perPage = min(max($perPage, 5), 200);

        $origin = $this->pageOrigin($request, 'tickets.report');

        $query = $this->buildTicketReportQuery($filters, true, $viewer)
            ->select('tickets.*')
            ->addSelect(['feedback_rating' => DB::table('ticket_feedback')->select('rating')
                ->whereColumn('ticket_feedback.ticket_id', 'tickets.id')]);

        return $query
            ->paginate($perPage, ['*'], $pageName)
            ->appends($this->ticketReportQueryParams($filters))
            ->through(fn (Ticket $ticket) => $this->transformTicketReportRow($ticket, $origin, $viewer));
    }

    private function buildTicketReportQuery(array $filters, bool $withRelations = false, ?User $viewer = null): Builder
    {
        $query = UnitVisibility::scopeTickets(Ticket::query(), $viewer)->searchReport($filters['q']);

        if ($filters['deleted']) {
            $query->onlyTrashed()->orderByDesc('deleted_at');
        }

        if ($withRelations) {
            $userColumns = $this->userRelationColumns();
            $query->with([
                'requester:'.$userColumns,
                'agent:'.$userColumns,
                'assignee:'.$userColumns,
                'assignedUsers:'.$userColumns,
                'attachments:id,attachable_id,attachable_type,original_name,size',
            ]);
        }

        if ($filters['normalized_status']) {
            WorkflowStatus::filterStatus($query, $filters['normalized_status']);
        }

        if ($filters['from_date']) {
            $from = $filters['from_date'];
            $query->where(function (Builder $b) use ($from) {
                $b->whereDate('due_at', '>=', $from)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('due_at')->whereDate('due_date', '>=', $from));
            });
        }

        if ($filters['to_date']) {
            $to = $filters['to_date'];
            $query->where(function (Builder $b) use ($to) {
                $b->whereDate('due_at', '<=', $to)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('due_at')->whereDate('due_date', '<=', $to));
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    private function transformTicketReportRow(Ticket $ticket, string $origin, ?User $viewer): array
    {
        $status = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
        $tz = config('app.timezone');
        [, $completedAt] = SlaClock::dates($ticket, 'ticket');
        $sla = $ticket->sla;
        $canEdit = $viewer && $ticket->canBeEditedBy($viewer);

        $requesterName = $this->userDisplayName($ticket->requester);
        $agentName = $this->userDisplayName($ticket->agent);
        $assigneeName = $this->userDisplayName($ticket->assignee);
        $assignedUsers = $ticket->relationLoaded('assignedUsers')
            ? $ticket->assignedUsers->map(fn ($user) => [
                'id' => $user->id,
                'name' => $this->userDisplayName($user),
                'email' => $user->email ?? null,
            ])->values()->all()
            : [];

        $attachments = $ticket->relationLoaded('attachments')
            ? $ticket->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
            ])->values()->all()
            : [];

        return [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'title' => $ticket->title,
            'description' => $this->renderDescription($ticket),
            'priority' => $ticket->priority,
            'priority_label' => ucfirst($ticket->priority ?? '—'),
            'status' => $status,
            'status_label' => WorkflowStatus::label($status),
            'status_badge' => WorkflowStatus::badgeClass($status),
            'status_id' => $ticket->status_id,
            'status_id_label' => WorkflowStatus::label($status),
            'reason' => $ticket->reason,
            'letter_no' => $ticket->letter_no,
            'due_display' => $this->formatDate($ticket->deadline(), 'd M Y H:i', $tz),
            'due_date' => $ticket->deadline()?->toDateString(),
            'editable' => [
                'statuses' => $canEdit ? array_values(array_diff($this->allowedTicketStatuses($viewer, $ticket), [$status])) : [],
                'priority' => $canEdit && $status !== WorkflowStatus::DONE && $this->lifecycle->canEditPriority($ticket, $viewer),
                'deadline' => $canEdit && $this->lifecycle->canEditDeadline($ticket, $viewer),
            ],
            'completed_display' => $this->formatDate($completedAt, 'd M Y H:i', $tz),
            'worked_on_display' => $this->workedOnDisplay($ticket, $tz),
            'feedback_rating' => $ticket->feedback_rating !== null ? (int) $ticket->feedback_rating : null,
            'can_rate' => $viewer && $ticket->feedback_rating === null && $ticket->canBeRatedBy($viewer),
            'created_display' => $this->formatDate($ticket->created_at, 'd M Y H:i', $tz),
            'updated_display' => $this->formatDate($ticket->updated_at, 'd M Y H:i', $tz),
            'sla' => $sla,
            'sla_label' => $this->formatSlaLabel($sla),
            'requester' => $requesterName ? [
                'name' => $requesterName,
            ] : null,
            'agent' => $agentName ? ['name' => $agentName] : null,
            'assignee' => $assigneeName ? ['name' => $assigneeName] : null,
            'assigned_users' => $assignedUsers,
            'attachments' => $attachments,
            'links' => [
                'show' => $this->ticketReportDetailUrl($ticket, $origin),
                'update' => $canEdit ? routeLocale('tickets.update', ['ticket' => $ticket->id], false) : null,
                'delete' => $ticket->trashed() ? null : routeLocale('tickets.destroy', [
                    'ticket' => $ticket->id,
                ]),
            ],
        ];
    }

    private function ticketReportQueryParams(array $filters): array
    {
        return array_filter([
            'q' => $filters['q'] ?? null,
            'status' => $filters['status'] ?? null,
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
        ], fn ($value) => filled($value));
    }

    private function resolveTicketReportFilters(Request $request): array
    {
        $statusInput = $request->query('status');
        $normalizedStatus = $statusInput ? WorkflowStatus::normalize($statusInput) : null;
        if ($normalizedStatus && ! in_array($normalizedStatus, $this->statuses(), true)) {
            $normalizedStatus = null;
        }

        $from = (string) ($request->query('from') ?? '');
        $to = (string) ($request->query('to') ?? '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) ($statusInput ?? ''),
            'normalized_status' => $normalizedStatus,
            'from' => $from,
            'to' => $to,
            'from_date' => $this->parseTicketReportDate($from, true),
            'to_date' => $this->parseTicketReportDate($to, false),
            'deleted' => $request->routeIs('tickets.report.deleted', 'tickets.report.deleted.download'),
        ];
    }

    private function parseTicketReportDate(?string $value, bool $startOfDay = true): ?Carbon
    {
        if (! $value) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach (['d/m/Y', 'Y-m-d'] as $format) {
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

    private function userRelationColumns(): string
    {
        $columns = ['id'];
        foreach (['first_name', 'last_name', 'name', 'full_name', 'username', 'email'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                $columns[] = $column;
            }
        }

        return implode(',', array_unique($columns));
    }

    public function downloadDetail(Request $request, string $locale, Ticket $ticket)
    {
        $viewer = $request->user();
        UnitVisibility::ensureTicketAccess($viewer, $ticket);
        $this->closeExpiredForDetail($ticket);
        $feedback = $this->ticketFeedbackForPdf([$ticket->id], $viewer);
        $detail = $this->ticketPdfEntries($ticket->newCollection([$ticket]), $feedback, $viewer)->first();
        $filename = sprintf('ticket-%s-detail.pdf', $ticket->ticket_no ? Str::slug($ticket->ticket_no) : $ticket->id);

        return $this->reportExport->downloadViewPdf('reports.pdf.ticket-detail', $detail, $filename);
    }

    private function closeExpiredForDetail(Ticket $ticket): void
    {
        if (! $ticket->trashed() && ! $ticket->closed_without_work
            && ($ticket->status === WorkflowStatus::CONFIRMATION || $ticket->isLockedForEditing())) {
            $this->lifecycle->closeExpired(Ticket::query()->whereKey($ticket->id), onlyUnworkedOrConfirmation: true);
            $ticket->refresh();
        }
    }

    private function ticketFeedbackForPdf(array $ticketIds, ?User $viewer): Collection
    {
        $canViewDetails = RoleHelpers::userIsSuperAdmin($viewer);

        return TicketFeedback::query()
            ->whereIntegerInRaw('ticket_id', $ticketIds)
            ->when($canViewDetails, fn ($query) => $query->with('reviewer'), fn ($query) => $query->select(['ticket_id', 'rating']))
            ->get()
            ->mapWithKeys(function (TicketFeedback $review) use ($canViewDetails) {
                $rating = min(5, max(0, $review->rating));

                return [$review->ticket_id => [
                    'stars' => str_repeat('★', $rating).str_repeat('☆', 5 - $rating),
                    ...($canViewDetails ? [
                        'reviewer' => $review->reviewer?->display_name,
                        'hide_name' => $review->hide_name,
                        'comment' => $review->comment,
                        'quick_tags' => $review->quick_tags ?? [],
                        'reopen_requested' => $review->reopen_requested,
                    ] : []),
                ]];
            });
    }

    private function ticketPdfEntries(EloquentCollection $tickets, Collection $feedback, ?User $viewer): LazyCollection
    {
        $tickets->loadMissing(['attachments', 'requester', 'agent', 'assignedUsers', 'confirmations.actor', 'confirmations.evidence', 'deadlineChanges.actor']);
        $ids = $tickets->modelKeys();
        $internalIds = $viewer
            ? $tickets->filter(fn (Ticket $ticket) => $ticket->canReadInternalMessages($viewer))->modelKeys()
            : [];

        $checklists = DB::table('ticket_checklist_items')->whereIntegerInRaw('ticket_id', $ids)
            ->orderBy('id')->get()->groupBy('ticket_id');
        $messages = DB::table('ticket_messages')->join('users', 'users.id', '=', 'ticket_messages.user_id')
            ->whereIntegerInRaw('ticket_messages.ticket_id', $ids)
            ->where(fn ($query) => $query->where('ticket_messages.internal', false)
                ->orWhereIntegerInRaw('ticket_messages.ticket_id', $internalIds))
            ->select('ticket_messages.*', 'users.first_name', 'users.last_name')
            ->orderBy('ticket_messages.id')->get()->groupBy('ticket_id');

        return $tickets->lazy()->map(fn (Ticket $ticket) => $this->ticketPdfData(
            $ticket,
            $feedback->get($ticket->id),
            $checklists->get($ticket->id, collect()),
            $messages->get($ticket->id, collect()),
        ));
    }

    private function ticketPdfData(Ticket $ticket, ?array $feedback, Collection $checklist, Collection $messages): array
    {
        $detail = [
            ...$this->transformTicketDetail($ticket),
            ...$this->lifecycle->history($ticket, forPdf: true),
        ];

        $timeline = [
            'created_at' => $this->formatReportDate($detail['timeline']['created_at']),
            'updated_at' => $this->formatReportDate($detail['timeline']['updated_at']),
            'due_at' => $this->formatReportDate($detail['timeline']['due_at']),
            'worked_on_at' => $ticket->closed_without_work ? __('Tidak dikerjakan') : $this->formatReportDate($detail['timeline']['worked_on_at']),
            'finish_at' => $this->formatReportDate($detail['timeline']['finish_at']),
        ];

        $description = $this->descriptionImages->forPdf((string) $ticket->description, $ticket);
        if (trim(strip_tags($description)) === '' && ! str_contains($description, '<img ')) {
            $description = '<p>'.e(__('ticket_report.no_description')).'</p>';
        }

        $assignedUsers = $detail['assigned_users'] ?? [];

        $attachments = collect($detail['attachments'] ?? [])->map(function (array $attachment) {
            return [
                'name' => $attachment['name'] ?? null,
                'size' => isset($attachment['size']) ? $this->formatFileSize($attachment['size']) : null,
                'download_url' => $attachment['download_url'] ?? null,
            ];
        })->values()->all();

        return [
            'title' => $detail['title'] ?? __('ticket_report.title'),
            'ticket' => $detail,
            'labels' => [
                'priority' => $this->reportValueLabel($ticket->priority),
                'sla' => $this->formatSlaLabel($ticket->sla) ?? '-',
            ],
            'timeline' => $timeline,
            'description' => $description,
            'assignedUsers' => $assignedUsers,
            'attachments' => $attachments,
            'feedback' => $feedback,
            'checklist' => $checklist,
            'messages' => $messages->map(fn ($message) => [
                'author' => trim($message->first_name.' '.$message->last_name),
                'date' => $this->formatReportDate($message->created_at),
                'body' => $message->body,
                'internal' => (bool) $message->internal,
            ]),
        ];
    }

    private function formatReportDate($value): ?string
    {
        return $value
            ? Carbon::parse($value)->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('d M Y H:i')
            : null;
    }

    private function loadTicketDetailRelations(Ticket $ticket): void
    {
        $ticket->load(['attachments', 'requester', 'agent', 'assignedUsers']);
    }

    private function reportValueLabel(?string $value): string
    {
        if (! $value) {
            return '—';
        }

        return in_array($value, ['high', 'medium', 'low'], true)
            ? __('ticket_report.'.$value)
            : __(ucfirst($value));
    }

    private function transformTicketSummary(Ticket $ticket, string $origin, array $statusLabelMap): array
    {
        $status = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
        $statusLabel = WorkflowStatus::label($status);

        $requesterName = $this->userDisplayName($ticket->requester);

        $normalizedOrigin = $this->normalizeInternalUrl($origin);

        return [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'title' => $ticket->title,
            'priority' => $ticket->priority,
            'status' => $status,
            'status_label' => $statusLabel,
            'status_id' => $ticket->status_id,
            'status_id_label' => $statusLabel,
            'due_at' => $this->toIsoString($ticket->deadline()),
            'updated_at' => $this->toIsoString($ticket->updated_at),
            'requester' => $requesterName ? [
                'id' => $ticket->requester?->id,
                'name' => $requesterName,
            ] : null,
            'links' => [
                'show' => $this->ticketReportDetailUrl($ticket),
                'edit' => route('tickets.edit', ['locale' => app()->getLocale(),
                    'ticket' => $ticket->id]),
                'delete' => route('tickets.destroy', ['locale' => app()->getLocale(),
                    'ticket' => $ticket->id]),
            ],
        ];
    }

    private function transformTicketOnProgress(Ticket $ticket, string $origin, ?User $actor): array
    {
        $status = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
        $statusLabel = WorkflowStatus::label($status);
        $normalizedOrigin = $this->normalizeInternalUrl($origin);

        $statusActions = collect([
            WorkflowStatus::IN_PROGRESS,
            WorkflowStatus::CONFIRMATION,
            WorkflowStatus::REVISION,
            WorkflowStatus::DONE,
            WorkflowStatus::NEW,
        ])->filter(fn (string $candidate) => $actor && $ticket->canUserSetStatus($actor, $candidate))
            ->map(fn (string $candidate) => [
                'value' => $candidate,
                'label' => WorkflowStatus::label($candidate),
                'url' => route('tickets.status.change', [
                    'locale' => app()->getLocale(),
                    'ticket' => $ticket->id,
                    'status' => $candidate,
                ]),
            ])
            ->values()
            ->all();

        return [
            'id' => $ticket->id,
            'title' => $ticket->title,
            'description' => strip_tags((string) $ticket->description),
            'status' => $status,
            'status_label' => $statusLabel,
            'updated_diff' => $ticket->updated_at?->diffForHumans(),
            'links' => [
                'show' => $this->ticketReportDetailUrl($ticket),
                'edit' => $actor && $ticket->canBeEditedBy($actor)
                    ? routeLocale('tickets.edit', ['ticket' => $ticket->id, 'from' => $normalizedOrigin])
                    : null,
            ],
            'status_actions' => $statusActions,
        ];
    }

    private function userDisplayName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        $full = trim(implode(' ', array_filter([$user->first_name ?? null, $user->last_name ?? null])));
        if ($full !== '') {
            return $full;
        }

        foreach (['name', 'full_name', 'username', 'email'] as $attr) {
            $value = $user->{$attr} ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return 'User #'.$user->id;
    }

    private function pageOrigin(Request $request, string $fallbackRoute): string
    {
        $uri = $request->getRequestUri();
        if (is_string($uri) && $uri !== '') {
            return $uri;
        }

        return $this->normalizeInternalUrl(route($fallbackRoute));
    }

    private function transformTicketDetail(Ticket $ticket, ?User $viewer = null): array
    {
        $normalizedStatus = WorkflowStatus::normalize($ticket->status ?? WorkflowStatus::NEW);
        $statusLabel = WorkflowStatus::label($normalizedStatus);

        return [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'title' => $ticket->title,
            'description' => $this->renderDescription($ticket),
            'priority' => $ticket->priority,
            'status' => $normalizedStatus,
            'status_label' => $statusLabel,
            'status_id' => $ticket->status_id,
            'status_id_label' => $statusLabel,
            'sla' => $ticket->sla,
            'closed_without_work' => (bool) $ticket->closed_without_work,
            'reason' => $ticket->reason,
            'letter_no' => $ticket->letter_no,
            'deletion' => $ticket->trashed() ? [
                'reason' => $ticket->deletion_reason,
                'by' => $ticket->deleted_by_name,
                'at' => $this->toIsoString($ticket->deleted_at),
                'display_at' => $this->formatDate($ticket->deleted_at, 'l, d M Y H:i:s T', config('app.timezone')),
            ] : null,
            'timeline' => [
                'created_at' => $this->toIsoString($ticket->created_at),
                'updated_at' => $this->toIsoString($ticket->updated_at),
                'due_at' => $this->toIsoString($ticket->deadline()),
                'worked_on_at' => $this->toIsoString($ticket->worked_on_at),
                'finish_at' => $normalizedStatus === WorkflowStatus::DONE
                    ? $this->toIsoString($ticket->completed_at ?? $ticket->updated_at)
                    : null,
            ],
            'requester' => $ticket->requester ? [
                'id' => $ticket->requester->id,
                'name' => $this->userDisplayName($ticket->requester),
                'email' => $ticket->requester->email,
            ] : null,
            'agent' => $ticket->agent ? [
                'id' => $ticket->agent->id,
                'name' => $this->userDisplayName($ticket->agent),
                'email' => $ticket->agent->email,
            ] : null,
            'assigned_users' => $ticket->assignedUsers->map(fn ($user) => [
                'id' => $user->id,
                'name' => $this->userDisplayName($user),
                'email' => $user->email,
            ])->values()->all(),
            'attachments' => $ticket->attachments->whereNull('ticket_confirmation_id')->map(fn ($attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'view_url' => $this->attachmentRoute('attachments.view', $attachment),
                'download_url' => $this->attachmentRoute('attachments.download', $attachment),
            ])->values()->all(),
            'links' => [
                'index' => routeLocale($ticket->trashed() ? 'tickets.report.deleted' : 'tickets.report', absolute: false),
                'detail' => $this->ticketReportDetailUrl($ticket),
                'pdf' => route('tickets.report.detail', ['locale' => app()->getLocale(), 'ticket' => $ticket->id]),
            ],
        ];
    }

    private function resolveBackUrl(Request $request, string $fallback): string
    {
        $from = $request->query('from', $request->input('from'));
        if (is_string($from) && $from !== '' && $this->isSafeRedirect($from)) {
            return $this->normalizeInternalUrl($from);
        }

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '' && $this->isSafeRedirect($referer)) {
            return $this->normalizeInternalUrl($referer);
        }

        return $this->normalizeInternalUrl($fallback);
    }

    private function isSafeRedirect(string $url): bool
    {
        try {
            $app = rtrim((string) config('app.url'), '/');

            if (preg_match('/[\\\\\x00-\x20]/', $url)) {
                return false;
            }

            return (str_starts_with($url, '/') && !str_starts_with($url, '//'))
                || ($app !== '' && ($url === $app || str_starts_with($url, $app.'/')));
        } catch (\Throwable) {
            return false;
        }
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
        } catch (\Throwable) {
        }

        return $url;
    }

    /**
     * @return array<int>
     */
    private function collectTicketAssignedIds(Ticket $ticket): array
    {
        $ids = [];

        $assignedUsers = $ticket->relationLoaded('assignedUsers')
            ? $ticket->assignedUsers
            : $ticket->assignedUsers()->get(['users.id']);

        foreach ($assignedUsers as $user) {
            $ids[] = (int) $user->id;
        }

        if ($ticket->assigned_id) {
            $ids[] = (int) $ticket->assigned_id;
        }

        return array_values(array_unique($ids));
    }

    public function descriptionImage(Request $request, Ticket $ticket, string $image)
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);

        return $this->descriptionImages->response($ticket, $image);
    }

    private function renderDescription(Ticket $ticket): ?string
    {
        return $ticket->description === null
            ? null
            : $this->descriptionImages->forWeb($ticket->description, $ticket);
    }

    private function toIsoString($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            $dt = $value instanceof Carbon ? $value : Carbon::parse($value);

            return $dt->toISOString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatSlaLabel(?string $value): ?string
    {
        return match ($value) {
            'ontime' => __('On Time'),
            'late' => __('Late'),
            default => null,
        };
    }

    private function workedOnDisplay(Ticket $ticket, ?string $tz): string
    {
        return $ticket->closed_without_work ? __('Tidak dikerjakan') : $this->formatDate($ticket->worked_on_at, 'd M Y H:i', $tz);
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
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function buildRangeLabel($start, $end): string
    {
        $tz = config('app.timezone');
        $startLabel = $this->formatDate($start, 'd M Y', $tz);
        $endLabel = $this->formatDate($end, 'd M Y', $tz);

        if ($startLabel === '—' && $endLabel === '—') {
            return '—';
        }

        if ($startLabel === '—') {
            return 'Sampai '.$endLabel;
        }

        if ($endLabel === '—') {
            return 'Mulai '.$startLabel;
        }

        return $startLabel.' - '.$endLabel;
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
}

