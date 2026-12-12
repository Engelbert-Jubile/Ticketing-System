<template>
  <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 lg:px-6">
    <MenuPageHeader :icon="headerIcon" :title="heading" :description="subtitle">
      <div class="flex flex-wrap items-center gap-2">
        <slot name="controls" />
        <Link :href="reportUrl" :class="headerIcon ? 'menu-page-action' : buttonClass">
          <span class="material-icons !text-base" aria-hidden="true">list</span>
          {{ reportLabel || $t('nav.ticketsReport') }}
        </Link>
        <button type="button" :class="headerIcon ? 'menu-page-action disabled:opacity-60' : buttonClass" :disabled="busy" @click="$emit('refresh')">
          <span class="material-icons !text-base" aria-hidden="true">{{ busy ? 'hourglass_top' : 'refresh' }}</span>
          {{ $t('Segarkan') }}
        </button>
      </div>
    </MenuPageHeader>
    <slot name="filters" />
    <section class="overflow-x-auto rounded-3xl border border-slate-200 bg-white/80 shadow-sm dark:border-slate-700 dark:bg-slate-900/70"
      tabindex="0" role="region" :aria-label="heading" :aria-busy="busy">
      <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-700">
        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
          <tr>
            <th scope="col" class="px-4 py-2 text-left">#</th>
            <th scope="col" class="px-4 py-2 text-left">{{ $t('Judul') }}</th>
            <th scope="col" class="px-4 py-2 text-left">{{ $t('Deskripsi') }}</th>
            <th scope="col" class="px-4 py-2 text-left">Status</th>
            <th v-if="showDeadline" scope="col" class="px-4 py-2 text-left">{{ $t('Deadline') }}</th>
            <th scope="col" class="px-4 py-2 text-left">{{ $t('Updated') }}</th>
            <th scope="col" class="px-4 py-2 text-left">{{ $t('Aksi') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-700 dark:bg-slate-900/60">
          <tr v-for="(item, index) in items" :key="item.id" class="transition hover:bg-slate-50 dark:hover:bg-slate-800/50">
            <td class="px-4 py-3 text-xs text-slate-500">{{ firstRow + index }}</td>
            <td class="min-w-40 px-4 py-3 font-medium">
              <Link :href="item.links.show" class="break-words text-blue-600 hover:underline dark:text-blue-400">{{ item.title }}</Link>
              <p v-if="item.number" class="text-xs text-slate-500 dark:text-slate-400">{{ item.number }}</p>
              <p v-if="item.priority" class="text-xs text-slate-500 dark:text-slate-400">{{ $t('Prioritas') }} · {{ $t(formatStatusLabel(item.priority)) }}</p>
            </td>
            <td class="min-w-40 px-4 py-3 text-slate-600 dark:text-slate-300">
              <span class="line-clamp-2 break-words">{{ item.description || '—' }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
              <StatusPill :status="item.status" :label="item.status_label" size="sm" />
            </td>
            <td v-if="showDeadline" class="whitespace-nowrap px-4 py-3"
              :class="item.overdue ? 'font-semibold text-rose-700 dark:text-rose-400' : 'text-slate-600 dark:text-slate-300'">
              {{ item.due_display || '—' }}
            </td>
            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ item.updated_diff || '—' }}</td>
            <td class="px-4 py-3">
              <div class="flex flex-wrap items-center gap-2">
                <Link :href="item.links.show" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t('Detail') }}</Link>
                <slot name="actions" :item="item" />
              </div>
            </td>
          </tr>
          <tr v-if="!items.length">
            <td :colspan="showDeadline ? 7 : 6" class="px-4 py-6 text-center text-slate-500">{{ emptyMessage }}</td>
          </tr>
        </tbody>
      </table>
    </section>
    <nav v-if="pagination?.links?.length > 3" class="flex flex-wrap justify-end gap-2" :aria-label="$t('Halaman')">
      <template v-for="(link, index) in pagination.links" :key="index">
        <span v-if="link.active" aria-current="page" class="rounded-xl bg-teal-700 px-3 py-1.5 text-sm text-white">{{ link.label }}</span>
        <Link v-else-if="link.url" :href="link.url" :class="buttonClass" preserve-scroll>
          {{ index === 0 ? $t('Sebelumnya') : index === pagination.links.length - 1 ? $t('Berikutnya') : link.label }}
        </Link>
        <span v-else-if="link.label === '...'" class="px-2 py-1.5 text-sm" aria-hidden="true">…</span>
      </template>
    </nav>
  </div>
</template>

<script setup>
import MenuPageHeader from './MenuPageHeader.vue'
import { Link } from '@inertiajs/vue3'
import StatusPill from './StatusPill.vue'
import { formatStatusLabel } from '../utils/statusTheme'

defineProps({
  heading: { type: String, required: true },
  headerIcon: String,
  subtitle: String,
  emptyMessage: String,
  reportUrl: String,
  reportLabel: String,
  items: { type: Array, default: () => [] },
  firstRow: { type: Number, default: 1 },
  pagination: Object,
  showDeadline: Boolean,
  busy: Boolean,
})
defineEmits(['refresh'])

const buttonClass = 'inline-flex items-center gap-2 rounded-xl border border-slate-300 px-3 py-1.5 text-sm text-slate-600 transition hover:bg-slate-100 disabled:opacity-60 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800'
</script>
