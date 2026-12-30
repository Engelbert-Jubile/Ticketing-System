const controlSelector = 'button, input[type="submit"], [role="button"]';
const submitSelector = 'button:not([type]):enabled, button[type="submit"]:enabled, input[type="submit"]:enabled';
const mutationMethods = new Set(['post', 'put', 'patch', 'delete']);
const pendingButtons = new WeakMap();
const successButtons = new WeakMap();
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

function trackButton(button) {
  if (!button?.isConnected || button.dataset.actionFeedback === 'off') return;
  if (pendingButtons.has(button)) return pendingButtons.get(button);
  successButtons.get(button)?.();

  const bounds = button.getBoundingClientRect();
  const { width, height } = bounds;
  if (width === 0 || height === 0) return;

  const { position, borderRadius, backgroundColor, backgroundImage, color } = getComputedStyle(button);
  const ownsBusy = !button.hasAttribute('aria-busy');
  const isInput = button.tagName === 'INPUT';
  const initialValue = isInput ? button.value : '';

  let finished = false;
  pendingButtons.set(button, finish);
  button.toggleAttribute('data-action-static', position === 'static');
  button.style.setProperty('--action-width', `${width}px`);
  button.style.setProperty('--action-height', `${height}px`);
  button.style.setProperty('--action-radius', borderRadius);
  button.style.setProperty('--action-inset', `${Math.max(0, (width - height) / 2)}px`);
  button.dataset.actionState = 'loading';
  if (ownsBusy) button.setAttribute('aria-busy', 'true');

  function finish(succeeded = false, signal) {
    if (finished) return;
    finished = true;
    pendingButtons.delete(button);
    if (ownsBusy) button.removeAttribute('aria-busy');

    if (succeeded && !document.hidden && !signal?.aborted) {
      const indicator = showSuccess(button, bounds, { backgroundColor, backgroundImage, color }, isInput);
      if (!indicator) {
        const timer = setTimeout(clearFeedback, 400);
        successButtons.set(button, () => {
          clearTimeout(timer);
          clearFeedback();
        });
        return;
      }
      setTimeout(() => indicator.remove(), 400);
    }
    clearFeedback();
  }

  function clearFeedback() {
    successButtons.delete(button);
    if (isInput && button.dataset.actionState === 'success') button.value = initialValue;
    delete button.dataset.actionState;
    button.removeAttribute('data-action-static');
    button.style.removeProperty('--action-width');
    button.style.removeProperty('--action-height');
    button.style.removeProperty('--action-radius');
    button.style.removeProperty('--action-inset');
  }

  return finish;
}

function showSuccess(button, bounds, appearance, isInput) {
  const { top, right, bottom, left } = button.getBoundingClientRect();
  if (button.isConnected && bottom > 0 && right > 0 && top < window.innerHeight && left < window.innerWidth) {
    button.dataset.actionState = 'success';
    if (isInput) button.value = '✓';
    return;
  }

  // A visit can replace the button or scroll it out of view before reporting success.
  const indicator = document.createElement('span');
  indicator.className = 'action-feedback-result';
  indicator.dataset.actionState = 'success';
  indicator.setAttribute('aria-hidden', 'true');
  Object.assign(indicator.style, appearance);
  indicator.style.setProperty('--action-size', `${Math.min(bounds.width, bounds.height)}px`);
  indicator.style.setProperty('--action-left', `${bounds.left + bounds.width / 2}px`);
  indicator.style.setProperty('--action-top', `${bounds.top + bounds.height / 2}px`);
  document.body.append(indicator);
  return indicator;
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

function pageSucceeded({ props } = {}) {
  return Boolean(props && !Object.keys(props.errors ?? {}).length && !props.flash?.error
    && (!props.flash?.warning || props.flash?.success));
}

document.addEventListener('inertia:start', ({ detail: { visit } }) => {
  if (!isMutation(visit.method)) return;
  const finish = trackCurrentButton();
  if (!finish) return;

  inertiaActions.set(visit, finish);
  const onSuccess = visit.onSuccess;
  visit.onSuccess = page => {
    finish(pageSucceeded(page));
    return onSuccess?.(page);
  };
});

document.addEventListener('inertia:finish', ({ detail: { visit } }) => {
  inertiaActions.get(visit)?.();
  inertiaActions.delete(visit);
});

function actionSucceeded({ config, data, headers, status }) {
  return status >= 200 && status < 300 && !config.signal?.aborted
    && !headers.get('Content-Type')?.includes('text/html')
    && data?.success !== false && data?.ok !== false && !data?.error && !Object.keys(data?.errors ?? {}).length;
}

export function trackAxiosActions(axios) {
  const actions = new WeakMap();
  axios.interceptors.request.use(config => {
    const finish = trackCurrentButton();
    if (finish) actions.set(config, finish);
    return config;
  }, undefined, {
    synchronous: true,
    runWhen: config => isMutation(config.method) && !config.headers.get('X-Inertia'),
  });

  axios.interceptors.response.use(response => {
    const { config } = response;
    const finish = actions.get(config);
    if (finish) {
      actions.delete(config);
      finish(actionSucceeded(response), config.signal);
    }
    return response;
  }, error => {
    const { config } = error;
    actions.get(config)?.();
    actions.delete(config);
    return Promise.reject(error);
  });
}

export async function fetchWithActionFeedback(url, options) {
  const finish = isMutation(options?.method) ? trackCurrentButton() : undefined;
  try {
    const response = await fetch(url, options);
    finish?.(response.ok && !response.redirected, options?.signal);
    return response;
  } catch (error) {
    finish?.();
    throw error;
  }
}
