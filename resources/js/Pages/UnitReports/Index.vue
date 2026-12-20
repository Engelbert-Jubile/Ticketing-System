<template>
  <div class="mx-auto max-w-7xl space-y-6 px-4 py-6">
    <Head :title="`${$t('Laporan Unit')} · ${workspace.title}`" />

    <MenuPageHeader class="relative z-20" :workspace="reportWorkspace" :icon="workspace.icon" :title="`${$t('Unit & Plant Reports')} · ${workspace.title}`" :description="unitName">
      <div v-if="canFilterUnits" class="grid w-full gap-1 text-sm font-medium text-white sm:w-72">
        <span>{{ $t('Unit / Plant') }}</span>
        <SearchableSelect :model-value="unitFilter || '__all__'" :options="locationChoices" :aria-label="$t('Unit / Plant')"
          :search-placeholder="$t('Search for a unit or plant')" @update:model-value="value => visit(value === '__all__' ? '' : value)" />
      </div>
    </MenuPageHeader>

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="metric in metrics" :key="metric.icon" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <dt class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
          <span aria-hidden="true" class="material-icons text-lg" :class="metric.color">{{ metric.icon }}</span>
          {{ metric.label }}
        </dt>
        <dd class="mt-2 text-3xl font-semibold tabular-nums">{{ formatNumber(metric.value) }}</dd>
      </div>
    </dl>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <h2 class="text-lg font-semibold">{{ $t('Distribusi Status') }}</h2>
        <dl class="mt-4 grid gap-2.5">
          <div v-for="(label, status) in statusLabels" :key="status" class="grid grid-cols-[minmax(0,8rem)_1fr_2.75rem] items-center gap-3 text-sm">
            <dt>{{ label }}</dt>
            <dd class="contents">
              <span aria-hidden="true" class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                <span class="block h-full rounded-full" :class="statusColors[status]" :style="{ width: percentage(statusCounts[status], total) + '%' }" />
              </span>
              <span class="text-right font-medium tabular-nums">{{ formatNumber(statusCounts[status]) }}</span>
            </dd>
          </div>
        </dl>
      </section>

      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <h2 class="text-lg font-semibold">{{ $t('Aktivitas Bulanan') }}</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-300">{{ $t('Data baru per bulan') }}</p>
        <dl class="mt-4 grid grid-cols-6 gap-2">
          <div v-for="month in activity" :key="month.label" class="flex min-w-0 flex-col items-center gap-2">
            <dt class="order-last text-center text-xs text-slate-500 dark:text-slate-300">{{ month.label }}</dt>
            <dd class="flex h-32 w-full flex-col items-center justify-end gap-1">
              <span class="text-sm font-medium tabular-nums">{{ formatNumber(month.count) }}</span>
              <span aria-hidden="true" class="w-full max-w-10 rounded-t-md" :class="workspace.barClass"
                :style="{ height: Math.max(2, percentage(month.count, peakActivity)) + '%' }" />
            </dd>
          </div>
        </dl>
      </section>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
      <div class="p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 id="unit-work-list" class="scroll-mt-[calc(var(--topbar-h,72px)+1rem)] text-lg font-semibold">{{ workspace.items }}</h2>
          <span class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Hasil') }} <strong class="tabular-nums">{{ formatNumber(items.total) }}</strong></span>
        </div>
        <form class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(9rem,13rem)_auto]" @submit.prevent="visit()">
          <input v-model="search.q" type="search" :aria-label="$t('Cari judul atau nomor')" :placeholder="$t('Cari judul atau nomor')"
            class="min-w-0 rounded-xl border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900" />
          <FancySelect v-model="search.status" :options="statusChoices" aria-label="Status" />
          <button type="submit" class="btn-filter-apply rounded-xl">{{ $t('Terapkan') }}</button>
        </form>
      </div>
      <div ref="itemsScroll" class="report-table-scroll border-t border-slate-200 dark:border-slate-700" tabindex="0" role="region" aria-labelledby="unit-work-list">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            <tr>
              <th scope="col" class="px-5 py-3">{{ $t('Nomor / Judul') }}</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3">{{ $t('Pemohon') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Penanggung Jawab') }}</th>
              <th v-if="reportWorkspace !== 'project'" scope="col" class="px-4 py-3">{{ $t('Prioritas') }}</th>
              <th v-if="reportWorkspace === 'ticket'" scope="col" class="px-4 py-3">SLA</th>
              <th v-if="reportWorkspace === 'project'" scope="col" class="px-4 py-3">{{ $t('Deliverables') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Deadline') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Dibuat') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="item in items.data" :key="item.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
              <th scope="row" class="min-w-48 px-5 py-3 font-medium">
                <span v-if="item.number" class="mb-0.5 block font-mono text-xs text-slate-500 dark:text-slate-300">{{ item.number }}</span>
                <Link v-if="item.link" :href="item.link" class="text-indigo-700 hover:underline dark:text-indigo-300">{{ item.title }}</Link>
                <span v-else>{{ item.title }}</span>
              </th>
              <td class="whitespace-nowrap px-4 py-3"><StatusPill :status="item.status" :label="statusLabels[item.status]" size="sm" /></td>
              <td class="min-w-36 px-4 py-3">
                {{ item.requester || '—' }}
                <span v-if="item.unit" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-300">{{ item.unit }}</span>
              </td>
              <td class="min-w-36 px-4 py-3">
                {{ item.assignees.join(', ') || '—' }}
                <span v-if="item.assignee_units?.length" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-300">{{ item.assignee_units.join(', ') }}</span>
              </td>
              <td v-if="reportWorkspace !== 'project'" class="px-4 py-3">{{ item.priority ? $t(formatStatusLabel(item.priority)) : '—' }}</td>
              <td v-if="reportWorkspace === 'ticket'" class="whitespace-nowrap px-4 py-3">{{ item.sla === 'ontime' ? $t('On Time') : item.sla === 'late' ? $t('Late') : '—' }}</td>
              <td v-if="reportWorkspace === 'project'" class="px-4 py-3 tabular-nums">{{ formatNumber(item.deliverables) }}</td>
              <td class="whitespace-nowrap px-4 py-3">{{ item.deadline || '—' }}</td>
              <td class="whitespace-nowrap px-4 py-3">{{ item.created || '—' }}</td>
            </tr>
            <tr v-if="!items.data.length">
              <td :colspan="reportWorkspace === 'ticket' ? 8 : 7" class="px-5 py-10 text-center text-slate-500 dark:text-slate-300">
                {{ $t(filters.q || filters.status ? 'No records match these filters. Try another keyword or clear the filters.' : 'No work items for this location yet. Check another workspace or return after work is submitted.') }}
                <button v-if="filters.q || filters.status" type="button" class="ml-2 font-semibold text-indigo-700 dark:text-indigo-300" @click="clearFilters">{{ $t('Clear filters') }}</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ReportPagination :pagination="items" :label="workspace.items" target="unit-work-list" />
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
      <div class="px-5 py-4">
        <h2 id="unit-breakdown" class="scroll-mt-[calc(var(--topbar-h,72px)+1rem)] text-lg font-semibold">{{ breakdownTitle }}</h2>
        <p v-if="showUnitSummary" class="mt-1 text-sm text-slate-500 dark:text-slate-300">{{ $t('Each item is counted once per unit or plant involved.') }}</p>
      </div>
      <div ref="membersScroll" class="report-table-scroll border-t border-slate-200 dark:border-slate-700" tabindex="0" role="region" aria-labelledby="unit-breakdown">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            <tr>
              <th scope="col" class="px-5 py-3">{{ $t(showUnitSummary ? 'Unit / Plant' : 'Nama') }}</th>
              <th v-if="showUnitSummary" scope="col" class="px-4 py-3 text-right">{{ $t('Members') }}</th>
              <th scope="col" class="px-4 py-3 text-right">{{ $t(showUnitSummary ? 'Pekerjaan terkait' : 'Diajukan') }}</th>
              <th scope="col" class="px-4 py-3 text-right">{{ $t(showUnitSummary ? 'Selesai' : 'Pengajuan selesai') }}</th>
              <th v-if="!showUnitSummary" scope="col" class="px-5 py-3 text-right">{{ $t('Pekerjaan terkait') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="row in breakdown" :key="row.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
              <th scope="row" class="px-5 py-3 font-medium">
                <Link v-if="showUnitSummary && row.id" :href="reportUrl(row.id)" class="text-indigo-700 hover:underline dark:text-indigo-300">{{ row.name }}</Link>
                <span v-else>{{ row.name }}</span>
                <span v-if="showUnitSummary && row.id" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-300">{{ $t(row.is_plant ? 'Plant' : 'Unit') }}</span>
                <span v-if="row.email" class="mt-0.5 block text-xs font-normal text-slate-500 dark:text-slate-300">{{ row.email }}</span>
              </th>
              <td v-if="showUnitSummary" class="px-4 py-3 text-right tabular-nums">{{ formatNumber(row.members) }}</td>
              <td class="px-4 py-3 text-right tabular-nums">{{ formatNumber(row.total) }}</td>
              <td class="px-4 py-3 text-right tabular-nums">{{ formatNumber(row.done) }}</td>
              <td v-if="!showUnitSummary" class="px-5 py-3 text-right tabular-nums">{{ formatNumber(row.involved) }}</td>
            </tr>
            <tr v-if="!breakdown.length">
              <td colspan="4" class="px-5 py-8 text-center text-slate-500 dark:text-slate-300">{{ $t('No members found. Verify that users are assigned to a unit or plant.') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <ReportPagination :pagination="breakdownPagination" :label="breakdownTitle" target="unit-breakdown" table="members" />
    </section>
  </div>
</template>

<script setup>
import MenuPageHeader from '@/Components/MenuPageHeader.vue'
import FancySelect from '@/Components/FancySelect.vue'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import ReportPagination from '@/Components/ReportPagination.vue'
import StatusPill from '@/Components/StatusPill.vue'
import { uiLocale, useI18n } from '@/i18n'
import resolveRoute from '@/utils/resolveRoute'
import { formatStatusLabel } from '@/utils/statusTheme'

const props = defineProps({
  reportWorkspace: { type: String, required: true },
  unitName: { type: String, required: true },
  unitFilter: { type: String, required: true },
  canFilterUnits: Boolean,
  showUnitSummary: Boolean,
  unitOptions: { type: Object, required: true },
  usersCount: { type: Number, required: true },
  statusCounts: { type: Object, required: true },
  statusLabels: { type: Object, required: true },
  activity: { type: Array, required: true },
  breakdown: { type: Array, required: true },
  breakdownPagination: { type: Object, required: true },
  items: { type: Object, required: true },
  filters: { type: Object, required: true },
})

const { t } = useI18n()
const page = usePage()
const search = reactive({ ...props.filters })
const itemsScroll = ref(null)
const membersScroll = ref(null)
watch(() => props.filters, filters => Object.assign(search, filters))
watch([() => props.items.current_page, () => props.filters.q, () => props.filters.status, () => props.unitFilter, () => props.reportWorkspace],
  () => itemsScroll.value?.scrollTo({ top: 0 }), { flush: 'post' })
watch([() => props.breakdownPagination.current_page, () => props.unitFilter, () => props.reportWorkspace],
  () => membersScroll.value?.scrollTo({ top: 0 }), { flush: 'post' })
const breakdownTitle = computed(() => t(props.showUnitSummary ? 'Unit and plant breakdown' : 'Location members'))
const locationChoices = computed(() => [
  { label: t('All units and plants'), value: '__all__' },
  ...['unit', 'plant'].map(group => ({
    label: t(group === 'plant' ? 'Plants' : 'Units'),
    children: props.unitOptions[group].map(value => ({ value, label: value })),
  })),
])
const statusChoices = computed(() => [
  { label: t('Semua Status'), value: '' },
  ...Object.entries(props.statusLabels).map(([value, label]) => ({ value, label })),
])

function clearFilters() {
  Object.assign(search, { q: '', status: '' })
  visit()
}

const workspaces = {
  ticket: {
    title: 'nav.tickets', items: 'Daftar Tiket', icon: 'confirmation_number', barClass: 'bg-indigo-500',
  },
  task: {
    title: 'nav.tasks', items: 'Daftar Task', icon: 'task_alt', barClass: 'bg-teal-500',
  },
  project: {
    title: 'nav.projects', items: 'Daftar Project', icon: 'folder', barClass: 'bg-orange-500',
  },
}
const statusColors = {
  new: 'bg-blue-500', in_progress: 'bg-amber-500', confirmation: 'bg-fuchsia-500',
  revision: 'bg-violet-500', done: 'bg-emerald-500', on_hold: 'bg-slate-500', cancelled: 'bg-rose-500',
}
const workspace = computed(() => {
  const details = workspaces[props.reportWorkspace]
  return { ...details, title: t(details.title), items: t(details.items) }
})
const total = computed(() => Object.values(props.statusCounts).reduce((sum, count) => sum + count, 0))
const active = computed(() => total.value - props.statusCounts.done - props.statusCounts.cancelled)
const metrics = computed(() => [
  { icon: workspace.value.icon, color: 'text-indigo-500', label: t('Total Data'), value: total.value },
  { icon: 'pending_actions', color: 'text-amber-600 dark:text-amber-400', label: t('Aktif'), value: active.value },
  { icon: 'check_circle', color: 'text-emerald-600 dark:text-emerald-400', label: t('Selesai'), value: props.statusCounts.done },
  { icon: 'groups', color: 'text-slate-500 dark:text-slate-300', label: t('Location members'), value: props.usersCount },
])
const peakActivity = computed(() => Math.max(1, ...props.activity.map(month => month.count)))
const numberFormat = computed(() => new Intl.NumberFormat(uiLocale.value))
const formatNumber = value => numberFormat.value.format(value)
const percentage = (part, whole) => whole > 0 ? (part / whole) * 100 : 0

function reportUrl(unit, filters = {}, membersPage = 1) {
  return resolveRoute('dashboard.unit-reports', {
    locale: page.props.locale,
    workspace: props.reportWorkspace,
    ...(unit ? { unit } : {}),
    ...(filters.q?.trim() ? { q: filters.q.trim() } : {}),
    ...(filters.status ? { status: filters.status } : {}),
    ...(membersPage > 1 ? { members_page: membersPage } : {}),
  })
}

function visit(unit = props.unitFilter) {
  const membersPage = unit === props.unitFilter ? props.breakdownPagination.current_page : 1
  router.get(reportUrl(unit, search, membersPage), {}, { preserveScroll: true, preserveState: true })
}
</script>
