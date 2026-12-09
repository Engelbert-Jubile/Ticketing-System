<?php

namespace App\Http\Middleware;

use App\Support\SessionExpiry;
use Closure;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;

class VerifyCsrfToken extends Middleware
{
    protected $except = [
        // Tambahkan URL yang tidak perlu diverifikasi CSRF di sini jika ada
    ];

    public function handle($request, Closure $next)
    {
        try {
            return parent::handle($request, $next);
        } catch (TokenMismatchException $exception) {
            if (in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)
                && SessionExpiry::wasSignedIn($request)
                && Auth::guard('web')->guest()) {
                return SessionExpiry::response($request, $request->route('locale') ?? app()->getLocale());
            }

            throw $exception;
        }
    }
}
