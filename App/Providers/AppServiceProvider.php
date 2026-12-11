<?php

namespace App\Providers;

use App\Domains\Project\Interfaces\ProjectRepositoryInterface;
use App\Domains\Project\Models\Status;
use App\Domains\Project\Repositories\ProjectRepository;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\RegisterUser;
use App\Support\SessionExpiry;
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

        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->guard === 'web') {
                SessionExpiry::remember();
                if (request()->hasSession()) {
                    request()->session()->put('last_activity', time());
                }
                app(\App\Services\UsageMetrics::class)->recordLogin((int) $event->user->getAuthIdentifier());
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($event) {
            if ($event->guard === 'web') {
                SessionExpiry::forget();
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
