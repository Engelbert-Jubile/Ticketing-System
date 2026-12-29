import Lenis from 'lenis';
import 'lenis/dist/lenis.css';
import { prefersReducedMotion } from './utils/appearance';

const options = {
  autoRaf: true,
  autoToggle: true,
  allowNestedScroll: true,
  anchors: true,
  stopInertiaOnNavigate: true,
  prevent: element => element.matches('dialog, [role="dialog"], textarea, select, [contenteditable]:not([contenteditable="false"])'),
};

let lenis;
const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
function syncSmoothScroll() {
  if (prefersReducedMotion()) {
    lenis?.destroy();
    lenis = undefined;
  } else {
    lenis ??= new Lenis(options);
  }
}
syncSmoothScroll();
window.addEventListener('tickora:motion-updated', syncSmoothScroll);
motionPreference.addEventListener('change', syncSmoothScroll);

export function scrollToTop() {
  if (lenis) lenis.scrollTo(0, { immediate: true, force: true });
  else window.scrollTo({ top: 0, behavior: 'instant' });
}

const resetScroll = () => lenis?.reset();
document.addEventListener('inertia:navigate', resetScroll);
document.addEventListener('livewire:navigating', resetScroll);

if (import.meta.hot) {
  import.meta.hot.dispose(() => {
    document.removeEventListener('inertia:navigate', resetScroll);
    document.removeEventListener('livewire:navigating', resetScroll);
    window.removeEventListener('tickora:motion-updated', syncSmoothScroll);
    motionPreference.removeEventListener('change', syncSmoothScroll);
    lenis?.destroy();
  });
}
