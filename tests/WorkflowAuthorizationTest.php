<?php

use App\Domains\Project\Models\Project;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Notifications\WorkItemNotification;
use App\Services\ReminderService;
use App\Services\ReportExportService;
use App\Services\WorkItemNotifier;
use App\Support\SessionExpiry;
use App\Support\WorkflowStatus;
use Database\Seeders\WorkflowSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2025_07_23_023014_create_permission_tables.php',
            'database/migrations/2025_08_26_000007_create_attachments_tables.php',
            'database/migrations/2025_09_22_000000_create_notifications_table.php',
            'database/migrations/2025_11_19_000001_add_unit_to_users_table.php',
            'database/migrations/2026_07_13_000000_create_workflow_management_tables.php',
            'database/migrations/2026_07_13_000001_add_workflow_permissions.php',
            'database/migrations/2026_07_13_000002_repair_workflow_management_tables.php',
            'database/migrations/2026_07_20_000000_upgrade_workflow_runtime_audit.php',
            'database/migrations/2026_07_20_120000_add_semantic_workflow_identifiers.php',
            'database/migrations/2026_08_19_000000_normalize_workflow_stage_positions.php',
        ],
        '--force' => true,
    ]);

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Schema::create('tickets', function ($table) {
        $table->id();
        $table->uuid('uuid')->nullable()->unique();
        $table->string('ticket_no')->nullable();
        $table->string('title');
        $table->text('description')->nullable();
        $table->string('reason')->nullable();
        $table->string('priority')->default('medium');
        $table->date('due_date')->nullable();
        $table->date('finish_date')->nullable();
        $table->string('sla')->nullable();
        $table->timestamp('due_at')->nullable();
        $table->timestamp('finish_at')->nullable();
        $table->timestamp('worked_on_at')->nullable();
        $table->timestamp('confirmation_at')->nullable();
        $table->timestamp('completed_at')->nullable();
        $table->string('type')->default('incident');
        $table->string('status_id')->nullable();
        $table->string('status')->default('new');
        $table->foreignId('requester_id')->nullable();
        $table->foreignId('agent_id')->nullable();
        $table->foreignId('assigned_id')->nullable();
        $table->timestamps();
    });
    (require database_path('migrations/2026_12_01_000000_add_review_required_to_tickets_table.php'))->up();
    (require database_path('migrations/2026_12_08_000000_add_deletion_details_to_tickets_table.php'))->up();
    (require database_path('migrations/2026_12_08_000001_add_closed_without_work_to_tickets_table.php'))->up();
    Schema::create('tasks', function ($table) {
        $table->id();
        $table->uuid('uuid')->nullable()->unique();
        $table->string('task_no')->nullable();
        $table->foreignId('ticket_id')->nullable();
        $table->foreignId('project_id')->nullable();
        $table->foreignId('assignee_id')->nullable();
        $table->string('title');
        $table->text('description')->nullable();
        $table->string('status')->default('new');
        $table->date('start_date')->nullable();
        $table->date('end_date')->nullable();
        $table->foreignId('created_by')->nullable();
        $table->text('planning')->nullable();
        $table->string('priority')->nullable();
        $table->text('assigned_to')->nullable();
        $table->timestamp('due_at')->nullable();
        $table->timestamp('completed_at')->nullable();
        $table->string('public_slug')->nullable();
        $table->timestamps();
    });
    Schema::create('ticket_assignees', function ($table) {
        $table->foreignId('ticket_id');
        $table->foreignId('user_id');
        $table->timestamps();
    });
    Schema::create('projects', function ($table) {
        $table->id();
        $table->uuid('uuid')->nullable();
        $table->string('project_no')->nullable();
        $table->string('public_slug')->nullable();
        $table->string('title');
        $table->text('description')->nullable();
        $table->string('status')->default('new');
        $table->string('status_id')->nullable();
        $table->foreignId('created_by')->nullable();
        $table->foreignId('requester_id')->nullable();
        $table->foreignId('agent_id')->nullable();
        $table->foreignId('assigned_id')->nullable();
        $table->date('end_date')->nullable();
        $table->timestamps();
    });
    Schema::create('project_pics', function ($table) {
        $table->id();
        $table->foreignId('project_id');
        $table->foreignId('user_id');
    });
});

function workflowUserWithRole(string $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

function workflowPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'Approval Flow',
        'code' => 'APPROVAL_FLOW',
        'entity_type' => 'ticket',
        'description' => 'Workflow test',
        'is_active' => true,
        'trigger_conditions' => [],
        'stages' => [
            [
                'name' => 'New',
                'status_key' => 'new',
                'responsible_role' => null,
                'responsible_user_id' => null,
                'action_label' => 'Start',
                'instructions' => null,
            ],
            [
                'name' => 'Done',
                'status_key' => 'done',
                'responsible_role' => null,
                'responsible_user_id' => null,
                'action_label' => 'Finish',
                'instructions' => null,
            ],
        ],
    ], $overrides);
}

function workflowInertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
    ];
}

test('Tickme assistant uses authorized data across portals regardless of the open dashboard', function (?string $workspace, string $message, array $sourceTypes) {
    $viewer = workflowUserWithRole('user', ['unit' => 'IT']);
    $outsider = workflowUserWithRole('user', ['unit' => 'Finance']);
    $dueDate = now()->subDay()->toDateString();
    foreach ([
        'ticket' => ['TCK-20261208-', 'requester_id', 'due_date'],
        'task' => ['TSK2026', 'created_by', 'end_date'],
        'project' => ['PRJ2026', 'requester_id', 'end_date'],
    ] as $type => [$prefix, $ownership, $date]) {
        $defaults = [
            'description' => 'Replace the printer cable.',
            $date => $dueDate,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $slug = $type !== 'ticket' ? ['public_slug' => 'printer-'.$type] : [];
        DB::table($type.'s')->insert([
            [$type.'_no' => $prefix.'0001', 'title' => 'Printer '.$type, 'status' => 'new', $ownership => $viewer->id] + $slug + $defaults,
            [$type.'_no' => $prefix.'0002', 'title' => 'Completed work', 'status' => 'done', $ownership => $viewer->id]
                + ($type !== 'ticket' ? ['public_slug' => 'complete-'.$type] : []) + $defaults,
            [$type.'_no' => $prefix.'0003', 'title' => 'Private printer work', 'status' => 'new', $ownership => $outsider->id]
                + ($type !== 'ticket' ? ['public_slug' => 'private-'.$type] : []) + $defaults,
        ]);
    }

    $answer = $sourceTypes === [] ? 'Each portal has two records.' : 'Printer work is overdue. [S1]';
    config(['services.gemini.api_key' => 'test-key']);
    \Illuminate\Support\Facades\Http::fake([
        'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $answer]]]]],
        ]),
    ]);

    $payload = ['message' => $message] + ($workspace === null ? [] : ['workspace' => $workspace]);
    $this->actingAs($viewer)->postJson(route('ai.gemini.chat', ['locale' => 'en']), $payload)
        ->assertOk()->assertJsonPath('reply', $answer)
        ->assertJsonCount(count($sourceTypes), 'sources');

    \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($message, $sourceTypes, $viewer, $dueDate) {
        [$dataPart, $question] = $request['contents'][0]['parts'];
        $context = json_decode(explode("\n", $dataPart['text'], 2)[1], true, flags: JSON_THROW_ON_ERROR);
        expect($question['text'])->toBe($message)
            ->and(array_column($context['sources'] ?? [], 'type'))->toBe($sourceTypes)
            ->and($dataPart['text'])->not->toContain($viewer->email, 'Private printer work');
        if ($sourceTypes === []) {
            expect(array_keys($context['dashboards']))->toBe(['ticket', 'task', 'project']);
            foreach ($context['dashboards'] as $dashboard) {
                expect($dashboard['summary'])->toBe(['total' => 2, 'active' => 1, 'done' => 1, 'overdue' => 1, 'completion_rate_percent' => 50]);
            }
        } else {
            expect($context)->not->toHaveKey('dashboards')
                ->and($context['sources'][0]['deadline'])->toBe($dueDate)
                ->and($context['sources'][0]['title'])->toContain('Printer '.$sourceTypes[0]);
        }

        return true;
    });
})->with([
    ['ticket', 'Status TSK20260001', ['task']],
    ['task', 'Status PRJ20260001', ['project']],
    [null, 'Printer', ['ticket', 'task', 'project']],
    [null, 'Summarize all work', []],
]);

test('Tickme assistant passes the latest general question without dashboard data', function () {
    config(['services.gemini.api_key' => 'test-key']);
    \Illuminate\Support\Facades\Http::fake([
        'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Tokyo.']]]]],
        ]),
    ]);
    $this->actingAs(workflowUserWithRole('user'))->postJson(route('ai.gemini.chat', ['locale' => 'en']), [
        'message' => 'What is the capital of Japan?',
        'history' => [
            ['role' => 'user', 'text' => 'Summarize all work'],
            ['role' => 'assistant', 'text' => 'There are two tickets.'],
        ],
    ])->assertOk()->assertJsonPath('reply', 'Tokyo.')->assertJsonPath('sources', []);

    \Illuminate\Support\Facades\Http::assertSent(function ($request) {
        expect($request['contents'])->toBe([
            ['role' => 'user', 'parts' => [['text' => 'What is the capital of Japan?']]],
        ]);

        return true;
    });
});

