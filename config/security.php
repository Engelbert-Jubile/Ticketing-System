<?php

return [
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),
    'turnstile' => [
        // Keep verification mandatory during migration, without reusing Google credentials.
        'enabled' => env('TURNSTILE_ENABLED', env('RECAPTCHA_ENABLED', false)),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY', env('TURNSTILE_SECRET')),
    ],

    'hsts' => [
        'enabled' => env('HSTS_ENABLED', true),
        'max_age' => env('HSTS_MAX_AGE', 31536000),
        'include_subdomains' => env('HSTS_INCLUDE_SUBDOMAINS', false),
        'preload' => env('HSTS_PRELOAD', false),
    ],
    'csp' => [
        'strict_style_report_only' => env('CSP_STRICT_STYLE_REPORT_ONLY', false),
    ],
];
