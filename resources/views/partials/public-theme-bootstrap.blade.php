@if (request()->routeIs('home', 'welcome', 'login', 'register'))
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
<script nonce="{{ $cspNonce ?? request()->attributes->get('csp_nonce') }}">
  (function () {
    // Public pages always use the default light appearance.
    var context = window.tickoraTheme = { user_id: null, preferences: { appearance: 'default', color_mode: 'light' } };
    function applyPublicTheme() {
      context.preferences = { appearance: 'default', color_mode: 'light' };
      var root = document.documentElement;
      var dark = context.preferences.color_mode === 'dark';
      root.dataset.appearance = context.preferences.appearance;
      root.classList.toggle('dark', dark);
      root.classList.toggle('light', !dark);
      root.style.colorScheme = dark ? 'dark' : 'light';
      window.dispatchEvent(new CustomEvent('tickora:theme-updated', { detail: context }));
    };
    applyPublicTheme();
    window.addEventListener('pageshow', applyPublicTheme);
  })();
</script>
@php
  $publicStyles = null;
  $publicScripts = null;
  $vite = app(\Illuminate\Foundation\Vite::class);

  try {
      $publicStyles = $vite(['resources/css/app.css', 'resources/css/public.css']);
  } catch (\Illuminate\Foundation\ViteException $exception) {
      report($exception);
  }

  if ($publicStyles !== null) {
      try {
          $publicScripts = $vite(['resources/js/smooth-scroll.js', 'resources/js/action-feedback.js']);
      } catch (\Illuminate\Foundation\ViteException $exception) {
          report($exception);
      }
  }
@endphp
@if($publicStyles !== null)
  {{ $publicStyles }}
  {{ $publicScripts }}
@else
  <style nonce="{{ $cspNonce ?? request()->attributes->get('csp_nonce') }}">
    *, *::before, *::after { box-sizing: border-box; }
    body { background: #f2f4fb; color: #182039; font: 1rem/1.5 system-ui, sans-serif; margin: 0; padding: 1rem; }
    .welcome-header, .welcome-main, .welcome-footer { margin: 1rem auto; max-width: 68rem; }
    .welcome-brand { display: block; max-width: 10rem; }
    .welcome-panel, .welcome-notice { background: #fff; border: 1px solid #dbe1f1; border-radius: 1rem; margin-block: 1rem; padding: clamp(1rem, 5vw, 2.5rem); }
    .welcome-actions { display: flex; flex-wrap: wrap; gap: .75rem; }
    a { color: #302d7e; }
    button, input, select { font: inherit; }
    [hidden], .hidden { display: none !important; }
    .sr-only { position: absolute; clip-path: inset(50%); height: 1px; overflow: hidden; width: 1px; }
  </style>
@endif
