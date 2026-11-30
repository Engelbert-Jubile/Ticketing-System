@php
$recaptcha = app(\App\Services\Security\RecaptchaVerifier::class);
$unitGroups = $unitGroups ?? \App\Support\UserUnitOptions::groups();
$nonce = $cspNonce ?? request()->attributes->get('csp_nonce');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
  @include('partials.public-theme-bootstrap')

<style>
  input[type="password"]::-ms-reveal,
  input[type="password"]::-ms-clear { display: none; }

  /* Keep the insertion caret stable in the selected colour mode. */
  #register-form .auth-input-stable,
  .dark #register-form .auth-input-stable,
  #username,
  #first_name,
  #last_name,
  #email_local,
  #password,
  #password_confirmation {
    color: var(--auth-text, #0f172a) !important;
    -webkit-text-fill-color: var(--auth-text, #0f172a) !important;
    caret-color: var(--auth-text, #0f172a) !important;
    text-shadow: none !important;
  }

  /* Let the browser select the matching system text cursor. */
  #register-form input[type="text"],
  #register-form input[type="password"] {
    cursor: text;
  }
    .password-toggle-btn {
      overflow: hidden;
    }

    .password-toggle-icon {
      transform-origin: center;
      transition: opacity .18s ease, transform .2s ease;
    }

    .password-toggle-icon.is-active {
      opacity: 1;
      transform: scale(1) rotate(0deg);
    }

    .password-toggle-icon:not(.is-active) {
      opacity: .75;
      transform: scale(.92) rotate(-8deg);
    }
</style>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ config('app.browser_title') }}</title>
  @include('partials.browser-icons')

  <link rel="preconnect" href="https://fonts.bunny.net">
  <link href="https://fonts.bunny.net/css?family=inter:400,500,600&display=swap" rel="stylesheet" />
  @vite(['resources/css/app.css', 'resources/css/public.css'])
  @livewireStyles
  <style>
    :root {
      --brand-blue: #123b7a;
      --brand-orange: #f5862a;
      --brand-k-stem: 38%;
      --brand-k-epsilon: 1px;
    }

    .brand-accent-k {
      position: relative;
      display: inline-block;
      color: var(--brand-orange);
      -webkit-text-fill-color: currentColor;
      line-height: 1;
    }

    .brand-accent-k::after {
      content: attr(data-letter);
      position: absolute;
      inset: 0;
      color: var(--brand-blue);
      -webkit-text-fill-color: currentColor;
      clip-path: inset(0 calc(100% - (var(--brand-k-stem) + var(--brand-k-epsilon))) 0 0);
      pointer-events: none;
    }

    .unit-select {
      --unit-dropdown-offset: .5rem;
      --unit-dropdown-max-height: min(24rem, calc(100vh - 9rem));
      --unit-list-max-height: min(16.5rem, calc(100vh - 14rem));
      --unit-menu-closed-translate: -6px;
    }

    .unit-select .unit-menu {
      top: calc(100% + var(--unit-dropdown-offset));
      bottom: auto;
      max-height: 0;
      opacity: 0;
      transform: translateY(var(--unit-menu-closed-translate)) scale(.985);
      pointer-events: none;
      overflow: hidden;
      transition: max-height .22s ease, opacity .18s ease, transform .18s ease;
    }

    .unit-select[data-open="true"] .unit-menu {
      max-height: var(--unit-dropdown-max-height);
      opacity: 1;
      transform: translateY(0) scale(1);
      pointer-events: auto;
    }

    .unit-select[data-side="top"] {
      --unit-menu-closed-translate: 6px;
    }

    .unit-select[data-side="top"] .unit-menu {
      top: auto;
      bottom: calc(100% + var(--unit-dropdown-offset));
    }

    .unit-select .unit-menu-panel {
      overflow: hidden;
    }

    .unit-select .unit-menu-head {
      position: sticky;
      top: 0;
      z-index: 2;
      background: rgba(255, 255, 255, .98);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
    }

    .dark .unit-select .unit-menu-head {
      background: rgba(2, 6, 23, .96);
    }

    .unit-select .unit-options {
      max-height: var(--unit-list-max-height);
      overflow-y: auto;
      overscroll-behavior: contain;
      -webkit-overflow-scrolling: touch;
    }

    .unit-select .unit-search-input::-webkit-search-cancel-button {
      -webkit-appearance: none;
    }

    .unit-select .unit-chevron {
      transition: transform .18s ease;
    }

    .unit-select[data-open="true"] .unit-chevron {
      transform: rotate(180deg);
    }

    @media (prefers-reduced-motion: reduce) {
      .unit-select .unit-menu {
        transition: none;
      }

      .unit-select .unit-chevron {
        transition: none;
      }
    }
  </style>
  @if ($recaptcha->isEnabled())
  <script nonce="{{ $nonce }}" src="https://www.google.com/recaptcha/api.js?render={{ $recaptcha->siteKey() }}" async defer></script>
  @endif
