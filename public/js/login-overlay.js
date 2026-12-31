(function () {
  const form = document.getElementById('login-form');
  const dialog = document.getElementById('login-progress');
  if (!form || !dialog) return;

  const submitButton = form.querySelector('[type="submit"]');
  const emailLocal = document.getElementById('email_local');
  const email = document.getElementById('email');
  let submitting = false;

  function syncEmail() {
    emailLocal.value = emailLocal.value.trim().toLowerCase().split('@', 1)[0].replace(/\s+/g, '');
    email.value = emailLocal.value ? emailLocal.value + email.dataset.domain : '';
  }

  function resetLoading() {
    submitting = false;
    if (dialog.open) dialog.close();
    form.removeAttribute('aria-busy');
    submitButton.disabled = false;
  }

  emailLocal.addEventListener('input', syncEmail);
  emailLocal.addEventListener('blur', syncEmail);
  dialog.addEventListener('cancel', event => event.preventDefault());
  window.addEventListener('pageshow', event => {
    if (event.persisted) resetLoading();
  });

  form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    if (submitting) {
      event.preventDefault();
      return;
    }

    syncEmail();
    submitting = true;
    form.setAttribute('aria-busy', 'true');
    submitButton.disabled = true;
    dialog.showModal?.();
  });
})();
