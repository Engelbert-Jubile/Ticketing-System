@php
$recaptcha = app(\App\Services\Security\RecaptchaVerifier::class);
$nonce = $cspNonce ?? request()->attributes->get('csp_nonce');
$currentLocale = app()->getLocale();
$welcomeUrl = route('home', ['locale' => request()->route('locale') ?? $currentLocale]);
$credentialsFailed = session('login_credentials_failed');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
  @include('partials.public-theme-bootstrap')

  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ config('app.browser_title') }}</title>
  <meta name="application-name" content="TICKME!">
  <meta name="apple-mobile-web-app-title" content="TICKME!">
  @include('partials.browser-icons')

  <link rel="stylesheet" href="{{ asset('fonts/remixicon/remixicon.css') }}">
  @livewireStyles(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
  @if ($recaptcha->isEnabled())
    <script nonce="{{ $nonce }}" src="https://www.google.com/recaptcha/api.js?render={{ $recaptcha->siteKey() }}" async defer></script>
  @endif
</head>

<body class="welcome-page antialiased">
  <x-welcome-shell :welcome-url="$welcomeUrl">
    <div class="welcome-panel welcome-panel--auth welcome-panel--flow welcome-panel--login">
      <div class="welcome-auth-form">
          <div class="welcome-auth-heading">
            <h1 id="welcome-title">{{ __('Sign in to your account') }}</h1>
            <p class="welcome-intro">{{ __('Manage tickets, tasks, and projects in one dashboard.') }}</p>
          </div>

          @if (session('session_expired'))
          <div class="welcome-notice welcome-notice--maintenance mb-5" role="status">
            <i class="ri-time-line" aria-hidden="true"></i>
            <p>{{ __(\App\Support\SessionExpiry::MESSAGE) }}</p>
          </div>
          @elseif (session('status'))
          <div class="welcome-notice welcome-notice--maintenance mb-5" role="status">
            {{ session('status') }}
          </div>
          @endif

          <form id="login-form" method="POST" action="{{ route('login.store', ['locale' => $currentLocale]) }}" class="welcome-login-form space-y-5"
            @if ($recaptcha->isEnabled()) data-recaptcha-sitekey="{{ $recaptcha->siteKey() }}" @endif>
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

            @if ($credentialsFailed)
              <div id="login-credentials-error" class="welcome-login-error welcome-notice welcome-notice--error" role="alert">
                <i class="ri-error-warning-line" aria-hidden="true"></i>
                <p>{{ $errors->first('email') }}</p>
              </div>
            @endif

            <div class="space-y-1">
              <label for="email_local" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Email') }}</label>
              <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9A2.5 2.5 0 0 1 17.5 19h-11A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.5" />
                    <path d="m5.5 7 6.1 4.07a1 1 0 0 0 1.1 0L18.8 7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                </span>
                <input id="email" type="hidden" name="email" data-domain="{{ $lockedDomain }}" value="{{ $oldEmailLocal ? $oldEmailLocal.$lockedDomain : '' }}" />
                <input id="email_local" type="text" inputmode="email" autocapitalize="none" spellcheck="false" value="{{ $oldEmailLocal ?? '' }}" required autocomplete="username"
                  aria-label="{{ __('Email (without domain)') }}"
                  @if ($credentialsFailed || $errors->has('email')) aria-invalid="true" aria-describedby="{{ $credentialsFailed ? 'login-credentials-error' : 'login-email-error' }}" @endif
                  class="welcome-field pl-10 pr-28" />
                <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-xs font-semibold tracking-wide text-slate-500 dark:text-slate-300">{{ $lockedDomain ?? '@kftd.co.id' }}</span>
              </div>
              @unless ($credentialsFailed)
                @error('email') <p id="login-email-error" class="welcome-login-error text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
              @endunless
            </div>

            <div class="space-y-1">
              <label for="password" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ __('Password') }}</label>
              <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3 text-zinc-600 dark:text-zinc-300">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M7 10V8.2a5 5 0 0 1 10 0V10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                    <path d="M6.5 10h11A2.5 2.5 0 0 1 20 12.5v5A2.5 2.5 0 0 1 17.5 20h-11A2.5 2.5 0 0 1 4 17.5v-5A2.5 2.5 0 0 1 6.5 10Z" stroke="currentColor" stroke-width="1.5" />
                  </svg>
                </span>
                <input id="password" type="password" name="password" required autocomplete="current-password"
                  aria-describedby="login-password-help{{ $credentialsFailed ? ' login-credentials-error' : '' }}{{ $errors->has('password') ? ' login-password-error' : '' }}"
                  @if ($credentialsFailed || $errors->has('password')) aria-invalid="true" @endif
                  class="welcome-field pl-10 pr-12" />
                <button type="button"
                  class="welcome-password-toggle"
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
              <p id="login-password-help" class="text-xs text-slate-600 dark:text-slate-300">{{ __('Use your current password. If you cannot sign in, use the password reset link below.') }}</p>
              @error('password') <p id="login-password-error" class="welcome-login-error text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
            </div>

            @if ($credentialsFailed)
              @php($newPasswordRules = \App\Support\SecurityPolicy::passwordRule()->appliedRules())
              <section id="login-password-rules" class="welcome-password-rules" aria-labelledby="login-password-rules-title">
                <div class="welcome-password-rules__reveal">
                  <div class="welcome-password-rules__card">
                    <h2 id="login-password-rules-title" class="welcome-password-rules__title">
                      <i class="ri-shield-keyhole-line" aria-hidden="true"></i>
                      {{ __('Requirements when setting a new password') }}
                    </h2>
                    <ul class="welcome-password-rules__list" role="list">
                      <li>{{ __('At least :count characters', ['count' => $newPasswordRules['min']]) }}</li>
                      @if($newPasswordRules['mixedCase']) <li>{{ __('Uppercase and lowercase letters') }}</li> @endif
                      @if($newPasswordRules['numbers']) <li>{{ __('At least one number') }}</li> @endif
                      @if($newPasswordRules['symbols']) <li>{{ __('At least one symbol') }}</li> @endif
                    </ul>
                  </div>
                </div>
              </section>
            @endif

            <div class="text-right text-sm">
              <a href="{{ route('password.request', ['locale' => request()->route('locale') ?? $currentLocale]) }}" class="welcome-auth-link">{{ __('Forgot password?') }}</a>
            </div>

            @if ($recaptcha->isEnabled())
            <div class="space-y-2">
              <div class="flex justify-center">
                  <!-- reCAPTCHA v3: tidak menggunakan widget -->
              </div>
              @error('g-recaptcha-response') <p class="welcome-login-error text-center text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
              <p id="login-verification-error" role="alert" class="welcome-login-error text-sm text-red-600" hidden>{{ __('Security verification failed. Please try again.') }}</p>
            </div>
            @endif

            <button type="submit" class="welcome-action welcome-action--primary w-full">
              {{ __('Login') }}
              <i class="ri-arrow-right-line" aria-hidden="true"></i>
            </button>
            @if ($recaptcha->isEnabled())
              <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response">
            @endif

          </form>

          <div class="welcome-auth-links">
            <p>
              {{ __('Don’t have an account?') }}
              <a href="{{ route('register', ['locale' => $currentLocale]) }}" class="welcome-auth-link" data-welcome-panel-link>{{ __('Register here') }}</a>
            </p>
            <a href="{{ $welcomeUrl }}" class="welcome-auth-link" data-welcome-panel-link>
              <i class="ri-arrow-left-line" aria-hidden="true"></i> {{ __('Back to welcome page') }}
            </a>
          </div>
      </div>
      @include('partials.welcome-modules')
    </div>
  </x-welcome-shell>

  <dialog id="login-progress" class="welcome-login-progress" aria-labelledby="login-progress-title">
    <div class="welcome-login-progress__header">
      <i class="ri-lock-2-line welcome-login-progress__icon" aria-hidden="true"></i>
      <p id="login-progress-title">{{ __('Signing in, please wait...') }}</p>
    </div>
    <div class="welcome-login-progress__track" aria-hidden="true"></div>
  </dialog>
