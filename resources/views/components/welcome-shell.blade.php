@props(['welcomeUrl' => null])

<header class="welcome-header">
    @if ($welcomeUrl)
        <a class="welcome-brand" href="{{ $welcomeUrl }}" data-welcome-panel-link>
            <x-brand-logo :tagline="false" />
        </a>
    @else
        <div class="welcome-brand">
            <x-brand-logo :tagline="false" />
        </div>
    @endif
    <p>{{ config('app.tagline') }}</p>
</header>

<main class="welcome-main" aria-labelledby="welcome-title">
    {{ $slot }}
</main>

<footer class="welcome-footer">
    <p>
        &copy; 2026
        <a href="https://kftd.co.id/" target="_blank" rel="noopener">Kimia Farma Trading &amp; Distribution</a>.
        {{ __('All rights reserved.') }}
    </p>
    <p>Made by IT KFTD</p>
</footer>
