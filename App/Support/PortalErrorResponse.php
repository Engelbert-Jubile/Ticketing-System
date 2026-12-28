<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class PortalErrorResponse
{
    public static function render(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();
        if ($status < 400 || $status >= 600 || ($status >= 500 && config('app.debug'))
            || $exception instanceof ValidationException || $exception instanceof HttpResponseException) {
            return $response;
        }

        $inertia = $request->header('X-Inertia') === 'true';
        $json = ! $inertia && ($request->expectsJson() || str_contains($response->headers->get('Content-Type', ''), 'json'));
        if ($json && $status < 500) {
            return $response;
        }

        $supported = config('app.supported_locales', ['en', 'id']);
        $pathLocale = $request->route('locale') ?? $request->segment(1);
        $locale = in_array($pathLocale, $supported, true) ? $pathLocale : app()->getLocale();
        [$title, $message, $icon] = self::description($status, $request, $exception);
        $requestId = $request->attributes->get('portal_audit_id');

        if ($json) {
            $error = response()->json(['message' => __($message, [], $locale), 'request_id' => $requestId], $status);
        } else {
            $signIn = $status === 401 || ($status === 403 && $request->routeIs('verification.verify'));
            $retry = $request->isMethodSafe() && ($status >= 500 || in_array($status, [408, 419, 429], true));
            $page = [
                'status' => $status,
                'locale' => $locale,
                'title' => __($title, [], $locale),
                'message' => __($message, [], $locale),
                'icon' => $icon,
                'requestId' => $requestId,
                'requestIdLabel' => __('If the problem continues, share this request ID with support.', [], $locale),
                'actionUrl' => route($signIn ? 'login' : 'home', ['locale' => $locale]),
                'actionLabel' => __($signIn ? 'Sign in' : 'Back to home', [], $locale),
                'retryUrl' => $retry ? $request->fullUrl() : null,
                'retryLabel' => __('Reload page', [], $locale),
            ];

            $error = $inertia
                ? (new InertiaResponse('Errors/Unavailable', $page, version: Inertia::getVersion(), encryptHistory: (bool) config('inertia.history.encrypt', false)))->toResponse($request)->setStatusCode($status)
                : response()->view($status >= 500 ? 'errors.500' : 'errors.layout', ['portalError' => $page], $status);
        }

        foreach (['Allow', 'Retry-After', 'WWW-Authenticate', 'Proxy-Authenticate', 'X-Request-ID'] as $header) {
            if ($response->headers->has($header)) {
                $error->headers->set($header, $response->headers->all($header));
            }
        }
        $error->setVary([...$response->getVary(), 'X-Inertia', 'Accept']);
        $error->headers->set('Cache-Control', 'no-store, private');
        $error->headers->set('X-Content-Type-Options', 'nosniff');

        return $error;
    }

    private static function description(int $status, Request $request, Throwable $exception): array
    {
        $reason = $exception->getMessage();

        return match ($status) {
            400 => ['Invalid request', 'Open the page again and check what you entered before trying again.', 'warning_amber'],
            401 => ['Sign-in required', 'Sign in to your account, then open the page again.', 'lock_outline'],
            402 => ['Payment required', 'Contact your administrator to check which account or subscription can access this page.', 'lock_outline'],
            403 => ['Access denied', match (true) {
                $request->routeIs('verification.verify') => 'This verification link is invalid or has expired. Sign in to request a new verification email.',
                $reason === 'Your email address is not verified.' => 'Verify your email address before opening this page. If the email is missing, sign in and request a new one.',
                $reason === 'Access blocked by IP restriction policy.' => 'Your current network is not allowed to access this page. Use an approved network or contact your administrator.',
                $reason === 'This workspace is locked. Only superadmins can access it.' => $reason,
                default => 'Your account does not have permission to open this page or perform this action. Contact your administrator if you need access.',
            }, 'lock_outline'],
            404 => ['Page not found', 'Check the link or go back to the home page and open the item from the menu.', 'search_off'],
            405 => ['Action not supported', 'Open the page from the menu and use the buttons available on that page.', 'block'],
            408 => ['Request timed out', 'Check your connection and open the page again. If you were saving changes, check whether they were saved before trying again.', 'schedule'],
            409 => ['Request conflicts with the current state', 'Reopen the item to see its latest state before deciding whether to try again.', 'sync_problem'],
            410 => ['Page no longer available', 'Return to the home page or ask the person who shared the link for an updated one.', 'search_off'],
            413 => ['Upload is too large', 'Reduce the file size or upload fewer files, then reopen the form and try again.', 'upload_file'],
            415 => ['File or request format is not supported', 'Check the formats accepted by the form and choose a supported format.', 'upload_file'],
            419 => ['Page expired', 'The form or session has expired. Reopen the form by navigating from the home page, then sign in again if prompted.', 'schedule'],
            422 => ['Some information could not be accepted', 'Reopen the form, check the information you entered, and try again.', 'warning_amber'],
            429 => ['Too many requests', 'Wait a moment before trying again. Repeated attempts can extend the wait.', 'schedule'],
            502 => ['A service returned an invalid response', 'Wait a moment and open the page again. If you were saving something, check whether it was saved before submitting again.', 'cloud_off'],
            504 => ['A service did not respond in time', 'Wait a moment and open the page again. If you were saving something, check whether it was saved before submitting again.', 'cloud_off'],
            503 => ['Service temporarily unavailable', 'Try again in a few minutes. If the service is still unavailable, contact support.', 'cloud_off'],
            default => $status >= 500
                ? ['The server could not complete your request', 'Wait a moment and open the page again. If you were saving something, check whether it was saved before submitting again.', 'cloud_off']
                : ['This request could not be completed', 'Return to the home page and open the item from the menu. Contact support if this happens again.', 'warning_amber'],
        };
    }
}
