@auth
<script nonce="{{ $cspNonce ?? request()->attributes->get('csp_nonce') }}">
  (() => {
    const sidebarSession = @js(hash_hmac('sha256', 'sidebar:'.request()->session()->getId().':'.auth()->id(), config('app.key')));
    const sessionKey = 'sidebar:session';

    try {
      if (localStorage.getItem(sessionKey) !== sidebarSession) {
        ['sidebarLocked', 'sidebarOpen', 'sb:openKey', 'sb:selected', 'sb:forceClosed', 'sidebar:logoutReason']
          .forEach(key => localStorage.removeItem(key));
        localStorage.setItem(sessionKey, sidebarSession);
      }
    } catch (_) {}

    try {
      if (sessionStorage.getItem(sessionKey) !== sidebarSession) {
        sessionStorage.removeItem(@json('sidebar:workspace:'.auth()->id()));
        sessionStorage.setItem(sessionKey, sidebarSession);
      }
    } catch (_) {}
  })();
</script>
@endauth
