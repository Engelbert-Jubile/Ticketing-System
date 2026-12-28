const controlSelector = 'button, input[type="submit"], [role="button"]';
const submitSelector = 'button:not([type]):enabled, button[type="submit"]:enabled, input[type="submit"]:enabled';
const mutationMethods = new Set(['post', 'put', 'patch', 'delete']);
const pendingButtons = new WeakSet();
const nativeActions = new Set();
let currentButton = null;
let clearButtonTimer;

const isMutation = method => mutationMethods.has(method?.toLowerCase());
const wait = duration => new Promise(resolve => setTimeout(resolve, duration));

function rememberButton(button) {
  currentButton = button;
  clearTimeout(clearButtonTimer);
  clearButtonTimer = setTimeout(() => { currentButton = null; });
}

function trackButton(button) {
  if (!button?.isConnected || pendingButtons.has(button) || button.dataset.actionFeedback === 'off') return;

  const { width, height } = button.getBoundingClientRect();
  if (width === 0 || height === 0) return;

  const { position, borderRadius } = getComputedStyle(button);
  const ownsBusy = !button.hasAttribute('aria-busy');
  const startedAt = performance.now();
  const isInput = button.tagName === 'INPUT';
  const initialValue = isInput ? button.value : '';

  pendingButtons.add(button);
  button.toggleAttribute('data-action-static', position === 'static');
  button.style.setProperty('--action-width', `${width}px`);
  button.style.setProperty('--action-height', `${height}px`);
  button.style.setProperty('--action-radius', borderRadius);
  button.style.setProperty('--action-inset', `${Math.max(0, (width - height) / 2)}px`);
  button.dataset.actionState = 'loading';
  if (ownsBusy) button.setAttribute('aria-busy', 'true');

  return async (succeeded = false, signal) => {
    if (succeeded && button.isConnected && !document.hidden && !signal?.aborted) {
      const remaining = 220 - (performance.now() - startedAt);
      if (remaining > 0 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        await wait(remaining);
      }
      if (button.isConnected && !signal?.aborted) {
        button.dataset.actionState = 'success';
        if (ownsBusy) button.setAttribute('aria-busy', 'false');
        if (isInput) button.value = '✓';
        await wait(440);
      }
    }

    if (isInput && button.dataset.actionState === 'success') button.value = initialValue;
    pendingButtons.delete(button);
    delete button.dataset.actionState;
    button.removeAttribute('data-action-static');
    button.style.removeProperty('--action-width');
    button.style.removeProperty('--action-height');
    button.style.removeProperty('--action-radius');
    button.style.removeProperty('--action-inset');
    if (ownsBusy) button.removeAttribute('aria-busy');
  };
}

function trackCurrentButton() {
  const button = currentButton;
  currentButton = null;
  return trackButton(button);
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

  const finish = trackCurrentButton();
  if (finish) nativeActions.add(finish);
});

window.addEventListener('pageshow', event => {
  if (!event.persisted) return;
  nativeActions.forEach(finish => finish());
  nativeActions.clear();
});

function actionSucceeded({ config, data, headers, status }) {
  if (status < 200 || status >= 300) return false;
  if (!config.headers.get('X-Inertia')) {
    return !headers.get('Content-Type')?.includes('text/html')
      && data?.success !== false && data?.ok !== false && !data?.error && !Object.keys(data?.errors ?? {}).length;
  }

  if (!headers.get('X-Inertia')) return false;
  try {
    const { props } = typeof data === 'string' ? JSON.parse(data) : data;
    return Boolean(props && !Object.keys(props.errors ?? {}).length && !props.flash?.error
      && (!props.flash?.warning || props.flash?.success));
  } catch {
    return false;
  }
}

export function trackAxiosActions(axios) {
  const actions = new WeakMap();
  axios.interceptors.request.use(config => {
    const finish = trackCurrentButton();
    if (finish) actions.set(config, finish);
    return config;
  }, undefined, {
    synchronous: true,
    runWhen: config => isMutation(config.method),
  });

  // Inertia uses the same Axios instance. Show the result before it swaps the page.
  axios.interceptors.response.use(async response => {
    const { config } = response;
    const finish = actions.get(config);
    if (finish) {
      actions.delete(config);
      await finish(actionSucceeded(response), config.signal);
    }
    return response;
  }, error => {
    actions.get(error.config)?.();
    actions.delete(error.config);
    return Promise.reject(error);
  });
}

export async function fetchWithActionFeedback(url, options) {
  const finish = isMutation(options?.method) ? trackCurrentButton() : undefined;
  try {
    const response = await fetch(url, options);
    await finish?.(response.ok && !response.redirected, options?.signal);
    return response;
  } catch (error) {
    finish?.();
    throw error;
  }
}