test('Tickme assistant calculates arithmetic without calling Gemini', function (string $locale, string $question, string $answer) {
    \Illuminate\Support\Facades\Http::fake();
    config(['services.gemini.api_key' => null]);
    $viewer = workflowUserWithRole('user')->forceFill(['preferred_locale' => $locale]);
    $this->actingAs($viewer)->postJson(route('ai.gemini.chat', ['locale' => $locale]), [
        'workspace' => 'ticket', 'message' => $question,
        'history' => [
            ['role' => 'user', 'text' => 'Summarize all work'],
            ['role' => 'assistant', 'text' => 'There are two tickets.'],
        ],
    ])->assertOk()->assertJsonPath('reply', $answer)->assertJsonPath('sources', []);
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with([
    ['id', 'Hitung 15% dari 240', '36'],
    ['en', 'What is (2 + 3) * 4^2?', '80'],
    ['id', '1.500 + 2,25', '1502,25'],
    ['en', '10 / (3 - 3)', 'Division by zero is undefined.'],
    ['id', '500x450:22', '112500/11 ≈ 10227,272727272727'],
    ['id', '500x450:22 berapa hasilnya?', '112500/11 ≈ 10227,272727272727'],
    ['en', '999999999999999999999 + 1', '1000000000000000000000'],
    ['en', '2^100', '1267650600228229401496703205376'],
    ['en', '30!', '265252859812191058636308480000000'],
    ['en', 'sqrt(9)! + abs(-2) + 2^-3', '8.125'],
    ['en', 'sqrt(2)', '√(2) ≈ 1.414213562373'],
    ['id', '0.125 + 0.25', '0,375'],
    ['id', 'Berapa 18 dikali 5 dibagi 4?', '22,5'],
    ['en', 'Calculate the integral of x^2 from 0 to 3', 'I can’t verify this calculation yet. Try entering a complete numerical expression.'],
]);

test('ticket dashboard ratings respect ticket visibility and keep review details private', function () {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    (require database_path('migrations/2026_12_02_000000_add_privacy_and_quick_tags_to_ticket_feedback_table.php'))->up();
    $this->travelTo(now()->startOfMinute());
    $viewer = workflowUserWithRole('user', ['unit' => 'IT']);
    $colleague = workflowUserWithRole('user', ['unit' => 'IT', 'first_name' => 'Andi', 'last_name' => 'Saputra']);
    $hiddenReviewer = workflowUserWithRole('user', ['unit' => 'IT', 'first_name' => 'Hidden Reviewer', 'last_name' => null]);
    $outsider = workflowUserWithRole('user', ['unit' => 'Finance']);

    $entries = [];
    foreach ([
        ['TCK-DASH-001', $viewer, $hiddenReviewer, 3, 3, true, false],
        ['TCK-DASH-002', $viewer, $colleague, 5, 2, false, false],
        ['TCK-DASH-003', $outsider, $outsider, 2, 1, false, false],
        ['TCK-DASH-004', $viewer, $viewer, 1, 0, false, true],
    ] as [$number, $requester, $reviewer, $rating, $daysAgo, $anonymous, $deleted]) {
        $ticket = Ticket::create(['ticket_no' => $number, 'title' => $number.' title', 'status' => 'done', 'requester_id' => $requester->id]);
        DB::table('ticket_feedback')->insert([
            'ticket_id' => $ticket->id,
            'user_id' => $reviewer->id,
            'rating' => $rating,
            'comment' => 'Private review comment',
            'hide_name' => $anonymous,
            'created_at' => now()->subWeek()->addDays($daysAgo),
            'updated_at' => now()->subDays($daysAgo),
        ]);
        if ($deleted) {
            $ticket->delete();
        }
        $entries[$number] = $ticket;
    }

    $url = route('tickets.dashboard', ['locale' => 'en']);
    $response = $this->actingAs($viewer)->get($url, workflowInertiaHeaders())->assertOk()
        ->assertJsonPath('props.ratings.count', 2)
        ->assertJsonPath('props.ratings.average', 4)
        ->assertJsonCount(2, 'props.ratings.recent')
        ->assertJsonPath('props.ratings.recent.0.id', $entries['TCK-DASH-002']->id)
        ->assertJsonPath('props.ratings.recent.0.reviewer', 'Andi Saputra')
        ->assertJsonPath('props.ratings.recent.0.anonymous', false)
        ->assertJsonPath('props.ratings.recent.0.rating', 5)
        ->assertJsonPath('props.ratings.recent.0.url', route('tickets.report.detail.view', ['locale' => 'en', 'ticket' => 'TCK-DASH-002'], false).'#ticket-review')
        ->assertJsonPath('props.ratings.recent.1.number', 'TCK-DASH-001')
        ->assertJsonPath('props.ratings.recent.1.reviewer', null)
        ->assertJsonPath('props.ratings.recent.1.anonymous', true)
        ->assertDontSee($colleague->email)
        ->assertDontSee('Hidden Reviewer')
        ->assertDontSee('Private review comment');

    expect($response->json('props.ratings.recent.0.datetime'))->toBe(now()->subDays(2)->toIso8601String());
});

test('deleted tickets require a reason and remain visible in the report archive as read-only records', function () {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();
    (require database_path('migrations/2026_12_02_000000_add_privacy_and_quick_tags_to_ticket_feedback_table.php'))->up();
    \Illuminate\Support\Facades\Storage::fake('public')->put('tickets/keep.txt', 'Retained evidence');

    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 5, 30));
    $actor = workflowUserWithRole('superadmin', ['first_name' => 'Report', 'last_name' => 'Admin', 'unit' => 'IT']);
    $requester = workflowUserWithRole('user', ['unit' => 'IT']);
    $outsider = workflowUserWithRole('user', ['unit' => 'Finance']);
    $ticket = Ticket::create(['title' => 'Duplicate request', 'status' => 'done', 'requester_id' => $requester->id]);
    $attachment = $ticket->attachments()->create([
        'path' => 'tickets/keep.txt', 'size' => 17, 'mime' => 'text/plain', 'original_name' => 'keep.txt',
        'uploaded_by' => $actor->id,
    ]);
    $params = ['locale' => 'en', 'ticket' => $ticket->id];
    $detailUrl = route('tickets.report.detail.view', ['locale' => 'en', 'ticket' => $ticket->ticket_no]);
    $reportUrl = route('tickets.report', ['locale' => 'en']);
    $deletedUrl = $reportUrl.'/deleted-tickets';
    $deletedDownload = $deletedUrl.'/download';
    $collaborationUrl = route('tickets.collaboration', $params);
    $attachmentParams = ['locale' => 'en', 'attachment' => $attachment->id];
    $deleteUrl = route('tickets.destroy', $params);
    $headers = workflowInertiaHeaders();

    $this->actingAs($outsider)->deleteJson($deleteUrl, ['deletion_reason' => 'Duplicate'])->assertForbidden();
    $this->actingAs($actor)->get($detailUrl, $headers)->assertOk()
        ->assertJsonPath('props.ticket.links.edit', route('tickets.edit', $params + ['from' => parse_url($detailUrl, PHP_URL_PATH)]));
    $this->deleteJson($deleteUrl, ['deletion_reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('deletion_reason');
    expect($ticket->fresh())->not->toBeNull();
    $this->postJson(route('tickets.messages.store', $params), ['body' => 'Kept in history', 'internal' => false])->assertCreated();
    $this->delete($deleteUrl, ['deletion_reason' => "Duplicate request\nOriginal ticket stays open."])->assertRedirect($reportUrl);

    expect(Ticket::find($ticket->id))->toBeNull()
        ->and(Ticket::onlyTrashed()->findOrFail($ticket->id)->deleted_by)->toBe($actor->id)
        ->and(Ticket::nextTicketNo())->not->toBe($ticket->ticket_no);
    $this->get($reportUrl, $headers)->assertOk()
        ->assertJsonPath('props.archived', false)
        ->assertJsonPath('props.summary.total', 0)
        ->assertJsonPath('props.reportLinks.toggleArchive', parse_url($deletedUrl, PHP_URL_PATH));
    $this->get($reportUrl.'?deleted=1&q=Duplicate&page=2')
        ->assertRedirect($deletedUrl.'?q=Duplicate&page=2');
    $this->get($reportUrl.'/deleted-ticket?q=Duplicate&page=2')
        ->assertRedirect($deletedUrl.'?q=Duplicate&page=2');
    $this->get($reportUrl.'/deleted-ticket/download?q=Duplicate')
        ->assertRedirect($deletedDownload.'?q=Duplicate');
    $this->get(route('tickets.report.download', ['locale' => 'en', 'deleted' => 1, 'q' => 'Duplicate']))
        ->assertRedirect($deletedDownload.'?q=Duplicate');
    $this->get($deletedUrl, $headers)->assertOk()
        ->assertJsonPath('props.archived', true)
        ->assertJsonPath('props.summary.total', 1)
        ->assertJsonPath('props.reportLinks.index', parse_url($deletedUrl, PHP_URL_PATH))
        ->assertJsonPath('props.reportLinks.download', parse_url($deletedDownload, PHP_URL_PATH))
        ->assertJsonPath('props.reportLinks.toggleArchive', parse_url($reportUrl, PHP_URL_PATH))
        ->assertJsonPath('props.items.path', $deletedUrl)
        ->assertJsonPath('props.items.data.0.links.edit', null)
        ->assertJsonPath('props.items.data.0.links.delete', null);
    $this->get($deletedUrl.'?q=Missing', $headers)->assertOk()
        ->assertJsonPath('props.summary.total', 0);
    $this->get($detailUrl, $headers)->assertOk()
        ->assertJsonPath('props.ticket.deletion.reason', "Duplicate request\nOriginal ticket stays open.")
        ->assertJsonPath('props.ticket.deletion.by', 'Report Admin')
        ->assertJsonPath('props.ticket.deletion.at', now()->toISOString())
        ->assertJsonPath('props.ticket.links.edit', null)
        ->assertJsonPath('props.ticket.links.index', parse_url($deletedUrl, PHP_URL_PATH))
        ->assertJsonPath('props.meta.canEditDeadline', false)
        ->assertJsonPath('props.ticket.attachments.0.name', 'keep.txt');
    $this->getJson($collaborationUrl)->assertOk()->assertJsonPath('read_only', true)
        ->assertJsonPath('messages.data.0.body', 'Kept in history');
    $this->get(route('tickets.edit', $params + ['collaboration' => 1]), $headers)->assertOk()
        ->assertJsonPath('component', 'Tickets/Edit')
        ->assertJsonPath('props.meta.collaborationOnly', true)
        ->assertJsonPath('props.meta.openCollaboration', true);
    $this->get(route('tickets.edit', $params))->assertNotFound();
    $this->putJson(route('tickets.update', $params), ['title' => 'Changed'])->assertNotFound();
    $this->deleteJson($deleteUrl, ['deletion_reason' => 'Second attempt'])->assertNotFound();
    $this->postJson(route('tickets.messages.store', $params), ['body' => 'New message', 'internal' => false])->assertNotFound();
    $this->postJson(route('tickets.checklist.store', $params), ['title' => 'New checklist'])->assertNotFound();
    $this->postJson(route('tickets.feedback.store', $params), ['rating' => 5])->assertNotFound();
    $this->deleteJson(route('attachments.destroy', $attachmentParams))->assertNotFound();
    $this->actingAs($outsider)->get($deletedUrl, $headers)->assertOk()->assertJsonPath('props.summary.total', 0);
    $this->get($detailUrl, $headers)->assertForbidden();
    $this->actingAs($requester)->get($detailUrl, $headers)->assertOk();
    $this->get(route('attachments.view', $attachmentParams))->assertOk();

    $this->actingAs($actor)->get(route('tickets.report.detail', $params))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->get($deletedDownload)->assertOk()
        ->assertDownload('tickets-deleted-'.now()->format('Ymd-His').'.pdf');
    DB::table('tickets')->where('id', $ticket->id)->update(['ticket_no' => null]);
    $this->get(route('tickets.show', $params), $headers)->assertOk()
        ->assertJsonPath('props.ticket.deletion.by', 'Report Admin')
        ->assertJsonPath('props.ticket.links.edit', null);
});

test('user can browse index and view active workflow only', function () {
    $user = workflowUserWithRole('user');
    $active = Workflow::create(['name' => 'Active Flow', 'code' => 'ACTIVE_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);
    $inactive = Workflow::create(['name' => 'Inactive Flow', 'code' => 'INACTIVE_FLOW', 'entity_type' => 'task', 'is_active' => false]);

    $indexResponse = $this->actingAs($user)
        ->get(route('workflows.index', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('Active Flow')
        ->assertDontSee('Inactive Flow');

    expect($indexResponse->headers->get('Content-Type'))->toContain('text/html');
    expect(ltrim($indexResponse->getContent()))->toStartWith('<!DOCTYPE html>');

    $this->actingAs($user)
        ->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'en']))
        ->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'Workflows/Index');

    $this->actingAs($user)
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $active]))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $inactive]))
        ->assertForbidden();
});

test('legacy task migration archives linked rows before removing their source columns', function () {
    $ticketCopy = Task::create(['title' => 'Shared title']);
    $projectCopy = Task::create(['title' => 'Project copy']);
    $standalone = Task::create(['title' => 'Shared title']);
    DB::table('tasks')->where('id', $ticketCopy->id)->update(['ticket_id' => 1]);
    DB::table('tasks')->where('id', $projectCopy->id)->update(['project_id' => 1]);

    $migration = require database_path('migrations/2026_11_27_000000_archive_legacy_linked_tasks.php');
    $migration->up();
    Schema::table('tasks', fn ($table) => $table->dropColumn(['ticket_id', 'project_id']));
    $migration->up();

    expect(Task::pluck('id')->all())->toBe([$standalone->id])
        ->and(DB::table('tasks')->whereNotNull('legacy_archived_at')->count())->toBe(2)
        ->and(DB::table('tasks')->count())->toBe(3);
});

test('deployment archives the four confirmed task copies after the legacy links were removed', function () {
    Schema::table('tasks', fn ($table) => $table->dropColumn(['ticket_id', 'project_id']));
    (require database_path('migrations/2026_11_27_000000_archive_legacy_linked_tasks.php'))->up();

    $owner = workflowUserWithRole('superadmin');
    $this->seed(WorkflowSeeder::class);

    foreach (range(1, 3) as $index) {
        Task::create([
            'task_no' => 'TSK2026000'.$index,
            'title' => 'Pengembangan Soft Skill Anak Magang #'.$index,
            'created_by' => $owner->id,
        ]);
    }
    $unmatched = Task::create([
        'task_no' => 'TSK20260004',
        'title' => 'Different task',
        'created_by' => $owner->id,
    ]);
    $sameTitle = Task::create([
        'task_no' => 'TSK20260005',
        'title' => 'Instalasi QAD',
        'created_by' => $owner->id,
    ]);

    $migration = require database_path('migrations/2026_11_27_000003_archive_confirmed_legacy_task_copies.php');
    $migration->up();
    expect(Task::orderBy('id')->pluck('id')->all())->toBe([$unmatched->id, $sameTitle->id]);

    $unmatched->update(['title' => 'Instalasi QAD']);
    $this->artisan('migrate', [
        '--path' => 'database/migrations/2026_11_27_000003_archive_confirmed_legacy_task_copies.php',
        '--force' => true,
    ])->assertSuccessful();
    $migration->up();

    expect(Task::pluck('id')->all())->toBe([$sameTitle->id])
        ->and(DB::table('tasks')->whereNotNull('legacy_archived_at')->count())->toBe(4);

    $this->actingAs($owner)->withHeaders(workflowInertiaHeaders());
    foreach ([
        'tasks.report' => ['props.items', 'task_no'],
        'tasks.workflows.index' => ['props.items', 'number'],
        'tasks.sla.index' => ['props.records', 'number'],
    ] as $route => [$items, $number]) {
        $this->get(route($route, ['locale' => 'en']))
            ->assertOk()
            ->assertJsonCount(1, $items.'.data')
            ->assertJsonPath($items.'.data.0.'.$number, $sameTitle->task_no);
    }
});

