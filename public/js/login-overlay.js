(function () {
  const form = document.getElementById('login-form');
  const dialog = document.getElementById('login-progress');
  if (!form || !dialog) return;

  const submitButton = form.querySelector('[type="submit"]');
  const emailLocal = document.getElementById('email_local');
  const email = document.getElementById('email');
  const tokenField = document.getElementById('g-recaptcha-response');
  const verificationError = document.getElementById('login-verification-error');
  let activeSubmission = null;

  function syncEmail() {
    emailLocal.value = emailLocal.value.trim().toLowerCase().split('@', 1)[0].replace(/\s+/g, '');
    email.value = emailLocal.value ? emailLocal.value + email.dataset.domain : '';
  }

  function resetLoading() {
    activeSubmission = null;
    if (dialog.open) dialog.close();
    form.removeAttribute('aria-busy');
    submitButton.disabled = false;
    if (tokenField) tokenField.value = '';
  }

  async function getToken(siteKey) {
    const recaptcha = window.grecaptcha;
    if (!recaptcha?.ready) throw new Error('reCAPTCHA unavailable');

    let timer;
    const timeout = new Promise((_, reject) => {
      timer = setTimeout(() => reject(new Error('reCAPTCHA timed out')), 15000);
    });

    try {
      const token = await Promise.race([
        new Promise(resolve => recaptcha.ready(resolve))
          .then(() => recaptcha.execute(siteKey, { action: 'login' })),
        timeout,
      ]);
      if (!token) throw new Error('Missing reCAPTCHA token');
      return token;
    } finally {
      clearTimeout(timer);
    }
  }

  emailLocal.addEventListener('input', syncEmail);
  emailLocal.addEventListener('blur', syncEmail);
  dialog.addEventListener('cancel', event => event.preventDefault());
  window.addEventListener('pageshow', event => {
    if (event.persisted) resetLoading();
  });

  form.addEventListener('submit', async event => {
    if (activeSubmission) {
      event.preventDefault();
      return;
    }

    syncEmail();
    const submission = {};
    activeSubmission = submission;
    form.setAttribute('aria-busy', 'true');
    submitButton.disabled = true;
    dialog.showModal?.();
    if (!tokenField) return;

    event.preventDefault();
    verificationError.hidden = true;

    try {
      const token = await getToken(form.dataset.recaptchaSitekey);
      if (activeSubmission !== submission) return;
      tokenField.value = token;
      HTMLFormElement.prototype.submit.call(form);
    } catch {
      if (activeSubmission !== submission) return;
      resetLoading();
      verificationError.hidden = false;
      submitButton.focus();
    }
  });
})();
