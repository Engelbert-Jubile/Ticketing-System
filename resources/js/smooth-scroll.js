import Lenis from 'lenis';
import 'lenis/dist/lenis.css';

const lenis = new Lenis({
  autoRaf: true,
  autoToggle: true,
  allowNestedScroll: true,
  anchors: true,
  stopInertiaOnNavigate: true,
  prevent: element => element.matches('dialog, [role="dialog"], textarea, select, [contenteditable]:not([contenteditable="false"])'),
});

export function scrollToTop() {
  lenis.scrollTo(0, { immediate: true, force: true });
}

const resetScroll = () => lenis.reset();
document.addEventListener('inertia:navigate', resetScroll);
document.addEventListener('livewire:navigating', resetScroll);

if (import.meta.hot) {
  import.meta.hot.dispose(() => {
    document.removeEventListener('inertia:navigate', resetScroll);
    document.removeEventListener('livewire:navigating', resetScroll);
    lenis.destroy();
  });
}