test('archiving exact task numbers removes legacy copies from the task portal and preserves standalone tasks', function () {
    Schema::table('tasks', fn ($table) => $table->dropColumn(['ticket_id', 'project_id']));
    $migration = require database_path('migrations/2026_11_27_000000_archive_legacy_linked_tasks.php');
    $migration->up();

    $owner = workflowUserWithRole('superadmin');
    $this->seed(WorkflowSeeder::class);
    $ticket = Ticket::create(['ticket_no' => 'TCK-SOURCE', 'title' => 'Shared title', 'requester_id' => $owner->id]);
    $standalone = Task::create(['title' => 'Shared title', 'created_by' => $owner->id, 'status' => 'in_progress']);
    $legacy = Task::create(['title' => 'Legacy copy', 'created_by' => $owner->id, 'status' => 'in_progress']);
    $nextNumber = Task::nextNumber();
    $nextSlug = Task::generateUniquePublicSlug($legacy->title);

    $this->artisan('tasks:archive-legacy', ['task_numbers' => [$legacy->task_no, 'TSK-MISSING']])->assertFailed();
    expect(Task::find($legacy->id))->not->toBeNull();
    $this->artisan('tasks:archive-legacy', ['task_numbers' => [$legacy->task_no]])->assertSuccessful();
    $this->artisan('tasks:archive-legacy', ['task_numbers' => [$legacy->task_no]])->assertSuccessful();

    $this->actingAs($owner)->withHeaders(workflowInertiaHeaders());
    foreach ([
        'tasks.report' => ['props.items', 'task_no'],
        'tasks.on-progress' => ['props.results', 'number'],
        'tasks.workflows.index' => ['props.items', 'number'],
        'tasks.sla.index' => ['props.records', 'number'],
    ] as $route => [$items, $number]) {
        $this->get(route($route, ['locale' => 'en']))
            ->assertOk()
            ->assertJsonCount(1, $items.'.data')
            ->assertJsonPath($items.'.data.0.'.$number, $standalone->task_no);
    }

    $this->get(route('tasks.show', ['locale' => 'en', 'taskSlug' => $legacy->public_slug]))->assertNotFound();
    $this->get(route('tasks.workflows.instances.show', ['locale' => 'en', 'instance' => $legacy->task_no]))->assertNotFound();
    $this->get(route('tasks.sla.detail.download', ['locale' => 'en', 'type' => 'task', 'id' => $legacy->id]))->assertNotFound();
    expect(Task::nextNumber())->toBe($nextNumber)
        ->and(Task::generateUniquePublicSlug($legacy->title))->toBe($nextSlug)
        ->and(Ticket::find($ticket->id))->not->toBeNull()
        ->and(DB::table('tasks')->where('id', $legacy->id)->exists())->toBeTrue();

    $this->artisan('tasks:archive-legacy', ['task_numbers' => [$legacy->task_no], '--restore' => true])->assertSuccessful();
    expect(Task::find($legacy->id))->not->toBeNull();
});

test('workflow seeder creates a default for every workspace idempotently', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);

    expect(Workflow::query()->count())->toBe(3)
        ->and(Workflow::query()->where('code', 'PROJECT_DEFAULT')->where('is_active', true)->exists())->toBeTrue()
        ->and(Workflow::query()->where('code', 'TICKET_DEFAULT')->where('is_active', true)->exists())->toBeTrue()
        ->and(Workflow::query()->where('code', 'TASK_DEFAULT')->where('is_active', true)->exists())->toBeTrue()
        ->and(Workflow::query()->where('code', 'TICKET_DEFAULT')->first()->stages()->count())->toBe(7)
        ->and(Workflow::query()->where('code', 'TASK_DEFAULT')->first()->stages()->count())->toBe(7)
        ->and(Workflow::query()->where('code', 'PROJECT_DEFAULT')->first()->stages()->count())->toBe(7);
});

test('project workflows backfill existing projects and record new status changes in their own portal', function () {
    $owner = workflowUserWithRole('superadmin');
    $other = workflowUserWithRole('user', ['unit' => null]);
    $legacyId = DB::table('projects')->insertGetId([
        'project_no' => 'PRJ-LEGACY',
        'title' => 'Legacy project',
        'status' => 'done',
        'created_by' => $owner->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration = require database_path('migrations/2026_11_27_000002_add_project_workflows.php');
    $migration->up();
    $migration->up();

    $project = Project::create([
        'project_no' => 'PRJ-RUNTIME',
        'title' => 'Project runtime',
        'created_by' => $owner->id,
    ]);
    $instances = WorkflowInstance::where('subject_type', \App\Models\Project::class)->get()->keyBy('subject_id');
    expect($instances)->toHaveCount(2)
        ->and($instances[$legacyId]->status)->toBe('completed');

    $params = ['locale' => 'en', 'instance' => $project->project_no];
    $detail = route('projects.workflows.instances.show', $params);
    $status = route('projects.workflows.instances.status', $params);
    $this->actingAs($other)->get($detail)->assertForbidden();
    $this->patchJson($status, ['status' => 'in_progress'])->assertForbidden();
    $this->actingAs($owner)->patchJson($status, ['status' => 'in_progress'])->assertOk();
    expect($project->fresh()->status)->toBe('in_progress')
        ->and($project->fresh()->status_id)->toBe(WorkflowStatus::code('in_progress'));
    $this->getJson(route('notifications.index', ['locale' => 'en']))
        ->assertOk()->assertJsonPath('notifications.unread_count', 1)
        ->assertJsonPath('notifications.items.0.title', 'Project in progress')
        ->assertJsonPath('notifications.items.0.reference', 'PRJ-RUNTIME')
        ->assertJsonPath('notifications.items.0.status_detail', 'Status changed from New to In Progress');
    expect($other->notifications()->count())->toBe(0);

    $this->withHeaders(workflowInertiaHeaders())->get($detail)
        ->assertOk()
        ->assertJsonPath('props.item.type', 'project')
        ->assertJsonPath('props.item.status', 'in_progress')
        ->assertJsonFragment(['event' => 'status_changed', 'to_status' => 'in_progress'])
        ->assertJsonPath('props.indexUrl', '/en/projects/project-portal/workflows');
    $this->get(route('tasks.workflows.instances.show', $params))->assertNotFound();
    $this->patchJson(route('workflows.instances.status', $params), ['status' => 'done'])->assertNotFound();
});

test('workflow and SLA lists and exports use the workspace entity even when the query asks for another type', function () {
    $owner = workflowUserWithRole('superadmin');
    $this->seed(WorkflowSeeder::class);
    $ticket = Ticket::create(['ticket_no' => 'TCK-ISOLATED', 'title' => 'Ticket only', 'requester_id' => $owner->id]);
    $task = Task::create(['task_no' => 'TSK-ISOLATED', 'title' => 'Task only', 'created_by' => $owner->id]);
    $project = Project::create(['project_no' => 'PRJ-ISOLATED', 'title' => 'Project only', 'created_by' => $owner->id]);

    $this->actingAs($owner)->withHeaders(workflowInertiaHeaders());
    foreach ([
        ['ticket', 'workflows.index', 'dashboard.sla', 'sla.download', 'sla.detail.download', $ticket->ticket_no, $ticket->id],
        ['task', 'tasks.workflows.index', 'tasks.sla.index', 'tasks.sla.download', 'tasks.sla.detail.download', $task->task_no, $task->id],
        ['project', 'projects.workflows.index', 'projects.sla.index', 'projects.sla.download', 'projects.sla.detail.download', $project->project_no, $project->id],
    ] as [$type, $workflow, $sla, $download, $pdf, $number, $id]) {
        $params = ['locale' => 'en', 'type' => $type === 'ticket' ? 'task' : 'ticket'];
        $this->get(route($workflow, $params))->assertOk()
            ->assertJsonPath('props.filters.type', $type)
            ->assertJsonCount(1, 'props.items.data')
            ->assertJsonPath('props.items.data.0.number', $number);
        $this->get(route($sla, $params))->assertOk()
            ->assertJsonPath('props.type', $type)
            ->assertJsonCount(1, 'props.records.data')
            ->assertJsonPath('props.records.data.0.number', $number)
            ->assertJsonPath('props.records.data.0.detail_pdf_url', route($pdf, ['locale' => 'en', 'type' => $type, 'id' => $id]));
        $response = $this->withoutHeader('X-Inertia')->get(route($download, $params))->assertOk()
            ->assertDownload()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        expect($response->headers->get('Content-Disposition'))->toContain('.xlsx');
        $file = $response->baseResponse->getFile()->getPathname();
        $workbook = new ZipArchive;
        $opened = $workbook->open($file);
        try {
            expect($opened)->toBeTrue();
            expect($workbook->getFromName('xl/worksheets/sheet1.xml'))->toContain($number, 'SLA Status');
        } finally {
            if ($opened === true) {
                $workbook->close();
            }
            unlink($file);
        }
        $this->withHeaders(workflowInertiaHeaders());
    }

    $this->get('/en/projects/project-portal/sla-reports/task/'.$task->id.'/pdf')->assertNotFound();
});

test('sync existing command backfills legacy statuses idempotently with scoped counts', function () {
    $user = workflowUserWithRole('user', ['unit' => 'Unit A']);
    $superadmin = workflowUserWithRole('superadmin');
    $other = User::factory()->create(['unit' => 'Unit B']);
    $now = now();

    DB::table('tickets')->insert([
        ['ticket_no' => 'TCK-LEGACY-CLOSED', 'title' => 'Legacy closed ticket', 'status' => 'closed', 'requester_id' => $user->id, 'created_at' => $now, 'updated_at' => $now],
        ['ticket_no' => 'TCK-LEGACY-OPEN', 'title' => 'Legacy open ticket', 'status' => 'open', 'requester_id' => $user->id, 'created_at' => $now, 'updated_at' => $now],
        ['ticket_no' => 'TCK-LEGACY-PROGRESS', 'title' => 'Legacy progress ticket', 'status' => 'on_progress', 'requester_id' => $other->id, 'created_at' => $now, 'updated_at' => $now],
    ]);
    DB::table('tasks')->insert([
        ['task_no' => 'TSK-LEGACY-COMPLETED', 'title' => 'Legacy completed task', 'status' => 'completed', 'created_by' => $user->id, 'created_at' => $now, 'updated_at' => $now],
        ['task_no' => 'TSK-LEGACY-PENDING', 'title' => 'Legacy pending task', 'status' => 'pending', 'created_by' => $other->id, 'created_at' => $now, 'updated_at' => $now],
        ['task_no' => 'TSK-LEGACY-CONF', 'title' => 'Legacy confirmation task', 'status' => 'CONF', 'created_by' => $other->id, 'created_at' => $now, 'updated_at' => $now],
    ]);

    expect(WorkflowInstance::query()->count())->toBe(0);
    expect(Artisan::call('workflows:sync-existing'))->toBe(0);
    expect(WorkflowInstance::query()->count())->toBe(6);
    expect(Artisan::call('workflows:sync-existing'))->toBe(0);
    expect(WorkflowInstance::query()->count())->toBe(6);

    $expectedStages = [
        'TCK-LEGACY-CLOSED' => 'done',
        'TCK-LEGACY-OPEN' => 'new',
        'TCK-LEGACY-PROGRESS' => 'in_progress',
        'TSK-LEGACY-COMPLETED' => 'done',
        'TSK-LEGACY-PENDING' => 'in_progress',
        'TSK-LEGACY-CONF' => 'confirmation',
    ];
    foreach ($expectedStages as $number => $expectedStage) {
        $subject = str_starts_with($number, 'TCK-')
            ? Ticket::query()->where('ticket_no', $number)->firstOrFail()
            : Task::query()->where('task_no', $number)->firstOrFail();
        $instance = WorkflowInstance::query()
            ->where('subject_type', $subject::class)
            ->where('subject_id', $subject->id)
            ->with('currentStage')
            ->sole();
        expect($instance->currentStage->status_key)->toBe($expectedStage);
    }

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 2)
        ->assertJsonPath('props.summary.completed', 1)
        ->assertJsonCount(2, 'props.items.data');

    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 3)
        ->assertJsonPath('props.summary.completed', 1)
        ->assertJsonCount(3, 'props.items.data')
        ->assertJsonFragment(['status_key' => 'in_progress', 'label' => 'In Progress', 'count' => 1])
        ->assertJsonFragment(['status_key' => 'confirmation', 'label' => 'Confirmation', 'count' => 0]);
});

test('existing tickets and tasks use default workflows and follow status changes', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $viewer = workflowUserWithRole('superadmin');
    $requester = User::factory()->create(['first_name' => 'Rina', 'last_name' => 'Requester']);
    $pic = User::factory()->create(['first_name' => 'Budi', 'last_name' => 'PIC']);

    $ticket = Ticket::create([
        'ticket_no' => 'TCK-REAL-001',
        'title' => 'Ticket production existing',
        'status' => 'new',
        'requester_id' => $requester->id,
        'assigned_id' => $pic->id,
    ]);
    $task = Task::create([
        'task_no' => 'TSK-REAL-001',
        'title' => 'Task production existing',
        'status' => 'in_progress',
        'created_by' => $requester->id,
        'assignee_id' => $pic->id,
        'assigned_to' => json_encode([$pic->id]),
    ]);

    expect(Ticket::query()->count())->toBe(1)
        ->and(Task::query()->count())->toBe(1)
        ->and(WorkflowInstance::query()->count())->toBe(2)
        ->and(WorkflowInstance::query()->where('subject_type', \App\Models\Project::class)->count())->toBe(0);

    $ticket->update(['status' => 'in_progress']);
    $task->update(['status' => 'done']);

    $ticketInstance = WorkflowInstance::query()->where('subject_type', Ticket::class)->with('currentStage')->firstOrFail();
    $taskInstance = WorkflowInstance::query()->where('subject_type', Task::class)->with('currentStage')->firstOrFail();
    expect($ticketInstance->currentStage->status_key)->toBe('in_progress')
        ->and($ticketInstance->status)->toBe('running')
        ->and($taskInstance->currentStage->status_key)->toBe('done')
        ->and($taskInstance->status)->toBe('completed')
        ->and($taskInstance->completed_at)->not->toBeNull();

    $this->actingAs($viewer)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 1)
        ->assertJsonPath('props.summary.in_progress', 1)
        ->assertJsonPath('props.summary.completed', 0)
        ->assertJsonCount(1, 'props.items.data')
        ->assertJsonFragment([
            'number' => 'TCK-REAL-001',
            'title' => 'Ticket production existing',
            'type' => 'ticket',
        ]);
    $this->get(route('tasks.workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 1)
        ->assertJsonPath('props.summary.completed', 1)
        ->assertJsonCount(1, 'props.items.data')
        ->assertJsonFragment([
            'number' => 'TSK-REAL-001',
            'title' => 'Task production existing',
            'type' => 'task',
        ]);

    $ticketWorkflow = Workflow::query()->where('code', 'TICKET_DEFAULT')->firstOrFail();
    $this->actingAs($viewer)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $ticketWorkflow]))
        ->assertOk()
        ->assertJsonPath('props.instances.total', 1)
        ->assertJsonPath('props.instances.data.0.number', 'TCK-REAL-001')
        ->assertJsonPath('props.instances.data.0.requester', 'Rina Requester')
        ->assertJsonPath('props.instances.data.0.pic', 'Budi PIC')
        ->assertJsonPath('props.instances.data.0.status', 'in_progress')
        ->assertJsonPath('props.workflow.stages.1.instances_count', 1);

    $taskWorkflow = Workflow::query()->where('code', 'TASK_DEFAULT')->firstOrFail();
    $this->actingAs($viewer)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $taskWorkflow]))
        ->assertOk()
        ->assertJsonPath('props.instances.total', 1)
        ->assertJsonPath('props.instances.data.0.number', 'TSK-REAL-001')
        ->assertJsonPath('props.instances.data.0.pic', 'Budi PIC')
        ->assertJsonPath('props.instances.data.0.status', 'done');
});

