<?php

return [
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),
    'recaptcha' => [
    'enabled' => env('RECAPTCHA_ENABLED', false),
    'site_key' => env('RECAPTCHA_SITE_KEY'),
    'secret' => env('RECAPTCHA_SECRET'),
    'min_score' => env('RECAPTCHA_MIN_SCORE', 0.5),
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
