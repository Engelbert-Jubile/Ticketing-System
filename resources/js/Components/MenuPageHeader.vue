<template>
  <header class="flex flex-wrap items-center justify-between" :class="icon ? 'menu-page-header gap-5 rounded-3xl px-5 py-6 sm:px-8 sm:py-8' : 'gap-3'">
    <div :class="icon ? 'flex min-w-0 items-start gap-3 sm:items-center sm:gap-5' : undefined">
      <span v-if="icon" aria-hidden="true" class="material-icons menu-page-icon h-11 w-11 shrink-0 rounded-2xl text-2xl sm:h-14 sm:w-14 sm:text-3xl">{{ icon }}</span>
      <div class="min-w-0">
        <h1 class="menu-page-heading break-words font-bold" :class="icon ? 'text-2xl tracking-tight sm:text-3xl' : 'text-2xl'">{{ title }}</h1>
        <p v-if="description" class="menu-page-description text-sm text-slate-500 dark:text-slate-300" :class="icon ? 'mt-1.5 leading-6' : undefined">{{ description }}</p>
        <slot name="summary" />
      </div>
    </div>
    <slot />
  </header>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: String,
  icon: String,
})
</script>

<style scoped>
.menu-page-header {
  background-color: #244948;
  background-image: linear-gradient(112deg, rgb(10 28 32 / 67%), transparent 70%), radial-gradient(ellipse at 87% 0%, rgb(113 196 176 / 24%), transparent 72%);
  color: #fff;
  transition: background-color .2s ease;
}
.menu-page-header:is(:hover, :focus-within) { background-color: #2d5853; }
.menu-page-header .menu-page-heading, .menu-page-icon { color: #fff; }
.menu-page-header .menu-page-description { color: #e0f5ee; }
.menu-page-icon { display: grid; place-items: center; border: 1px solid rgb(255 255 255 / 26%); background: rgb(255 255 255 / 12%); }
.menu-page-header :deep(.menu-page-action) {
  display: inline-flex;
  min-height: 2.5rem;
  align-items: center;
  justify-content: center;
  gap: .5rem;
  border: 1px solid transparent;
  border-radius: .75rem;
  padding: .5rem .85rem;
  color: #13443e;
  background: #fff;
  font-size: .875rem;
  font-weight: 600;
}
.menu-page-header :deep(.menu-page-action:hover:not(:disabled)) { background-color: #e0f5ee; }
.menu-page-header :deep(.menu-page-action:focus-visible) { outline: 2px solid #fff; outline-offset: 3px; }
@media (prefers-reduced-motion: reduce) {
  .menu-page-header { transition: none; }
}
</style>
