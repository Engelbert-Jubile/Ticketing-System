<template>
  <section v-if="deadlineChanges.length" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="font-semibold">{{ $t('Riwayat perubahan deadline') }}</h2>
    <ul class="mt-3 divide-y divide-slate-200 text-sm dark:divide-slate-700">
      <li v-for="entry in deadlineChanges" :key="entry.id" class="space-y-1 py-3">
        <p class="font-medium">
          {{ formatDate(entry.previous_due_at) }} <span aria-hidden="true">→</span> {{ formatDate(entry.due_at) }}
        </p>
        <p class="text-xs text-slate-500">
          <time :datetime="entry.created_at">{{ formatDate(entry.created_at) }}</time>
          <span v-if="entry.actor"> · {{ entry.actor }}</span>
        </p>
        <p v-if="entry.reason" class="whitespace-pre-wrap break-words">
          {{ entry.reason }}
        </p>
      </li>
    </ul>
  </section>

  <section v-if="confirmations.length" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="font-semibold">{{ $t('Bukti konfirmasi') }}</h2>
    <ol class="mt-3 divide-y divide-slate-200 dark:divide-slate-700">
      <li v-for="entry in timeline" :key="entry.id" class="space-y-2 py-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h3 class="text-sm font-semibold">
            {{ $t(entry.status === 'revision' ? 'Revisi :number' : 'Konfirmasi :number', { number: entry.number }) }}
          </h3>
          <p class="text-xs text-slate-500">
            <time :datetime="entry.created_at">{{ formatDate(entry.created_at) }}</time>
            <span v-if="entry.actor"> · {{ entry.actor }}</span>
          </p>
        </div>
        <div v-if="entry.note_html" class="prose prose-sm max-w-none break-words dark:prose-invert [&_img]:max-w-full" v-html="entry.note_html"></div>
        <p v-else-if="entry.note" class="whitespace-pre-wrap break-words text-sm">{{ entry.note }}</p>
        <ul v-if="entry.evidence.length" class="space-y-1 text-sm">
          <li v-for="file in entry.evidence" :key="file.id" class="flex flex-wrap items-center gap-x-2">
            <span class="break-all text-slate-600 dark:text-slate-400">{{ file.name }}</span>
            <a :href="file.view_url" target="_blank" rel="noopener" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t('Lihat') }}</a>
            <a :href="file.download_url" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t('Unduh') }}</a>
          </li>
        </ul>
      </li>
    </ol>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { uiLocale } from '../i18n'

const props = defineProps({
  confirmations: { type: Array, default: () => [] },
  deadlineChanges: { type: Array, default: () => [] },
})

const timeline = computed(() => {
  let revision = 0
  let confirmation = 0
  return props.confirmations.map(entry => ({
    ...entry,
    number: entry.status === 'revision' ? ++revision : ++confirmation,
  }))
})
const dateFormatter = computed(() => new Intl.DateTimeFormat(uiLocale.value, { dateStyle: 'medium', timeStyle: 'short' }))
const formatDate = value => value ? dateFormatter.value.format(new Date(value)) : '—'
</script>