test('workflow index applies search type status pagination and permissions', function () {
    $user = workflowUserWithRole('user', ['unit' => 'Unit A']);
    $admin = workflowUserWithRole('admin', ['unit' => 'Unit B']);
    $superadmin = workflowUserWithRole('superadmin');
    $unrelated = User::factory()->create();
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);

    Ticket::create([
        'ticket_no' => 'TCK-USER-001',
        'title' => 'User searchable ticket',
        'status' => 'new',
        'requester_id' => $user->id,
    ]);
    Task::create([
        'task_no' => 'TSK-USER-001',
        'title' => 'User completed task',
        'status' => 'done',
        'created_by' => $user->id,
    ]);
    Ticket::create([
        'ticket_no' => 'TCK-ADMIN-001',
        'title' => 'Admin in progress ticket',
        'status' => 'in_progress',
        'requester_id' => $admin->id,
    ]);
    Task::create([
        'task_no' => 'TSK-OTHER-001',
        'title' => 'Unrelated task',
        'status' => 'confirmation',
        'created_by' => $unrelated->id,
    ]);

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 1)
        ->assertJsonCount(1, 'props.items.data')
        ->assertJsonMissing(['number' => 'TCK-ADMIN-001'])
        ->assertJsonMissing(['number' => 'TSK-OTHER-001'])
        ->assertJsonPath('props.can.create', false)
        ->assertJsonPath('props.can.delete', false);

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id', 'search' => 'searchable', 'type' => 'ticket', 'status' => 'new']))
        ->assertOk()
        ->assertJsonCount(1, 'props.items.data')
        ->assertJsonPath('props.items.data.0.number', 'TCK-USER-001')
        ->assertJsonCount(7, 'props.items.data.0.process_stages')
        ->assertJsonPath('props.items.data.0.process_stages.0.is_current', true)
        ->assertJsonPath('props.items.data.0.process_stages.1.is_current', false);

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('tasks.workflows.index', ['locale' => 'id', 'status' => 'done']))
        ->assertOk()
        ->assertJsonCount(1, 'props.items.data')
        ->assertJsonPath('props.items.data.0.number', 'TSK-USER-001');

    $this->actingAs($admin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 1)
        ->assertJsonPath('props.items.data.0.number', 'TCK-ADMIN-001')
        ->assertJsonPath('props.can.create', true)
        ->assertJsonPath('props.can.delete', false);

    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id']))
        ->assertOk()
        ->assertJsonPath('props.summary.total', 2)
        ->assertJsonCount(2, 'props.items.data')
        ->assertJsonPath('props.can.delete', true);

    $ticketWorkflow = Workflow::query()->where('code', 'TICKET_DEFAULT')->firstOrFail();
    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $ticketWorkflow]))
        ->assertOk()
        ->assertJsonPath('props.workflow.total_items_count', 1)
        ->assertJsonPath('props.instances.total', 1)
        ->assertJsonPath('props.instances.data.0.number', 'TCK-USER-001');
    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $ticketWorkflow]))
        ->assertOk()
        ->assertJsonPath('props.workflow.total_items_count', 2)
        ->assertJsonPath('props.instances.total', 2);

    foreach (range(1, 11) as $number) {
        Ticket::create([
            'ticket_no' => 'TCK-PAGE-'.$number,
            'title' => 'Page item '.$number,
            'status' => 'new',
            'requester_id' => $user->id,
        ]);
    }

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'id', 'search' => 'Page', 'per_page' => 10]))
        ->assertOk()
        ->assertJsonCount(10, 'props.items.data')
        ->assertJsonPath('props.items.total', 11)
        ->assertJsonPath('props.items.last_page', 2);
});

test('ticket workflows match report totals, statuses and ordering even with missing or stale instances', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $viewer = workflowUserWithRole('user', ['unit' => 'Unit A']);
    $colleague = User::factory()->create(['unit' => 'Unit A']);
    $outsider = User::factory()->create(['unit' => 'Unit B']);

    foreach ([
        'TCK-CONF' => ['confirmation', $colleague->id],
        'TCK-MISSING' => ['done', $viewer->id],
        'TCK-STALE' => ['new', $viewer->id],
        'TCK-CANCEL' => ['cancelled', $viewer->id],
        'TCK-HIDDEN' => ['new', $outsider->id],
    ] as $number => [$status, $requesterId]) {
        Ticket::create(['ticket_no' => $number, 'title' => 'Shared report terms', 'status' => $status, 'requester_id' => $requesterId]);
    }
    $stale = Ticket::where('ticket_no', 'TCK-STALE')->sole();
    DB::table('tickets')->where('id', $stale->id)->update(['status' => 'CLOSED']);
    Ticket::where('ticket_no', 'TCK-MISSING')->sole()->workflowInstances()->delete();
    Task::create(['task_no' => 'TSK-UNRELATED', 'title' => 'Shared report terms', 'status' => 'new', 'created_by' => $viewer->id]);

    $this->actingAs($viewer)->withHeaders(workflowInertiaHeaders());
    foreach ([[], ['status' => 'done']] as $filter) {
        $report = $this->get(route('tickets.report', ['locale' => 'en', 'q' => 'Shared report', ...$filter]))->assertOk()->json('props');
        $workflows = $this->get(route('workflows.index', ['locale' => 'en', 'search' => 'Shared report', ...$filter]))->assertOk()->json('props');

        expect($workflows['summary']['total'])->toBe($filter ? 2 : 4)
            ->and($workflows['summary']['total'])->toBe($report['summary']['total'])
            ->and($workflows['summary']['in_progress'])->toBe($report['summary']['in_progress'])
            ->and($workflows['summary']['completed'])->toBe($report['summary']['done'])
            ->and(array_sum(array_column($workflows['summary']['stages'], 'count')))->toBe($report['summary']['total'])
            ->and(array_column($workflows['items']['data'], 'number'))->toBe(array_column($report['items']['data'], 'ticket_no'))
            ->and(array_column($workflows['items']['data'], 'status'))->toBe(array_column($report['items']['data'], 'status'));
    }

    $items = collect($workflows['items']['data'])->keyBy('number');
    expect($items['TCK-MISSING']['detail_url'])->toBeNull()
        ->and($items['TCK-STALE']['stage_name'])->toBe($items['TCK-STALE']['status_label']);
    $this->get(route('workflows.instances.show', ['locale' => 'en', 'instance' => 'TCK-STALE']))
        ->assertOk()
        ->assertJsonPath('props.item.status', 'done')
        ->assertJsonPath('props.item.timeline.4.state', 'active');
    $this->get(route('workflows.instances.show', ['locale' => 'en', 'instance' => 'TCK-CONF']))
        ->assertForbidden();
});

test('user cannot create update toggle or delete workflows', function () {
    $user = workflowUserWithRole('user');
    $workflow = Workflow::create(['name' => 'User Flow', 'code' => 'USER_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);

    $forbiddenResponse = $this->actingAs($user)
        ->get(route('workflows.create', ['locale' => 'id']))
        ->assertForbidden();

    expect($forbiddenResponse->headers->get('Content-Type'))->toContain('text/html');
    expect(ltrim($forbiddenResponse->getContent()))->toStartWith('<!DOCTYPE html>');

    $this->actingAs($user)->post(route('workflows.store', ['locale' => 'id']), workflowPayload())->assertForbidden();
    $this->actingAs($user)->put(route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]), workflowPayload())->assertForbidden();
    $this->actingAs($user)->patch(route('workflows.toggle', ['locale' => 'id', 'workflow' => $workflow]))->assertForbidden();
    $this->actingAs($user)->delete(route('workflows.destroy', ['locale' => 'id', 'workflow' => $workflow]))->assertForbidden();
});

test('admin can browse view create update and toggle but cannot delete', function () {
    $admin = workflowUserWithRole('admin');
    $workflow = Workflow::create(['name' => 'Admin Flow', 'code' => 'ADMIN_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);

    $this->actingAs($admin)->get(route('workflows.index', ['locale' => 'id']))->assertOk();
    $this->actingAs($admin)->get(route('workflows.show', ['locale' => 'id', 'workflow' => $workflow]))->assertOk();
    $this->actingAs($admin)->get(route('workflows.create', ['locale' => 'id']))->assertOk();
    $this->actingAs($admin)->post(route('workflows.store', ['locale' => 'id']), workflowPayload(['code' => 'ADMIN_CREATED']))->assertRedirect();
    expect(Workflow::query()->where('code', 'ADMIN_CREATED')->sole()->stages()->pluck('position')->all())->toBe([1, 2]);
    $this->actingAs($admin)->put(
        route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]),
        workflowPayload(['name' => 'Admin Updated', 'code' => 'ADMIN_FLOW'])
    )->assertRedirect();
    $this->actingAs($admin)->get(route('workflows.edit', ['locale' => 'id', 'workflow' => $workflow]))->assertOk();
    $this->actingAs($admin)->patch(route('workflows.toggle', ['locale' => 'id', 'workflow' => $workflow]))->assertRedirect();
    $this->actingAs($admin)->delete(route('workflows.destroy', ['locale' => 'id', 'workflow' => $workflow]))->assertForbidden();
});

test('superadmin can browse view create update toggle and delete workflows', function () {
    $superadmin = workflowUserWithRole('superadmin');
    $workflow = Workflow::create(['name' => 'Super Flow', 'code' => 'SUPER_FLOW', 'entity_type' => 'task', 'is_active' => false]);

    $this->actingAs($superadmin)
        ->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.index', ['locale' => 'en']))
        ->assertOk()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'Workflows/Index');
    $this->actingAs($superadmin)->get(route('workflows.show', ['locale' => 'id', 'workflow' => $workflow]))->assertOk();
    $this->actingAs($superadmin)->get(route('workflows.create', ['locale' => 'id']))->assertOk();
    $this->actingAs($superadmin)->post(route('workflows.store', ['locale' => 'id']), workflowPayload(['code' => 'SUPER_CREATED']))->assertRedirect();
    $this->actingAs($superadmin)->put(
        route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]),
        workflowPayload(['name' => 'Super Updated', 'code' => 'SUPER_FLOW', 'entity_type' => 'task'])
    )->assertRedirect();
    $this->actingAs($superadmin)->patch(route('workflows.toggle', ['locale' => 'id', 'workflow' => $workflow]))->assertRedirect();

    $this->actingAs($superadmin)
        ->delete(route('workflows.destroy', ['locale' => 'id', 'workflow' => $workflow]))
        ->assertRedirect(route('tasks.workflows.index', ['locale' => 'id']));

    expect($workflow->fresh()->trashed())->toBeTrue();
});

test('related runtime actions enforce transitions scope and audit history', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $actor = workflowUserWithRole('user');
    $unrelated = workflowUserWithRole('user');
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-RUNTIME-001',
        'title' => 'Runtime transition',
        'status' => 'new',
        'requester_id' => $actor->id,
        'assigned_id' => $actor->id,
    ]);
    $instance = $ticket->workflowInstances()->with('currentStage')->sole();

    $this->actingAs($actor)->patch(route('workflows.instances.status', [
        'locale' => 'id', 'instance' => $instance,
    ]), ['status' => 'in_progress'])->assertRedirect();

    expect($ticket->fresh()->status)->toBe('in_progress')
        ->and($instance->fresh()->currentStage->status_key)->toBe('in_progress')
        ->and($instance->histories()->where('event', 'status_changed')->exists())->toBeTrue();

    $this->actingAs($actor)->patch(route('workflows.instances.status', [
        'locale' => 'id', 'instance' => $instance,
    ]), ['status' => 'done'])->assertSessionHasErrors('status');
    expect($ticket->fresh()->status)->toBe('in_progress');

    $this->actingAs($unrelated)->patch(route('workflows.instances.status', [
        'locale' => 'id', 'instance' => $instance,
    ]), ['status' => 'confirmation'])->assertForbidden();
});

