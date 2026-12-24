<template>
  <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70 sm:p-6">
    <h2 class="flex items-center gap-2 font-semibold">
      <span class="material-icons text-xl text-indigo-600 dark:text-indigo-300" aria-hidden="true">history</span>
      {{ $t('Riwayat perubahan tiket') }}
    </h2>
    <p v-if="!entries.length" class="mt-3 text-sm text-slate-500 dark:text-slate-400">
      {{ $t('Belum ada perubahan yang tercatat.') }}
    </p>
    <ol v-else class="mt-5 space-y-4">
      <li v-for="entry in entries" :key="entry.key" class="history-entry relative grid grid-cols-[2.25rem_minmax(0,1fr)] items-start gap-3">
        <span class="material-icons z-[1] grid size-9 place-items-center rounded-xl text-lg" :class="entry.iconClass" aria-hidden="true">{{ entry.icon }}</span>
        <article class="min-w-0 space-y-2 rounded-xl border border-slate-200 p-3.5 dark:border-slate-700 dark:bg-slate-800/40">
          <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h3 class="text-sm font-semibold">{{ entry.title }}</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300">
              <span v-if="entry.actor">{{ entry.actor }} · </span>
              <time :datetime="entry.created_at">{{ formatDate(entry.created_at) }}</time>
            </p>
          </header>
          <p class="flex flex-wrap items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
            <template v-if="entry.before">
              <span>{{ entry.before }}</span>
              <span aria-hidden="true">→</span>
            </template>
            <strong>{{ entry.after }}</strong>
          </p>
          <div v-if="entry.note_html" class="prose prose-sm max-w-none break-words dark:prose-invert [&_img]:max-w-full" v-html="entry.note_html"></div>
          <p v-else-if="entry.note" class="whitespace-pre-wrap break-words text-sm text-slate-700 dark:text-slate-200">{{ entry.note }}</p>
          <ul v-if="entry.evidence?.length" class="grid gap-2 pt-1">
            <li v-for="file in entry.evidence" :key="file.id"
              class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-slate-50 px-3 py-2 text-sm dark:bg-slate-900">
              <span class="material-icons text-base text-slate-500" aria-hidden="true">attach_file</span>
              <span class="min-w-0 flex-1 break-all">{{ file.name }}</span>
              <a :href="file.view_url" target="_blank" rel="noopener" class="font-medium text-indigo-700 hover:underline dark:text-indigo-300">{{ $t('Lihat') }}</a>
              <a :href="file.download_url" class="font-medium text-indigo-700 hover:underline dark:text-indigo-300">{{ $t('Unduh') }}</a>
            </li>
          </ul>
        </article>
      </li>
    </ol>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { translateUi as t, uiLocale } from '../i18n'
import { formatStatusLabel } from '../utils/statusTheme'

const props = defineProps({
  confirmations: { type: Array, default: () => [] },
  statusChanges: { type: Array, default: null },
  deadlineChanges: { type: Array, default: () => [] },
  priorityChanges: { type: Array, default: () => [] },
  timeZone: String,
})

const dateFormatter = computed(() => new Intl.DateTimeFormat(uiLocale.value, {
  dateStyle: 'medium',
  timeStyle: 'short',
  timeZone: props.timeZone,
}))
const formatDate = value => value ? dateFormatter.value.format(new Date(value)) : '—'
const label = value => value ? t(formatStatusLabel(value)) : '—'

const entries = computed(() => {
  const statuses = (props.statusChanges ?? props.confirmations).map(entry => ({
    ...entry,
    key: 'status-' + entry.id,
    title: t(entry.number ? (entry.status === 'revision' ? 'Revisi :number' : 'Konfirmasi :number') : 'Perubahan status', { number: entry.number }),
    before: entry.previous_status ? label(entry.previous_status) : '',
    after: label(entry.status),
    icon: 'sync_alt',
    iconClass: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200',
  }))
  const deadlines = props.deadlineChanges.map(entry => ({
    ...entry,
    key: 'deadline-' + entry.id,
    title: t('Perubahan deadline'),
    before: formatDate(entry.previous_due_at),
    after: formatDate(entry.due_at),
    note: entry.reason,
    icon: 'event',
    iconClass: 'bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-200',
  }))
  const priorities = props.priorityChanges.map(entry => ({
    ...entry,
    key: 'priority-' + entry.id,
    title: t('Perubahan prioritas'),
    before: label(entry.previous_priority),
    after: label(entry.priority),
    icon: 'flag',
    iconClass: 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-200',
  }))
  return [...statuses, ...deadlines, ...priorities]
    .sort((a, b) => (Date.parse(b.created_at) || 0) - (Date.parse(a.created_at) || 0) || b.id - a.id)
})
</script>

<style scoped>
.history-entry:not(:last-child)::before {
  @apply absolute bottom-0 left-[1.0625rem] top-8 w-px translate-y-4 bg-slate-200 dark:bg-slate-700;
  content: '';
}
</style>
