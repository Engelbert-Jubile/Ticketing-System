<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SessionExpiry
{
    public const MESSAGE = 'Sesi Anda telah berakhir. Silakan login ulang.';

    private const COOKIE = 'tickme_recent_session';

    public static function remember(): void
    {
        Cookie::queue(self::COOKIE, (string) time(), config('session.lifetime', 120) + 60 * 24 * 30);
    }

    public static function refresh(Request $request): void
    {
        if ((int) $request->cookie(self::COOKIE) < time() - 86400) {
            self::remember();
        }
    }

    public static function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public static function wasSignedIn(Request $request): bool
    {
        return (int) $request->cookie(self::COOKIE) > 0;
    }

    public static function response(Request $request, string $locale): Response
    {
        self::forget();
        $request->session()->flash('session_expired', true);

        $loginUrl = route('login', ['locale' => $locale]);

        if ($request->header('X-Inertia')) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return Inertia::location($loginUrl);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'code' => 'session_expired',
                'message' => __(self::MESSAGE),
                'login_url' => route('login', ['locale' => $locale], false),
            ], 401);
        }

        return redirect()->guest($loginUrl);
    }
}
