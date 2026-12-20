<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    @include('partials.public-theme-bootstrap')
    <meta charset="UTF-8">
    <title>{{ \App\Support\Branding::name().' - '.\App\Support\Branding::TAGLINE }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.browser-icons')
    <link rel="stylesheet" href="{{ asset('fonts/remixicon/remixicon.css') }}">

    @livewireStyles(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
</head>

@php
    $locale = app()->getLocale();
    $maintenanceEnabled = (bool) ($maintenance['enabled'] ?? false);
    $maintenanceMessage = $maintenance['message'] ?? __('The system is temporarily unavailable while we perform maintenance.');
    $announcementEnabled = (bool) ($announcement['enabled'] ?? false);
    $announcementTitle = $announcement['title'] ?? __('Announcement');
    $announcementBody = $announcement['body'] ?? ($announcement['message'] ?? null);
    $announcementStart = $announcement['start_at'] ?? ($announcement['starts_at'] ?? null);
    $announcementEnd = $announcement['end_at'] ?? ($announcement['ends_at'] ?? null);
@endphp

<body class="welcome-page antialiased">
    <x-welcome-shell>
        @if($maintenanceEnabled)
            <aside class="welcome-notice welcome-notice--maintenance" aria-label="{{ __('Maintenance Mode') }}">
                <i class="ri-lock-2-line" aria-hidden="true"></i>
                <div>
                    <p class="font-semibold">{{ __('Maintenance Mode') }}</p>
                    <p>{{ $maintenanceMessage }}</p>
                    <a class="underline" href="{{ route('maintenance.status', ['locale' => $locale]) }}">{{ __('View maintenance status') }}</a>
                </div>
            </aside>
        @endif

        @if($announcementEnabled)
            <aside class="welcome-notice welcome-notice--announcement" data-level="{{ $announcement['level'] ?? 'info' }}"
                role="{{ ($announcement['level'] ?? 'info') === 'critical' ? 'alert' : 'status' }}" aria-label="{{ __('Announcement') }}">
                <i class="ri-megaphone-line" aria-hidden="true"></i>
                <div>
                    <p class="font-semibold">{{ $announcementTitle }}</p>
                    @if($announcementBody)
                        <p>{{ $announcementBody }}</p>
                    @endif
                    @if($announcementStart || $announcementEnd)
                        <p class="welcome-notice__time">
                            {{ $announcementStart ?: __('Now') }} &ndash; {{ $announcementEnd ?: __('Open') }}
                        </p>
                    @endif
                </div>
            </aside>
        @endif

        <div class="welcome-panel welcome-panel--flow">
            <div class="welcome-sign-in">
                <div>
                    <h1 id="welcome-title">{{ __('Sign in to your account') }}</h1>
                    <p class="welcome-intro">{{ __('Access Ticket, Task, Project.') }}</p>
                </div>

                <div class="welcome-actions">
                    <a class="welcome-action welcome-action--primary" href="{{ route('login', ['locale' => $locale]) }}" data-welcome-panel-link>
                        <span>{{ __('Login') }}</span>
                        <i class="ri-arrow-right-line" aria-hidden="true"></i>
                    </a>
                    @if($maintenanceEnabled)
                        <button class="welcome-action" type="button" disabled>
                            <span>{{ __('Register (disabled)') }}</span>
                            <i class="ri-lock-2-line" aria-hidden="true"></i>
                        </button>
                        <p class="welcome-maintenance-note">{{ __('Login is unavailable during maintenance.') }}</p>
                    @else
                        <a class="welcome-action" href="{{ route('register', ['locale' => $locale]) }}" data-welcome-panel-link>
                            <span>{{ __('Register') }}</span>
                            <i class="ri-user-add-line" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </div>

            @include('partials.welcome-modules')
        </div>
    </x-welcome-shell>

    @livewireScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
</body>

</html>