test('notification polling does not extend the idle session', function () {
    config(['session.idle_timeout' => 30]);
    $lastActivity = time() - 60;
    $url = route('notifications.index', ['locale' => 'en']);

    $this->actingAs(workflowUserWithRole('user'))->withSession(['last_activity' => $lastActivity])
        ->getJson($url, ['X-Background-Poll' => '1'])->assertOk()
        ->assertSessionHas('last_activity', $lastActivity);
});

test('session expiry shows a consistent login notice after inactivity', function (string $transport) {
    config(['session.idle_timeout' => 30]);
    $this->withoutVite();
    $url = route('notifications.index', ['locale' => 'en']);
    $login = route('login', ['locale' => 'en']);
    $this->actingAs(workflowUserWithRole('user'))->withSession(['last_activity' => time() - 3600]);

    $response = match ($transport) {
        'json' => $this->getJson($url)->assertUnauthorized()->assertJsonPath('code', 'session_expired')
            ->assertJsonPath('login_url', '/en/login'),
        'inertia' => $this->get($url, workflowInertiaHeaders())->assertStatus(409)
            ->assertHeader('X-Inertia-Location', $login),
        default => $this->get($url)->assertRedirect($login),
    };

    $this->assertGuest();
    $this->withCookie('tickme_recent_session', $response->getCookie('tickme_recent_session')->getValue());
    $this->get($login)->assertOk()->assertSee(__(SessionExpiry::MESSAGE));
    $this->get($login)->assertOk()->assertSee(__(SessionExpiry::MESSAGE));
})->with(['json', 'inertia', 'browser']);

test('session expiry survives missing session data and clears on explicit logout', function () {
    $this->withoutVite();
    $login = route('login', ['locale' => 'en']);
    $this->get($login)->assertOk()->assertDontSee(__(SessionExpiry::MESSAGE));

    $this->withCredentials()->withCookie('tickme_recent_session', (string) time())
        ->getJson(route('notifications.index', ['locale' => 'en']))
        ->assertUnauthorized()->assertJsonPath('code', 'session_expired');
    $this->get($login)->assertOk()->assertSee(__(SessionExpiry::MESSAGE));

    $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->postJson(route('notifications.read-all', ['locale' => 'en']))
        ->assertUnauthorized()->assertJsonPath('code', 'session_expired');
    $this->app->forgetInstance(VerifyCsrfToken::class);

    $this->actingAs(workflowUserWithRole('user'))->withSession(['last_activity' => time() - 3600])
        ->post(route('logout', ['locale' => 'en']))->assertRedirect(route('home', ['locale' => 'en']))
        ->assertCookieExpired('tickme_recent_session');
});

test('ticket reminders follow priority and deadline for each requester and assignee', function () {
    (require database_path('migrations/2025_11_13_000001_create_reminder_logs_table.php'))->up();
    (require database_path('migrations/2026_12_10_000000_add_delivery_key_to_reminder_logs_table.php'))->up();
    config(['services.workitems.mail_domains' => '*']);
    Notification::fake();

    $requester = workflowUserWithRole('user');
    $assigned = workflowUserWithRole('user');
    $primary = workflowUserWithRole('user');
    $agent = workflowUserWithRole('admin');
    $counts = [];
    foreach ([
        ['low', 'confirmation', '2026-12-10 23:59:59', 1],
        ['medium', 'revision', '2026-12-10 23:59:59', 2],
        ['high', 'confirmation', '2026-12-10 23:59:59', 3],
        ['high', 'revision', '2026-12-10 11:30:00', 1],
        ['high', 'done', '2026-12-10 23:59:59', 0],
        ['high', 'in_progress', '2026-12-10 23:59:59', 0],
    ] as [$priority, $status, $deadline, $expected]) {
        $ticket = Ticket::create([
            'title' => 'Reminder '.$priority.' '.$status,
            'priority' => $priority,
            'status' => $status,
            'due_at' => $deadline,
            'requester_id' => $requester->id,
            'assigned_id' => $primary->id,
            'agent_id' => $agent->id,
        ]);
        $ticket->assignedUsers()->attach([$assigned->id, $requester->id]);
        $counts[$ticket->id] = $expected;
    }

    foreach (['07:30', '11:30', '15:30'] as $slot) {
        $this->travelTo(now(ReminderService::TICKET_TIMEZONE)->setDate(2026, 12, 10)->setTimeFromTimeString($slot));
        Artisan::call('reminders:send', ['--ticket-slot' => $slot]);
        Artisan::call('reminders:send', ['--ticket-slot' => $slot]);
    }

    foreach ([$requester, $assigned, $primary] as $recipient) {
        $logs = DB::table('reminder_logs')->where('user_id', $recipient->id)
            ->selectRaw('item_id, count(*) as reminders')->groupBy('item_id')->pluck('reminders', 'item_id');
        foreach ($counts as $ticketId => $expected) {
            expect((int) $logs->get($ticketId, 0))->toBe($expected);
        }
        expect(Notification::sent($recipient, WorkItemNotification::class)->count())->toBe(array_sum($counts));
        Notification::assertSentTo($recipient, WorkItemNotification::class, fn ($notification, $channels) => in_array('mail', $channels, true));
    }
    Notification::assertNotSentTo($agent, WorkItemNotification::class);
});

test('the requester must rate after completing a ticket and can submit without a note', function (string $entryPoint) {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();
    (require database_path('migrations/2026_12_02_000000_add_privacy_and_quick_tags_to_ticket_feedback_table.php'))->up();
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $requester = workflowUserWithRole('user');
    $pic = workflowUserWithRole('user');
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-REVIEW',
        'title' => 'Ticket to rate',
        'status' => 'confirmation',
        'requester_id' => $requester->id,
        'assigned_id' => $pic->id,
    ]);
    $ticketParams = ['locale' => 'en', 'ticket' => $ticket->id];
    $review = $ticket->only(['id', 'ticket_no', 'title']);
    $workflowParams = ['locale' => 'en', 'instance' => $ticket->ticket_no];
    $reportUrl = route('tickets.report', ['locale' => 'en']);
    $feedbackUrl = route('tickets.feedback.store', $ticketParams);
    $detailParams = ['locale' => 'en', 'ticket' => $ticket->ticket_no];
    $detailUrl = route('tickets.report.detail.view', $detailParams);

    $this->actingAs($requester);
    if ($entryPoint === 'edit') {
        $from = ['from' => route('tickets.report', ['locale' => 'en'], false)];
        $editParams = $ticketParams + $from;
        $this->put(route('tickets.update', $editParams), ['status' => 'done'])
            ->assertRedirect(route('tickets.report.detail.view', $detailParams + $from).'#ticket-review');
        $this->get($detailUrl, workflowInertiaHeaders())->assertOk()
            ->assertJsonPath('component', 'Tickets/Show')
            ->assertJsonPath('props.ticket.status', 'done')
            ->assertJsonPath('props.ticket.links.edit', null)
            ->assertJsonPath('props.requiredTicketReviews', [$review]);
    } else {
        $this->patchJson(route('workflows.instances.status', $workflowParams), ['status' => 'done'])
            ->assertOk()->assertJsonPath('required_ticket_review', $review);
    }
    expect($ticket->fresh()->status)->toBe('done');
    $this->get(route('tickets.edit', $ticketParams))->assertForbidden();
    $this->putJson(route('tickets.update', $ticketParams), ['title' => 'Requester edit'])->assertForbidden();
    $this->get($reportUrl, workflowInertiaHeaders())->assertOk()
        ->assertJsonPath('props.requiredTicketReviews', [$review])
        ->assertJsonPath('props.items.data.0.links.edit', null)
        ->assertJsonPath('props.items.data.0.can_rate', true);
    $this->postJson($feedbackUrl, ['reopen_requested' => false])->assertUnprocessable()
        ->assertJsonValidationErrors('rating');
    $this->actingAs($pic)->postJson($feedbackUrl, ['rating' => 5, 'reopen_requested' => false])->assertForbidden();

    $this->actingAs($requester)->postJson($feedbackUrl, [
        'rating' => 4, 'quick_tags' => ['Respons cepat'], 'reopen_requested' => false,
    ])->assertOk()->assertJsonPath('feedback.rating', 4)->assertJsonPath('feedback.comment', null)
        ->assertJsonPath('feedback.quick_tags', ['Respons cepat']);
    $this->get($reportUrl, workflowInertiaHeaders())->assertOk()
        ->assertJsonPath('props.requiredTicketReviews', [])
        ->assertJsonPath('props.items.data.0.can_rate', false)
        ->assertJsonPath('props.items.data.0.feedback_rating', 4);

    $superadmin = workflowUserWithRole('superadmin');
    $this->actingAs($superadmin)->put(route('tickets.update', $ticketParams), ['title' => 'Superadmin edit'])
        ->assertRedirect();
    expect($ticket->fresh()->title)->toBe('Superadmin edit');
})->with(['edit', 'workflow']);

test('anonymous reviews expose private details across users only to superadmins', function () {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();
    (require database_path('migrations/2026_12_20_000002_renumber_testing_tickme_ticket.php'))->up();
    $requester = workflowUserWithRole('user');
    $agent = workflowUserWithRole('admin');
    $superadmin = workflowUserWithRole('superadmin');
    $legacy = Ticket::create([
        'ticket_no' => 'TCK-LEGACY-REVIEW',
        'title' => 'Ticket with legacy feedback',
        'status' => 'done',
        'requester_id' => $requester->id,
        'assigned_id' => $agent->id,
    ]);
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-PRIVATE',
        'title' => 'Ticket with private feedback',
        'status' => 'done',
        'requester_id' => $requester->id,
        'assigned_id' => $agent->id,
    ]);
    $params = ['locale' => 'en', 'ticket' => $ticket->id];
    $feedbackUrl = route('tickets.feedback.store', $params);
    $collaborationUrl = route('tickets.collaboration', $params);
    $review = [
        'rating' => 4, 'comment' => 'Private review note', 'quick_tags' => ['Respons cepat', 'Solusi tepat'],
        'hide_name' => true, 'reopen_requested' => true,
    ];

    $this->actingAs($requester)->postJson($feedbackUrl, [...$review, 'quick_tags' => ['Invalid choice']])
        ->assertUnprocessable()->assertJsonValidationErrors('quick_tags.0');

    DB::table('ticket_feedback')->insert(['ticket_id' => $legacy->id, 'user_id' => $requester->id, 'rating' => 3]);
    (require database_path('migrations/2026_12_02_000000_add_privacy_and_quick_tags_to_ticket_feedback_table.php'))->up();
    $this->actingAs($agent)->getJson(route('tickets.collaboration', ['locale' => 'en', 'ticket' => $legacy->id]))->assertOk()
        ->assertJsonPath('feedback.reviewer', $requester->display_name)->assertJsonPath('feedback.hide_name', false);

    $this->actingAs($requester)->getJson($collaborationUrl)->assertOk()->assertJsonPath('can_feedback', true);
    $this->postJson($feedbackUrl, $review)->assertOk()
        ->assertJsonPath('feedback.reviewer', null)
        ->assertJsonPath('feedback.comment', $review['comment'])
        ->assertJsonPath('feedback.quick_tags', $review['quick_tags']);

    $this->postJson($feedbackUrl, ['rating' => 1, 'hide_name' => false, 'reopen_requested' => false])->assertStatus(409)
        ->assertJsonPath('feedback.rating', 4)
        ->assertJsonPath('feedback.hide_name', true)->assertJsonPath('feedback.quick_tags', $review['quick_tags']);
    $this->getJson($collaborationUrl)->assertOk()->assertJsonPath('can_feedback', false);

    $this->actingAs($agent)->getJson($collaborationUrl)->assertOk()
        ->assertJsonPath('feedback.rating', 4)
        ->assertJsonPath('feedback.reviewer', null)
        ->assertJsonMissingPath('feedback.comment')
        ->assertJsonMissingPath('feedback.quick_tags')
        ->assertJsonMissingPath('feedback.reopen_requested');
    $this->getJson(route('notifications.index', ['locale' => 'en']))->assertOk()
        ->assertJsonPath('notifications.items.0.actor', null);

    $this->actingAs($superadmin)->getJson($collaborationUrl)->assertOk()
        ->assertJsonPath('feedback.reviewer', $requester->display_name)
        ->assertJsonPath('feedback.comment', $review['comment'])
        ->assertJsonPath('feedback.quick_tags', $review['quick_tags']);

    $export = Mockery::mock(ReportExportService::class);
    $export->shouldReceive('periodLabel')->andReturn('All');
    $export->shouldReceive('downloadViewPdf')->times(3)
        ->andReturnUsing(fn ($view, $data) => response(view('reports.pdf.ticket-record', $data)->render()));
    $export->shouldReceive('downloadPdf')->times(3)
        ->andReturnUsing(function ($title, $columns, $rows, $meta, $filename, $detailView, $details) {
            expect($rows[0][8])->toStartWith('4/5 ');

            return response(view($detailView, $details->first())->render());
        });
    app()->instance(ReportExportService::class, $export);
    foreach ([route('tickets.report.detail', $params), route('tickets.report.download', ['locale' => 'en', 'q' => $ticket->ticket_no])] as $url) {
        $this->actingAs($agent)->get($url)->assertOk()->assertSee('4/5')->assertSee('Name hidden')
            ->assertSee('Last saved')->assertDontSee($review['comment'])->assertDontSee('Quick response')->assertDontSee('Follow-up');
        $this->actingAs($requester)->get($url)->assertOk()->assertSee('4/5')->assertSee('Name hidden')
            ->assertSee($review['comment'])->assertSee('Quick response')->assertSee('Follow-up')->assertSee('Requested');
        $this->actingAs($superadmin)->get($url)->assertOk()->assertSee($review['comment'])->assertSee('Quick response');
    }
});

