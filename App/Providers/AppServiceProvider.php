<?php

namespace App\Providers;

use App\Domains\Project\Interfaces\ProjectRepositoryInterface;
use App\Domains\Project\Models\Status;
use App\Domains\Project\Repositories\ProjectRepository;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\RegisterUser;
use App\Models\SettingsAuditLog;
use App\Services\PortalAudit;
use App\Support\SessionExpiry;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;         // Komponen Login kita
use Illuminate\Routing\Events\RouteMatched;
use Livewire\Livewire;  // Komponen RegisterUser kita

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Binding interface ke implementasi (repository pattern)
        $this->app->bind(ProjectRepositoryInterface::class, ProjectRepository::class);
    }

    public function boot(): void
    {
        URL::forceHttps(strtolower((string) parse_url(config('app.url'), PHP_URL_SCHEME)) === 'https');

        SettingsAuditLog::creating(fn (SettingsAuditLog $log) => app(PortalAudit::class)->enrich($log));
        foreach (['created', 'updated', 'deleted'] as $eventName) {
            Event::listen('eloquent.'.$eventName.': *', function (string $event, array $payload) use ($eventName) {
                app(PortalAudit::class)->model($eventName, $payload[0]);
            });
        }
        Event::listen(Failed::class, function (Failed $event) {
            app(PortalAudit::class)->record(request(), [
                'action' => 'login.failed', 'group' => 'authentication', 'key' => 'login', 'source' => 'auth',
                'context' => ['identifier' => mb_substr((string) ($event->credentials['email'] ?? $event->credentials['username'] ?? ''), 0, 190)],
            ], $event->user);
        });
        Event::listen(Lockout::class, function (Lockout $event) {
            app(PortalAudit::class)->record($event->request, [
                'action' => 'login.locked', 'group' => 'authentication', 'key' => 'login', 'source' => 'auth',
                'context' => ['identifier' => mb_substr($event->request->string('email')->toString(), 0, 190)],
            ]);
        });

        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->guard === 'web') {
                SessionExpiry::remember();
                if (request()->hasSession()) {
                    request()->session()->put('last_activity', time());
                    if (! request()->session()->has('session_started_at')) {
                        request()->session()->put('session_started_at', time());
                    }
                }
                app(\App\Services\UsageMetrics::class)->recordLogin((int) $event->user->getAuthIdentifier());
                app(PortalAudit::class)->record(request(), [
                    'action' => 'login.succeeded', 'group' => 'authentication', 'key' => 'login', 'source' => 'auth',
                ], $event->user);
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($event) {
            if ($event->guard === 'web') {
                SessionExpiry::forget();
                app(PortalAudit::class)->record(request(), [
                    'action' => 'logout', 'group' => 'authentication', 'key' => 'logout', 'source' => 'auth',
                ], $event->user);
            }
        });
        // Daftarkan alias Livewire untuk RegisterUser (sesuaikan jika namespace berbeda)
        Livewire::component('auth.register-user', RegisterUser::class);

        // Daftarkan alias Livewire untuk Login (ƒ?opages.auth.loginƒ?? di Blade / route)
        Livewire::component('pages.auth.login', Login::class);

        // Status::ensureDefaults();

        // Pastikan parameter locale selalu tersedia saat membangkitkan URL.
        $this->app['router']->matched(function (RouteMatched $event) {
            $locale = $event->route->parameter('locale') ?? app()->getLocale() ?? config('app.locale', 'en');
            // URL::defaults(['locale' => $locale]);
        });
    }

}
