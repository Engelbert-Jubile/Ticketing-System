<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\GeminiAIController;
use App\Http\Controllers\Main\AccountController;
use App\Http\Controllers\Main\AttachmentController;
/* Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 |  Controllers
 Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ */
use App\Http\Controllers\Main\AttachmentUploadController;
use App\Http\Controllers\Main\DashboardController;
use App\Http\Controllers\Main\ProfileController;
use App\Http\Controllers\Main\ProjectController;
use App\Http\Controllers\Main\ReportController;
use App\Http\Controllers\Main\SettingsController;
use App\Http\Controllers\Main\SLAReportController;
use App\Http\Controllers\Main\TaskController;
use App\Http\Controllers\Main\TicketController;
use App\Http\Controllers\Main\UnitReportsController;
use App\Http\Controllers\Main\UserController;
use App\Http\Controllers\Main\WorkflowController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TicketCollaborationController;
use App\Http\Middleware\EnsureWorkspaceAccess;
use App\Support\UserUnitOptions;
use App\Models\Task;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

$emailVerificationEnabled = (bool) config('features.email_verification', false);

Route::pattern('locale', 'en|id');

Route::get('/branding/current-logo', function () {
    $path = \App\Support\Branding::storedLogo();
    abort_unless($path, 404);
    $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'jpg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', default => 'image/png',
    };

    return \Illuminate\Support\Facades\Storage::disk('public')->response($path, null, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff']);
})->name('branding.logo');

$resolveLocale = function (Request $request): string {
    return \App\Support\UserLocale::resolve($request->user());
};

$publicWelcomeProps = fn (): array => [
    'announcement' => \App\Support\PortalNotices::announcement(public: true),
    'maintenance' => \App\Support\PortalNotices::maintenance(),
];

Route::get('/', function (Request $request) use ($resolveLocale) {
    $locale = $resolveLocale($request);

    return redirect()->route('home', ['locale' => $locale]);
})->name('root.locale.redirect');