test('ticket collaboration only suggests and notifies the requester and selected receivers', function () {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    $requester = workflowUserWithRole('user', ['username' => 'requester', 'unit' => 'IT']);
    $receiver = workflowUserWithRole('user', ['username' => 'receiver', 'unit' => 'Finance']);
    $colleague = workflowUserWithRole('user', ['username' => 'colleague', 'unit' => 'IT']);
    $ticket = Ticket::create(['title' => 'Shared ticket', 'status' => 'new', 'requester_id' => $requester->id]);
    $ticket->assignedUsers()->attach($receiver);
    $params = ['locale' => 'en', 'ticket' => $ticket->id];
    $chat = route('tickets.collaboration', $params + ['section' => 'chat']);
    $message = route('tickets.messages.store', $params);

    $this->actingAs($requester)->getJson($chat)->assertOk()
        ->assertJsonCount(1, 'mentionable')->assertJsonPath('mentionable.0.username', 'receiver');
    $this->postJson($message, ['body' => 'Email alias@receiver. Can @receiver help @colleague?', 'internal' => false])->assertCreated();
    expect($receiver->notifications()->count())->toBe(1);
    expect($colleague->notifications()->count())->toBe(0);

    $this->actingAs($colleague)->getJson($chat)->assertOk()->assertJsonCount(0, 'mentionable');
    $this->postJson($message, ['body' => '@requester @receiver', 'internal' => false])->assertCreated();
    expect($receiver->notifications()->count())->toBe(1);
    expect($requester->notifications()->count())->toBe(0);

    $this->actingAs($receiver)->getJson($chat)->assertOk()
        ->assertJsonCount(1, 'mentionable')->assertJsonPath('mentionable.0.username', 'requester')
        ->assertJsonPath('mentionable.0.can_read_internal', false);
    $this->postJson($message, ['body' => 'Internal for @requester.', 'internal' => true])->assertCreated();
    expect($requester->notifications()->count())->toBe(0);
    $this->postJson($message, ['body' => 'Confirmed, @requester.', 'internal' => false])->assertCreated();
    expect($requester->notifications()->count())->toBe(1);

    $this->actingAs($requester)->getJson(route('notifications.index', ['locale' => 'en']))->assertOk()
        ->assertJsonPath('notifications.items.0.url', route('tickets.edit', $params + ['collaboration' => 1], false));
    $this->getJson($chat)->assertOk()->assertJsonCount(3, 'messages.data')->assertJsonMissing(['body' => 'Internal for @requester.']);

    $lastActivity = time() - 60;
    $this->withSession(['last_activity' => $lastActivity])
        ->getJson($chat, ['X-Background-Poll' => '1'])->assertOk()->assertSessionHas('last_activity', $lastActivity);
});

test('ticket collaboration delivers @all to the authorized participants and fetches new visible messages', function () {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    $requester = workflowUserWithRole('user', ['username' => 'requester', 'unit' => 'IT']);
    $receiver = workflowUserWithRole('user', ['username' => 'receiver', 'unit' => 'Finance']);
    $peer = workflowUserWithRole('user', ['username' => 'peer', 'unit' => 'Finance']);
    $observer = workflowUserWithRole('user', ['username' => 'observer', 'unit' => 'IT']);
    $ticket = Ticket::create(['title' => 'Shared ticket', 'status' => 'new', 'requester_id' => $requester->id]);
    $ticket->assignedUsers()->attach([$receiver->id, $peer->id]);
    $params = ['locale' => 'en', 'ticket' => $ticket->id];
    $chat = route('tickets.collaboration', $params + ['section' => 'chat']);
    $message = route('tickets.messages.store', $params);

    $this->actingAs($requester)->getJson($chat)->assertOk()
        ->assertJsonPath('mention_all.public', true)->assertJsonPath('mention_all.internal', false);
    $this->postJson($message, ['body' => 'Mailbox: support@all.example', 'internal' => false])->assertCreated();
    expect($receiver->notifications()->count())->toBe(0);
    $this->postJson($message, ['body' => 'Please check @all @receiver.', 'internal' => false])->assertCreated();
    expect($receiver->notifications()->count())->toBe(1)
        ->and($peer->notifications()->count())->toBe(1)
        ->and($requester->notifications()->count())->toBe(0)
        ->and($observer->notifications()->count())->toBe(0);
    $lastSeen = DB::table('ticket_messages')->where('ticket_id', $ticket->id)->max('id');

    $this->actingAs($observer)->getJson($chat)->assertOk()->assertJsonPath('mention_all.public', false);
    $this->postJson($message, ['body' => 'Observer says @all.', 'internal' => false])->assertCreated();
    expect($receiver->notifications()->count())->toBe(1);

    $this->actingAs($receiver)->getJson($chat)->assertOk()->assertJsonPath('mention_all.internal', true);
    $this->postJson($message, ['body' => 'Internal for @all.', 'internal' => true])->assertCreated();
    expect($requester->notifications()->count())->toBe(0)->and($peer->notifications()->count())->toBe(2);
    $this->postJson($message, ['body' => 'Public reply to @ALL.', 'internal' => false])->assertCreated();
    expect($requester->notifications()->count())->toBe(1)
        ->and($peer->notifications()->count())->toBe(3)
        ->and($receiver->notifications()->count())->toBe(1);

    $this->actingAs($requester)->getJson($chat.'&after='.$lastSeen)->assertOk()
        ->assertJsonCount(2, 'messages.data')
        ->assertJsonPath('messages.data.0.body', 'Observer says @all.')
        ->assertJsonPath('messages.data.1.body', 'Public reply to @ALL.');
});

test('ticket forms require an explicit priority on creation and use date-only deadlines', function () {
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();
    $this->travelTo(now()->setTime(10, 30));
    $requester = workflowUserWithRole('user');
    $ticket = Ticket::create([
        'title' => 'Existing deadline', 'status' => 'new', 'requester_id' => $requester->id, 'due_at' => now()->addDay(),
    ]);
    $this->actingAs($requester);
    $params = ['locale' => 'en', 'ticket' => $ticket->id];
    $headers = workflowInertiaHeaders();

    $this->get(route('tickets.create', ['locale' => 'en']), $headers)->assertOk()
        ->assertJsonMissingPath('props.defaults.priority')
        ->assertJsonPath('props.defaults.due_at', now()->addDay()->toDateString());
    $this->postJson(route('tickets.store', ['locale' => 'en']), [
        'title' => 'Missing priority',
        'submission_token' => (string) \Illuminate\Support\Str::uuid(),
    ])->assertUnprocessable()->assertJsonValidationErrors('priority');

    $this->get(route('tickets.edit', $params), $headers)->assertOk()
        ->assertJsonPath('props.ticket.due_at', now()->addDay()->toDateString());
    $this->put(route('tickets.update', $params), ['reason' => 'Details only'])->assertRedirect();
    expect($ticket->fresh()->deadline()->format('H:i:s'))->toBe('10:30:00');

    $day = now()->addDays(2)->toDateString();
    $this->put(route('tickets.update', $params), ['due_at' => $day])->assertRedirect();
    expect($ticket->fresh()->deadline()->format('Y-m-d H:i:s'))->toBe($day.' 23:59:59');
});

test('workflow rejection sends confirmation to revision and records the requester reason', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $requester = workflowUserWithRole('user');
    $pic = workflowUserWithRole('user');
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-REJECT',
        'title' => 'Confirmation to review',
        'status' => 'confirmation',
        'requester_id' => $requester->id,
        'assigned_id' => $pic->id,
    ]);
    $params = ['locale' => 'id', 'instance' => $ticket->ticket_no];
    $statusUrl = route('workflows.instances.status', $params);

    $this->actingAs($pic)->patchJson($statusUrl, ['rejection_reason' => 'Percobaan penolakan'])
        ->assertForbidden();
    $this->actingAs($requester)->patchJson($statusUrl, ['rejection_reason' => 'Perlu menghubungi unit lain.'])
        ->assertOk();

    expect($ticket->fresh()->status)->toBe('revision');
    $history = $ticket->workflowInstances()->sole()->histories()->where('event', 'rejected')->sole();
    expect($history->user_id)->toBe($requester->id)
        ->and($history->metadata['reason'])->toBe('Perlu menghubungi unit lain.');
    $this->withHeaders(workflowInertiaHeaders())->get(route('workflows.instances.show', $params))
        ->assertOk()->assertJsonFragment(['reason' => 'Perlu menghubungi unit lain.']);
});

test('work item email is delivered after the HTTP response is ready', function () {
    Notification::fake();
    config(['services.workitems.mail_domains' => '*']);
    $requester = workflowUserWithRole('user');
    $ticket = Ticket::create(['title' => 'Send after response', 'requester_id' => $requester->id]);

    Route::post('/test/work-item-notification', function () use ($ticket, $requester) {
        app(WorkItemNotifier::class)->notifyTicketCreated($ticket, $requester);

        return response()->noContent();
    });

    $kernel = app(Kernel::class);
    $request = Request::create('/test/work-item-notification', 'POST');
    $response = $kernel->handle($request);
    expect($response->getStatusCode())->toBe(204);
    expect(Notification::sent($requester, WorkItemNotification::class))->toHaveCount(1);
    Notification::assertSentTo($requester, WorkItemNotification::class, fn ($notification, $channels) => $channels === ['database']);

    $kernel->terminate($request, $response);
    expect(Notification::sent($requester, WorkItemNotification::class))->toHaveCount(2);
    Notification::assertSentTo($requester, WorkItemNotification::class, fn ($notification, $channels) => $channels === ['mail']);
});

test('the same ticket email follows each recipient language', function () {
    (require database_path('migrations/2026_10_12_000001_add_preferred_locale_to_users_table.php'))->up();
    config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array', 'services.workitems.mail_domains' => '*']);
    $english = workflowUserWithRole('user');
    $english->forceFill(['preferred_locale' => 'en'])->save();
    $indonesian = workflowUserWithRole('user');
    $indonesian->forceFill(['preferred_locale' => 'id'])->save();
    $ticket = Ticket::create([
        'title' => 'Periksa perangkat',
        'requester_id' => $english->id,
        'assigned_id' => $indonesian->id,
        'due_at' => now()->setDate(2027, 8, 2),
        'priority' => 'high',
    ]);

    app()->setLocale('en');
    app(WorkItemNotifier::class)->notifyTicketCreated($ticket, $english);

    $transport = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport();
    $emails = $transport->messages()->map(fn ($sent) => $sent->getOriginalMessage())
        ->keyBy(fn ($email) => $email->getTo()[0]->getAddress());
    $englishMail = $emails[$english->email];
    $indonesianMail = $emails[$indonesian->email];
    $logoCid = \App\Support\Branding::EMAIL_LOGO_CID;
    expect($englishMail->getHtmlBody())->toContain('src="cid:'.$logoCid.'"', 'width="240"', 'height="63"')
        ->not->toContain('/branding/tickme-horizontal');
    expect($englishMail->getBody()->toString())->toContain('multipart/related', 'Content-Type: image/jpeg', 'Content-ID: <'.$logoCid.'>', 'Content-Disposition: inline');
    expect($englishMail->getSubject())->toBe('New Ticket: Periksa perangkat')
        ->and($englishMail->getTextBody())->toContain('Priority: High', 'Aug 2027', 'View Ticket', '/en/tickets/')
        ->and($indonesianMail->getSubject())->toBe('Tiket Baru: Periksa perangkat')
        ->and($indonesianMail->getTextBody())->toContain('Prioritas: Tinggi', 'Agt 2027', 'Lihat Tiket', '/id/tickets/', 'Jika tombol')
        ->and($indonesianMail->getHtmlBody())->toContain('Pengelolaan tiket', 'Jika tombol')
        ->and(app()->getLocale())->toBe('en');
});

