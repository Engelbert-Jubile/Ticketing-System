<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Main\SettingsController;
use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceImpersonationSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('impersonator_id') || $request->routeIs('settings.impersonate.stop', 'logout', 'branding.logo')) {
            return $next($request);
        }
        $expires = (int) $request->session()->get('impersonation_expires_at');
        $enabled = config('features.impersonation') && app(SettingsService::class)->get('security', 'allow_impersonation', false);
        if (! $enabled || $expires <= now()->timestamp) {
            $request->attributes->set('impersonation_stop_reason', $enabled ? 'expired' : 'policy_disabled');

            return app(SettingsController::class)->stopImpersonate($request);
        }
        if ($request->routeIs('account.password.update', 'account.update-profile', 'profile.update', 'profile.destroy')) {
            abort(403, __('Account credentials and identity cannot be changed during impersonation.'));
        }

        return $next($request);
    }
}
