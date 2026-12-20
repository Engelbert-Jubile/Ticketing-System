const controlSelector = 'button, input[type="submit"], [role="button"]';
const submitSelector = 'button:not([type]):enabled, button[type="submit"]:enabled, input[type="submit"]:enabled';
const mutationMethods = new Set(['post', 'put', 'patch', 'delete']);
const pendingButtons = new WeakMap();
const inertiaActions = new WeakMap();
const nativeActions = new Set();
let currentButton = null;
let clearButtonTimer;

const isMutation = method => mutationMethods.has(method?.toLowerCase());

function rememberButton(button) {
  currentButton = button;
  clearTimeout(clearButtonTimer);
  clearButtonTimer = setTimeout(() => { currentButton = null; });
}

function trackButton(button, method) {
  if (!button || !button.isConnected || button.dataset.actionFeedback === 'off') return;

  let state = pendingButtons.get(button);
  if (!state) {
    const { width, height } = button.getBoundingClientRect();
    if (width === 0 || height === 0) return;

    state = { count: 0, ownsBusy: !button.hasAttribute('aria-busy') };
    pendingButtons.set(button, state);
    button.toggleAttribute('data-action-static', getComputedStyle(button).position === 'static');
    button.style.setProperty('--action-width', `${width}px`);
    button.style.setProperty('--action-height', `${height}px`);
    if (button.hasAttribute('data-action-feedback') || method.toLowerCase() === 'delete' || (button.form && button.type === 'submit')) {
      button.setAttribute('data-action-morph', '');
    }
    button.setAttribute('data-action-pending', '');
    if (state.ownsBusy) button.setAttribute('aria-busy', 'true');
  }
  state.count++;

  return () => {
    if (--state.count > 0) return;
    pendingButtons.delete(button);
    button.removeAttribute('data-action-pending');
    button.removeAttribute('data-action-morph');
    button.removeAttribute('data-action-static');
    button.style.removeProperty('--action-width');
    button.style.removeProperty('--action-height');
    if (state.ownsBusy) button.removeAttribute('aria-busy');
  };
}

function trackCurrentButton(method) {
  const button = currentButton;
  currentButton = null;
  return trackButton(button, method);
}

function blockRepeat(event, button) {
  if (!pendingButtons.has(button)) return false;
  event.preventDefault();
  event.stopImmediatePropagation();
  return true;
}

document.addEventListener('click', event => {
  const button = event.target instanceof Element ? event.target.closest(controlSelector) : null;
  if (blockRepeat(event, button)) return;
  rememberButton(button);
}, true);

document.addEventListener('submit', event => {
  const button = event.submitter ?? event.target.querySelector(submitSelector);
  if (blockRepeat(event, button)) return;
  rememberButton(button);
}, true);

// Vue forms use the request lifecycle instead of the native navigation lifecycle.
document.addEventListener('submit', event => {
  if (event.defaultPrevented) return;
  const form = event.target;
  const button = event.submitter ?? form.querySelector(submitSelector);
  const method = button?.getAttribute('formmethod') || form.method;
  const target = button?.getAttribute('formtarget') || form.target;
  if (!isMutation(method) || (target && target.toLowerCase() !== '_self')) return;

  const finish = trackCurrentButton(method);
  if (finish) nativeActions.add(finish);
});

window.addEventListener('pageshow', event => {
  if (!event.persisted) return;
  nativeActions.forEach(finish => finish());
  nativeActions.clear();
});

document.addEventListener('inertia:start', ({ detail: { visit } }) => {
  if (!isMutation(visit.method)) return;
  const finish = trackCurrentButton(visit.method);
  if (finish) inertiaActions.set(visit, finish);
});

document.addEventListener('inertia:finish', ({ detail: { visit } }) => {
  inertiaActions.get(visit)?.();
  inertiaActions.delete(visit);
});

export function trackAxiosActions(axios) {
  const actions = new WeakMap();
  axios.interceptors.request.use(config => {
    const finish = trackCurrentButton(config.method);
    if (finish) actions.set(config, finish);
    return config;
  }, undefined, {
    synchronous: true,
    runWhen: config => isMutation(config.method) && !config.headers?.get?.('X-Inertia'),
  });

  const finish = config => {
    actions.get(config)?.();
    actions.delete(config);
  };

  axios.interceptors.response.use(response => {
    finish(response.config);
    return response;
  }, error => {
    finish(error.config);
    return Promise.reject(error);
  });
}