test('ticket notifications record creation, confirmation and completion for the participants', function () {
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    \Illuminate\Support\Facades\Storage::fake('public')->put('tmp/evidence.txt', 'Confirmation evidence');
    $requester = workflowUserWithRole('user');
    $agent = workflowUserWithRole('user');
    $outsider = workflowUserWithRole('user');
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-NOTICE',
        'title' => 'Restore access',
        'status' => 'new',
        'requester_id' => $requester->id,
        'assigned_id' => $agent->id,
    ]);
    app(\App\Services\WorkItemNotifier::class)->notifyTicketCreated($ticket, $requester);
    $statusUrl = fn (string $status) => route('tickets.status.change', ['locale' => 'en', 'ticket' => $ticket->id, 'status' => $status]);
    $upload = \App\Models\TmpUpload::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'original_name' => 'evidence.txt',
        'path' => 'tmp/evidence.txt',
        'uploaded_by' => $agent->id,
    ]);

    $this->actingAs($agent)->patch($statusUrl('in_progress'))->assertRedirect()->assertSessionHasNoErrors();
    $this->patchJson($statusUrl('confirmation'), [])->assertUnprocessable();
    expect($requester->notifications()->count())->toBe(2);
    $this->patch($statusUrl('confirmation'), ['confirmation_note' => 'Access restored.', 'evidence' => [$upload->id]])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->patch($statusUrl('confirmation'))->assertRedirect()->assertSessionHasNoErrors();
    expect($requester->notifications()->count())->toBe(3);

    $this->actingAs($requester)->patch($statusUrl('done'))->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson(route('notifications.index', ['locale' => 'en']))
        ->assertOk()->assertJsonPath('notifications.unread_count', 4)
        ->assertJsonFragment(['title' => 'New Ticket', 'status_detail' => 'Initial status: New'])
        ->assertJsonFragment(['title' => 'Ticket awaiting confirmation', 'status_detail' => 'Status changed from In Progress to Confirmation'])
        ->assertJsonFragment(['title' => 'Ticket completed', 'status_detail' => 'Status changed from Confirmation to Done'])
        ->assertJsonFragment(['url' => route('tickets.show', ['locale' => 'en', 'ticket' => $ticket->id], false)]);
    expect($agent->notifications()->count())->toBe(4)
        ->and($outsider->notifications()->count())->toBe(0);
});

