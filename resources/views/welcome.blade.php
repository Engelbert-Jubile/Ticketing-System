<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    @include('partials.public-theme-bootstrap')
    <meta charset="UTF-8">
    <title>{{ config('app.browser_title') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.browser-icons')
    <link rel="stylesheet" href="{{ asset('fonts/remixicon/remixicon.css') }}">

    @vite(['resources/css/app.css', 'resources/css/public.css'])
    @livewireStyles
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
    <header class="welcome-header">
        <div class="welcome-brand">
            <x-brand-logo :tagline="false" />
        </div>
        <p>{{ config('app.tagline') }}</p>
    </header>

    <main class="welcome-main" aria-labelledby="welcome-title">
        @if($maintenanceEnabled)
            <aside class="welcome-notice welcome-notice--maintenance" aria-label="{{ __('Maintenance Mode') }}">
                <i class="ri-lock-2-line" aria-hidden="true"></i>
                <div>
                    <p class="font-semibold">{{ __('Maintenance Mode') }}</p>
                    <p>{{ $maintenanceMessage }}</p>
                </div>
            </aside>
        @endif

        @if($announcementEnabled)
            <aside class="welcome-notice" aria-label="{{ __('Announcement') }}">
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

        <div class="welcome-panel">
            <div class="welcome-sign-in">
                <div>
                    <h1 id="welcome-title">{{ __('Sign in to your account') }}</h1>
                    <p class="welcome-intro">{{ __('Access Ticket, Task, Project.') }}</p>
                </div>

                <div class="welcome-actions">
                    <a class="welcome-action welcome-action--primary" href="{{ route('login', ['locale' => $locale]) }}">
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
                        <a class="welcome-action" href="{{ route('register', ['locale' => $locale]) }}">
                            <span>{{ __('Register') }}</span>
                            <i class="ri-user-add-line" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </div>

            <ul class="welcome-modules" role="list">
                <li class="welcome-module">
                    <i class="ri-ticket-2-line" aria-hidden="true"></i>
                    <div>
                        <span>{{ __('Ticket') }}</span>
                        <p>{{ __('Track requests and follow-ups.') }}</p>
                    </div>
                </li>
                <li class="welcome-module">
                    <i class="ri-task-line" aria-hidden="true"></i>
                    <div>
                        <span>{{ __('Task') }}</span>
                        <p>{{ __('Assign work and track deadlines.') }}</p>
                    </div>
                </li>
                <li class="welcome-module">
                    <i class="ri-folder-3-line" aria-hidden="true"></i>
                    <div>
                        <span>{{ __('Project') }}</span>
                        <p>{{ __('Plan projects and monitor progress.') }}</p>
                    </div>
                </li>
            </ul>
        </div>
    </main>

    <footer class="welcome-footer">
        <p>
            &copy; 2026
            <a href="https://kftd.co.id/" target="_blank" rel="noopener">Kimia Farma Trading &amp; Distribution</a>.
            {{ __('All rights reserved.') }}
        </p>
        <p>Made by IT KFTD</p>
    </footer>

    @livewireScripts
</body>

</html>