<script nonce="{{ $nonce }}">
(function () {
  if (document.activeElement === document.body) {
    document.getElementById('email_local')?.focus({ preventScroll: true });
  }

  // Forgot password -> WhatsApp (confirm + open new tab)
  var waLink = document.getElementById("forgot-wa");
  if (waLink && !waLink.dataset.waBound) {
    waLink.dataset.waBound = "1";
    waLink.addEventListener("click", function (e) {
      e.preventDefault();
      var url = waLink.getAttribute("data-wa") || waLink.href;
      if (!url) return;
      if (confirm(@json(__('You will be redirected to WhatsApp to request a password reset. Continue?')))) {
        window.open(url, "_blank", "noopener");
      }
    });
  }

  // Password toggle
  document.querySelectorAll("[data-password-toggle]").forEach(function (btn) {
    var targetId = btn.getAttribute("data-password-toggle");
    var input = document.getElementById(targetId);
    if (!input) return;
    btn.addEventListener("click", function () {
      var nextType = input.getAttribute("type") === "password" ? "text" : "password";
      input.setAttribute("type", nextType);
    });
  });
})();
</script>

  

<script nonce="{{ $nonce }}">
(function () {
  function animatePasswordToggle(btn) {
    var targetId = btn.getAttribute('data-password-toggle');
    var input = document.getElementById(targetId);
    var openIcon = btn.querySelector('[data-eye="open"]');
    var closedIcon = btn.querySelector('[data-eye="closed"]');
    if (!input || !openIcon || !closedIcon) return;

    var visible = input.getAttribute('type') === 'text';
    var activeIcon = visible ? openIcon : closedIcon;
    var inactiveIcon = visible ? closedIcon : openIcon;
    var label = visible ? @json(__('Hide password')) : @json(__('Show password'));

    btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
    btn.setAttribute('aria-label', label);
    btn.setAttribute('title', label);

    openIcon.classList.toggle('hidden', !visible);
    closedIcon.classList.toggle('hidden', visible);
    openIcon.classList.toggle('is-active', visible);
    closedIcon.classList.toggle('is-active', !visible);

    if (btn.animate) {
      btn.animate([
        { transform: 'scale(1)' },
        { transform: 'scale(1.04)' },
        { transform: 'scale(1)' }
      ], {
        duration: 180,
        easing: 'ease-out'
      });
    }

    if (activeIcon.animate) {
      activeIcon.animate([
        { opacity: 0.55, transform: 'scale(0.82) rotate(-10deg)' },
        { opacity: 1, transform: 'scale(1.08) rotate(6deg)' },
        { opacity: 1, transform: 'scale(1) rotate(0deg)' }
      ], {
        duration: 200,
        easing: 'ease-out'
      });
    }

    if (inactiveIcon.classList.contains('hidden')) {
      inactiveIcon.style.removeProperty('transform');
      inactiveIcon.style.removeProperty('opacity');
    }
  }

  document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
    btn.classList.add('password-toggle-btn');
    btn.querySelectorAll('[data-eye]').forEach(function (icon) {
      icon.classList.add('password-toggle-icon');
    });

    animatePasswordToggle(btn);
    btn.addEventListener('click', function () {
      requestAnimationFrame(function () {
        animatePasswordToggle(btn);
      });
    });
  });
})();
</script>
  <script nonce="{{ $nonce }}" src="{{ asset('js/login-overlay.js') }}?v={{ filemtime(public_path('js/login-overlay.js')) }}" defer></script>

</body>

</html>

