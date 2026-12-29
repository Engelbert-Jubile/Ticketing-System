<template>
  <Teleport to="body">
    <div ref="root" class="quick-access" :class="{ 'is-open': open }" @keydown.esc="closeFromKeyboard" @focusout="closeOnFocusOut">
      <svg class="quick-access__filter" width="0" height="0" aria-hidden="true" focusable="false">
        <defs>
          <filter :id="filterId" x="-15%" y="-15%" width="130%" height="130%" color-interpolation-filters="sRGB">
            <feGaussianBlur in="SourceGraphic" stdDeviation="5" />
            <feColorMatrix type="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 20 -8" />
          </filter>
        </defs>
      </svg>
      <div class="quick-access__shapes" :style="{ filter: `url(#${filterId})` }" aria-hidden="true">
        <span class="quick-access__shape quick-access__shape--panel"></span>
        <span class="quick-access__shape quick-access__shape--launcher"></span>
        <span class="quick-access__shape quick-access__shape--drop"></span>
        <span class="quick-access__shape quick-access__shape--drop quick-access__shape--small"></span>
      </div>

      <button
        ref="launcher"
        type="button"
        class="quick-access__launcher"
        :aria-controls="panelId"
        :aria-expanded="open"
        @click="open = !open"
      >
        <span>{{ label }}</span>
        <span class="quick-access__mark" aria-hidden="true">
          <span class="material-icons quick-access__bolt">bolt</span>
          <span class="material-icons quick-access__close">close</span>
        </span>
      </button>

      <nav :id="panelId" class="quick-access__panel" :aria-label="label" :inert="!open" data-lenis-prevent>
        <ul class="quick-access__list" role="list">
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

defineProps({
  label: { type: String, required: true },
  shortcuts: { type: Array, required: true },
  viewTransition: { type: Function, required: true },
})

const panelId = useId()
const filterId = `${panelId}-gooey`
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
  --launcher-size: 3.25rem;
  --panel-gap: 0.85rem;
  --panel-offset: calc(var(--launcher-size) + var(--panel-gap));
  --safe-right: max(clamp(.85rem, 3vw, 2rem), env(safe-area-inset-right, 0px));
  --safe-bottom: max(clamp(.85rem, 3vw, 2rem), env(safe-area-inset-bottom, 0px));
  --surface: #123e50;
  --foreground: #fff;
  --accent: #a2fbf0;
  --border: #c6ffff35;
  position: fixed;
  right: var(--safe-right);
  bottom: var(--safe-bottom);
  z-index: 35;
  display: grid;
  grid-template: auto var(--launcher-size) / minmax(0, 1fr);
  gap: var(--panel-gap);
  width: min(18rem, calc(100vw - var(--safe-right) - .75rem));
  pointer-events: none;
}

.quick-access__filter,
.quick-access__shapes { position: absolute; pointer-events: none; }

.quick-access__shapes { display: none; inset: 0; }

.quick-access__launcher,
.quick-access__panel {
  position: relative;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--foreground);
  box-shadow: 0 10px 30px -14px #041624bb;
}

.quick-access__launcher {
  grid-area: 2 / 1;
  z-index: 1;
  justify-self: end;
  display: flex;
  align-items: center;
  gap: .65rem;
  padding: 0 .45rem 0 1rem;
  border-radius: 999px;
  font-size: .875rem;
  font-weight: 700;
  pointer-events: auto;
}

.quick-access__launcher:is(:hover, :focus-visible) { border-color: var(--accent); }
.quick-access__launcher:focus-visible { outline: 2px solid #2e8084; outline-offset: 3px; }

.quick-access__mark {
  display: grid;
  width: 2.25rem;
  aspect-ratio: 1;
  place-items: center;
  border-radius: 50%;
  background: var(--accent);
  color: #10384a;
}

.quick-access__mark > .material-icons { grid-area: 1 / 1; font-size: 1.3rem; }
.quick-access__close, .is-open .quick-access__bolt { opacity: 0; }
.is-open .quick-access__close { opacity: 1; }

.quick-access__panel {
  grid-area: 1 / 1;
  max-height: max(4rem, calc(100vh - var(--safe-bottom) - var(--panel-offset) - 5.5rem));
  max-height: max(4rem, calc(100dvh - var(--safe-bottom) - var(--panel-offset) - 5.5rem));
  overflow-y: auto;
  overscroll-behavior: contain;
  visibility: hidden;
  border-radius: 1.25rem;
}

.is-open .quick-access__panel { pointer-events: auto; visibility: visible; }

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
  .quick-access {
    --popup-duration: 440ms;
    --popup-transform: translateY(calc(var(--panel-gap) + var(--launcher-size) / 2)) scale(.06);
  }

  .quick-access.is-open { --popup-transform: translateY(0) scale(1); }

  .quick-access__shapes { display: block; }

  .quick-access__shape {
    position: absolute;
    background: var(--surface);
  }

  .quick-access__shape--panel {
    inset: 0 0 var(--panel-offset);
    border-radius: 1.25rem;
  }

  .quick-access__shape--panel,
  .quick-access__panel {
    transform: var(--popup-transform);
    transform-origin: calc(100% - var(--launcher-size) / 2) bottom;
    transition: transform var(--popup-duration) var(--ease-smooth);
  }

  .quick-access__panel {
    transition: transform var(--popup-duration) var(--ease-smooth), visibility 0s var(--popup-duration);
  }

  .is-open .quick-access__panel { transition-delay: 0s; }

  .quick-access__list {
    opacity: 0;
    transition: opacity 140ms ease;
  }

  .is-open .quick-access__list {
    opacity: 1;
    transition-delay: calc(var(--popup-duration) / 3);
  }

  .is-open .quick-access__list:focus-within { transition: none; }

  .quick-access__shape--launcher,
  .quick-access__shape--drop { aspect-ratio: 1; border-radius: 50%; }

  .quick-access__shape--launcher { right: 0; bottom: 0; width: var(--launcher-size); }

  .quick-access__shape--drop {
    --drop-size: 1.85rem;
    --drop-delay: 30ms;
    --drop-travel: -4.25rem;
    right: calc((var(--launcher-size) - var(--drop-size)) / 2);
    bottom: calc((var(--launcher-size) - var(--drop-size)) / 2);
    width: var(--drop-size);
    transition: transform calc(var(--popup-duration) - var(--drop-delay)) var(--ease-smooth) var(--drop-delay);
  }

  .quick-access__shape--small { --drop-size: 1.3rem; --drop-delay: 95ms; --drop-travel: -3.75rem; }
  .is-open .quick-access__shape--drop { transform: translateY(var(--drop-travel)); }

  .quick-access__launcher,
  .quick-access__link { transition: background-color 180ms ease, border-color 180ms ease; }

  .quick-access__mark > .material-icons { transition: opacity 180ms ease, transform 240ms var(--ease-smooth); }
  .quick-access__close { transform: scale(.75) rotate(-35deg); }
  .is-open .quick-access__close { transform: none; }
  .is-open .quick-access__bolt { transform: scale(.75) rotate(35deg); }
}

html[data-reduced-motion] .quick-access__shapes { display: none; }
</style>
