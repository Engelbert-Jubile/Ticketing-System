<template>
  <header class="flex flex-wrap items-center justify-between" :class="icon || $slots.content ? ['menu-page-header', { 'menu-page-header--dashboard': dashboard, 'menu-page-header--hover': !staticColors }] : 'gap-3'" :data-workspace="workspace || activeWorkspace">
    <div v-if="icon || $slots.content" class="menu-page-art" aria-hidden="true"></div>
    <slot v-if="$slots.content" name="content" />
    <div v-else class="menu-page-copy min-w-0">
      <p v-if="date" class="menu-page-date">
        <span class="material-icons" aria-hidden="true">calendar_today</span>{{ date }}
      </p>
      <span v-if="icon" aria-hidden="true" class="material-icons menu-page-icon">{{ icon }}</span>
      <div class="menu-page-details min-w-0">
        <h1 class="menu-page-title min-w-0 break-words text-2xl font-bold">{{ title }}</h1>
        <p v-if="description" class="menu-page-description text-sm text-slate-500 dark:text-slate-300">{{ description }}</p>
        <div v-if="$slots.summary" class="menu-page-summary"><slot name="summary" /></div>
      </div>
    </div>
    <slot />
  </header>
</template>

<script setup>
import { inject } from 'vue'

const activeWorkspace = inject('menuHeaderWorkspace', 'ticket')

defineProps({
  title: String,
  description: String,
  icon: String,
  workspace: String,
  date: String,
  dashboard: Boolean,
  staticColors: Boolean,
})
</script>

<style scoped>
.menu-page-header {
  --hero-start: #131a38;
  --hero-end: #302653;
  --hero-glow: #594ca2;
  --hero-ring: #c0b6ff;
  position: relative;
  isolation: isolate;
  gap: .75rem 1.25rem;
  padding: .875rem clamp(1rem, 2.2vw, 1.5rem);
  border: 1px solid #ffffff15;
  border-radius: 1rem;
  background: radial-gradient(ellipse at 91% -8%, var(--hero-glow), transparent 67%), linear-gradient(120deg, var(--hero-start), var(--hero-end));
  color: #fff;
  box-shadow: 0 9px 20px -16px var(--hero-start);
}
.menu-page-header--dashboard {
  min-height: 12.25rem;
  gap: 1.4rem 2rem;
  padding: clamp(1.35rem, 3.2vw, 2.4rem);
  border-radius: 1.5rem;
  box-shadow: 0 16px 30px -22px var(--hero-start);
}
.menu-page-header[data-workspace='task'] {
  --hero-start: #102a34;
  --hero-end: #123c3c;
  --hero-glow: #247468;
  --hero-ring: #8ae5d2;
}
.menu-page-header[data-workspace='project'] {
  --hero-start: #2d2028;
  --hero-end: #512f25;
  --hero-glow: #945030;
  --hero-ring: #ffc28e;
}
.menu-page-art {
  position: absolute;
  inset: 0;
  z-index: -1;
  overflow: hidden;
  border-radius: inherit;
  pointer-events: none;
}
.menu-page-art::before, .menu-page-header--hover .menu-page-art::after {
  position: absolute;
  z-index: -1;
  content: '';
  pointer-events: none;
}
.menu-page-art::before {
  right: -6rem;
  top: -20rem;
  width: min(75%, 43rem);
  aspect-ratio: 1;
  border: 1px solid #ffffff26;
  border-radius: 50%;
  box-shadow: 0 0 0 2.7rem #ffffff0b, 0 0 0 5.7rem #ffffff08;
}
.menu-page-header--hover .menu-page-art::after {
  inset: 0;
  background: radial-gradient(ellipse at 90% 0%, color-mix(in srgb, var(--hero-ring) 18%, transparent), transparent 70%);
  opacity: 0;
  transition: opacity .2s ease;
}
.menu-page-header--hover:is(:hover, :focus-within) .menu-page-art::after { opacity: 1; }
.menu-page-header .menu-page-copy {
  display: flex;
  gap: .75rem;
  align-items: center;
}
.menu-page-header--dashboard .menu-page-copy {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  grid-template-areas: 'date date' 'icon title' 'description description' 'summary summary';
  gap: 0 clamp(.8rem, 3vw, 1.25rem);
}
.menu-page-header--dashboard .menu-page-details { display: contents; }
.menu-page-header .menu-page-title {
  grid-area: title;
  color: #fff;
  font-size: clamp(1.25rem, 2.2vw, 1.55rem);
  line-height: 1.2;
  letter-spacing: -.025em;
}
.menu-page-header--dashboard .menu-page-title { font-size: clamp(1.8rem, 3.7vw, 2.85rem); font-weight: 750; letter-spacing: -.045em; line-height: 1.08; }
.menu-page-icon {
  grid-area: icon;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 2.5rem;
  aspect-ratio: 1;
  border-radius: .75rem;
  border: 1px solid #ffffff29;
  background: #ffffff14;
  color: var(--hero-ring);
  font-size: 1.25rem;
}
.menu-page-header--dashboard .menu-page-icon { width: clamp(2.7rem, 6vw, 3.5rem); border-radius: 1rem; font-size: 1.5rem; }
.menu-page-header .menu-page-description { grid-area: description; margin-top: .15rem; color: #e3e6f5; font-size: .8125rem; line-height: 1.4; }
.menu-page-header--dashboard .menu-page-description { margin: .7rem 0 0; font-size: .92rem; line-height: 1.5; }
.menu-page-summary { grid-area: summary; }
.menu-page-date {
  grid-area: date;
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  margin: 0 0 .75rem;
  padding: .32rem .65rem;
  border: 1px solid #ffffff24;
  border-radius: 2rem;
  background: #ffffff0d;
  color: #eef0f9;
  font-size: .76rem;
}
.menu-page-date .material-icons { color: var(--hero-ring); font-size: .9rem; }
.menu-page-header :deep(.menu-page-action) {
  display: inline-flex;
  min-height: 2.5rem;
  align-items: center;
  justify-content: center;
  gap: .5rem;
  border: 1px solid transparent;
  border-radius: .75rem;
  padding: .5rem .85rem;
  color: var(--hero-start);
  background: #fff;
  font-size: .875rem;
  font-weight: 600;
}
.menu-page-header--hover :deep(.menu-page-action:hover:not(:disabled)) { background-color: color-mix(in srgb, var(--hero-ring) 30%, #fff); }
.menu-page-header :deep(.menu-page-action:focus-visible) { outline: 2px solid #fff; outline-offset: 3px; }
@media (max-width: 540px) { .menu-page-header--dashboard { gap: 1rem; } }
@media (max-width: 375px) { .menu-page-header--dashboard .menu-page-copy { align-items: start; } }
@media (prefers-reduced-motion: reduce) {
  .menu-page-header--hover .menu-page-art::after { transition: none; }
}
</style>
