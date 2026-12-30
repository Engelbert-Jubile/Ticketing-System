<?php

namespace App\Providers;

use App\Domains\Project\Interfaces\ProjectRepositoryInterface;
use App\Domains\Project\Models\Status;
use App\Domains\Project\Repositories\ProjectRepository;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\RegisterUser;
use App\Models\SettingsAuditLog;
use App\Services\PortalAudit;
use App\Support\Branding;
use App\Support\SessionExpiry;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;         // Komponen Login kita
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\DynamicComponent;
use Livewire\Livewire;  // Komponen RegisterUser kita
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Binding interface ke implementasi (repository pattern)
        $this->app->bind(ProjectRepositoryInterface::class, ProjectRepository::class);
        $this->configureBladeCache();
    }

    private function configureBladeCache(): void
    {
        $config = $this->app['config'];
        $defaultPath = $this->app->storagePath('framework/views');
        $configuredPath = $config->get('view.compiled') ?: $defaultPath;
        $cachePath = null;

        foreach (array_unique([$configuredPath, $defaultPath, $this->app->storagePath('framework/cache/compiled-views')]) as $directory) {
            // Another PHP worker may create the directory between the two checks.
            if ((is_dir($directory) || @mkdir($directory, 0775, true) || is_dir($directory)) && is_writable($directory)) {
                $cachePath = $directory;
                break;
            }
        }

        $config->set('view.compiled', $cachePath ?? $this->privateTemporaryViewCache() ?? $configuredPath);

        $this->app->singleton('blade.compiler', function ($app) {
            $config = $app['config'];
            $files = new class extends Filesystem
            {
                public function put($path, $contents, $lock = false)
                {
                    // The deployment user can own stale files even when PHP can write to this directory.
                    if (PHP_OS_FAMILY !== 'Windows' && ! is_link($path) && is_file($path)
                        && ! is_writable($path) && is_writable(dirname($path))) {
                        $this->replace($path, $contents, 0666 & ~umask());

                        return strlen($contents);
                    }

                    return parent::put($path, $contents, $lock);
                }
            };
            $compiler = new BladeCompiler(
                $files,
                $config->get('view.compiled'),
                $config->get('view.relative_hash', false) ? $app->basePath() : '',
                $config->get('view.cache', true),
                $config->get('view.compiled_extension', 'php'),
                $config->get('view.check_cache_timestamps', true),
            );
            $compiler->component('dynamic-component', DynamicComponent::class);

            return $compiler;
        });
    }

    private function privateTemporaryViewCache(): ?string
    {
        if (PHP_OS_FAMILY === 'Windows' || ! function_exists('posix_geteuid')) {
            return null;
        }

        $owner = posix_geteuid();
        $directory = sys_get_temp_dir().'/tickme-blade-'.hash('sha256', $this->app->storagePath().'|'.$owner);
        if ((! is_dir($directory) && ! @mkdir($directory, 0700) && ! is_dir($directory)) || is_link($directory)) {
            return null;
        }

        $permissions = @fileperms($directory);

        return @fileowner($directory) === $owner && $permissions !== false && ($permissions & 0077) === 0 && is_writable($directory)
            ? $directory
            : null;
    }

    public function boot(): void
    {
        URL::forceHttps(strtolower((string) parse_url(config('app.url'), PHP_URL_SCHEME)) === 'https');

        Event::listen(MessageSending::class, static function (MessageSending $event): void {
            $logo = public_path(Branding::LOGO_JPEG);
            if (str_contains((string) $event->message->getHtmlBody(), 'src="cid:'.Branding::EMAIL_LOGO_CID.'"') && is_readable($logo)) {
                $event->message->addPart(
                    (new DataPart(new File($logo), 'tickme-logo.jpg', 'image/jpeg'))
                        ->setContentId(Branding::EMAIL_LOGO_CID)
                        ->asInline()
                );
            }
        });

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
