<?php

namespace App\Services\Security;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TurnstileVerifier
{
    private const VERIFY_ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function verify(string $token, ?string $ip, string $action): bool
    {
        $secret = config('security.turnstile.secret_key');
        if (blank($secret) || blank(config('security.turnstile.site_key'))) {
            logger()->error('turnstile_missing_keys');

            return false;
        }

        try {
            $response = Http::asForm()->timeout(8)->post(self::VERIFY_ENDPOINT, [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ]);
        } catch (ConnectionException) {
            logger()->warning('turnstile_connection_failed');

            return false;
        }

        if (! $response->ok() || $response->json('success') !== true || $response->json('action') !== $action) {
            logger()->warning('turnstile_verify_failed', [
                'status' => $response->status(),
                'errors' => $response->json('error-codes'),
                'expected_action' => $action,
                'action' => $response->json('action'),
            ]);

            return false;
        }

        return true;
    }
}
