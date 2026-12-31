<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\SecurityPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Throwable;

class EmailVerificationCodes
{
    public const EXPIRES_IN_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function send(User $user): bool
    {
        $key = $this->key($user);
        $issued = Cache::lock($key.':lock', 15)->block(5, function () use ($key, $user) {
            $recipient = $user->fresh();
            $now = now()->timestamp;
            $previous = Cache::get($key);

            if (! $recipient || ! SecurityPolicy::requiresEmailVerification($recipient)
                || ($previous['sent_at'] ?? 0) > $now - 60
                || RateLimiter::tooManyAttempts($key.':send', 5)) {
                return null;
            }

            do {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $digest = $this->digest($recipient, $code);
            } while ($digest === ($previous['digest'] ?? null));

            $ttl = self::EXPIRES_IN_MINUTES * 60;

            Cache::put($key, [
                'digest' => $digest,
                'sent_at' => $now,
                'expires_at' => $now + $ttl,
                'attempts' => 0,
            ], $ttl);
            RateLimiter::hit($key.':send', 3600);

            return [$recipient, $code, $digest];
        });

        if ($issued === null) {
            return false;
        }

        [$recipient, $code, $digest] = $issued;
        try {
            $recipient->notify(new VerifyEmailNotification($code, self::EXPIRES_IN_MINUTES));
        } catch (Throwable $exception) {
            Cache::lock($key.':lock', 15)->block(5, function () use ($key, $digest) {
                if ((Cache::get($key)['digest'] ?? null) === $digest) {
                    Cache::forget($key);
                }
            });

            throw $exception;
        }

        return true;
    }

    public function verify(User $user, string $code): bool
    {
        $key = $this->key($user);
        $verified = Cache::lock($key.':lock', 15)->block(5, function () use ($key, $user, $code) {
            $challenge = Cache::get($key);
            $remaining = ($challenge['expires_at'] ?? 0) - now()->timestamp;

            if ($remaining <= 0 || $challenge['attempts'] >= self::MAX_ATTEMPTS) {
                return null;
            }

            $verified = DB::transaction(function () use ($user, $code, $challenge) {
                $recipient = User::query()->lockForUpdate()->findOrFail($user->getKey());
                if (! SecurityPolicy::requiresEmailVerification($recipient) || ! hash_equals($challenge['digest'], $this->digest($recipient, $code))) {
                    return null;
                }

                if (! $recipient->markEmailAsVerified()) {
                    throw new RuntimeException('Unable to mark the email address as verified.');
                }

                return $recipient;
            });

            if ($verified) {
                Cache::forget($key);
            } else {
                $challenge['attempts']++;
                Cache::put($key, $challenge, $remaining);
            }

            return $verified;
        });

        if (! $verified) {
            return false;
        }

        event(new Verified($verified));

        return true;
    }

    private function key(User $user): string
    {
        return 'email-verification:'.$user->getKey();
    }

    private function digest(User $user, string $code): string
    {
        $message = $this->key($user).':'.$user->getEmailForVerification().':'.$code;

        return hash_hmac('sha256', $message, config('app.key'));
    }
}
