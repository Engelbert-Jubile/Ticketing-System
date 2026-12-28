<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-bootstrap')
    @include('partials.sidebar-session')
    @if (request()->routeIs('portal'))
      <style nonce="{{ $cspNonce ?? request()->attributes->get('csp_nonce') }}">
        @verbatim
        @media (prefers-reduced-motion: no-preference) {
          @view-transition {
            navigation: auto;
          }
        }
        @endverbatim
      </style>
    @endif
    <title inertia>{{ \App\Support\Branding::name().' - '.\App\Support\Branding::TAGLINE }}</title>
    <meta name="application-name" content="TICKME!">
    <meta name="apple-mobile-web-app-title" content="TICKME!">
    @include('partials.browser-icons')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @routes(nonce: $cspNonce ?? request()->attributes->get('csp_nonce'))
    @vite(['resources/js/app.js'])
    @livewireStyles(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
    @stack('styles')
    @inertiaHead
  </head>
  <body class="font-sans antialiased min-h-screen bg-slate-100 dark:bg-slate-900 text-slate-900 dark:text-slate-100">
    @inertia

    @stack('modals')
    @stack('scripts')
    @livewireScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
  </body>
</html>