Route::group([
    'prefix' => '{locale}',
    'where' => ['locale' => 'en|id'],
], function () use ($emailVerificationEnabled, $publicWelcomeProps) {

/* Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 |  PUBLIC ROUTES
 Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ */

Route::get('/', function (Request $request) use ($publicWelcomeProps) {
    return $request->user()
        ? redirect()->route('portal', ['locale' => $request->route('locale')])
        : view('welcome', $publicWelcomeProps());
})->name('home');

Route::get('/welcome', function (Request $request) {
    return redirect()->route('home', ['locale' => $request->route('locale')] + $request->query());
})->name('welcome');

Route::get('/maintenance', function (Request $request) {
    $maintenance = \App\Support\PortalNotices::maintenance();

    return $maintenance['enabled']
        ? response()->view('errors.maintenance', compact('maintenance'), 503, ['Retry-After' => '60'])
        : redirect()->route($request->user() ? 'portal' : 'home', ['locale' => $request->route('locale')]);
})->name('maintenance.status');

Route::post('/dashboard/settings/impersonate/stop', [SettingsController::class, 'stopImpersonate'])
    ->middleware('auth')->name('settings.impersonate.stop');

Route::get('/403', fn () => abort(403))->name('errors.forbidden');

Route::get('/inertia-health', function () {
    return Inertia::render('Health/Ok', ['msg' => 'Inertia alive']);
})->name('inertia.health');

/* Ã°Å¸â€Â Auth (Login & Register) Ã¢â‚¬â€ hanya untuk guest */
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [\App\Http\Controllers\Auth\PasswordRecoveryController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Auth\PasswordRecoveryController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\Auth\PasswordRecoveryController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\Auth\PasswordRecoveryController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', function () {
        return view('auth.register', [
            'unitGroups' => UserUnitOptions::groups(),
        ]);
    })->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

/* Ã°Å¸â€œÂ§ Email Verification */
if ($emailVerificationEnabled) {
Route::middleware(['auth', 'idle.timeout'])->group(function () {
    Route::get('/email/verify', [VerifyEmailController::class, 'notice'])
        ->name('verification.notice');

    Route::post('/email/verify', [VerifyEmailController::class, 'verify'])
        ->middleware('throttle:15,10,email-verification-code')
        ->name('verification.code');

    Route::get('/email/verification-status', function (Request $request) {
        $user = $request->user();
        $verified = $user && method_exists($user, 'hasVerifiedEmail')
            ? $user->hasVerifiedEmail()
            : false;

        return response()->json(['verified' => $verified]);
    })->name('verification.status');

    Route::post('/email/verification-notification', [VerifyEmailController::class, 'resend'])
        ->middleware('throttle:6,1,email-verification-resend')
        ->name('verification.send');
});

Route::get('/email/verify/{id}/{hash}', [VerifyEmailController::class, 'legacy'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
} else {
    Route::get('/email/verify', function (Request $request) {
        return $request->user()
            ? redirect()->route('portal', ['locale' => $request->route('locale')])
            : redirect()->route('login');
    })->name('verification.notice');
}

/* Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 |  PROTECTED ROUTES  (auth)
 Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ */
Route::middleware($emailVerificationEnabled
    ? ['auth', 'verified', 'idle.timeout', 'access.restrict']
    : ['auth', 'idle.timeout', 'access.restrict']
)->group(function () {

    Route::get('/portal', [DashboardController::class, 'portal'])->name('portal');

    /* Ã°Å¸â€œÅ  Dashboard Home */
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/unit-reports', [UnitReportsController::class, 'index'])->name('dashboard.unit-reports');

    /* Ã°Å¸Â¤â€“ Gemini AI Assistant */
    Route::post('/dashboard/ai/gemini', [GeminiAIController::class, 'respond'])->middleware('throttle:20,1')->name('ai.gemini.chat');

    /* Ã°Å¸â€Â Global Search */
    Route::get('/search', [SearchController::class, 'index'])->name('search');
    Route::get('/my-work', [SearchController::class, 'work'])->name('work.index');
    Route::get('/guides-templates', [\App\Http\Controllers\KnowledgeController::class, 'index'])->name('knowledge.index');
    Route::get('/guides-templates/{entry}', [\App\Http\Controllers\KnowledgeController::class, 'show'])->whereNumber('entry')->name('knowledge.show');
    Route::get('/guides-templates/{entry}/documents/{document}', [\App\Http\Controllers\KnowledgeController::class, 'document'])->whereNumber(['entry', 'document'])->name('knowledge.document');
    Route::post('/dashboard/knowledge', [\App\Http\Controllers\KnowledgeController::class, 'save'])->name('knowledge.save');
    Route::delete('/dashboard/knowledge/{entry}', [\App\Http\Controllers\KnowledgeController::class, 'destroy'])->whereNumber('entry')->name('knowledge.destroy');

    /* Ã°Å¸â€˜Â¤ Profil user */
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    /* Ã°Å¸Å½Â« Tickets */
    $ticketPortal = 'tickets/ticket-portal';

    // Keep bookmarks working after moving the portal.
    $redirectPortalRoute = static function (Request $request, string $name) {
        $target = route($name, $request->route()->parameters());
        $query = $request->server('QUERY_STRING');

        return redirect()->to($target.($query ? '?'.$query : ''));
    };

    foreach (['ticket', 'task', 'project'] as $type) {
        $name = $type.'s.dashboard';
        Route::get('/'.$type.'/dashboard', [DashboardController::class, 'workspace'])
            ->middleware(EnsureWorkspaceAccess::class.':'.$type)->defaults('workspaceDashboard', $type)->name($name);
        Route::get('/dashboard/'.$type, fn (Request $request) => $redirectPortalRoute($request, $name))
            ->middleware(EnsureWorkspaceAccess::class.':'.$type);
        Route::get('/'.$type.'s/'.$type.'-portal/dashboard', fn (Request $request) => $redirectPortalRoute($request, $name))
            ->middleware(EnsureWorkspaceAccess::class.':'.$type);
    }

    foreach ([
        '/dashboard/my-work' => 'work.index',
        '/dashboard/unit-reports' => 'dashboard.unit-reports',
        '/dashboard/knowledge' => 'knowledge.index',
        '/dashboard/account/profile' => 'account.profile',
    ] as $path => $name) {
        Route::get($path, fn (Request $request) => $redirectPortalRoute($request, $name));
    }

    Route::get($ticketPortal.'/new-ticket', fn (Request $request) => $redirectPortalRoute($request, 'tickets.create'))
        ->middleware(EnsureWorkspaceAccess::class.':ticket');

    Route::prefix($ticketPortal.'/workflows')->name('workflows.')->middleware([EnsureWorkspaceAccess::class.':ticket', 'permission:view workflows'])->group(function () {
        Route::get('/', [WorkflowController::class, 'index'])->defaults('workspaceType', 'ticket')->name('index');
        Route::get('/instances/{instance}', [WorkflowController::class, 'showInstance'])->defaults('workspaceType', 'ticket')->name('instances.show');
        Route::patch('/instances/{instance}/status', [WorkflowController::class, 'updateInstanceStatus'])->defaults('workspaceType', 'ticket')->name('instances.status');
    });

    Route::prefix($ticketPortal.'/sla-reports')->middleware(EnsureWorkspaceAccess::class.':ticket')->group(function () {
        Route::get('/', [SLAReportController::class, 'index'])->defaults('workspaceType', 'ticket')->name('dashboard.sla');
        Route::get('/download', [SLAReportController::class, 'download'])->defaults('workspaceType', 'ticket')->name('sla.download');
        Route::get('/{type}/{id}/pdf', [SLAReportController::class, 'downloadDetail'])->where('type', 'ticket')->whereNumber('id')->name('sla.detail.download');
    });

    Route::prefix($ticketPortal)->name('tickets.')->middleware(EnsureWorkspaceAccess::class.':ticket')->group(function () use ($redirectPortalRoute) {
        Route::get('/create-ticket', [TicketController::class, 'create'])->name('create');
        Route::get('/{ticket}/collaboration', [TicketCollaborationController::class, 'index'])->withTrashed()->name('collaboration');
        Route::post('/{ticket}/messages', [TicketCollaborationController::class, 'message'])->middleware('throttle:30,1')->name('messages.store');
        Route::post('/{ticket}/checklist', [TicketCollaborationController::class, 'checklist'])->name('checklist.store');
        Route::post('/{ticket}/feedback', [TicketCollaborationController::class, 'feedback'])->name('feedback.store');
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/in-progress', [TicketController::class, 'onProgress'])->name('on-progress');
        Route::get('/updates', [TicketController::class, 'updates'])->name('updates');
        Route::get('/report', [TicketController::class, 'report'])->name('report');
        Route::get('/report/download', [TicketController::class, 'downloadReport'])->name('report.download');
        Route::get('/report/deleted-tickets', [TicketController::class, 'report'])->name('report.deleted');
        Route::get('/report/deleted-tickets/download', [TicketController::class, 'downloadReport'])->name('report.deleted.download');
        Route::get('/report/deleted-ticket', fn (Request $request) => $redirectPortalRoute($request, 'tickets.report.deleted'));
        Route::get('/report/deleted-ticket/download', fn (Request $request) => $redirectPortalRoute($request, 'tickets.report.deleted.download'));
        Route::get('/report/detail/{ticket:ticket_no}', [TicketController::class, 'reportDetailView'])->withTrashed()->name('report.detail.view');
        Route::get('/{ticket}/report/pdf', [TicketController::class, 'downloadDetail'])->withTrashed()->name('report.detail');

        Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
        Route::get('/{ticket}/edit', [TicketController::class, 'edit'])->withTrashed()->name('edit');
        Route::put('/{ticket}', [TicketController::class, 'update'])->name('update');
        Route::delete('/{ticket}', [TicketController::class, 'destroy'])->name('destroy');
        Route::patch('/{ticket}/status/{status}', [TicketController::class, 'changeStatus'])->name('status.change');

        // Manage attachments standalone (reattach)
        Route::get('/{ticket}/attachments', [TicketController::class, 'manageAttachments'])->name('attachments.manage');
        Route::put('/{ticket}/attachments', [TicketController::class, 'updateAttachments'])->name('attachments.update');
    });

    Route::prefix('dashboard/tickets')->middleware(EnsureWorkspaceAccess::class.':ticket')->group(function () use ($redirectPortalRoute) {
        foreach ([
            '/' => 'tickets.report',
            '/create' => 'tickets.create',
            '/ticket-portal/new-ticket' => 'tickets.create',
            '/on-progress' => 'tickets.on-progress',
            '/report' => 'tickets.report',
            '/report/detail/{ticket}' => 'tickets.report.detail.view',
            '/{ticket}/edit' => 'tickets.edit',
            '/{ticket}/attachments' => 'tickets.attachments.manage',
            '/{ticket}' => 'tickets.show',
        ] as $path => $name) {
            Route::get($path, fn (Request $request) => $redirectPortalRoute($request, $name));
        }

        Route::get('/report/download', [TicketController::class, 'downloadReport']);
        Route::get('/{ticket}/report/pdf', [TicketController::class, 'downloadDetail']);
        Route::get('/{ticket}/collaboration', [TicketCollaborationController::class, 'index']);
        Route::post('/{ticket}/messages', [TicketCollaborationController::class, 'message'])->middleware('throttle:30,1');
        Route::post('/{ticket}/checklist', [TicketCollaborationController::class, 'checklist']);
        Route::post('/{ticket}/feedback', [TicketCollaborationController::class, 'feedback']);
        Route::post('/', [TicketController::class, 'store']);
        Route::put('/{ticket}', [TicketController::class, 'update']);
        Route::delete('/{ticket}', [TicketController::class, 'destroy']);
        Route::put('/{ticket}/attachments', [TicketController::class, 'updateAttachments']);
        Route::patch('/{ticket}/status/{status}', [TicketController::class, 'changeStatus']);
    });

    // Ã°Å¸â€â€ Notifications
    Route::prefix('dashboard/notifications')->name('notifications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [\App\Http\Controllers\NotificationController::class, 'readAll'])->name('read-all');
        Route::post('/{id}/read', [\App\Http\Controllers\NotificationController::class, 'read'])->name('read');
        Route::post('/{id}/mark', [\App\Http\Controllers\NotificationController::class, 'mark'])->name('mark');
        Route::delete('/{id}', [\App\Http\Controllers\NotificationController::class, 'destroy'])->name('destroy');
    });

    /* Ã°Å¸â€œâ€¹ Tasks */
    foreach (['task' => TaskController::class, 'project' => ProjectController::class] as $type => $controller) {
        $module = $type.'s';
        Route::prefix($module.'/'.$type.'-portal')->name($module.'.')->middleware(EnsureWorkspaceAccess::class.':'.$type)->group(function () use ($type, $controller, $redirectPortalRoute, $module) {
            Route::get('/', fn (Request $request) => $redirectPortalRoute($request, $module.'.create'))->name('portal');
            Route::get('/create-'.$type, [$controller, 'create'])->name('create');
            Route::get('/in-progress', [$controller, 'onProgress'])->name('on-progress');
            Route::get('/report', [$controller, 'report'])->name('report');

            Route::prefix('workflows')->name('workflows.')->middleware('permission:view workflows')->group(function () use ($type) {
                Route::get('/', [WorkflowController::class, 'index'])->defaults('workspaceType', $type)->name('index');
                Route::get('/instances/{instance}', [WorkflowController::class, 'showInstance'])->defaults('workspaceType', $type)->name('instances.show');
                Route::patch('/instances/{instance}/status', [WorkflowController::class, 'updateInstanceStatus'])->defaults('workspaceType', $type)->name('instances.status');
            });

            Route::prefix('sla-reports')->name('sla.')->group(function () use ($type) {
                Route::get('/', [SLAReportController::class, 'index'])->defaults('workspaceType', $type)->name('index');
                Route::get('/download', [SLAReportController::class, 'download'])->defaults('workspaceType', $type)->name('download');
                Route::get('/{type}/{id}/pdf', [SLAReportController::class, 'downloadDetail'])->where('type', $type)->whereNumber('id')->name('detail.download');
            });
        });
    }

    Route::prefix('dashboard/tasks')->name('tasks.')->middleware(EnsureWorkspaceAccess::class.':task')->group(function () use ($redirectPortalRoute) {
        Route::get('/', [TaskController::class, 'index'])->name('index');
        Route::get('/create', fn (Request $request) => $redirectPortalRoute($request, 'tasks.create'));
        Route::post('/', [TaskController::class, 'store'])->name('store');
        Route::get('/on-progress', fn (Request $request) => $redirectPortalRoute($request, 'tasks.on-progress'));
        Route::get('/report', fn (Request $request) => $redirectPortalRoute($request, 'tasks.report'));
        Route::get('/report/download', [TaskController::class, 'downloadReport'])->name('report.download');
        Route::get('/{task}/report/pdf', [TaskController::class, 'downloadDetail'])->name('report.detail');

        Route::get('/report/detail/task/{taskSlug}', [TaskController::class, 'showBySlug'])->name('show');
        Route::get('/report/edit/{task:public_slug}', [TaskController::class, 'edit'])->name('edit');
        Route::get('/{task}', [TaskController::class, 'show'])->name('show.legacy');
        Route::get('/{task}/view', [TaskController::class, 'view'])->name('view');
        Route::get('/{task}/edit', function (Task $task) {
            return redirect()->route('tasks.edit', ['task' => $task->public_slug]);
        })->name('edit.legacy');
        Route::put('/{task}', [TaskController::class, 'update'])->name('update');
        Route::patch('/{task}/steps/{step}', [TaskController::class, 'updateStep'])->whereUuid('step')->name('steps.update');
        Route::delete('/{task}', [TaskController::class, 'destroy'])->name('destroy');
    });

    /* Ã°Å¸â€”â€š Projects */
    Route::prefix('dashboard/projects')->name('projects.')->middleware(EnsureWorkspaceAccess::class.':project')->group(function () use ($redirectPortalRoute) {
        Route::get('/', [ProjectController::class, 'index'])->name('index');
        Route::get('/create', fn (Request $request) => $redirectPortalRoute($request, 'projects.create'));
        Route::post('/', [ProjectController::class, 'store'])->name('store');
        Route::get('/on-progress', fn (Request $request) => $redirectPortalRoute($request, 'projects.on-progress'));
        Route::get('/report', fn (Request $request) => $redirectPortalRoute($request, 'projects.report'));
        Route::get('/report/download', [ProjectController::class, 'downloadReport'])->name('report.download');
        Route::get('/{project}/report/pdf', [ProjectController::class, 'downloadDetail'])->name('report.detail');

        Route::get('/report/detail/project/{project:public_slug}', [ProjectController::class, 'show'])->name('show');
        Route::get('/report/edit/{project:public_slug}', [ProjectController::class, 'edit'])->name('edit');
        Route::get('/{project}', [ProjectController::class, 'showLegacy'])->name('show.legacy');
        Route::get('/{project}/edit', function (
            \App\Domains\Project\Models\Project $project
        ) {
            return redirect()->route('projects.edit', ['project' => $project->public_slug]);
        })->name('edit.legacy');
        Route::put('/{project}', [ProjectController::class, 'update'])->name('update');
        Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('destroy');
    });

    /* Ã°Å¸â€œË† Reports */
    Route::prefix('dashboard/reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
    });

    /* Workflow Management */
    Route::prefix('dashboard/workflows')->name('workflows.')->group(function () {
        Route::get('/create', [WorkflowController::class, 'create'])->middleware('permission:create workflows')->name('create');
        Route::post('/', [WorkflowController::class, 'store'])->middleware('permission:create workflows')->name('store');
        Route::prefix('definitions')->group(function () {
            Route::get('/{workflow}', [WorkflowController::class, 'show'])->middleware('permission:view workflows')->name('show');
            Route::get('/{workflow}/edit', [WorkflowController::class, 'edit'])->middleware('permission:update workflows')->name('edit');
            Route::put('/{workflow}', [WorkflowController::class, 'update'])->middleware('permission:update workflows')->name('update');
            Route::post('/{workflow}/stages', [WorkflowController::class, 'storeStage'])->middleware('permission:update workflows')->name('stages.store');
            Route::put('/{workflow}/stages/{stage}', [WorkflowController::class, 'updateStage'])->middleware('permission:update workflows')->name('stages.update');
            Route::delete('/{workflow}/stages/{stage}', [WorkflowController::class, 'destroyStage'])->middleware('permission:update workflows')->name('stages.destroy');
            Route::patch('/{workflow}/stages/reorder', [WorkflowController::class, 'reorderStages'])->middleware('permission:update workflows')->name('stages.reorder');
            Route::patch('/{workflow}/toggle', [WorkflowController::class, 'toggle'])->middleware('permission:toggle workflows')->name('toggle');
            Route::delete('/{workflow}', [WorkflowController::class, 'destroy'])->middleware('permission:delete workflows')->name('destroy');
        });
        Route::get('/{workflow}', [WorkflowController::class, 'legacyWorkflow'])->middleware('permission:view workflows')->name('legacy.show');
    });

    Route::prefix('dashboard/workflows')->middleware('permission:view workflows')->group(function () use ($redirectPortalRoute) {
        Route::get('/', function (Request $request) use ($redirectPortalRoute) {
            $name = match ($request->query('type')) {
                'task' => 'tasks.workflows.index',
                'project' => 'projects.workflows.index',
                default => 'workflows.index',
            };

            return $redirectPortalRoute($request, $name);
        });
        Route::get('/instances/{instance}', fn (Request $request) => $redirectPortalRoute($request, 'workflows.instances.show'));
        Route::patch('/instances/{instance}/status', [WorkflowController::class, 'updateInstanceStatus']);
    });

    Route::prefix('dashboard/sla')->group(function () use ($redirectPortalRoute) {
        Route::get('/', function (Request $request) use ($redirectPortalRoute) {
            $name = match ($request->query('type')) {
                'task' => 'tasks.sla.index',
                'project' => 'projects.sla.index',
                default => 'dashboard.sla',
            };

            return $redirectPortalRoute($request, $name);
        });
        Route::get('/download', [SLAReportController::class, 'download']);
        Route::get('/{type}/{id}/pdf', [SLAReportController::class, 'downloadDetail']);
    });

    /* Ã¢Å¡â„¢Ã¯Â¸Â Settings */
    Route::prefix('dashboard/settings')
        ->middleware('superadmin')
        ->group(function () {
            Route::get('/', [SettingsController::class, 'index'])->name('settings');
            Route::post('/general', [SettingsController::class, 'updateGeneral'])->name('settings.general.update');
            Route::post('/portal-access', [SettingsController::class, 'updatePortalAccess'])->name('settings.portal-access.update');
            Route::post('/security', [SettingsController::class, 'updateSecurity'])->name('settings.security.update');
            Route::post('/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
            Route::post('/notifications/test-email', [SettingsController::class, 'testEmail'])->middleware('throttle:5,1')->name('settings.notifications.test');
            Route::post('/defaults', [SettingsController::class, 'updateDefaults'])->name('settings.defaults.update');
            Route::post('/roles', [SettingsController::class, 'updateRoles'])->name('settings.roles.update');
            Route::get('/rbac', [SettingsController::class, 'rbac'])->name('settings.rbac');
            Route::put('/rbac/roles/{role}', [SettingsController::class, 'updateRole'])->name('settings.rbac.roles.update');
            Route::get('/audit', [\App\Http\Controllers\Main\PortalAuditController::class, 'index'])->name('settings.audit');
            Route::get('/audit/export/{format}/{log?}', [\App\Http\Controllers\Main\PortalAuditController::class, 'export'])
                ->whereIn('format', ['pdf', 'xlsx'])->whereNumber('log')->name('settings.audit.export');
            Route::get('/audit/{log}', [\App\Http\Controllers\Main\PortalAuditController::class, 'show'])->whereNumber('log')->name('settings.audit.show');
            Route::get('/health', [SettingsController::class, 'health'])->name('settings.health');
            Route::post('/system/clear-caches', [SettingsController::class, 'clearCaches'])->name('settings.system.clear-caches');
            Route::post('/system/clear-cache', [SettingsController::class, 'clearCaches'])->name('settings.system.clear-cache');
            Route::post('/system/rebuild-indexes', [SettingsController::class, 'rebuildIndexes'])->name('settings.system.rebuild-indexes');
            Route::post('/system/rebuild-index', [SettingsController::class, 'rebuildIndexes'])->name('settings.system.rebuild-index');
            Route::get('/export', [SettingsController::class, 'export'])->name('settings.export');
            Route::post('/impersonate', [SettingsController::class, 'impersonate'])->name('settings.impersonate');
            Route::get('/impersonate/users', [SettingsController::class, 'impersonationUsers'])->name('settings.impersonate.users');
            Route::post('/impersonate/{user}', [SettingsController::class, 'impersonate'])->name('settings.impersonate.user');
        });
    /* Ã°Å¸â€˜Â¥ Users (ADMIN) */
    Route::prefix('users')->name('users.')->middleware('can:viewAny,App\Models\User')->group(function () {
        Route::get('/report', [UserController::class, 'report'])->name('report');
        Route::get('/create', [UserController::class, 'create'])->name('create');
    });

    Route::prefix('dashboard/users')
        ->name('users.')
        ->middleware('can:viewAny,App\Models\User')
        ->group(function () use ($redirectPortalRoute) {
            Route::get('/', [UserController::class, 'report'])->name('index');
            Route::get('/report', fn (Request $request) => $redirectPortalRoute($request, 'users.report'));
            Route::get('/create', fn (Request $request) => $redirectPortalRoute($request, 'users.create'));
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::get('/{user}', [UserController::class, 'show'])->name('show');
            Route::get('/{user}/photo', [AccountController::class, 'userPhoto'])->name('photo');
            Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
            Route::put('/{user}', [UserController::class, 'update'])->name('update');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
        });

    /* Ã¢Å¡â„¢Ã¯Â¸Â Account */
    Route::get('/account/profile', [AccountController::class, 'profile'])->name('account.profile');
    Route::prefix('dashboard/account')->name('account.')->group(function () {
        Route::get('/photo', [AccountController::class, 'photo'])->name('photo');
        Route::put('/profile', [AccountController::class, 'updateProfile'])->name('update-profile');
        Route::patch('/header-color', [AccountController::class, 'updateHeaderColor'])->name('header-color.update');
        Route::patch('/theme-preferences', [AccountController::class, 'updateTheme'])->name('theme.update');
            Route::patch('/locale', [AccountController::class, 'updateLocale'])->name('locale.update');
        Route::get('/change-password', [AccountController::class, 'changePassword'])->name('change-password');
        Route::put('/change-password', [AccountController::class, 'updatePassword'])->name('password.update');
    });

    /* Ã°Å¸Å¡Âª Logout (POST utama + GET fallback) */
    Route::post('/logout', [AuthController::class, 'logout'])
        ->withoutMiddleware(['verified'])
        ->name('logout');

    Route::get('/logout', fn () => redirect()->route('dashboard', ['locale' => request()->route('locale')]))
        ->withoutMiddleware(['verified'])
        ->name('logout.get');
});

/* Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 |  ATTACHMENTS (FilePond) Ã¢â‚¬â€ auth saja (tanpa verified)
 |  Agar request dari FilePond tidak gagal karena email belum verified.
 Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬ */
Route::middleware(['auth'])
    ->prefix('dashboard/attachments')
    ->name('attachments.')
    ->group(function () {

        // FilePond endpoints
        Route::post('/', [AttachmentUploadController::class, 'process'])->name('process'); // POST /dashboard/attachments
        Route::delete('/revert', [AttachmentUploadController::class, 'revert'])->name('revert');   // DELETE /dashboard/attachments/revert
        Route::get('/tmp/{id}', [AttachmentUploadController::class, 'load'])->name('load');       // GET /dashboard/attachments/tmp/{id}

        // Existing attachments actions
        Route::get('/{attachment}/view', [AttachmentController::class, 'view'])->name('view');
        Route::get('/{attachment}/download', [AttachmentController::class, 'download'])->name('download');
        Route::delete('/{attachment}', [AttachmentController::class, 'destroy'])->name('destroy');
    });

}); // end locale-prefixed group

