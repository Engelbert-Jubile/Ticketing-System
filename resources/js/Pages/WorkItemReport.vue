<template>
  <div class="work-item-report mx-auto max-w-7xl space-y-5 px-4 py-6">
    <Head :title="heading" />
    <MenuPageHeader v-if="inProgress" icon="pending_actions" :title="heading"
      :description="$t('Tiket baru dan tiket yang sedang ditangani.')">
      <div class="flex flex-wrap items-center gap-2">
        <Link :href="resolveRoute('tickets.report')" class="menu-page-action">
          <span class="material-icons !text-base" aria-hidden="true">list</span>
          {{ $t('Semua Ticket') }}
        </Link>
        <button type="button" class="menu-page-action disabled:opacity-60" :disabled="refreshing" @click="refresh">
          <span class="material-icons !text-base" aria-hidden="true">{{ refreshing ? 'hourglass_top' : 'refresh' }}</span>
          {{ $t('Segarkan') }}
        </button>
      </div>
    </MenuPageHeader>
    <MenuPageHeader v-else :workspace="kind" :icon="archived ? 'delete_outline' : 'bar_chart'" :title="heading">
      <div class="flex flex-wrap items-center gap-2">
        <button v-if="kind === 'ticket'" type="button" class="menu-page-action" aria-controls="ticket-collaboration"
          :aria-expanded="collaboration?.isOpen ?? false" @click="collaboration?.toggleDrawer($event)">
          <span class="material-icons" aria-hidden="true">forum</span>
          {{ $t('Aktivitas dan kolaborasi') }}
        </button>
        <Link v-if="reportLinks?.toggleArchive" :href="reportLinks.toggleArchive"
          class="menu-page-action">
          <span class="material-icons" aria-hidden="true">{{ archived ? 'arrow_back' : 'delete_outline' }}</span>
          {{ archived ? $t('Kembali ke Laporan Tiket') : $t('Tiket Dihapus') }}
        </Link>
        <a :href="downloadUrl" class="menu-page-action">
          <span class="material-icons !text-base" aria-hidden="true">file_download</span>
          {{ $t('Unduh PDF') }}
        </a>
      </div>
    </MenuPageHeader>
    <form v-if="kind === 'ticket' && !archived" class="ticket-report-filters relative rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:p-5"
      aria-labelledby="ticket-report-filters-title" @submit.prevent="apply">
      <h2 id="ticket-report-filters-title" class="mb-4 flex items-center gap-2 text-base font-semibold">
        <span class="material-icons text-xl text-indigo-600 dark:text-indigo-300" aria-hidden="true">tune</span>
        {{ $t('Report filters') }}
      </h2>

      <div class="ticket-report-filter-fields">
        <label class="block min-w-0">
          <span class="mb-1.5 block text-xs font-semibold">{{ $t('Kata Kunci') }}</span>
          <input v-model="form.q" type="search" class="ticket-report-keyword w-full" />
        </label>

        <fieldset class="min-w-0">
          <legend class="mb-1.5 text-xs font-semibold">{{ $t('Deadline') }}</legend>
          <div class="grid grid-cols-2 gap-2">
            <div class="relative min-w-0">
              <span class="ticket-report-calendar-icon material-icons" aria-hidden="true">calendar_today</span>
              <DatePickerFlatpickr v-model="form.from" class="ticket-report-date" :config="calendarConfig"
                :aria-label="$t('Dari')" :placeholder="$t('Dari')" />
            </div>
            <div class="relative min-w-0">
              <span class="ticket-report-calendar-icon material-icons" aria-hidden="true">calendar_today</span>
              <DatePickerFlatpickr v-model="form.to" class="ticket-report-date" :config="calendarConfig"
                :aria-label="$t('Sampai')" :placeholder="$t('Sampai')" />
            </div>
          </div>
        </fieldset>

        <div class="min-w-0">
          <span class="mb-1.5 block text-xs font-semibold">Status</span>
          <FancySelect v-model="form.status" class="ticket-report-status" :options="statusFilterChoices" aria-label="Status" />
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
          <button type="button" class="ticket-report-filter-button border-slate-200 hover:bg-indigo-50 hover:text-indigo-700 dark:border-slate-700 dark:hover:bg-indigo-950 dark:hover:text-indigo-300"
            @click="resetFilters">{{ $t('Reset') }}</button>
          <button type="submit" class="ticket-report-filter-button border-indigo-700 bg-indigo-700 text-white hover:bg-indigo-800">
            <span class="material-icons text-base" aria-hidden="true">filter_alt</span>
            {{ $t('Terapkan') }}
          </button>
        </div>
      </div>
    </form>
    <form v-else class="grid gap-3 rounded-2xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900 md:grid-cols-[2fr_1fr_1fr_1fr_auto] md:items-end" @submit.prevent="apply">
      <label class="min-w-0 text-sm">{{ $t('Kata Kunci') }}
        <input v-model="form.q" type="search" class="mt-1 w-full rounded-lg border-slate-300 bg-transparent text-sm dark:border-slate-600" />
      </label>
      <label class="min-w-0 text-sm">Status
        <select v-model="form.status" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-900">
          <option value="">{{ $t('Semua') }}</option>
          <option v-for="option in statusOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
      </label>
      <label class="text-sm">{{ $t('Dari') }}
        <input v-model="form.from" type="date" class="mt-1 w-full rounded-lg border-slate-300 bg-transparent text-sm dark:border-slate-600" />
      </label>
      <label class="text-sm">{{ $t('Sampai') }}
        <input v-model="form.to" type="date" class="mt-1 w-full rounded-lg border-slate-300 bg-transparent text-sm dark:border-slate-600" />
      </label>
      <button type="submit" class="btn-filter-apply">{{ $t('Terapkan') }}</button>
    </form>
    <dl v-if="!inProgress" class="grid grid-cols-3 gap-3">
      <div v-for="metric in metrics" :key="metric.key" class="rounded-xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <dt class="text-sm text-slate-500 dark:text-slate-400">{{ metric.label }}</dt>
        <dd class="text-xl font-bold">{{ summary[metric.key] ?? 0 }}</dd>
      </div>
    </dl>
    <OrganizationReport v-if="summary.organization" :data="summary.organization" show-status />
    <div id="work-item-report-list" class="scroll-mt-[calc(var(--topbar-h,72px)+1rem)] rounded-2xl border bg-white dark:border-slate-700 dark:bg-slate-900">
      <div ref="tableScroll" class="max-h-[min(55dvh,36rem)] overflow-auto rounded-t-2xl"
        tabindex="0" role="region" :aria-label="heading" :aria-busy="refreshing || undefined">
        <table class="w-full text-left text-sm">
          <thead class="sticky top-0 z-10 bg-slate-50 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            <tr>
              <th scope="col" class="px-4 py-3">{{ $t('Nomor') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Judul') }}</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th v-if="kind !== 'project'" scope="col" class="px-4 py-3">{{ $t('Prioritas') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Deadline') }}</th>
              <template v-if="kind === 'ticket' && !inProgress">
                <th scope="col" class="px-4 py-3">{{ $t('Selesai') }}</th>
                <th scope="col" class="px-4 py-3">SLA</th>
              </template>
              <th v-else-if="kind !== 'ticket'" scope="col" class="px-4 py-3">{{ $t('Dibuat') }}</th>
              <th v-if="kind === 'ticket' && !inProgress" scope="col" class="px-4 py-3">{{ $t('Penilaian') }}</th>
              <th v-if="!archived" scope="col" class="px-4 py-3">{{ $t('Aksi') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="item in items.data" :key="item.id" :class="{ 'report-row-active': collaboration?.isOpen && discussion?.id === item.id }"
              class="transition-colors">
              <td class="whitespace-nowrap px-4 py-3 text-xs">
                <span class="font-mono">{{ item[kind + '_no'] || '—' }}</span>
                <span v-if="kind === 'ticket' && legacyTicketNumber.test(item.ticket_no)"
                  class="mt-1 block text-slate-500 dark:text-slate-400">{{ $t('Legacy ticket number') }}</span>
              </td>
              <td class="min-w-40 px-4 py-3 font-semibold"><Link class="hover:underline" :href="item.links.show">{{ item.title }}</Link></td>
              <td class="whitespace-nowrap px-4 py-3">
                <button v-if="kind === 'ticket' && item.editable?.statuses.length" type="button"
                  class="report-field" :aria-label="$t('Ubah status') + ' · ' + item.ticket_no" aria-haspopup="dialog"
                  @click="updateDialog?.open(item, 'status')">
                  <StatusPill :status="item.status" :label="item.status_label" size="sm" />
                  <span class="material-icons" aria-hidden="true">expand_more</span>
                </button>
                <StatusPill v-else :status="item.status" :label="item.status_label" size="sm" />
              </td>
              <td v-if="kind !== 'project'" class="whitespace-nowrap px-4 py-3">
                <button v-if="kind === 'ticket' && item.editable?.priority" type="button"
                  class="report-field" :aria-label="$t('Ubah prioritas') + ' · ' + item.ticket_no" aria-haspopup="dialog"
                  @click="updateDialog?.open(item, 'priority')">
                  <StatusPill :status="item.priority" :label="item.priority ? $t(formatStatusLabel(item.priority)) : '—'" variant="priority" size="sm" />
                  <span class="material-icons" aria-hidden="true">expand_more</span>
                </button>
                <StatusPill v-else-if="kind === 'ticket' && item.priority" :status="item.priority" :label="$t(formatStatusLabel(item.priority))" variant="priority" size="sm" />
                <span v-else class="capitalize">{{ item.priority ? $t(formatStatusLabel(item.priority)) : '—' }}</span>
              </td>
              <td class="whitespace-nowrap px-4 py-3">
                <button v-if="kind === 'ticket' && item.editable?.deadline" type="button"
                  class="report-field" :aria-label="$t('Ubah deadline') + ' · ' + item.ticket_no" aria-haspopup="dialog"
                  @click="updateDialog?.open(item, 'due_at')">
                  {{ item.due_display || '—' }}
                  <span class="material-icons" aria-hidden="true">expand_more</span>
                </button>
                <template v-else>{{ item.due_display || '—' }}</template>
              </td>
              <template v-if="kind === 'ticket' && !inProgress">
                <td class="whitespace-nowrap px-4 py-3">{{ item.completed_display || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-3">
                  <span v-if="item.sla_label" class="status-pill status-pill--sm" data-variant="sla"
                    :class="`report-sla--${item.sla}`">{{ item.sla_label }}</span>
                  <span v-else>—</span>
                </td>
              </template>
              <td v-else-if="kind !== 'ticket'" class="whitespace-nowrap px-4 py-3">{{ item.created_display || '—' }}</td>
              <td v-if="kind === 'ticket' && !inProgress" class="whitespace-nowrap px-4 py-3">
                <Link v-if="item.feedback_rating != null" :href="item.links.show + '#ticket-review'"
                  :aria-label="$t(':count dari 5 bintang', { count: item.feedback_rating })"
                  class="inline-flex items-center font-medium text-indigo-700 hover:underline dark:text-indigo-300">
                  <span v-for="star in 5" :key="star" aria-hidden="true" class="material-icons text-base"
                    :class="star <= item.feedback_rating ? 'text-amber-500 dark:text-amber-300' : 'text-slate-400 dark:text-slate-500'"
                  >{{ star <= item.feedback_rating ? 'star' : 'star_outline' }}</span>
                </Link>
                <Link v-else-if="item.can_rate" :href="item.links.show + '#ticket-review'"
                  class="inline-flex items-center font-medium text-indigo-700 hover:underline dark:text-indigo-300">
                  {{ $t('Beri penilaian') }}
                </Link>
                <span v-else-if="item.status === 'done'" class="text-slate-500 dark:text-slate-400">{{ $t('Belum dinilai') }}</span>
                <span v-else>—</span>
              </td>
              <td v-if="!archived" class="space-x-1.5 whitespace-nowrap px-4 py-3">
                <button v-if="kind === 'ticket'" type="button" class="report-button report-button--discussion"
                  aria-controls="ticket-collaboration" :aria-expanded="Boolean(collaboration?.isOpen && discussion?.id === item.id)"
                  :title="$t('Aktivitas dan kolaborasi')" :aria-label="$t('Aktivitas dan kolaborasi') + ' · ' + item.ticket_no"
                  @click="openDiscussion(item, $event)">
                  <span class="material-icons" aria-hidden="true">forum</span>
                </button>
                <Link v-else-if="item.links.edit" :href="item.links.edit"
                  class="report-button report-button--edit font-medium text-indigo-700 hover:underline dark:text-indigo-300">
                  <span class="material-icons" aria-hidden="true">edit</span>
                  {{ $t('Edit') }}
                </Link>
                <button v-if="item.links.delete" type="button" @click="remove(item)"
                  class="report-button report-button--delete font-medium text-rose-700 hover:underline dark:text-rose-300">
                  <span class="material-icons" aria-hidden="true">delete_outline</span>
                  {{ $t('Hapus') }}
                </button>
              </td>
            </tr>
            <tr v-if="!items.data.length">
              <td :colspan="inProgress ? 6 : kind === 'ticket' ? (archived ? 8 : 9) : kind === 'task' ? 7 : 6" class="p-6 text-center text-slate-500 dark:text-slate-300">
                <template v-if="inProgress && !hasFilters">{{ $t('Belum ada tiket baru atau tiket yang sedang ditangani.') }}</template>
                <template v-else>
                  {{ $t(hasFilters ? 'No records match these filters. Try another keyword or clear the filters.' : archived ? 'No archived records. Return to the active report to see available items.' : 'No work items yet. Open the workspace to create or review your work.') }}
                  <button v-if="hasFilters" type="button" class="ml-2 font-semibold text-indigo-700 dark:text-indigo-300" @click="resetFilters">{{ $t('Clear filters') }}</button>
                  <Link v-else :href="archived ? reportLinks?.toggleArchive : resolveRoute(kind + 's.create')" class="ml-2 font-semibold text-indigo-700 dark:text-indigo-300">{{ $t(archived ? 'Active report' : 'Create work item') }}</Link>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ReportPagination v-if="!inProgress" :pagination="items" :label="heading" target="work-item-report-list" />
    </div>

    <template v-if="kind === 'ticket'">
      <TicketReportUpdate ref="updateDialog" :status-options="statusOptions" :priority-options="priorityOptions" :min-deadline="minDeadline" />
      <TicketCollaboration ref="collaboration" :ticket-id="discussion?.id"
        :tickets="discussionChoices" :archived="archived" :open-on-load="Boolean(collaborationTicket)"
        @select-ticket="selectDiscussion" />
    </template>

    <Teleport v-if="kind === 'ticket'" to="body">
      <dialog ref="deleteDialog" aria-labelledby="ticket-delete-title" aria-describedby="ticket-delete-subject" @cancel.prevent="closeDelete"
        class="fixed inset-0 m-auto h-fit max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg overflow-y-auto overscroll-contain rounded-3xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 backdrop:backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <form v-if="selectedTicket" :aria-busy="deleteForm.processing" @submit.prevent="deleteTicket">
          <div class="space-y-5 p-5 sm:p-6">
            <header class="flex items-center gap-3">
              <span aria-hidden="true" class="material-icons grid size-11 shrink-0 place-items-center rounded-2xl bg-rose-50 text-2xl text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">delete_outline</span>
              <h2 id="ticket-delete-title" class="flex-1 text-xl font-semibold tracking-tight">{{ $t('Hapus Tiket?') }}</h2>
              <button type="button" :aria-label="$t('Tutup modal')" :disabled="deleteForm.processing" @click="closeDelete"
                class="grid size-9 shrink-0 place-items-center rounded-full text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                <span aria-hidden="true" class="material-icons text-xl">close</span>
              </button>
            </header>
            <div id="ticket-delete-subject" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 dark:border-slate-700 dark:bg-slate-800/60">
              <p v-if="selectedTicket.ticket_no" class="font-mono text-xs text-slate-600 dark:text-slate-400">{{ selectedTicket.ticket_no }}</p>
              <p class="break-words text-sm font-semibold">{{ selectedTicket.title }}</p>
            </div>
            <div>
              <label for="ticket-deletion-reason" class="text-sm font-semibold">
                {{ $t('Alasan penghapusan') }} <span aria-hidden="true" class="text-rose-700 dark:text-rose-300">*</span>
              </label>
              <textarea id="ticket-deletion-reason" v-model="deleteForm.deletion_reason" rows="4" maxlength="2000" required autofocus
                :disabled="deleteForm.processing" :aria-invalid="Boolean(deleteForm.errors.deletion_reason)"
                :aria-describedby="deleteForm.errors.deletion_reason ? 'ticket-deletion-error' : undefined"
                class="mt-2 block w-full resize-y rounded-xl border-slate-300 bg-transparent px-3.5 py-2.5 text-sm focus:border-rose-600 focus:ring-rose-600 aria-[invalid=true]:border-rose-600 dark:border-slate-600 dark:focus:border-rose-400 dark:focus:ring-rose-400" />
              <p v-if="deleteForm.errors.deletion_reason" id="ticket-deletion-error" role="alert"
                class="mt-2 text-sm text-rose-700 dark:text-rose-300">{{ deleteForm.errors.deletion_reason }}</p>
            </div>
          </div>
          <footer class="flex justify-end gap-2.5 border-t border-slate-200 bg-slate-50/80 px-5 py-4 dark:border-slate-700 dark:bg-slate-800/40 sm:px-6">
            <button type="button" :disabled="deleteForm.processing" @click="closeDelete"
              class="flex-1 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold transition-colors hover:bg-slate-100 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-900 dark:hover:bg-slate-800 sm:flex-none">
              {{ $t('Batal') }}
            </button>
            <button type="submit" :disabled="!canDelete"
              class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors enabled:hover:bg-rose-800 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-600 dark:disabled:bg-slate-700 dark:disabled:text-slate-300 sm:flex-none">
              <span v-if="deleteForm.processing" aria-hidden="true" class="size-4 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin"></span>
              {{ $t('Hapus') }}
            </button>
          </footer>
        </form>
      </dialog>
    </Teleport>
  </div>
</template>

<script setup>
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue'
import FancySelect from '@/Components/FancySelect.vue'
import MenuPageHeader from '@/Components/MenuPageHeader.vue'
import OrganizationReport from '@/Components/OrganizationReport.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useI18n } from '../i18n'
import AppLayout from '../Layouts/AppLayout.vue'
import ReportPagination from '../Components/ReportPagination.vue'
import StatusPill from '../Components/StatusPill.vue'
import TicketCollaboration from '../Components/TicketCollaboration.vue'
import TicketReportUpdate from '../Components/TicketReportUpdate.vue'
import { formatStatusLabel } from '../utils/statusTheme'
import resolveRoute from '../utils/resolveRoute'

defineOptions({ layout: AppLayout })
const props = defineProps({
  kind: { type: String, required: true },
  items: { type: Object, required: true },
  summary: { type: Object, default: () => ({}) },
  statusOptions: { type: Array, required: true },
  filterStatusOptions: Array,
  inProgress: Boolean,
  filters: { type: Object, default: () => ({}) },
  archived: { type: Boolean, default: false },
  reportLinks: { type: Object, default: null },
  priorityOptions: { type: Array, default: () => [] },
  minDeadline: String,
  collaborationTicket: Object,
})
const { t } = useI18n()
const heading = computed(() => {
  if (props.inProgress) return t('Tickets - In Progress')
  return t(props.archived ? 'Tiket Dihapus' : { ticket: 'Laporan Tiket', task: 'Laporan Task', project: 'Laporan Project' }[props.kind])
})
const metrics = computed(() => [
  { key: 'total', label: t('Total Data') },
  { key: 'in_progress', label: t('In Progress') },
  { key: 'done', label: t('Done') },
])
const legacyTicketNumber = /^TIC-\d{4}-\d{4,}$/
const form = reactive({ q: '', status: '', from: '', to: '', ...props.filters })
const calendarConfig = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true }
const statusFilterChoices = computed(() => [
  { value: '', label: t('Semua status') },
  ...(props.filterStatusOptions ?? props.statusOptions),
])
const hasFilters = computed(() => ['q', 'status', 'from', 'to'].some(key => props.filters[key]))
const report = computed(() => props.kind + 's.report')
const downloadUrl = computed(() => props.reportLinks?.download ?? resolveRoute(report.value + '.download', props.filters))
const refreshing = ref(false)
const tableScroll = ref(null)
watch(() => props.items.current_page, () => tableScroll.value?.scrollTo({ top: 0 }), { flush: 'post' })
const updateDialog = ref(null)
const collaboration = ref(null)
const chosenDiscussion = ref(null)
const discussion = computed(() => {
  const selected = chosenDiscussion.value ?? props.collaborationTicket
  const rows = props.items.data
  if (selected) return rows.find(item => item.id === selected.id) ?? selected
  return rows.find(item => !['done', 'cancelled'].includes(item.status)) ?? rows[0]
})
const discussionChoices = computed(() => {
  const rows = props.items.data
  return discussion.value && !rows.some(item => item.id === discussion.value.id) ? [discussion.value, ...rows] : rows
})
watch(() => props.archived, () => { chosenDiscussion.value = null })
watch(() => props.collaborationTicket?.id, id => {
  if (id) chosenDiscussion.value = props.collaborationTicket
}, { immediate: true })
const deleteDialog = ref(null)
const selectedTicket = ref(null)
const deleteForm = useForm({ deletion_reason: '', from: '' })
const canDelete = computed(() => Boolean(deleteForm.deletion_reason.trim()) && !deleteForm.processing)

function selectDiscussion(id) {
  chosenDiscussion.value = discussionChoices.value.find(ticket => ticket.id === id) ?? null
}

function openDiscussion(item, event) {
  chosenDiscussion.value = item
  collaboration.value?.openDrawer(event)
}

function refresh() {
  refreshing.value = true
  router.reload({
    only: ['items', 'sidebarMetrics'],
    onFinish: () => { refreshing.value = false },
  })
}

function apply() {
  const index = props.inProgress ? resolveRoute('tickets.on-progress') : props.reportLinks?.index ?? resolveRoute(report.value)
  router.get(index, { ...form }, { preserveState: true, preserveScroll: true })
}

function resetFilters() {
  Object.assign(form, { q: '', status: '', from: '', to: '' })
  apply()
}

async function remove(item) {
  if (props.kind === 'ticket') {
    const reportUrl = new URL(window.location.href)
    if (props.items.data.length === 1 && props.items.current_page > 1) {
      reportUrl.searchParams.set('page', props.items.current_page - 1)
    }
    deleteForm.resetAndClearErrors()
    deleteForm.from = reportUrl.pathname + reportUrl.search
    selectedTicket.value = item
    await nextTick()
    deleteDialog.value.showModal()
    return
  }

  if (window.confirm(t('Hapus item ini?'))) {
    router.delete(item.links.delete, { data: { from: window.location.href }, preserveScroll: true })
  }
}

function closeDelete() {
  if (deleteForm.processing) return
  deleteDialog.value.close()
  selectedTicket.value = null
}

function deleteTicket() {
  if (!selectedTicket.value || !canDelete.value) return
  deleteForm.transform(data => ({ ...data, deletion_reason: data.deletion_reason.trim() }))
    .delete(selectedTicket.value.links.delete, {
      preserveScroll: true,
      onSuccess: () => {
        deleteDialog.value?.close()
        selectedTicket.value = null
      },
    })
}
</script>

<style scoped>
.ticket-report-filters {
  container-type: inline-size;
  box-shadow: 0 1px 2px #0f172a0a;
}

.ticket-report-filters:has([role='combobox'][aria-expanded='true']) {
  z-index: 2;
}

.ticket-report-filter-fields {
  display: grid;
  grid-template-columns: minmax(12rem, 1.1fr) minmax(16rem, 1.2fr) minmax(9rem, .85fr) auto;
  align-items: end;
  gap: .75rem;
}

.ticket-report-keyword,
.ticket-report-date :deep(input[type='text']) {
  @apply block h-10 min-w-0 border border-slate-200 bg-slate-50 text-slate-900 placeholder:text-slate-400 shadow-none
    transition-colors hover:border-indigo-400 focus:border-indigo-400 focus:ring-indigo-400
    dark:border-slate-700 dark:bg-[#172338] dark:text-slate-100 dark:hover:border-indigo-400;
  border-radius: .625rem;
  font-size: .8125rem;
}

.ticket-report-date :deep(input[type='text']) {
  padding-left: 2rem;
}

.ticket-report-calendar-icon {
  @apply pointer-events-none absolute left-[.65rem] top-1/2 -translate-y-1/2 text-indigo-700 dark:text-indigo-200;
  font-size: .95rem;
}

.ticket-report-status :deep([role='combobox']) {
  @apply min-h-10 px-3 py-0 leading-5;
  border-radius: .625rem;
  font-size: .8125rem;
}

.ticket-report-filter-button {
  @apply inline-flex min-h-10 items-center justify-center gap-1.5 border font-semibold transition-colors
    focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:focus-visible:outline-indigo-300;
  border-radius: .625rem;
  padding: 0 .7rem;
  font-size: .8125rem;
}

@container (max-width: 51rem) {
  .ticket-report-filter-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@container (max-width: 32rem) {
  .ticket-report-filter-fields { grid-template-columns: minmax(0, 1fr); }
}

.work-item-report .report-button {
  @apply inline-flex items-center justify-center gap-2 whitespace-nowrap transition-colors hover:no-underline
    focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600
    dark:focus-visible:outline-indigo-300;
}

.work-item-report .report-button .material-icons {
  @apply text-base leading-none;
}


.work-item-report :is(.report-button--edit, .report-button--delete, .report-button--discussion) {
  @apply min-h-8 gap-1 rounded-lg border px-2 text-xs font-semibold;
}

.report-button--discussion {
  @apply border-teal-200 bg-teal-50 text-teal-800 hover:bg-teal-100 dark:border-teal-800 dark:bg-teal-950 dark:text-teal-200 dark:hover:bg-teal-900;
}

.report-row-active {
  @apply bg-teal-50 dark:bg-teal-950/50;
}

.report-field {
  @apply -my-1 -ml-2 inline-flex min-h-8 items-center gap-1 rounded-lg px-2 text-left font-medium transition-colors hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600 dark:hover:bg-indigo-950;
}

.report-field .material-icons {
  @apply text-base text-indigo-600 dark:text-indigo-300;
}

.work-item-report .report-button--edit {
  @apply border-indigo-200 bg-indigo-50 text-indigo-700 hover:border-indigo-400 hover:bg-indigo-100
    dark:border-indigo-800 dark:bg-indigo-950 dark:text-indigo-200 dark:hover:border-indigo-600 dark:hover:bg-indigo-900;
}

.work-item-report .report-button--delete {
  @apply border-rose-200 bg-rose-50 text-rose-700 hover:border-rose-400 hover:bg-rose-100 focus-visible:outline-rose-600
    dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200 dark:hover:border-rose-600 dark:hover:bg-rose-900 dark:focus-visible:outline-rose-300;
}

.report-sla--ontime {
  --pill-bg: theme('colors.emerald.50');
  --pill-color: theme('colors.emerald.800');
  --pill-hover-bg: theme('colors.emerald.100');
  --pill-hover-color: var(--pill-color);
  --pill-ring: theme('colors.emerald.200');
}

.report-sla--late {
  --pill-bg: theme('colors.rose.50');
  --pill-color: theme('colors.rose.800');
  --pill-hover-bg: theme('colors.rose.100');
  --pill-hover-color: var(--pill-color);
  --pill-ring: theme('colors.rose.200');
}

.dark .report-sla--ontime {
  --pill-bg: theme('colors.emerald.950');
  --pill-color: theme('colors.emerald.200');
  --pill-hover-bg: theme('colors.emerald.900');
  --pill-ring: theme('colors.emerald.700');
}

.dark .report-sla--late {
  --pill-bg: theme('colors.rose.950');
  --pill-color: theme('colors.rose.200');
  --pill-hover-bg: theme('colors.rose.900');
  --pill-ring: theme('colors.rose.700');
}
</style>
