@if (request()->routeIs('home', 'login', 'register'))
  <script nonce="{{ $cspNonce ?? request()->attributes->get('csp_nonce') }}">
    (() => {
      const root = document.documentElement;
      const key = 'tickme:welcome-panel';
      const currentKey = 'tickme:welcome-panel-current';
      const defaultSide = @json(request()->routeIs('login') ? 'left' : 'right');
      const entrySide = history.state?.welcomePanelSide;
      let side = entrySide === 'left' || entrySide === 'right' ? entrySide : defaultSide;
      let firstEntry = !entrySide;

      try {
        const current = JSON.parse(sessionStorage.getItem(currentKey));
        if (current?.path === location.pathname) {
          firstEntry = false;
          if (!entrySide) side = current.side === 'left' ? 'left' : 'right';
        }
        const pending = JSON.parse(sessionStorage.getItem(key));
        sessionStorage.removeItem(key);
        if (pending?.path === location.pathname && pending.until > Date.now()) {
          side = pending.side === 'left' ? 'left' : 'right';
          root.dataset.welcomeSwap = '';
          firstEntry = false;
        }
        sessionStorage.setItem(currentKey, JSON.stringify({ path: location.pathname, side }));
      } catch (_) {}

      root.dataset.welcomePanelSide = side;
      if (firstEntry) {
        root.dataset.welcomeEntry = '';
        window.addEventListener('pagereveal', event => {
          if (event.viewTransition) delete root.dataset.welcomeEntry;
        });
        window.addEventListener('pageshow', event => {
          if (event.persisted) delete root.dataset.welcomeEntry;
        });
      }
      try { history.replaceState({ ...history.state, welcomePanelSide: side }, ''); } catch (_) {}

      document.addEventListener('click', event => {
        const link = event.target.closest?.('a[data-welcome-panel-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.origin !== location.origin || link.pathname === location.pathname || (link.target && link.target !== '_self')) return;

        try {
          sessionStorage.setItem(key, JSON.stringify({
            path: link.pathname,
            side: side === 'left' ? 'right' : 'left',
            until: Date.now() + 30000,
          }));
          root.dataset.welcomeSwap = '';
        } catch (_) {}
      });
    })();
  </script>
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
      if (root.dataset.reducedMotion === 'true') {
        delete root.dataset.reducedMotion;
        window.dispatchEvent(new CustomEvent('tickora:motion-updated'));
      }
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
