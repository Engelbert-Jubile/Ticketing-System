<?php

namespace App\Support;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\IpUtils;

class SecurityPolicy
{
    public static function dummyAccountsEnabled(): bool
    {
        if (! config('features.email_verification', true)) {
            return false;
        }

        if (app()->environment('local', 'testing', 'dev', 'aws-dev', 'development', 'staging')) {
            return true;
        }

        // AWS-dev runs in production mode. Use the configured URL, never the request Host.
        return app()->environment('production')
            && config('features.aws_dev_dummy_accounts') === true
            && strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)) === 'tickora-dev.kftd.co.id';
    }

    public static function requiresEmailVerification(User $user): bool
    {
        return config('features.email_verification', true)
            && ! $user->hasVerifiedEmail()
            && ! $user->hasRole('superadmin')
            && app(SettingsService::class)->get('security', 'email_otp_enabled', true) !== false;
    }

    public static function registrationRules(): array
    {
        return [
            'username' => ['required', 'string', 'max:10', 'unique:users,username'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', self::emailDomainRule(), 'unique:users,email'],
            'password' => ['required', 'confirmed', self::passwordRule()],
            'unit' => ['required', 'string', 'max:120', Rule::in(UserUnitOptions::assignableValues())],
        ];
    }

    public static function passwordRule(?SettingsService $settings = null): Password
    {
        $settings = $settings ?? app(SettingsService::class);
        $min = (int) $settings->get('security', 'password_min_length', 8);
        $min = $min > 0 ? $min : 8;

        $rule = Password::min($min);

        if ($settings->get('security', 'password_require_uppercase', false)) {
            $rule = $rule->mixedCase();
        }

        if ($settings->get('security', 'password_require_number', true)) {
            $rule = $rule->numbers();
        }

        if ($settings->get('security', 'password_require_symbol', false)) {
            $rule = $rule->symbols();
        }

        return $rule;
    }

    public static function allowedEmailDomains(?SettingsService $settings = null): array
    {
        $settings = $settings ?? app(SettingsService::class);
        $domains = $settings->get('security', 'allowed_email_domains', []);
        $domains = is_array($domains) ? $domains : [];

        $normalized = [];
        foreach ($domains as $domain) {
            if (! is_string($domain)) {
                continue;
            }
            $value = strtolower(trim($domain));
            $value = ltrim($value, '@');
            if ($value !== '') {
                $normalized[$value] = $value;
            }
        }

        if (empty($normalized)) {
            $normalized['kftd.co.id'] = 'kftd.co.id';
        }

        return array_values($normalized);
    }

    public static function emailDomainRule(?SettingsService $settings = null): callable
    {
        $domains = self::allowedEmailDomains($settings);

        return function (string $attribute, $value, $fail) use ($domains) {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $email = strtolower(trim($value));
            $parts = explode('@', $email);
            $domain = count($parts) > 1 ? end($parts) : '';

            if ($domain === '' || ! in_array($domain, $domains, true)) {
                $fail(__('Email harus menggunakan domain yang diizinkan.'));
            }
        };
    }

    public static function ipRestrictionsEnabled(?SettingsService $settings = null): bool
    {
        $settings = $settings ?? app(SettingsService::class);

        return (bool) config('features.ip_restrictions', false)
            && (bool) $settings->get('security', 'enforce_ip_restrictions', false);
    }

    public static function normalizedIpList($items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }
            $value = trim($item);
            if ($value !== '') {
                $normalized[$value] = $value;
            }
        }

        return array_values($normalized);
    }

    public static function ipAllowed(string $ip, ?SettingsService $settings = null): bool
    {
        $settings = $settings ?? app(SettingsService::class);

        $allowlist = self::normalizedIpList($settings->get('security', 'ip_allowlist', []));
        $blocklist = self::normalizedIpList($settings->get('security', 'ip_blocklist', []));

        return self::ipMatchesPolicy($ip, $allowlist, $blocklist);
    }

    public static function ipMatchesPolicy(string $ip, array $allowlist, array $blocklist): bool
    {
        return ! IpUtils::checkIp($ip, $blocklist) && ($allowlist === [] || IpUtils::checkIp($ip, $allowlist));
    }

    public static function validNetwork(string $value): bool
    {
        [$ip, $prefix] = array_pad(explode('/', trim($value), 2), 2, null);
        $packed = @inet_pton($ip);

        return $packed !== false && ($prefix === null || (ctype_digit($prefix) && (int) $prefix <= strlen($packed) * 8));
    }
}
