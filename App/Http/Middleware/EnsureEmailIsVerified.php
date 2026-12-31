<?php

namespace App\Http\Middleware;

use App\Support\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class EnsureEmailIsVerified
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // Let auth middleware handle guests.
        if (! $user) {
            return $next($request);
        }

        // Re-enabling OTP must also challenge existing dummy sessions.
        if ($user->dummy_import_email === null && ! config('features.enforce_verified_routes', false)) {
            return $next($request);
        }

        if (! SecurityPolicy::requiresEmailVerification($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Your email address is not verified.');
        }

        return Redirect::route('verification.notice', [
            'locale' => $request->route('locale') ?? app()->getLocale() ?? config('app.locale', 'en'),
        ]);
    }
}