Route::get('ticket-description-images/{ticket:uuid}/{image}', [TicketController::class, 'descriptionImage'])
    ->withTrashed()
    ->middleware(EnsureWorkspaceAccess::class.':ticket')
    ->middleware($emailVerificationEnabled
        ? ['auth', 'verified', 'idle.timeout', 'access.restrict']
        : ['auth', 'idle.timeout', 'access.restrict'])
    ->whereUuid('ticket')
    ->where('image', \App\Services\WorkItemDescriptionImages::FILE_PATTERN)->name('tickets.description-image');

Route::get('work-item-description-images/{type}/{id}/{image}', [AttachmentController::class, 'descriptionImage'])
    ->middleware($emailVerificationEnabled
        ? ['auth', 'verified', 'idle.timeout', 'access.restrict']
        : ['auth', 'idle.timeout', 'access.restrict'])
    ->middleware(EnsureWorkspaceAccess::class)
    ->whereIn('type', ['task', 'project'])
    ->whereNumber('id')
    ->where('image', \App\Services\WorkItemDescriptionImages::FILE_PATTERN)->name('work-items.description-image');

// Redirect legacy URL tanpa prefix locale ke URL berlocale
Route::get('{path}', function (Request $request, string $path) use ($resolveLocale) {
    $locale = $resolveLocale($request);
    $cleanPath = ltrim($path, '/');
    $target = $cleanPath ? "/{$locale}/{$cleanPath}" : "/{$locale}";

    return redirect($target);
})->where(
    'path',
    '^(?!(en|id)(/|$))(?!(livewire|storage|_debugbar|vendor)(/|$)).*$'
);
