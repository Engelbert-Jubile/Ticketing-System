<template>
  <div class="sla-report mx-auto min-w-0 max-w-7xl space-y-5 px-4 py-6 lg:px-6">
    <header class="sla-hero" :data-workspace="type">
      <div class="min-w-0">
        <p class="mb-2 inline-flex items-center gap-2 text-sm font-semibold text-indigo-100">
          <span class="material-icons text-lg" aria-hidden="true">schedule</span>
          {{ typeLabel }}
        </p>
        <h1 class="sla-title">{{ $t('Service Level Agreement Reports') }}</h1>
        <div class="mt-5 flex flex-wrap gap-2">
          <a :href="downloadUrl('csv')" class="sla-export">
            <span class="material-icons text-base" aria-hidden="true">download</span>
            {{ $t('Download CSV') }}
          </a>
          <a :href="downloadUrl('pdf')" class="sla-export">
            <span class="material-icons text-base" aria-hidden="true">picture_as_pdf</span>
            {{ $t('Download PDF') }}
          </a>
        </div>
      </div>

      <div class="sla-attainment">
        <div class="sla-ring" :style="{ '--sla-progress': stats.met_percent ?? 0 }" aria-hidden="true"></div>
        <div>
          <p class="text-sm font-medium text-indigo-100">{{ $t('SLA attainment') }}</p>
          <p class="my-1 text-2xl font-bold tabular-nums">{{ attainment }}</p>
          <p class="text-xs text-indigo-100">{{ $t(':met of :total items met SLA', attainmentCounts) }}</p>
        </div>
      </div>
    </header>

    <section class="sla-metrics grid grid-cols-2 gap-3 lg:grid-cols-5" :aria-label="$t('SLA summary')">
      <div v-for="metric in metrics" :key="metric.key" class="sla-panel flex min-w-0 items-start gap-3 p-3 sm:p-4">
        <span class="sla-metric-icon material-icons" :class="metric.color" aria-hidden="true">{{ metric.icon }}</span>
        <div class="min-w-0">
          <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">{{ $t(metric.label) }}</p>
          <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ formatNumber(stats[metric.key] ?? 0) }}</p>
        </div>
      </div>
    </section>

    <form class="sla-panel sla-filter p-4 sm:p-5" aria-labelledby="sla-filters-title" @submit.prevent="applyFilters">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 id="sla-filters-title" class="inline-flex items-center gap-2 text-base font-semibold">
          <span class="material-icons text-xl text-indigo-600 dark:text-indigo-300" aria-hidden="true">tune</span>
          {{ $t('Report filters') }}
        </h2>
        <div class="flex flex-wrap gap-1.5" role="group" :aria-label="$t('Date presets')">
          <button
            v-for="preset in datePresets"
            :key="preset.label"
            type="button"
            class="sla-preset"
            :aria-pressed="draft.from === preset.from && draft.to === preset.to"
            @click="setDateRange(preset)"
          >
            {{ $t(preset.label) }}
          </button>
        </div>
      </div>

      <div class="sla-filter-fields">
        <label class="block min-w-0">
          <span class="sla-label">{{ $t('Pencarian') }}</span>
          <span class="relative block">
            <span class="sla-field-icon material-icons" aria-hidden="true">search</span>
            <input
              v-model="draft.q"
              class="sla-control w-full pl-9"
              type="search"
              :placeholder="$t('Search title / number')"
            />
          </span>
        </label>

        <fieldset class="min-w-0" :aria-describedby="invalidRange ? 'sla-date-error' : undefined">
          <legend class="sla-label">{{ $t('Date created') }}</legend>
          <div class="grid grid-cols-2 gap-2">
            <div class="relative min-w-0">
              <span class="sla-field-icon material-icons" aria-hidden="true">calendar_today</span>
              <DatePickerFlatpickr
                v-model="draft.from"
                class="sla-date"
                :config="calendarConfig"
                :aria-label="$t('Dari')"
                :placeholder="$t('Dari')"
              />
            </div>
            <div class="relative min-w-0">
              <span class="sla-field-icon material-icons" aria-hidden="true">calendar_today</span>
              <DatePickerFlatpickr
                v-model="draft.to"
                class="sla-date"
                :config="calendarConfig"
                :aria-label="$t('Sampai')"
                :placeholder="$t('Sampai')"
              />
            </div>
          </div>
        </fieldset>

        <label class="block min-w-0">
          <span class="sla-label">{{ $t('SLA status') }}</span>
          <select v-model="draft.sla_status" class="sla-control w-full pr-8">
            <option v-for="status in statusOptions" :key="status.value" :value="status.value">
              {{ status.label }}
            </option>
          </select>
        </label>

        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
          <button type="button" class="sla-reset" :disabled="loading" @click="resetFilters">{{ $t('Reset') }}</button>
          <button type="submit" class="sla-apply" :disabled="loading || invalidRange">
            <span class="material-icons text-base" aria-hidden="true">filter_alt</span>
            {{ $t('Terapkan') }}
          </button>
        </div>
      </div>
      <p v-if="invalidRange" id="sla-date-error" role="alert" class="mt-3 text-sm text-rose-700 dark:text-rose-300">
        {{ $t('End date cannot be before the start date.') }}
      </p>
    </form>

    <section id="sla-results" class="sla-panel sla-results overflow-hidden" :aria-busy="loading" aria-labelledby="sla-results-title">
      <header class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-5">
        <div>
          <h2 id="sla-results-title" class="font-semibold">{{ $t('SLA list') }}</h2>
          <p class="mt-1 text-xs text-slate-600 dark:text-slate-300" role="status">
            {{ loading ? $t('Loading data...') : resultsLabel }}
          </p>
        </div>
        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
          {{ $t('Rows per page') }}
          <select class="sla-control sla-page-size" :value="pageSize" :disabled="loading" @change="changePageSize">
            <option v-for="size in pageSizes" :key="size" :value="size">{{ size }}</option>
          </select>
        </label>
      </header>

      <div v-if="!rows.length" class="border-t border-slate-200 px-5 py-10 text-center dark:border-slate-700">
        <span class="material-icons mb-2 text-3xl text-slate-400" aria-hidden="true">search_off</span>
        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $t('No SLA data matches the current filters.') }}</p>
      </div>

      <div v-else class="overflow-x-auto" tabindex="0" role="region" :aria-label="$t('SLA list')">
        <table class="sla-table w-full text-sm">
          <thead>
            <tr>
              <th scope="col">{{ $t(recordLabel) }} / {{ $t('Judul') }}</th>
              <th v-for="column in columns" :key="column.key" scope="col">{{ $t(column.label) }}</th>
              <th scope="col">SLA</th>
              <th scope="col">{{ $t('Delta') }}</th>
              <th scope="col" class="text-right">{{ $t('Aksi') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <th scope="row" class="w-1/4 font-normal">
                <p class="whitespace-nowrap text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ row.number }}</p>
                <p class="mt-1 font-medium text-slate-900 dark:text-slate-100">{{ row.title }}</p>
              </th>
              <td v-for="column in columns" :key="column.key">{{ displayText(row[column.key]) }}</td>
              <td class="whitespace-nowrap">
                <StatusPill :status="row.sla?.status || ''" variant="sla" size="sm">{{ row.sla?.label ?? '—' }}</StatusPill>
              </td>
              <td>{{ row.sla?.delta_human ?? '—' }}</td>
              <td>
                <div class="flex justify-end gap-1.5">
                  <a
                    v-if="row.detail_pdf_url || row.links?.pdf"
                    :href="row.detail_pdf_url || row.links.pdf"
                    :aria-label="$t('Download PDF for :number', { number: row.number })"
                    class="sla-row-action"
                    target="_blank"
                    rel="noopener"
                  >
                    <span class="material-icons text-base" aria-hidden="true">picture_as_pdf</span>
                    PDF
                  </a>
                  <Link v-if="row.links?.view" :href="row.links.view" class="sla-row-action">{{ $t('View') }}</Link>
                  <Link v-if="row.links?.edit" :href="row.links.edit" class="sla-row-action">{{ $t('Edit') }}</Link>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <nav
        v-if="records?.last_page > 1"
        class="flex flex-wrap justify-end gap-1.5 border-t border-slate-200 px-4 py-3 dark:border-slate-700"
        :aria-label="$t('SLA report pagination')"
      >
        <template v-for="(link, index) in records.links" :key="index">
          <span v-if="link.active" class="sla-page-button" aria-current="page">{{ link.label }}</span>
          <button
            v-else-if="index === 0 || index === records.links.length - 1"
            type="button"
            class="sla-page-button"
            :aria-label="index === 0 ? $t('Sebelumnya') : $t('Berikutnya')"
            :disabled="loading || !link.url"
            @click="changePage(link.url)"
          >
            <span class="material-icons text-lg" aria-hidden="true">{{ index === 0 ? 'chevron_left' : 'chevron_right' }}</span>
          </button>
          <button v-else-if="link.url" type="button" class="sla-page-button" :disabled="loading" @click="changePage(link.url)">
            {{ link.label }}
          </button>
          <span v-else class="px-1 text-slate-500">{{ link.label }}</span>
        </template>
      </nav>
    </section>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { translateUi, uiLocale } from '@/i18n';
import resolveRoute from '@/utils/resolveRoute';

const props = defineProps({
  type: { type: String, default: 'ticket' },
  typeLabel: { type: String, required: true },
  filters: { type: Object, required: true },
  stats: { type: Object, required: true },
  statusOptions: { type: Array, default: () => [] },
  datePresets: { type: Array, default: () => [] },
  downloadParams: { type: Object, default: () => ({}) },
  records: { type: Object, required: true },
});

const metrics = [
  { key: 'total', label: 'Total Item', icon: 'inventory_2', color: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-400/15 dark:text-indigo-200' },
  { key: 'met', label: 'SLA met', icon: 'check_circle', color: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-200' },
  { key: 'pending', label: 'Dalam Proses', icon: 'pending', color: 'bg-amber-50 text-amber-700 dark:bg-amber-400/15 dark:text-amber-200' },
  { key: 'breached', label: 'SLA breached', icon: 'error_outline', color: 'bg-rose-50 text-rose-700 dark:bg-rose-400/15 dark:text-rose-200' },
  { key: 'missing', label: 'SLA not set', icon: 'remove_circle_outline', color: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200' },
];

const calendarConfig = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true };
const pageSizeOptions = [15, 25, 50, 100];
const filterFields = ['from', 'to', 'sla_status', 'q'];
const draft = reactive({});
watch(
  () => filterFields.map(key => props.filters[key]),
  values => filterFields.forEach((key, index) => { draft[key] = values[index] ?? ''; }),
  { immediate: true },
);

const loading = ref(false);
const invalidRange = computed(() => draft.from && draft.to && draft.from > draft.to);
const rows = computed(() => props.records?.data ?? []);
const pageSize = computed(() => props.records?.per_page ?? props.filters.per_page ?? 25);
const pageSizes = computed(() => [...new Set([...pageSizeOptions, pageSize.value])].sort((a, b) => a - b));
const numberFormatter = computed(() => new Intl.NumberFormat(uiLocale.value));
const percentFormatter = computed(() => new Intl.NumberFormat(uiLocale.value, { style: 'percent', maximumFractionDigits: 1 }));
const formatNumber = value => numberFormatter.value.format(value);
const attainment = computed(() => props.stats.total ? percentFormatter.value.format(props.stats.met_percent / 100) : '—');
const attainmentCounts = computed(() => ({
  met: formatNumber(props.stats.met ?? 0),
  total: formatNumber(props.stats.total ?? 0),
}));
const resultsLabel = computed(() => translateUi('Showing :from–:to of :total items', {
  from: formatNumber(props.records?.from ?? 0),
  to: formatNumber(props.records?.to ?? 0),
  total: formatNumber(props.records?.total ?? 0),
}));
const recordLabel = computed(() => ({ ticket: 'Ticket', task: 'Task', project: 'Project' })[props.type]);
const columns = computed(() => [
  { key: 'status', label: 'Status' },
  ...(props.type === 'ticket' ? [{ key: 'priority', label: 'Prioritas' }] : []),
  props.type === 'project' ? { key: 'owner', label: 'Owner' } : { key: 'assignee', label: 'Assignee' },
  { key: 'deadline', label: 'Deadline' },
  { key: 'completed_at', label: 'Selesai' },
]);

const indexRoute = computed(() => props.type === 'ticket' ? 'dashboard.sla' : `${props.type}s.sla.index`);
const exportRoute = computed(() => props.type === 'ticket' ? 'sla.download' : `${props.type}s.sla.download`);
const displayText = value => {
  const text = value && typeof value === 'object' ? value.display || value.label || value.value || value.raw : value;
  return text === null || text === undefined || text === '' ? '—' : text;
};

function setDateRange({ from, to }) {
  draft.from = from;
  draft.to = to;
}

function visit(params, only = []) {
  if (loading.value) return;
  loading.value = true;

  router.get(resolveRoute(indexRoute.value, {}, false), params, {
    only,
    preserveState: true,
    preserveScroll: true,
    onFinish: () => { loading.value = false; },
  });
}

function applyFilters() {
  if (invalidRange.value) return;
  const params = Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== ''));
  visit({ ...params, per_page: pageSize.value });
}

function resetFilters() {
  filterFields.forEach(key => { draft[key] = ''; });
  applyFilters();
}

function changePageSize(event) {
  visit({ ...props.downloadParams, per_page: Number(event.target.value) }, ['records', 'stats']);
}

function changePage(url) {
  const page = new URL(url, window.location.origin).searchParams.get('page');
  visit({ ...props.downloadParams, per_page: pageSize.value, page }, ['records', 'stats']);
}

function downloadUrl(format) {
  return resolveRoute(exportRoute.value, { ...props.downloadParams, format }, false);
}
</script>

<style scoped>
.sla-report {
  --sla-border: #e2e8f0;
  --sla-panel: #fff;
  --sla-subtle: #f8fafc;
  --sla-text: #0f172a;
  --sla-accent: #4338ca;
  --sla-accent-soft: #eef2ff;
  color: var(--sla-text);
}

:global(.dark) .sla-report {
  --sla-border: #334155;
  --sla-panel: #0f172a;
  --sla-subtle: #172338;
  --sla-text: #f1f5f9;
  --sla-accent: #c7d2fe;
  --sla-accent-soft: #252c50;
}

.sla-hero {
  --hero-glow: #3e4383;
  position: relative;
  isolation: isolate;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1.25rem 2rem;
  overflow: hidden;
  padding: clamp(1.15rem, 3vw, 2rem);
  border-radius: 1.25rem;
  color: #fff;
  background: radial-gradient(ellipse at 86% 0%, var(--hero-glow), transparent 72%), #111833;
  box-shadow: 0 16px 32px -23px #252a64;
}

.sla-hero[data-workspace='task'] { --hero-glow: #276762; }
.sla-hero[data-workspace='project'] { --hero-glow: #754c68; }

.sla-hero::before {
  position: absolute;
  z-index: -1;
  inset: 0;
  content: '';
  background-image: linear-gradient(#dbeafe16 1px, transparent 1px), linear-gradient(90deg, #dbeafe16 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(ellipse at 92% 35%, #000, transparent 64%);
}

.sla-title {
  max-width: 25ch;
  color: #fff;
  font-size: clamp(1.55rem, 3vw, 2.25rem);
  font-weight: 750;
  line-height: 1.13;
  letter-spacing: -.035em;
}

.sla-export,
.sla-reset,
.sla-apply,
.sla-page-button,
.sla-row-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .375rem;
  border: 1px solid var(--sla-border);
  border-radius: .625rem;
  font-weight: 600;
  transition: background-color .18s ease, border-color .18s ease, color .18s ease;
}

.sla-export {
  padding: .55rem .8rem;
  border-color: #ffffff45;
  background: #ffffff14;
  color: #fff;
  font-size: .8125rem;
  white-space: nowrap;
}

.sla-export:hover { background: #ffffff29; }

.sla-attainment {
  display: flex;
  align-items: center;
  gap: .9rem;
  padding: .9rem 1rem;
  border: 1px solid #ffffff30;
  border-radius: 1rem;
  background: #11183370;
}

@property --sla-sweep {
  syntax: '<number>';
  inherits: false;
  initial-value: 0;
}

.sla-ring {
  --sla-sweep: var(--sla-progress);
  position: relative;
  width: 4rem;
  aspect-ratio: 1;
  flex-shrink: 0;
  border-radius: 50%;
  background: conic-gradient(#a5f3d1 calc(var(--sla-sweep) * 1%), #ffffff22 0);
  mask-image: radial-gradient(farthest-side, transparent calc(100% - 6px), #000 calc(100% - 5px));
  transition: --sla-sweep .45s ease-out;
}

.sla-panel {
  border: 1px solid var(--sla-border);
  border-radius: 1rem;
  background: var(--sla-panel);
  box-shadow: 0 1px 2px #0f172a0a;
}

.sla-filter { container-type: inline-size; }

.sla-metric-icon {
  display: grid;
  width: 2.125rem;
  aspect-ratio: 1;
  flex-shrink: 0;
  place-items: center;
  border-radius: .625rem;
  font-size: 1.125rem;
}

.sla-filter-fields {
  display: grid;
  grid-template-columns: minmax(12rem, 1.1fr) minmax(16rem, 1.2fr) minmax(9rem, .85fr) auto;
  align-items: end;
  gap: .75rem;
}

.sla-label {
  display: block;
  margin-bottom: .375rem;
  font-size: .75rem;
  font-weight: 600;
}

.sla-control,
.sla-date :deep(input[type='text']) {
  display: block;
  min-width: 0;
  height: 2.5rem;
  border: 1px solid var(--sla-border);
  border-radius: .625rem;
  background-color: var(--sla-subtle);
  color: var(--sla-text);
  font-size: .8125rem;
  box-shadow: none;
  transition: border-color .18s ease;
}

.sla-date :deep(input[type='text']) { padding-left: 2rem; }
.sla-control:hover, .sla-date :deep(input[type='text']:hover) { border-color: #818cf8; }

.sla-field-icon {
  pointer-events: none;
  position: absolute;
  top: 50%;
  left: .65rem;
  transform: translateY(-50%);
  color: var(--sla-accent);
  font-size: .95rem;
}

.sla-preset {
  padding: .3rem .65rem;
  border: 1px solid var(--sla-border);
  border-radius: 9999px;
  color: var(--sla-text);
  font-size: .75rem;
  font-weight: 500;
  transition: background-color .18s ease, border-color .18s ease;
}

.sla-preset[aria-pressed='true'], .sla-preset:hover {
  border-color: #818cf8;
  background: var(--sla-accent-soft);
  color: var(--sla-accent);
}

.sla-reset, .sla-apply {
  min-height: 2.5rem;
  padding: 0 .7rem;
  font-size: .8125rem;
}

.sla-apply {
  border-color: #4338ca;
  background: #4338ca;
  color: #fff;
}
.sla-apply:hover:not(:disabled) { background: #3730a3; }
.sla-reset:hover:not(:disabled),
.sla-page-button:hover:not(:disabled),
.sla-row-action:hover { background: var(--sla-accent-soft); color: var(--sla-accent); }
.sla-report :is(button, select):disabled { cursor: not-allowed; opacity: .55; }

.sla-page-size { height: 2rem; }

.sla-table { min-width: 54rem; }
.sla-table th, .sla-table td { padding: .8rem 1rem; vertical-align: top; text-align: start; }
.sla-table thead th:last-child { text-align: end; }
.sla-table thead {
  border-block: 1px solid var(--sla-border);
  background: var(--sla-subtle);
  font-size: .75rem;
  white-space: nowrap;
}
.sla-table tbody tr + tr { border-top: 1px solid var(--sla-border); }
.sla-table tbody tr { transition: background-color .18s ease; }
.sla-table tbody tr:is(:hover, :focus-within) { background: var(--sla-subtle); }

.sla-row-action {
  padding: .3rem .55rem;
  color: var(--sla-accent);
  font-size: .75rem;
}

.sla-page-button { min-width: 2rem; min-height: 2rem; padding: 0 .4rem; font-size: .8125rem; }
.sla-page-button[aria-current='page'] { background: var(--sla-accent-soft); color: var(--sla-accent); }

.sla-report :is(button, a, select, input, [tabindex]):focus-visible {
  outline: 2px solid #818cf8;
  outline-offset: 2px;
}
.sla-date :deep(input[type='text']:focus-visible) { outline: 2px solid #818cf8; outline-offset: 2px; }

@container (max-width: 51rem) {
  .sla-filter-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@container (max-width: 32rem) {
  .sla-filter-fields { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 639px) {
  .sla-attainment { width: 100%; }
}

@media (prefers-reduced-motion: no-preference) {
  .sla-hero, .sla-metrics, .sla-filter, .sla-results { animation: sla-appear .35s ease-out both; }
  .sla-metrics { animation-delay: .045s; }
  .sla-filter { animation-delay: .09s; }
  .sla-results { animation-delay: .135s; }
  .sla-ring { animation: sla-ring-fill .7s ease-out; }
}

@keyframes sla-appear {
  from { opacity: 0; translate: 0 .45rem; }
  to { opacity: 1; translate: 0 0; }
}

@keyframes sla-ring-fill {
  from { --sla-sweep: 0; }
  to { --sla-sweep: var(--sla-progress); }
}

@media (prefers-reduced-motion: reduce) {
  .sla-report :is(.sla-control, .sla-ring, .sla-export, .sla-preset, .sla-reset, .sla-apply, .sla-page-button, .sla-row-action, .sla-table tr) {
    transition: none;
  }
  .sla-date :deep(input[type='text']) { transition: none; }
}
</style>
