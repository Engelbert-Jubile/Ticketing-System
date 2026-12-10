<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (! $request->isSecure() || ! config('security.hsts.enabled')) {
            return $response;
        }

        $maxAge = (int) config('security.hsts.max_age', 31536000);
        $header = "max-age={$maxAge}";

        if (config('security.hsts.include_subdomains')) {
            $header .= '; includeSubDomains';
        }

        if (config('security.hsts.preload')) {
            $header .= '; preload';
        }

        $response->headers->set('Strict-Transport-Security', $header);

        return $response;
    }
}
