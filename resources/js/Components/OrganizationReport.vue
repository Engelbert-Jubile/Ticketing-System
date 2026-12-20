<template>
  <section class="organization-report space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:p-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <span class="material-icons grid size-10 place-items-center rounded-xl bg-indigo-50 text-xl text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300" aria-hidden="true">domain</span>
        <div>
          <h2 class="font-bold text-slate-900 dark:text-white">{{ $t('Organization overview') }}</h2>
          <p class="text-xs text-slate-600 dark:text-slate-300">
            <span class="sr-only">{{ formatLocations(1) }}</span>
            <span aria-hidden="true" class="tabular-nums">{{ formatLocations(countProgress) }}</span>
          </p>
        </div>
      </div>
      <slot />
    </header>
    <div class="grid gap-5" :class="{ 'xl:grid-cols-[1fr_2fr]': showStatus }">
      <div v-if="showStatus" class="space-y-3">
        <h3 class="text-sm font-semibold">{{ $t('Status breakdown') }}</h3>
        <div v-for="status in data.statuses" :key="status.key" class="grid grid-cols-[7rem_minmax(0,1fr)_2.5rem] items-center gap-2 text-xs text-slate-700 dark:text-slate-200">
          <span>{{ status.label }}</span>
          <span class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" aria-hidden="true">
            <span class="organization-bar block h-full rounded-full bg-indigo-500" :style="{ width: percentage(status.count, total) + '%' }"></span>
          </span>
          <strong class="text-right tabular-nums">{{ number(status.count) }}</strong>
        </div>
      </div>
      <div v-if="locations.length" class="report-table-scroll rounded-xl border border-slate-200 dark:border-slate-700" tabindex="0" :aria-label="$t('Activity by unit and plant')">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-200">
            <tr>
              <th scope="col" class="p-3 text-left">{{ $t('Unit / Plant') }}</th>
              <th scope="col" class="p-3 text-right">{{ $t('Total items') }}</th>
              <th v-for="column in columns" :key="column.key" scope="col" class="p-3 text-right">{{ $t(column.label) }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="row in locations" :key="row.name + row.kind" class="odd:bg-slate-50/60 dark:odd:bg-slate-800/35">
              <th scope="row" class="min-w-36 p-3 text-left font-semibold">
                {{ row.name }}
                <span v-if="row.kind !== 'unknown'" class="block text-xs font-normal text-slate-500 dark:text-slate-300">{{ $t(row.kind === 'plant' ? 'Plant' : 'Unit') }}</span>
              </th>
              <td class="p-3 text-right tabular-nums">{{ number(row.total) }}</td>
              <td v-for="column in columns" :key="column.key" class="p-3 text-right tabular-nums">{{ column.render(row) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="rounded-xl bg-slate-50 p-5 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-200">
        {{ $t('No activity to compare yet. Check the filters or choose another workspace.') }}
      </p>
    </div>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { translateUi, uiLocale } from '@/i18n'

const props = defineProps({
  data: { type: Object, required: true },
  countProgress: { type: Number, default: 1 },
  showStatus: Boolean,
})
const locations = computed(() => props.data.locations ?? [])
const total = computed(() => locations.value.reduce((sum, location) => sum + location.total, 0))
const formatter = computed(() => new Intl.NumberFormat(uiLocale.value))
const number = value => formatter.value.format(value)
const unitCount = computed(() => locations.value.filter(row => row.kind === 'unit').length)
const plantCount = computed(() => locations.value.filter(row => row.kind === 'plant').length)
const formatLocations = progress => translateUi(':units units · :plants plants', {
  units: number(Math.round(unitCount.value * progress)),
  plants: number(Math.round(plantCount.value * progress)),
})
const percentage = (value, all) => all ? Math.round(value * 100 / all) : 0
const columns = computed(() => props.data.sla
  ? Object.entries({ met: 'SLA met', pending: 'In Progress', breached: 'SLA breached', missing: 'SLA not set' })
    .map(([key, label]) => ({ key, label, render: row => number(row.sla?.[key] ?? 0) }))
  : [
      { key: 'active', label: 'Active', render: row => number(row.active) },
      { key: 'done', label: 'Completed', render: row => number(row.done) },
      { key: 'rate', label: 'Completion rate', render: row => percentage(row.done, row.total) + '%' },
    ])
</script>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
  .organization-report { animation: enter .36s ease-out both }
  .organization-bar { animation: fill .55s ease-out both; transform-origin: left }
}
@keyframes enter { from { opacity: 0; transform: translateY(8px) } }
@keyframes fill { from { transform: scaleX(0) } }
</style>