test('ticket live updates follow creation and same-second status changes for participants only', function () {
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();
    (require database_path('migrations/2026_12_25_000001_expand_ticket_update_history.php'))->up();
    Schema::table('tickets', fn ($table) => $table->string('letter_no')->nullable());
    config(['cache.ticket_updates_store' => 'array']);
    Notification::fake();
    \Illuminate\Support\Facades\Storage::fake('public')->put('tmp/live-evidence.txt', 'Confirmation evidence');
    $this->freezeTime();

    $requester = workflowUserWithRole('user');
    $receiver = workflowUserWithRole('user');
    $outsider = workflowUserWithRole('user');
    $locale = ['locale' => 'en'];
    $updates = route('tickets.updates', $locale);
    $progress = route('tickets.on-progress', $locale);
    $pollHeaders = ['X-Background-Poll' => '1'];
    $listHeaders = workflowInertiaHeaders() + $pollHeaders + [
        'X-Inertia-Partial-Component' => 'Tickets/OnProgress',
        'X-Inertia-Partial-Data' => 'items,sidebarMetrics',
    ];
    $version = fn (User $user) => $this->actingAs($user)->getJson($updates, $pollHeaders)->assertOk()->json('version');

    $this->getJson($updates, $pollHeaders)->assertUnauthorized();
    $receiverBefore = $version($receiver);
    $outsiderBefore = $version($outsider);
    $this->actingAs($receiver)->get($updates, ['Accept' => 'text/event-stream'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/event-stream; charset=utf-8')
        ->assertHeader('X-Accel-Buffering', 'no');
    $events = app(\App\Services\TicketUpdates::class);
    $receiverStream = $events->events($receiver);
    expect($receiverStream->current()->data)->toBe($receiverBefore);

    $this->actingAs($requester)->post(route('tickets.store', $locale), [
        'title' => 'Live update ticket',
        'priority' => 'high',
        'assigned_user_ids' => [$receiver->id],
        'submission_token' => (string) \Illuminate\Support\Str::uuid(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $ticket = Ticket::where('title', 'Live update ticket')->sole();
    $receiverStream->next();
    expect($receiverStream->current()->data)->toBe($version($receiver))->not->toBe($receiverBefore);
    $this->get($progress, $listHeaders)->assertOk()
        ->assertJsonPath('props.items.data.0.status', WorkflowStatus::NEW)
        ->assertJsonPath('props.sidebarMetrics.tickets_in_progress_count', 1);
    $previous = $version($requester);
    $requesterStream = $events->events($requester);
    expect($requesterStream->current()->data)->toBe($previous);
    $upload = \App\Models\TmpUpload::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'original_name' => 'live-evidence.txt',
        'path' => 'tmp/live-evidence.txt',
        'uploaded_by' => $receiver->id,
    ]);

    foreach ([WorkflowStatus::IN_PROGRESS => [], WorkflowStatus::CONFIRMATION => ['evidence' => [$upload->id]]] as $status => $data) {
        $url = route('tickets.status.change', $locale + ['ticket' => $ticket->id, 'status' => $status]);
        $this->actingAs($receiver)->patch($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $requesterStream->next();
        $current = $version($requester);
        expect($requesterStream->current()->data)->toBe($current)->not->toBe($previous);
        $this->get($progress, $listHeaders)->assertOk()
            ->assertJsonPath('props.items.data.0.id', $ticket->id)
            ->assertJsonPath('props.items.data.0.status', $status);
        $previous = $current;
    }

    expect($version($outsider))->toBe($outsiderBefore);
    $this->get($progress, $listHeaders)->assertOk()->assertJsonCount(0, 'props.items.data');
});

test('task edits notify a new status without repeating it for unrelated edits', function () {
    $owner = workflowUserWithRole('user');
    $task = Task::create([
        'task_no' => 'TSK-NOTICE',
        'title' => 'Review access',
        'status' => 'in_progress',
        'created_by' => $owner->id,
        'assignee_id' => $owner->id,
    ]);
    $url = route('tasks.update', ['locale' => 'en', 'task' => $task->id]);

    $this->actingAs($owner)->put($url, ['status' => 'confirmation'])->assertRedirect()->assertSessionHasNoErrors();
    $this->put($url, ['title' => 'Review account access'])->assertRedirect()->assertSessionHasNoErrors();

    expect($task->fresh()->status)->toBe('confirmation');
    $this->getJson(route('notifications.index', ['locale' => 'en']))
        ->assertOk()->assertJsonPath('notifications.unread_count', 1)
        ->assertJsonPath('notifications.items.0.title', 'Task awaiting confirmation')
        ->assertJsonPath('notifications.items.0.status_detail', 'Status changed from In Progress to Confirmation');
});

test('automatic ticket completion sends a system notification once', function () {
    $requester = workflowUserWithRole('user');
    Ticket::create([
        'ticket_no' => 'TCK-AUTO-NOTICE',
        'title' => 'Close reviewed ticket',
        'status' => 'confirmation',
        'requester_id' => $requester->id,
    ]);
    $this->travel(25)->hours();
    $lifecycle = app(\App\Services\TicketLifecycle::class);

    expect($lifecycle->closeExpired())->toBe(1)
        ->and($lifecycle->closeExpired())->toBe(0);
    $this->actingAs($requester)->getJson(route('notifications.index', ['locale' => 'en']))
        ->assertOk()->assertJsonPath('notifications.unread_count', 1)
        ->assertJsonPath('notifications.items.0.actor', 'System')
        ->assertJsonPath('notifications.items.0.title', 'Ticket completed');
});

test('ticket pages close expired confirmations even without the scheduler', function (string $routeName) {
    (require database_path('migrations/2026_10_10_000000_create_productivity_tables.php'))->up();
    (require database_path('migrations/2026_11_27_000001_separate_work_items_and_track_ticket_lifecycle.php'))->up();
    (require database_path('migrations/2026_11_30_000001_add_ticket_deadline_and_confirmation_history.php'))->up();

    $requester = workflowUserWithRole('user');
    $this->travelTo(now()->startOfSecond());
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-CONFIRM-EXPIRED',
        'title' => 'Awaiting requester confirmation',
        'status' => 'confirmation',
        'requester_id' => $requester->id,
        'due_at' => now()->subHour(),
    ]);
    $closeAt = $ticket->confirmation_at->copy()->addHours(24);
    $params = ['locale' => 'en'];
    if ($routeName === 'tickets.report.detail.view') {
        $params['ticket'] = $ticket->ticket_no;
    }

    $this->travelTo($closeAt->copy()->subSecond());
    $this->actingAs($requester)->get(route($routeName, $params), workflowInertiaHeaders())->assertOk();
    expect($ticket->fresh()->status)->toBe('confirmation');

    $this->travelTo($closeAt);
    $this->get(route($routeName, $params), workflowInertiaHeaders())->assertOk();
    $ticket->refresh();
    expect($ticket->status)->toBe('done')->and($ticket->completed_at->eq($closeAt))->toBeTrue();
})->with(['tickets.on-progress', 'tickets.report', 'tickets.report.detail.view']);

test('targeted ticket expiration closes only the requested confirmation', function () {
    $ticket = Ticket::create(['ticket_no' => 'TCK-CONFIRM-TARGET', 'title' => 'Target', 'status' => 'confirmation']);
    $other = Ticket::create(['ticket_no' => 'TCK-CONFIRM-OTHER', 'title' => 'Other', 'status' => 'confirmation']);

    $this->travel(23)->hours();
    $this->artisan('tickets:close-expired', ['--ticket' => $ticket->ticket_no])->expectsOutput('Tickets closed: 0')->assertSuccessful();
    $this->travel(1)->hour();
    $this->artisan('tickets:close-expired', ['--ticket' => $ticket->ticket_no])->expectsOutput('Tickets closed: 1')->assertSuccessful();

    expect($ticket->fresh()->status)->toBe('done')->and($other->fresh()->status)->toBe('confirmation');
});

test('admin manages stages safely while users remain forbidden', function () {
    $admin = workflowUserWithRole('admin');
    $user = workflowUserWithRole('user');
    $workflow = Workflow::create(['name' => 'Safe Flow', 'code' => 'SAFE_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);
    $first = $workflow->stages()->create(['position' => 1, 'name' => 'New', 'status_key' => 'new', 'is_required' => true]);
    $workflow->stages()->create(['position' => 2, 'name' => 'Done', 'status_key' => 'done', 'is_required' => true]);

    $stagePayload = [
        'position' => 2, 'name' => 'Confirmation', 'status_key' => 'confirmation',
        'responsible_role' => 'admin', 'responsible_user_id' => null,
        'is_required' => true, 'action_label' => 'Confirm', 'instructions' => null,
    ];
    $this->actingAs($user)->post(route('workflows.stages.store', ['locale' => 'id', 'workflow' => $workflow]), $stagePayload)->assertForbidden();
    $this->actingAs($admin)->post(route('workflows.stages.store', ['locale' => 'id', 'workflow' => $workflow]), $stagePayload)->assertRedirect();
    expect($workflow->stages()->pluck('position')->all())->toBe([1, 2, 3]);
    $added = $workflow->stages()->where('status_key', 'confirmation')->sole();

    $this->actingAs($admin)->put(route('workflows.stages.update', ['locale' => 'id', 'workflow' => $workflow, 'stage' => $added]), [
        ...$stagePayload, 'position' => 1, 'name' => 'Quality Confirmation',
    ])->assertRedirect();
    expect($added->fresh()->name)->toBe('Quality Confirmation')
        ->and($workflow->stages()->pluck('id')->all())->toBe([$added->id, $first->id, $workflow->stages()->where('status_key', 'done')->value('id')])
        ->and($workflow->stages()->pluck('position')->all())->toBe([1, 2, 3]);

    $doneId = $workflow->stages()->where('status_key', 'done')->value('id');
    $orderedIds = [$first->id, $added->id, $doneId];
    $this->actingAs($admin)->patch(route('workflows.stages.reorder', ['locale' => 'id', 'workflow' => $workflow]), ['stage_ids' => $orderedIds])->assertRedirect();
    expect($workflow->stages()->pluck('id')->all())->toBe($orderedIds)
        ->and($workflow->stages()->pluck('position')->all())->toBe([1, 2, 3]);

    $movedBack = [$added->id, $first->id, $doneId];
    $this->actingAs($admin)->patch(route('workflows.stages.reorder', ['locale' => 'id', 'workflow' => $workflow]), ['stage_ids' => $movedBack])->assertRedirect();
    expect($workflow->stages()->pluck('id')->all())->toBe($movedBack)
        ->and($workflow->stages()->pluck('position')->all())->toBe([1, 2, 3]);

    $this->actingAs($admin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.show', ['locale' => 'id', 'workflow' => $workflow]))
        ->assertOk()
        ->assertJsonPath('props.workflow.stages.0.position', 1)
        ->assertJsonPath('props.workflow.stages.1.position', 2)
        ->assertJsonPath('props.workflow.stages.2.position', 3);

    $this->actingAs($admin)->delete(route('workflows.stages.destroy', ['locale' => 'id', 'workflow' => $workflow, 'stage' => $added]))->assertRedirect();
    expect($workflow->stages()->count())->toBe(2)
        ->and($workflow->stages()->pluck('position')->all())->toBe([1, 2])
        ->and($workflow->histories()->whereIn('event', ['stage_created', 'stage_updated', 'stages_reordered', 'stage_deleted'])->count())->toBe(5);
});

test('active workflow edits preserve referenced stages and related records', function () {
    $superadmin = workflowUserWithRole('superadmin');
    $workflow = Workflow::create(['name' => 'Versioned Flow', 'code' => 'VERSIONED_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);
    $first = $workflow->stages()->create(['position' => 1, 'name' => 'New', 'status_key' => 'new', 'is_required' => true]);
    $second = $workflow->stages()->create(['position' => 2, 'name' => 'Work', 'status_key' => 'in_progress', 'is_required' => true]);
    $third = $workflow->stages()->create(['position' => 3, 'name' => 'Review', 'status_key' => 'confirmation', 'is_required' => true]);
    $last = $workflow->stages()->create(['position' => 4, 'name' => 'Done', 'status_key' => 'done', 'is_required' => true]);
    $ticket = Ticket::create(['ticket_no' => 'TCK-SAFE-001', 'title' => 'Must survive', 'status' => 'new', 'requester_id' => $superadmin->id]);
    $instance = WorkflowInstance::query()->where('subject_id', $ticket->id)->first();
    if (! $instance || $instance->workflow_id !== $workflow->id) {
        $instance?->delete();
        $instance = WorkflowInstance::create(['workflow_id' => $workflow->id, 'workflow_version' => 1, 'subject_type' => Ticket::class, 'subject_id' => $ticket->id, 'current_stage_id' => $first->id, 'status' => 'running']);
    }

    $this->actingAs($superadmin)->put(route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]), workflowPayload([
        'name' => 'Versioned Flow Updated', 'code' => 'VERSIONED_FLOW',
        'stages' => [
            ['id' => $first->id, 'name' => 'New Queue', 'status_key' => 'revision', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $second->id, 'name' => 'Work', 'status_key' => 'on_hold', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $third->id, 'name' => 'Review', 'status_key' => 'cancelled', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $last->id, 'name' => 'Done', 'status_key' => 'done', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
        ],
    ]))->assertRedirect();

    $persisted = $workflow->stages()->get()->keyBy('id');
    expect($ticket->fresh()->status)->toBe('revision')
        ->and($instance->fresh()->current_stage_id)->toBe($first->id)
        ->and($workflow->fresh()->version)->toBe(2)
        ->and($persisted->count())->toBe(4)
        ->and($persisted[$first->id]->status_key)->toBe('revision')
        ->and($persisted[$second->id]->status_key)->toBe('on_hold')
        ->and($persisted[$third->id]->status_key)->toBe('cancelled')
        ->and($persisted[$last->id]->status_key)->toBe('done')
        ->and($workflow->stages()->pluck('position')->all())->toBe([1, 2, 3, 4]);

    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.edit', ['locale' => 'id', 'workflow' => $workflow]))
        ->assertOk()->assertJsonPath('props.workflow.stages.0.status_key', 'revision')
        ->assertJsonPath('props.workflow.stages.1.status_key', 'on_hold')
        ->assertJsonPath('props.workflow.stages.2.status_key', 'cancelled')
        ->assertJsonPath('props.workflow.stages.3.status_key', 'done');

    $this->actingAs($superadmin)->put(route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]), workflowPayload([
        'name' => 'Versioned Flow Updated', 'code' => 'VERSIONED_FLOW',
        'stages' => [
            ['id' => $first->id, 'name' => 'New Queue', 'status_key' => 'revision', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $second->id, 'name' => 'Work', 'status_key' => 'in_progress', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $third->id, 'name' => 'Review', 'status_key' => 'cancelled', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
            ['id' => $last->id, 'name' => 'Done', 'status_key' => 'done', 'responsible_role' => null, 'responsible_user_id' => null, 'is_required' => true, 'action_label' => null, 'instructions' => null],
        ],
    ]))->assertRedirect()->assertSessionHas('success');

    expect($workflow->stages()->pluck('status_key')->all())->toBe([
        'revision', 'in_progress', 'cancelled', 'done',
    ])->and($workflow->stages()->pluck('id')->all())->toBe([
        $first->id, $second->id, $third->id, $last->id,
    ]);
});

test('superadmin atomically reassigns every stage status while admin gets a friendly conflict', function () {
    $superadmin = workflowUserWithRole('superadmin');
    $admin = workflowUserWithRole('admin');
    $statuses = ['new', 'in_progress', 'confirmation', 'revision', 'done', 'on_hold', 'cancelled'];
    $workflow = Workflow::create(['name' => 'Status Swap Flow', 'code' => 'STATUS_SWAP_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);
    $stages = collect($statuses)->map(fn (string $status, int $index) => $workflow->stages()->create([
        'position' => $index + 1,
        'name' => 'Stage '.($index + 1),
        'status_key' => $status,
        'is_required' => true,
    ]));
    $tickets = $stages->map(function ($stage, int $index) use ($superadmin, $workflow) {
        $ticket = Ticket::create([
            'ticket_no' => 'TCK-SWAP-'.($index + 1),
            'title' => 'Status swap '.($index + 1),
            'status' => 'new',
            'requester_id' => $superadmin->id,
        ]);
        $instance = WorkflowInstance::query()->where('subject_type', Ticket::class)->where('subject_id', $ticket->id)->first();
        if (! $instance || $instance->workflow_id !== $workflow->id) {
            $instance?->delete();
            $instance = WorkflowInstance::create([
                'workflow_id' => $workflow->id,
                'workflow_version' => 1,
                'subject_type' => Ticket::class,
                'subject_id' => $ticket->id,
                'current_stage_id' => $stage->id,
                'status' => 'running',
            ]);
        } else {
            $instance->update(['current_stage_id' => $stage->id]);
        }
        $ticket->forceFill(['status' => $stage->status_key])->saveQuietly();

        return [$ticket, $instance];
    });
    $rotated = [...array_slice($statuses, 1), $statuses[0]];
    $stagePayloads = $stages->values()->map(fn ($stage, int $index) => [
        'id' => $stage->id,
        'name' => $stage->name,
        'status_key' => $rotated[$index],
        'responsible_role' => null,
        'responsible_user_id' => null,
        'is_required' => true,
        'action_label' => null,
        'instructions' => null,
    ])->all();

    $adminResponse = $this->actingAs($admin)->put(
        route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]),
        workflowPayload(['name' => $workflow->name, 'code' => $workflow->code, 'stages' => $stagePayloads])
    )->assertSessionHasErrors('stages');
    expect($adminResponse->getSession()->get('errors')->first('stages'))
        ->toContain('Only a Super Admin can swap statuses')
        ->not->toContain('duplicate value');
    expect($workflow->stages()->pluck('status_key')->all())->toBe($statuses);

    $this->actingAs($superadmin)->put(
        route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]),
        workflowPayload(['name' => $workflow->name, 'code' => $workflow->code, 'stages' => $stagePayloads])
    )->assertRedirect()->assertSessionHas('success');

    expect($workflow->fresh()->stages()->pluck('id')->all())->toBe($stages->pluck('id')->all())
        ->and($workflow->stages()->pluck('status_key')->all())->toBe($rotated)
        ->and($workflow->stages()->pluck('position')->all())->toBe(range(1, 7))
        ->and($workflow->histories()->latest('id')->first()->changes['status_swaps'])->toHaveCount(7);
    $tickets->each(function (array $pair, int $index) use ($stages, $rotated): void {
        [$ticket, $instance] = $pair;
        expect($ticket->fresh()->status)->toBe($rotated[$index])
            ->and($instance->fresh()->current_stage_id)->toBe($stages[$index]->id);
    });

    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.edit', ['locale' => 'id', 'workflow' => $workflow->fresh()]))
        ->assertOk()
        ->assertJsonPath('props.canSwapStatuses', true)
        ->assertJsonPath('props.workflow.stages.0.status_key', 'in_progress')
        ->assertJsonPath('props.workflow.stages.6.status_key', 'new');

    $duplicatePayloads = $stagePayloads;
    $duplicatePayloads[0]['status_key'] = 'confirmation';
    $duplicateResponse = $this->actingAs($superadmin)->put(
        route('workflows.update', ['locale' => 'id', 'workflow' => $workflow]),
        workflowPayload(['name' => $workflow->name, 'code' => $workflow->code, 'stages' => $duplicatePayloads])
    )->assertSessionHasErrors('stages');
    expect($duplicateResponse->getSession()->get('errors')->first('stages'))
        ->toContain('is already used by Stage 1 and Stage 2')
        ->not->toContain('duplicate value');
    expect($workflow->stages()->pluck('status_key')->all())->toBe($rotated);

    $this->actingAs($admin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.edit', ['locale' => 'id', 'workflow' => $workflow]))
        ->assertOk()
        ->assertJsonPath('props.canSwapStatuses', false);
});

test('normalization migration repairs temporary positions without changing workflow references', function () {
    $superadmin = workflowUserWithRole('superadmin');
    $workflow = Workflow::create(['name' => 'Legacy Offset Flow', 'code' => 'LEGACY_OFFSET_FLOW', 'entity_type' => 'ticket', 'is_active' => true]);
    $statuses = ['new', 'in_progress', 'confirmation', 'revision', 'done', 'on_hold', 'cancelled'];
    $stages = collect($statuses)->map(fn (string $status, int $index) => $workflow->stages()->create([
        'position' => 101 + $index, 'name' => 'Legacy '.($index + 1), 'status_key' => $status, 'is_required' => true,
    ]));
    $ticket = Ticket::create(['ticket_no' => 'TCK-LEGACY-OFFSET', 'title' => 'Legacy offset', 'status' => 'new', 'requester_id' => $superadmin->id]);
    $instance = WorkflowInstance::query()->where('subject_type', Ticket::class)->where('subject_id', $ticket->id)->first();
    $instance?->delete();
    $instance = WorkflowInstance::create([
        'workflow_id' => $workflow->id, 'workflow_version' => 1, 'subject_type' => Ticket::class,
        'subject_id' => $ticket->id, 'current_stage_id' => $stages[0]->id, 'status' => 'running',
    ]);
    $history = $workflow->histories()->create(['user_id' => $superadmin->id, 'event' => 'legacy', 'changes' => ['preserve' => true]]);

    $migration = require database_path('migrations/2026_08_19_000000_normalize_workflow_stage_positions.php');
    $migration->up();

    expect($workflow->stages()->pluck('position')->all())->toBe(range(1, 7))
        ->and($workflow->stages()->pluck('id')->all())->toBe($stages->pluck('id')->all())
        ->and($workflow->stages()->pluck('status_key')->all())->toBe($statuses)
        ->and($instance->fresh()->current_stage_id)->toBe($stages[0]->id)
        ->and($history->fresh()->changes)->toBe(['preserve' => true]);

    $migration->up();
    expect($workflow->stages()->pluck('position')->all())->toBe(range(1, 7));
});

test('workflow instance detail is accurate responsive data and role scoped', function () {
    Artisan::call('db:seed', ['--class' => WorkflowSeeder::class, '--force' => true]);
    $user = workflowUserWithRole('user');
    $unrelated = workflowUserWithRole('user');
    $admin = workflowUserWithRole('admin');
    $superadmin = workflowUserWithRole('superadmin');
    $target = now()->addDay()->startOfMinute();
    $ticket = Ticket::create([
        'ticket_no' => 'TCK-DETAIL-001',
        'title' => 'Workflow detail accuracy',
        'description' => 'Detailed workflow runtime information.',
        'status' => 'new',
        'priority' => 'high',
        'due_at' => $target,
        'requester_id' => $user->id,
        'assigned_id' => $user->id,
    ]);
    $instance = $ticket->workflowInstances()->with(['workflow.stages', 'histories'])->sole();

    $this->actingAs($user)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.instances.show', ['locale' => 'id', 'instance' => 'TCK-DETAIL-001']))
        ->assertOk()
        ->assertJsonPath('component', 'Workflows/InstanceShow')
        ->assertJsonPath('props.item.number', 'TCK-DETAIL-001')
        ->assertJsonPath('props.item.title', 'Workflow detail accuracy')
        ->assertJsonPath('props.item.priority', 'high')
        ->assertJsonPath('props.item.sla.label', __('On Time'))
        ->assertJsonPath('props.item.sla.state', 'on_track')
        ->assertJsonPath('props.item.timeline.0.state', 'active')
        ->assertJsonPath('props.item.history.0.event', 'started')
        ->assertJsonPath('props.item.can_update_workflow', false)
        ->assertJsonPath('props.item.can_update_status', true)
        ->assertJsonCount(7, 'props.item.timeline');

    $this->actingAs($unrelated)
        ->get(route('workflows.instances.show', ['locale' => 'id', 'instance' => 'TCK-DETAIL-001']))
        ->assertForbidden();

    $adminTicket = Ticket::create(['ticket_no' => 'TCK-DETAIL-ADMIN', 'title' => 'Admin detail', 'status' => 'new', 'requester_id' => $admin->id]);
    $adminInstance = $adminTicket->workflowInstances()->sole();
    $this->actingAs($admin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.instances.show', ['locale' => 'id', 'instance' => 'TCK-DETAIL-ADMIN']))
        ->assertOk()
        ->assertJsonPath('props.item.can_update_workflow', true);

    $this->actingAs($superadmin)->withHeaders(workflowInertiaHeaders())
        ->get(route('workflows.instances.show', ['locale' => 'id', 'instance' => 'TCK-DETAIL-001']))
        ->assertOk()
        ->assertJsonPath('props.item.can_update_workflow', true);
});
