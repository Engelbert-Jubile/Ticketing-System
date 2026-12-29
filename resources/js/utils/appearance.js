export const normalizeAppearance = value => value === 'glassy' ? 'glassy' : 'default';
export function normalizeThemePreferences(value) {
  return {
    appearance: normalizeAppearance(value?.appearance),
    color_mode: value?.color_mode === 'dark' ? 'dark' : 'light',
    ...(value?.reduced_motion === true ? { reduced_motion: true } : {}),
  };
}
export function themeStorageKey(userId) {
  const id = Number(userId);
  return Number.isSafeInteger(id) && id > 0 ? `tickora:theme:user:${id}` : null;
}
export function cacheThemePreferences(userId, preferences, storage) {
  const key = themeStorageKey(userId);
  if (!key) return;
  try { (storage ?? window.localStorage).setItem(key, JSON.stringify(normalizeThemePreferences(preferences))); } catch { /* The database remains the source of truth. */ }
}
export function applyThemePreferences(preferences, root = document.documentElement) {
  const value = normalizeThemePreferences(preferences);
  root.dataset.appearance = value.appearance;
  root.classList.toggle('dark', value.color_mode === 'dark');
  root.classList.toggle('light', value.color_mode === 'light');
  root.style.colorScheme = value.color_mode;
  const hadReducedMotion = root.dataset.reducedMotion === 'true';
  if (value.reduced_motion) root.dataset.reducedMotion = 'true';
  else delete root.dataset.reducedMotion;
  if (hadReducedMotion !== Boolean(value.reduced_motion)) {
    window.dispatchEvent(new Event('tickora:motion-updated'));
  }
  return value;
}

export function prefersReducedMotion({ respectAccount = true } = {}) {
  return (respectAccount && document.documentElement.dataset.reducedMotion === 'true')
    || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

let activeThemeWipe;

export function startThemeWipe(trigger, updateTheme) {
  activeThemeWipe?.skipTransition();

  if (!trigger || !document.startViewTransition || prefersReducedMotion()) {
    updateTheme();
    return;
  }

  const root = document.documentElement;
  const { left, top, width, height } = trigger.getBoundingClientRect();
  const x = left + width / 2;
  const y = top + height / 2;
  const radius = Math.ceil(Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y)));

  root.setAttribute('data-theme-wipe', '');
  root.style.setProperty('--theme-wipe-origin', `${x}px ${y}px`);
  root.style.setProperty('--theme-wipe-radius', `${radius}px`);

  const transition = document.startViewTransition(updateTheme);
  activeThemeWipe = transition;

  const clearWipe = () => {
    if (activeThemeWipe !== transition) return;
    activeThemeWipe = undefined;
    root.removeAttribute('data-theme-wipe');
    root.style.removeProperty('--theme-wipe-origin');
    root.style.removeProperty('--theme-wipe-radius');
  };

  transition.ready.catch(() => {});
  transition.finished.then(clearWipe, clearWipe);
  return transition;
}
