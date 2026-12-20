@php
    $locale = $portalError['locale'] ?? app()->getLocale();
    $status = $portalError['status'] ?? (($exception ?? null) instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $exception->getStatusCode() : 500);
    $title = $portalError['title'] ?? __('The server could not complete your request');
    $message = $portalError['message'] ?? __('Wait a moment and open the page again. If you were saving something, check whether it was saved before submitting again.');
    $requestId = $portalError['requestId'] ?? request()->attributes->get('portal_audit_id');
    $retryUrl = $portalError['retryUrl'] ?? (request()->isMethodSafe() ? request()->fullUrl() : null);
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} · {{ $title }}</title>
    <style>
        body { background: #eef2ff; color: #172040; font: 1rem/1.55 system-ui, sans-serif; margin: 0; padding: 10vh 1rem 2rem; }
        main { background: #fff; border: 1px solid #dce3fa; border-radius: 1.25rem; margin: auto; max-width: 38rem; padding: clamp(1rem, 5vw, 2.5rem); }
        h1 { line-height: 1.2; margin: .5rem 0; }
        a { display: inline-block; margin: .5rem 1rem .5rem 0; color: #3730a3; font-weight: 600; }
        code { overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <main>
        <strong>HTTP {{ $status }}</strong>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ $portalError['actionUrl'] ?? url('/') }}">{{ $portalError['actionLabel'] ?? __('Back to home') }}</a>
        @if($retryUrl)
            <a href="{{ $retryUrl }}">{{ $portalError['retryLabel'] ?? __('Reload page') }}</a>
        @endif
        @if($requestId)
            <p>{{ $portalError['requestIdLabel'] ?? __('If the problem continues, share this request ID with support.') }} <code>{{ $requestId }}</code></p>
        @endif
    </main>
</body>
</html>
