@if (config('security.turnstile.enabled'))
  <div class="space-y-2">
    <div class="cf-turnstile" data-sitekey="{{ config('security.turnstile.site_key') }}"
         data-action="{{ $action }}" data-size="flexible" data-callback="turnstileVerified"></div>
    <p class="welcome-login-error text-center text-sm text-red-600" role="alert"
       id="turnstile-error" @unless($errors->has('cf-turnstile-response')) hidden @endunless>
      {{ $errors->first('cf-turnstile-response') ?: __('Security verification failed. Please try again.') }}
    </p>
  </div>
  <script nonce="{{ $nonce }}">
    (() => {
      const form = document.currentScript.closest('form');
      const error = form.querySelector('#turnstile-error');
      window.turnstileVerified = () => { error.hidden = true; };
      form.addEventListener('submit', event => {
        if (!form.elements.namedItem('cf-turnstile-response')?.value) {
          event.preventDefault();
          error.hidden = false;
        }
      });
      window.addEventListener('pageshow', event => {
        if (event.persisted) window.turnstile?.reset();
      });
    })();
  </script>
  <script nonce="{{ $nonce }}" src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
