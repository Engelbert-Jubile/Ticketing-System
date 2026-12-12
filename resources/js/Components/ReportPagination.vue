<template>
  <nav v-if="pagination.last_page > 1" :aria-label="label"
    class="flex flex-wrap items-center justify-end gap-2 rounded-b-[inherit] border-t border-slate-200 p-4 dark:border-slate-700">
    <template v-for="(link, index) in pagination.links" :key="index">
      <span v-if="link.active" aria-current="page" class="rounded-lg border border-indigo-600 bg-indigo-600 px-3 py-1.5 text-sm text-white">
        {{ link.label }}
      </span>
      <a v-else-if="link.url" :href="pageHref(link.url)"
        class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-indigo-600 dark:border-slate-700 dark:text-indigo-300"
        :rel="index === 0 ? 'prev' : index === pagination.links.length - 1 ? 'next' : undefined">
        {{ index === 0 ? $t('Sebelumnya') : index === pagination.links.length - 1 ? $t('Berikutnya') : link.label }}
      </a>
      <span v-else-if="index > 0 && index < pagination.links.length - 1" class="px-1 text-sm text-slate-500 dark:text-slate-300">{{ link.label }}</span>
    </template>
  </nav>
</template>

<script setup>
const props = defineProps({
  pagination: { type: Object, required: true },
  label: { type: String, required: true },
  target: { type: String, required: true },
})

function pageHref(url) {
  const page = new URL(url, window.location.href)
  return `${page.pathname}${page.search}#${props.target}`
}
</script>
