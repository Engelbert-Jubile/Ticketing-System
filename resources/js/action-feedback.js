import { prefersReducedMotion } from './utils/appearance';

const controlSelector = 'button, input[type="submit"], [role="button"]';
const submitSelector = 'button:not([type]):enabled, button[type="submit"]:enabled, input[type="submit"]:enabled';
const mutationMethods = new Set(['post', 'put', 'patch', 'delete']);
const pendingButtons = new WeakMap();
const inertiaActions = new WeakMap();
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
  if (!button?.isConnected || button.dataset.actionFeedback === 'off') return;
  if (pendingButtons.has(button)) return pendingButtons.get(button);

  const bounds = button.getBoundingClientRect();
  const { width, height } = bounds;
  if (width === 0 || height === 0) return;

  const { position, borderRadius, backgroundColor, backgroundImage, color } = getComputedStyle(button);
  const ownsBusy = !button.hasAttribute('aria-busy');
  const startedAt = performance.now();
  const isInput = button.tagName === 'INPUT';
  const initialValue = isInput ? button.value : '';

  let completion;
  const finish = (succeeded = false, signal) => {
    completion ??= complete(succeeded, signal);
    return completion;
  };
  pendingButtons.set(button, finish);
  button.toggleAttribute('data-action-static', position === 'static');
  button.style.setProperty('--action-width', `${width}px`);
  button.style.setProperty('--action-height', `${height}px`);
  button.style.setProperty('--action-radius', borderRadius);
  button.style.setProperty('--action-inset', `${Math.max(0, (width - height) / 2)}px`);
  button.dataset.actionState = 'loading';
  if (ownsBusy) button.setAttribute('aria-busy', 'true');

  async function complete(succeeded, signal) {
    if (succeeded && !document.hidden && !signal?.aborted) {
      const reduceMotion = prefersReducedMotion({ respectAccount: button.dataset.actionFeedback !== 'system-motion' });
      const remaining = 220 - (performance.now() - startedAt);
      if (remaining > 0 && !reduceMotion) {
        await wait(remaining);
      }
      if (!signal?.aborted) {
        const indicator = showSuccess(button, bounds, { backgroundColor, backgroundImage, color }, ownsBusy, isInput);
        await wait(640);
        indicator?.remove();
        if (!indicator && button.isConnected && !isInput && !reduceMotion && !signal?.aborted) {
          button.dataset.actionState = 'restoring';
          await wait(180);
        }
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
  }

  return finish;
}

function showSuccess(button, bounds, appearance, ownsBusy, isInput) {
  const { top, right, bottom, left } = button.getBoundingClientRect();
  if (button.isConnected && bottom > 0 && right > 0 && top < window.innerHeight && left < window.innerWidth) {
    button.dataset.actionState = 'success';
    if (ownsBusy) button.setAttribute('aria-busy', 'false');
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
  const finish = trackButton(currentButton);
  if (!finish) return;

  inertiaActions.set(visit, finish);
  const onSuccess = visit.onSuccess;
  visit.onSuccess = async page => {
    await finish(pageSucceeded(page));
    return onSuccess?.(page);
  };
});

document.addEventListener('inertia:finish', ({ detail: { visit } }) => {
  inertiaActions.get(visit)?.();
  inertiaActions.delete(visit);
});

function actionSucceeded({ config, data, headers, status }) {
  if (status < 200 || status >= 300) return false;
  if (!config.headers.get('X-Inertia')) {
    return !headers.get('Content-Type')?.includes('text/html')
      && data?.success !== false && data?.ok !== false && !data?.error && !Object.keys(data?.errors ?? {}).length;
  }

  if (!headers.get('X-Inertia')) return false;
  try {
    return pageSucceeded(typeof data === 'string' ? JSON.parse(data) : data);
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

  // If Inertia shares this client, play the check before any page or scroll change.
  axios.interceptors.response.use(async response => {
    const { config } = response;
    const finish = actions.get(config);
    if (finish) {
      actions.delete(config);
      const succeeded = actionSucceeded(response);
      if (succeeded || !config.headers.get('X-Inertia')) {
        await finish(succeeded, config.signal);
      }
    }
    return response;
  }, error => {
    const { config } = error;
    if (!config?.headers.get('X-Inertia')) actions.get(config)?.();
    actions.delete(config);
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