</head>

<body class="font-sans antialiased">
  <div class="public-page relative min-h-screen overflow-hidden bg-slate-50 pb-6 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div aria-hidden="true" class="public-ambient pointer-events-none absolute inset-0">
      <div class="absolute -top-24 left-1/2 h-80 w-80 -translate-x-1/2 rounded-full bg-blue-200/70 blur-3xl dark:bg-blue-900/30"></div>
      <div class="absolute -bottom-28 -left-28 h-80 w-80 rounded-full bg-amber-200/70 blur-3xl dark:bg-amber-900/25"></div>
      <div class="absolute top-1/3 -right-28 h-96 w-96 rounded-full bg-indigo-200/60 blur-3xl dark:bg-indigo-900/25"></div>
    </div>

    <div class="relative flex min-h-screen items-center justify-center p-4">
      <div class="w-full max-w-xl">
        <div class="mb-7 flex flex-col items-center text-center">
          <h1 class="w-full max-w-sm">
            <x-brand-logo :single-line="true" />
          </h1>
        </div>

        <div class="public-card auth-gpu-safe-surface rounded-3xl bg-white/85 p-8 shadow-xl shadow-blue-200/40 ring-1 ring-slate-200/70 backdrop-blur dark:bg-slate-900/70 dark:ring-slate-800/70 dark:shadow-none sm:p-10">
          <div class="mb-6 space-y-1 text-center">
            <h2 class="text-2xl font-semibold tracking-tight">{{ __('Create a new account') }}</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Create an account to start managing tickets and team work.') }}</p>
          </div>

          @php
            $currentLocale = app()->getLocale() ?? config('app.locale', 'en');
          @endphp
          <form id="register-form" method="POST" action="{{ route('register.store', ['locale' => $currentLocale]) }}" class="space-y-5">
            @csrf
            @php
            $lockedDomain = '@kftd.co.id';
            $oldEmail = old('email', '');
            $oldEmailLocal = '';
            if (is_string($oldEmail) && $oldEmail !== '') {
            $oldEmailLower = strtolower(trim($oldEmail));
            if (str_ends_with($oldEmailLower, $lockedDomain)) {
            $oldEmailLocal = substr($oldEmailLower, 0, -strlen($lockedDomain));
            } else {
            $atPos = strpos($oldEmailLower, '@');
            $oldEmailLocal = $atPos === false ? $oldEmailLower : substr($oldEmailLower, 0, $atPos);
            }
            }
            @endphp

            <div class="space-y-1">
              <label for="username" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Username') }}</label>
              <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Z" stroke="currentColor" stroke-width="1.5" />
                    <path d="M4 20a8 8 0 0 1 16 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                  </svg>
                </span>
                  <input id="username" type="text" name="username" value="{{ old('username') }}" required autocomplete="username"
                  class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
              </div>
              @error('username') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
              <div class="space-y-1">
                <label for="first_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('First name') }}</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                      <path d="M6.5 19.5h11A2.5 2.5 0 0 0 20 17V7A2.5 2.5 0 0 0 17.5 4.5h-11A2.5 2.5 0 0 0 4 7v10A2.5 2.5 0 0 0 6.5 19.5Z" stroke="currentColor" stroke-width="1.5" />
                      <path d="M8 9h8M8 12h8M8 15h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                  </span>
                  <input id="first_name" type="text" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name"
                    class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
                </div>
                @error('first_name') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
              </div>

              <div class="space-y-1">
                <label for="last_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Last name') }}</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                      <path d="M6.5 19.5h11A2.5 2.5 0 0 0 20 17V7A2.5 2.5 0 0 0 17.5 4.5h-11A2.5 2.5 0 0 0 4 7v10A2.5 2.5 0 0 0 6.5 19.5Z" stroke="currentColor" stroke-width="1.5" />
                      <path d="M8 9h8M8 12h8M8 15h5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                  </span>
                  <input id="last_name" type="text" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name"
                    class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
                </div>
                @error('last_name') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
              </div>
            </div>

            <div class="space-y-1">
              <label for="email_local" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Email') }}</label>
              <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9A2.5 2.5 0 0 1 17.5 19h-11A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.5" />
                    <path d="m5.5 7 6.1 4.07a1 1 0 0 0 1.1 0L18.8 7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                </span>
                <input id="email" type="hidden" name="email" value="{{ ($oldEmailLocal ?? '') ? (($oldEmailLocal ?? '') . ($lockedDomain ?? '@kftd.co.id')) : '' }}" />
                <input id="email_local" type="text" inputmode="email" autocapitalize="none" spellcheck="false" value="{{ $oldEmailLocal ?? '' }}" required autocomplete="username"
                  aria-label="{{ __('Email (without domain)') }}"
                  class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 pr-28 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
                <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-xs font-semibold tracking-wide text-slate-500 dark:text-slate-300">{{ $lockedDomain ?? '@kftd.co.id' }}</span>
              </div>
              @error('email') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="space-y-1">
              <label for="unitButton" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Unit/Plant') }}</label>
              <div class="unit-select relative" id="unitSelect" data-open="false" data-side="bottom">
                <input id="unit" type="hidden" name="unit" value="{{ old('unit') }}" />
                <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M4.5 20V6.5A2.5 2.5 0 0 1 7 4h10a2.5 2.5 0 0 1 2.5 2.5V20" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    <path d="M8 9h.01M12 9h.01M16 9h.01M8 13h.01M12 13h.01M16 13h.01" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
                    <path d="M9 20v-4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v4" stroke="currentColor" stroke-width="1.5" />
                  </svg>
                </span>

                <button id="unitButton" type="button"
                  class="w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 pr-10 text-left text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition hover:bg-white focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none dark:hover:bg-slate-950/55"
                  aria-expanded="false" aria-controls="unitMenu">
                  <span id="unitButtonLabel" class="{{ old('unit') ? '' : 'text-slate-500 dark:text-slate-400' }}">{{ old('unit') ?: __('Select Unit/Plant') }}</span>
                </button>

                <span class="pointer-events-none absolute inset-y-0 right-0 z-10 flex items-center pr-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="unit-chevron h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m7 10 5 5 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                </span>

                <div id="unitMenu" inert
                  class="unit-menu unit-menu-panel absolute left-0 right-0 z-30 rounded-2xl border border-slate-200 bg-white/95 shadow-xl shadow-slate-200/60 ring-1 ring-slate-200/60 backdrop-blur dark:border-slate-800 dark:bg-slate-950/85 dark:shadow-none">
                  <div class="unit-menu-head rounded-t-2xl border-b border-slate-200/80 px-4 py-3 dark:border-slate-800/80">
                    <p id="unitMenuLabel" class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ __('Select Unit/Plant') }}</p>
                    <div role="tablist" aria-labelledby="unitMenuLabel" class="mt-3 grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-900">
                      @foreach(['unit' => __('Unit'), 'plant' => __('Plant')] as $group => $label)
                      <button id="unitTab-{{ $group }}" type="button" role="tab" aria-controls="unitTabPanel"
                        aria-selected="{{ $group === 'unit' ? 'true' : 'false' }}" tabindex="{{ $group === 'unit' ? '0' : '-1' }}"
                        class="rounded-md px-3 py-1.5 text-sm font-medium text-slate-600 hover:text-slate-900 aria-selected:bg-white aria-selected:text-slate-900 aria-selected:shadow-sm dark:text-slate-300 dark:hover:text-slate-100 dark:aria-selected:bg-slate-700 dark:aria-selected:text-white"
                        data-unit-tab="{{ $group }}"
                        data-search-placeholder="{{ $group === 'unit' ? __('Search units...') : __('Search plants...') }}"
                        data-search-label="{{ $group === 'unit' ? __('Search units') : __('Search plants') }}"
                        data-empty-text="{{ $group === 'unit' ? __('No units found') : __('No plants found') }}">
                        {{ $label }}
                      </button>
                      @endforeach
                    </div>
                    <div class="relative mt-2">
                      <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                          <path d="m21 21-4.35-4.35" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                          <circle cx="11" cy="11" r="6" stroke="currentColor" stroke-width="1.5" />
                        </svg>
                      </span>
                      <input
                        id="unitSearch"
                        type="search"
                        autocomplete="off"
                        spellcheck="false"
                        aria-label="{{ __('Search units') }}"
                        aria-controls="unitListbox"
                        placeholder="{{ __('Search units...') }}"
                        class="unit-search-input w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 pl-9 text-sm text-slate-900 shadow-sm outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/60 dark:text-slate-100"
                      />
                    </div>
                  </div>
                  <div id="unitTabPanel" role="tabpanel" aria-labelledby="unitTab-unit">
                    <div id="unitListbox" role="listbox" aria-labelledby="unitTab-unit" aria-required="true" class="unit-options py-1">
                      @foreach($unitGroups as $group => $options)
                        @foreach($options as $unit)
                        <button type="button" tabindex="-1" class="unit-option w-full px-4 py-2.5 text-left text-sm text-slate-700 hover:bg-slate-100 focus:bg-slate-100 focus:outline-none dark:text-slate-200 dark:hover:bg-slate-900/50 dark:focus:bg-slate-900/50 {{ $group === 'unit' ? '' : 'hidden' }}"
                          data-unit-option="{{ $group }}" data-value="{{ $unit }}" role="option" aria-selected="{{ old('unit') === $unit ? 'true' : 'false' }}">
                          {{ $unit }}
                        </button>
                        @endforeach
                      @endforeach
                    </div>
                    <div id="unitEmptyState" role="status" class="hidden px-4 py-4 text-sm text-slate-500 dark:text-slate-400">
                      {{ __('No units found') }}
                    </div>
                  </div>
                </div>
              </div>
              <p id="unitClientError" class="hidden text-sm text-red-600"></p>
              @error('unit') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
              <div class="space-y-1">
                <label for="password" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Password') }}</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                      <path d="M7 10V8.2a5 5 0 0 1 10 0V10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                      <path d="M6.5 10h11A2.5 2.5 0 0 1 20 12.5v5A2.5 2.5 0 0 1 17.5 20h-11A2.5 2.5 0 0 1 4 17.5v-5A2.5 2.5 0 0 1 6.5 10Z" stroke="currentColor" stroke-width="1.5" />
                    </svg>
                  </span>
                  <input id="password" type="password" name="password" required autocomplete="new-password"
                    class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 pr-12 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
                  <button type="button"
                    class="absolute inset-y-0 right-0 inline-flex items-center px-3 text-zinc-600 transition hover:text-zinc-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/40 dark:text-zinc-300 dark:hover:text-white"
                    data-password-toggle="password"
                    aria-label="{{ __('Show password') }}" aria-pressed="false" title="{{ __('Show password') }}">
                    <svg data-eye="closed" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 9c-.633.873-1 1.918-1 3 0 2.761 2.239 5 5 5 1.082 0 2.127-.367 3-1"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M5.5 6.5C3.372 8.183 2 10 2 12c0 0 4 7 10 7 1.422 0 2.765-.3 4-.82"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M18.5 17.5C20.628 15.817 22 14 22 12c0 0-4-7-10-7-1.422 0-2.765.3-4 .82"></path>
                    </svg>
                    <svg data-eye="open" class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"></path>
                      <circle cx="12" cy="12" r="3.25" stroke-linecap="round" stroke-linejoin="round"></circle>
                    </svg>
                  </button>
                </div>
                @error('password') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
              </div>

              <div class="space-y-1">
                <label for="password_confirmation" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Confirm password') }}</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                      <path d="M7 10V8.2a5 5 0 0 1 10 0V10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                      <path d="M6.5 10h11A2.5 2.5 0 0 1 20 12.5v5A2.5 2.5 0 0 1 17.5 20h-11A2.5 2.5 0 0 1 4 17.5v-5A2.5 2.5 0 0 1 6.5 10Z" stroke="currentColor" stroke-width="1.5" />
                    </svg>
                  </span>
                  <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                    class="auth-input-stable w-full rounded-xl border border-slate-200 bg-white/80 px-3 py-3 pl-10 pr-12 text-sm text-slate-900 shadow-sm shadow-slate-200/40 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-100 dark:shadow-none" />
                  <button type="button"
                    class="absolute inset-y-0 right-0 inline-flex items-center px-3 text-zinc-600 transition hover:text-zinc-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/40 dark:text-zinc-300 dark:hover:text-white"
                    data-password-toggle="password_confirmation"
                    aria-label="{{ __('Show password') }}" aria-pressed="false" title="{{ __('Show password') }}">
                    <svg data-eye="closed" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 9c-.633.873-1 1.918-1 3 0 2.761 2.239 5 5 5 1.082 0 2.127-.367 3-1"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M5.5 6.5C3.372 8.183 2 10 2 12c0 0 4 7 10 7 1.422 0 2.765-.3 4-.82"></path>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M18.5 17.5C20.628 15.817 22 14 22 12c0 0-4-7-10-7-1.422 0-2.765.3-4 .82"></path>
                    </svg>
                    <svg data-eye="open" class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"></path>
                      <circle cx="12" cy="12" r="3.25" stroke-linecap="round" stroke-linejoin="round"></circle>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            @if ($recaptcha->isEnabled())
            <div class="space-y-2">
              <div class="flex justify-center">
              </div>
              @error('g-recaptcha-response') <p class="text-center text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            @endif

            <button type="submit"
              class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-sm shadow-emerald-600/25 transition hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-70 dark:focus-visible:ring-offset-slate-900">
              <span class="!text-white">{{ __('Register') }}</span>
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M15.5 21v-1.2a4.8 4.8 0 0 0-4.8-4.8H6.8A4.8 4.8 0 0 0 2 19.8V21" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M8.75 11.5a3.25 3.25 0 1 0 0-6.5 3.25 3.25 0 0 0 0 6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                <path d="m16 13.5 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </button>
    <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response">
          </form>

          <div class="mt-6 flex flex-col items-center gap-3 text-center text-sm text-slate-600 dark:text-slate-300">
            <a href="{{ route('welcome', ['locale' => $currentLocale]) }}" class="font-medium text-slate-700 underline-offset-4 hover:underline dark:text-slate-200">{{ __('Back to welcome page') }}</a>
            <p>
              {{ __('Already have an account?') }}
              <a href="{{ route('login', ['locale' => $currentLocale]) }}" class="font-semibold text-blue-700 underline-offset-4 hover:underline dark:text-blue-300">{{ __('Log in here') }}</a>
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <style>
    :root {
      --lo-primary: #10b981;
      --lo-text: #334155;
      --lo-text-strong: #0f172a;
      --lo-bg-surface: rgba(17, 24, 39, .58)
    }

    @media (prefers-color-scheme: dark) {
      :root {
        --lo-primary: #34d399;
        --lo-text: #cbd5e1;
        --lo-text-strong: #e2e8f0;
        --lo-bg-surface: rgba(2, 6, 23, .72)
      }
    }

    #registerOverlay {
      position: fixed;
      inset: 0;
      background: radial-gradient(ellipse at center, rgba(255, 255, 255, .10) 0%, rgba(255, 255, 255, 0) 42%), var(--lo-bg-surface);
      backdrop-filter: blur(3px);
      -webkit-backdrop-filter: blur(3px);
      z-index: 1050;
      opacity: 0;
      visibility: hidden;
      transition: opacity .18s ease, visibility .18s ease;
      pointer-events: none
    }

    #registerOverlay.show {
      opacity: 1;
      visibility: visible;
      pointer-events: auto
    }

    #registerOverlay .wrap {
      height: 100%;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-direction: column
    }

    #registerOverlay .spinner-svg {
      width: 64px;
      height: 64px;
      display: block;
      filter: drop-shadow(0 2px 8px rgba(0, 0, 0, .28))
    }

    #registerOverlay .msg {
      margin-top: 14px;
      color: var(--lo-text-strong);
      font-weight: 600;
      font-size: 14px;
      letter-spacing: .2px;
      text-shadow: 0 1px 2px rgba(0, 0, 0, .18)
    }
  </style>

  <div id="registerOverlay" class="auth-loading-overlay" aria-hidden="true" role="status" aria-live="polite">
    <div class="wrap">
      <svg class="spinner-svg" width="60" height="60" viewBox="0 0 50 50" aria-label="{{ __('Loading') }}" role="status">
        <defs>
          <linearGradient id="ro-g" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#a7f3d0" stop-opacity="0.22" />
            <stop offset="50%" stop-color="#10b981" stop-opacity="1" />
            <stop offset="100%" stop-color="#a7f3d0" stop-opacity="0.22" />
          </linearGradient>
        </defs>
        <circle cx="25" cy="25" r="20" fill="none" stroke="url(#ro-g)" stroke-width="6" stroke-linecap="round" stroke-dasharray="110" stroke-dashoffset="80">
        </circle>
      </svg>
      <div class="msg">{{ __('Creating your account, please wait…') }}</div>
    </div>
  </div>

  <script nonce="{{ $nonce }}">
    (function() {
      document.querySelectorAll('[data-password-toggle]').forEach(function(btn) {
        var targetId = btn.getAttribute('data-password-toggle');
        var input = document.getElementById(targetId);
        if (!input) return;
        btn.addEventListener('click', function() {
          var nextType = input.getAttribute('type') === 'password' ? 'text' : 'password';
          input.setAttribute('type', nextType);
          var visible = nextType === 'text';
          btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
          var label = visible ? @json(__('Hide password')) : @json(__('Show password'));
          btn.setAttribute('aria-label', label);
          btn.setAttribute('title', label);
          var openIcon = btn.querySelector('[data-eye="open"]');
          var closedIcon = btn.querySelector('[data-eye="closed"]');
          if (openIcon) openIcon.classList.toggle('hidden', !visible);
          if (closedIcon) closedIcon.classList.toggle('hidden', visible);
        });
      });
    })();
  </script>

  <script nonce="{{ $nonce }}">
    (function() {
      var selectRoot = document.getElementById("unitSelect");
      var input = document.getElementById("unit");
      var button = document.getElementById("unitButton");
      var buttonLabel = document.getElementById("unitButtonLabel");
      var tabPanel = document.getElementById("unitTabPanel");
      var listbox = document.getElementById("unitListbox");
      var searchInput = document.getElementById("unitSearch");
      var emptyState = document.getElementById("unitEmptyState");
      var clientError = document.getElementById("unitClientError");
      var menuPanel = selectRoot ? selectRoot.querySelector(".unit-menu") : null;
      var menuHead = selectRoot ? selectRoot.querySelector(".unit-menu-head") : null;
      if (!selectRoot || !input || !button || !buttonLabel || !tabPanel || !listbox || !searchInput || !emptyState || !menuPanel || !menuHead) return;

      var options = Array.prototype.slice.call(selectRoot.querySelectorAll("[data-unit-option]"));
      var tabs = Array.prototype.slice.call(selectRoot.querySelectorAll("[data-unit-tab]"));
      var activeGroup = "unit";
      var MENU_VIEWPORT_MARGIN = 16;
      var MENU_MIN_HEIGHT = 180;
      var LIST_MIN_HEIGHT = 96;
      var LIST_MAX_HEIGHT = 264;

      function updateMenuLayout() {
        var triggerRect = button.getBoundingClientRect();
        var viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        var spaceBelow = Math.max(0, viewportHeight - triggerRect.bottom - MENU_VIEWPORT_MARGIN);
        var spaceAbove = Math.max(0, triggerRect.top - MENU_VIEWPORT_MARGIN);
        var headHeight = menuHead.offsetHeight;
        var preferTop = spaceBelow < headHeight + LIST_MIN_HEIGHT && spaceAbove > spaceBelow;
        var availableSpace = preferTop ? spaceAbove : spaceBelow;
        var listHeight = Math.min(LIST_MAX_HEIGHT, Math.max(LIST_MIN_HEIGHT, availableSpace - headHeight - 8));
        var menuHeight = Math.max(MENU_MIN_HEIGHT, listHeight + headHeight);

        selectRoot.setAttribute("data-side", preferTop ? "top" : "bottom");
        selectRoot.style.setProperty("--unit-list-max-height", listHeight + "px");
        selectRoot.style.setProperty("--unit-dropdown-max-height", menuHeight + "px");
      }

      function setOpen(nextOpen) {
        selectRoot.setAttribute("data-open", nextOpen ? "true" : "false");
        button.setAttribute("aria-expanded", nextOpen ? "true" : "false");
        menuPanel.inert = !nextOpen;
        if (!nextOpen) {
          selectRoot.setAttribute("data-side", "bottom");
        }
      }

      function isOpen() {
        return selectRoot.getAttribute("data-open") === "true";
      }

      function normalizeKeyword(value) {
        return String(value || "").trim().toLowerCase();
      }

      function getVisibleOptions() {
        return options.filter(function(optionButton) {
          return !optionButton.classList.contains("hidden");
        });
      }

      function scrollOptionIntoView(optionButton) {
        if (!optionButton) return;
        optionButton.scrollIntoView({ block: "nearest" });
      }

      function applyFilter() {
        var keyword = normalizeKeyword(searchInput.value);

        options.forEach(function(optionButton) {
          var label = normalizeKeyword(optionButton.dataset.value);
          var matches = optionButton.dataset.unitOption === activeGroup && label.includes(keyword);
          optionButton.classList.toggle("hidden", !matches);
        });

        emptyState.classList.toggle("hidden", getVisibleOptions().length > 0);
        listbox.scrollTop = 0;
        if (isOpen()) {
          updateMenuLayout();
        }
      }

      function resetSearch() {
        searchInput.value = "";
        applyFilter();
      }

      function activateTab(tab) {
        activeGroup = tab.dataset.unitTab;
        tabs.forEach(function(item) {
          item.setAttribute("aria-selected", String(item === tab));
          item.tabIndex = item === tab ? 0 : -1;
        });
        tabPanel.setAttribute("aria-labelledby", tab.id);
        listbox.setAttribute("aria-labelledby", tab.id);
        searchInput.placeholder = tab.dataset.searchPlaceholder;
        searchInput.setAttribute("aria-label", tab.dataset.searchLabel);
        emptyState.textContent = tab.dataset.emptyText;
        resetSearch();
      }

      function showSelectedGroup() {
        var selected = options.find(function(optionButton) {
          return optionButton.dataset.value === input.value;
        });
        var group = selected ? selected.dataset.unitOption : "unit";
        activateTab(tabs.find(function(tab) {
          return tab.dataset.unitTab === group;
        }));
      }

      function setSelectedValue(value) {
        input.value = value || "";
        var hasValue = Boolean(value);
        buttonLabel.textContent = hasValue ? value : @json(__('Select Unit/Plant'));
        buttonLabel.classList.toggle("text-slate-500", !hasValue);
        buttonLabel.classList.toggle("dark:text-slate-400", !hasValue);
        options.forEach(function(optionButton) {
          var selected = optionButton.getAttribute("data-value") === (value || "");
          optionButton.setAttribute("aria-selected", selected ? "true" : "false");
          optionButton.classList.toggle("bg-slate-100", selected);
          optionButton.classList.toggle("dark:bg-slate-900/60", selected);
        });
        if (clientError) clientError.classList.add("hidden");
      }

      function focusSelectedOption() {
        var visibleOptions = getVisibleOptions();
        var selected = visibleOptions.find(function(optionButton) {
          return optionButton.getAttribute("data-value") === (input.value || "");
        }) || visibleOptions[0];
        if (selected) {
          selected.focus();
          scrollOptionIntoView(selected);
        }
      }

      function openMenu() {
        if (isOpen()) return;
        showSelectedGroup();
        setOpen(true);
        requestAnimationFrame(function() {
          if (!isOpen()) return;
          updateMenuLayout();
          searchInput.focus();
        });
      }

      function closeMenu() {
        if (!isOpen()) return;
        setOpen(false);
        resetSearch();
      }

      function toggleMenu() {
        if (isOpen()) closeMenu();
        else openMenu();
      }

      button.addEventListener("click", function() {
        toggleMenu();
      });

      button.addEventListener("keydown", function(e) {
        if (e.key === "ArrowDown" || e.key === "ArrowUp") {
          e.preventDefault();
          openMenu();
        }
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          toggleMenu();
        }
      });

      tabs.forEach(function(tab, index) {
        tab.addEventListener("click", function() {
          activateTab(tab);
        });
        tab.addEventListener("keydown", function(e) {
          var nextIndex = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1
          }[e.key];
          if (nextIndex === undefined) return;
          e.preventDefault();
          activateTab(tabs[nextIndex]);
          tabs[nextIndex].focus();
        });
      });

      searchInput.addEventListener("input", function() {
        applyFilter();
      });

      searchInput.addEventListener("keydown", function(e) {
        if (e.key === "Escape") {
          e.preventDefault();
          closeMenu();
          button.focus();
          return;
        }
        if (e.key === "ArrowDown") {
          e.preventDefault();
          focusSelectedOption();
          return;
        }
        if (e.key === "Enter") {
          e.preventDefault();
          var firstVisible = getVisibleOptions()[0];
          if (firstVisible) firstVisible.click();
          return;
        }
        if (e.key === "ArrowUp") {
          e.preventDefault();
          var visibleOptions = getVisibleOptions();
          var lastVisible = visibleOptions[visibleOptions.length - 1];
          if (lastVisible) {
            lastVisible.focus();
            scrollOptionIntoView(lastVisible);
          }
        }
      });

      options.forEach(function(optionButton) {
        optionButton.addEventListener("click", function() {
          setSelectedValue(optionButton.getAttribute("data-value") || "");
          closeMenu();
          button.focus();
        });

        optionButton.addEventListener("keydown", function(e) {
          if (e.key === "Escape") {
            e.preventDefault();
            closeMenu();
            button.focus();
            return;
          }
          if (e.key === "ArrowDown") {
            e.preventDefault();
            var visibleOptions = getVisibleOptions();
            var currentIndex = visibleOptions.indexOf(optionButton);
            var next = visibleOptions[currentIndex + 1] || visibleOptions[0];
            if (next) {
              next.focus();
              scrollOptionIntoView(next);
            }
            return;
          }
          if (e.key === "ArrowUp") {
            e.preventDefault();
            var visibleOptions = getVisibleOptions();
            var currentIndex = visibleOptions.indexOf(optionButton);
            if (currentIndex <= 0) {
              searchInput.focus();
              return;
            }
            var prev = visibleOptions[currentIndex - 1];
            if (prev) {
              prev.focus();
              scrollOptionIntoView(prev);
            }
            return;
          }
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            optionButton.click();
          }
        });
      });

      document.addEventListener("click", function(e) {
        if (!isOpen()) return;
        if (selectRoot.contains(e.target)) return;
        closeMenu();
      });

      selectRoot.addEventListener("focusout", function(e) {
        if (e.relatedTarget && !selectRoot.contains(e.relatedTarget)) closeMenu();
      });

      document.addEventListener("keydown", function(e) {
        if (!isOpen()) return;
        if (e.key === "Escape") {
          e.preventDefault();
          closeMenu();
          button.focus();
        }
      });

      window.addEventListener("resize", function() {
        if (!isOpen()) return;
        updateMenuLayout();
      });

      window.addEventListener("scroll", function() {
        if (!isOpen()) return;
        updateMenuLayout();
      }, true);

      setSelectedValue(input.value);
      showSelectedGroup();
    })();
  </script>

  <script nonce="{{ $nonce }}">
    (function() {
      var lockedDomain = '@kftd.co.id';
      var form = document.getElementById('register-form');
      if (!form) return;
      var localInput = document.getElementById('email_local');
      var hiddenInput = document.getElementById('email');
      if (!localInput || !hiddenInput) return;

      function normalizeLocal(value) {
        var v = String(value || '').trim().toLowerCase();
        if (!v) return '';
        if (v.includes('@')) v = v.split('@')[0];
        v = v.replace(/\s+/g, '');
        return v;
      }

      function syncHidden() {
        var local = normalizeLocal(localInput.value);
        localInput.value = local;
        hiddenInput.value = local ? (local + lockedDomain) : '';
      }

      localInput.addEventListener('input', syncHidden);
      localInput.addEventListener('blur', syncHidden);
      form.addEventListener('submit', function() {
        syncHidden();
      });

      syncHidden();
    })();
  </script>

  <script nonce="{{ $nonce }}">
    (function() {
      var form = document.getElementById('register-form');
      if (!form) return;
      var overlay = document.getElementById('registerOverlay');
      var submitted = false;
      form.addEventListener('submit', function(e) {
        var unitInput = document.getElementById('unit');
        var unitClientError = document.getElementById('unitClientError');
        var unitButton = document.getElementById('unitButton');
        if (unitInput && !unitInput.value) {
          e.preventDefault();
          if (unitClientError) {
            unitClientError.textContent = @json(__('Please select a Unit/Plant.'));
            unitClientError.classList.remove('hidden');
          }
          if (unitButton) unitButton.focus();
          return;
        }
        if (submitted) return;
        submitted = true;
        try {
          var btn = form.querySelector('[type="submit"]');
          if (btn) {
            btn.disabled = true;
            btn.style.opacity = '.7';
            btn.setAttribute('aria-busy', 'true');
            var label = btn.querySelector('span');
            if (label) {
              label.textContent = @json(__('Registering...'));
            } else {
              btn.textContent = @json(__('Registering...'));
            }
          }
          if (overlay) {
            overlay.classList.add('show');
            overlay.setAttribute('aria-hidden', 'false');
          }
        } catch (_) {}
        e.preventDefault();
        var MIN_OVERLAY_TIME = 0;
        requestAnimationFrame(function() {
          requestAnimationFrame(function() {
            setTimeout(function() {
              // reCAPTCHA memiliki handler submit sendiri dan akan mengirim form
              // setelah token tersedia. Jangan kirim kedua kali dari overlay.
              if (!{{ $recaptcha->isEnabled() ? 'true' : 'false' }}) {
                form.submit();
              }
            }, MIN_OVERLAY_TIME);
          });
        });
      });
    })();
  </script>

  @livewireScripts
</body>

</html>

@if ($recaptcha->isEnabled())
<script nonce="{{ $nonce }}">
document.addEventListener("DOMContentLoaded", function () {
  const form = document.querySelector("form");
  if (!form) return;

  form.addEventListener("submit", function (e) {
    e.preventDefault();

    grecaptcha.ready(function () {
      grecaptcha.execute("{{ $recaptcha->siteKey() }}", { action: "register" }).then(function (token) {
        const el = document.getElementById("g-recaptcha-response");
        if (el) el.value = token;
        form.submit();
      });
    });
  });
});
</script>
@endif

