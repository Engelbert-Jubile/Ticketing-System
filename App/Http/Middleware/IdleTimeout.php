<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use App\Support\BackgroundPoll;
use App\Support\SessionExpiry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IdleTimeout
{
    public function handle(Request $request, Closure $next)
    {
        if (! Auth::check() || $request->routeIs('logout')) {
            return $next($request);
        }

        $locale = $this->resolveLocale($request);

        $settings = app(SettingsService::class);
        $idleMinutes = (int) $settings->get(
            'security',
            'session_timeout_minutes',
            (int) config('session.idle_timeout', (int) env('SESSION_IDLE_TIMEOUT', 30))
        );
        $now = time();
        $lastActivity = $request->session()->get('last_activity');
        $started = $request->session()->get('session_started_at');
        $maxMinutes = (int) $settings->get('security', 'session_max_minutes', 0);

        if (($idleMinutes > 0 && $lastActivity !== null && $now - (int) $lastActivity >= $idleMinutes * 60)
            || ($maxMinutes > 0 && $started !== null && $now - (int) $started >= $maxMinutes * 60)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return SessionExpiry::response($request, $locale);
        }
        if ($started === null) {
            $request->session()->put('session_started_at', $now);
        }

        $backgroundPoll = BackgroundPoll::matches($request);
        if ($lastActivity === null || ! $backgroundPoll) {
            $request->session()->put('last_activity', $now);
            SessionExpiry::refresh($request);
        }

        $response = $next($request);
        if ($backgroundPoll && $request->routeIs('tickets.*') && $response->isSuccessful()) {
            $request->session()->reflash();
        }

        return $response;
    }

    private function resolveLocale(Request $request): string
    {
        $supported = config('app.supported_locales', ['en', 'id']);
        $candidates = [
            app()->getLocale(),
            $request->route('locale'),
            $request->query('lang'),
            $request->query('locale'),
            $request->session()->get('app.locale'),
            config('app.locale', 'en'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && in_array($value, $supported, true)) {
                return $value;
            }
        }

        return $supported[0] ?? 'en';
    }
}
