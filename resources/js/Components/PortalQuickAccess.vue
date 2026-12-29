<template>
  <Teleport to="body">
    <div ref="root" class="quick-access gooey-popup" :class="{ 'is-open': open }" @keydown.esc="closeFromKeyboard" @focusout="closeOnFocusOut">
      <GooeyPopupEffect />

      <button
        ref="launcher"
        type="button"
        class="quick-access__launcher gooey-popup__launcher"
        :aria-controls="panelId"
        :aria-expanded="open"
        @click="open = !open"
      >
        <span>{{ label }}</span>
        <span class="quick-access__mark gooey-popup__mark" aria-hidden="true">
          <span class="material-icons gooey-popup__mark--closed">bolt</span>
          <span class="material-icons gooey-popup__mark--open">close</span>
        </span>
      </button>

      <nav :id="panelId" class="quick-access__panel gooey-popup__panel" :aria-label="label" :inert="!open" data-lenis-prevent>
        <ul class="quick-access__list gooey-popup__content" role="list">
          <li v-for="shortcut in shortcuts" :key="shortcut.key">
            <Link :href="shortcut.href" :view-transition="viewTransition" class="quick-access__link">
              <span class="material-icons quick-access__link-icon" aria-hidden="true">{{ shortcut.icon }}</span>
              <span class="quick-access__label">{{ shortcut.label }}</span>
              <span class="material-icons quick-access__arrow" aria-hidden="true">arrow_forward</span>
            </Link>
          </li>
        </ul>
      </nav>
    </div>
  </Teleport>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { onBeforeUnmount, onMounted, ref, useId } from 'vue'
import GooeyPopupEffect from './GooeyPopupEffect.vue'

defineProps({
  label: { type: String, required: true },
  shortcuts: { type: Array, required: true },
  viewTransition: { type: Function, required: true },
})

const panelId = useId()
const open = ref(false)
const root = ref(null)
const launcher = ref(null)

function closeFromKeyboard(event) {
  if (!open.value) return

  event.preventDefault()
  event.stopPropagation()
  open.value = false
  launcher.value?.focus()
}

function closeOnFocusOut(event) {
  if (event.relatedTarget && !root.value?.contains(event.relatedTarget)) open.value = false
}

function closeOnPointerDown(event) {
  if (open.value && !root.value?.contains(event.target)) open.value = false
}

onMounted(() => document.addEventListener('pointerdown', closeOnPointerDown))
onBeforeUnmount(() => document.removeEventListener('pointerdown', closeOnPointerDown))
</script>

<style scoped>
.quick-access {
  --gooey-launcher-size: 3.25rem;
  --gooey-gap: .85rem;
  --gooey-radius: 1.25rem;
  --gooey-surface: #123e50;
  --safe-right: max(clamp(.85rem, 3vw, 2rem), env(safe-area-inset-right, 0px));
  --safe-bottom: max(clamp(.85rem, 3vw, 2rem), env(safe-area-inset-bottom, 0px));
  --foreground: #fff;
  --accent: #a2fbf0;
  --border: #c6ffff35;
  position: fixed;
  right: var(--safe-right);
  bottom: var(--safe-bottom);
  z-index: 35;
  display: grid;
  grid-template: auto var(--gooey-launcher-size) / minmax(0, 1fr);
  gap: var(--gooey-gap);
  width: min(18rem, calc(100vw - var(--safe-right) - .75rem));
}

.quick-access__launcher,
.quick-access__panel {
  border: 1px solid var(--border);
  background: var(--gooey-surface);
  color: var(--foreground);
  box-shadow: 0 10px 30px -14px #041624bb;
}

.quick-access__launcher {
  grid-area: 2 / 1;
  justify-self: end;
  display: flex;
  align-items: center;
  gap: .65rem;
  padding: 0 .45rem 0 1rem;
  border-radius: 999px;
  font-size: .875rem;
  font-weight: 700;
}

.quick-access__launcher:is(:hover, :focus-visible) { border-color: var(--accent); }
.quick-access__launcher:focus-visible { outline: 2px solid #2e8084; outline-offset: 3px; }

.quick-access__mark {
  width: 2.25rem;
  aspect-ratio: 1;
  border-radius: 50%;
  background: var(--accent);
  color: #10384a;
}

.quick-access__mark > .material-icons { font-size: 1.3rem; }

.quick-access__panel {
  grid-area: 1 / 1;
  max-height: max(4rem, calc(100vh - var(--safe-bottom) - var(--gooey-panel-offset) - 5.5rem));
  max-height: max(4rem, calc(100dvh - var(--safe-bottom) - var(--gooey-panel-offset) - 5.5rem));
  overflow-y: auto;
  overscroll-behavior: contain;
  border-radius: var(--gooey-radius);
}

.quick-access__list { display: grid; gap: .25rem; padding: .55rem; }

.quick-access__link {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: .6rem;
  min-height: 2.75rem;
  padding: .35rem .65rem;
  border-radius: .75rem;
  color: var(--foreground);
  font-size: .875rem;
  font-weight: 650;
  text-decoration: none;
}

.quick-access__link:is(:hover, :focus-visible, [data-loading]) { background: #a2fbf026; }
.quick-access__link:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
.quick-access__label { overflow-wrap: anywhere; }
.quick-access__arrow { color: var(--accent); font-size: .95rem; }

.quick-access__link-icon {
  display: grid;
  width: 1.9rem;
  aspect-ratio: 1;
  place-items: center;
  border-radius: .55rem;
  background: #a2fbf022;
  color: var(--accent);
  font-size: 1.05rem;
}

@media (prefers-reduced-motion: no-preference) {
  .quick-access__launcher,
  .quick-access__link { transition: background-color 180ms ease, border-color 180ms ease; }
}
</style>
