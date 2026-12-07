<template>
  <div class="mx-auto max-w-7xl space-y-5 px-4 py-6">
    <Head :title="heading" />
    <header class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-bold">{{ heading }}</h1>
      <div class="flex flex-wrap items-center gap-2">
        <Link v-if="kind === 'ticket'" :href="archiveToggleUrl"
          class="rounded-lg border px-4 py-2 text-sm font-semibold dark:border-slate-700">
          {{ archived ? $t('Kembali ke Laporan Tiket') : $t('Tiket Dihapus') }}
        </Link>
        <a :href="downloadUrl" class="rounded-lg border px-4 py-2 text-sm font-semibold dark:border-slate-700">{{ $t('Unduh PDF') }}</a>
      </div>
    </header>
    <form class="grid gap-3 rounded-2xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900 md:grid-cols-[2fr_1fr_1fr_1fr_auto] md:items-end" @submit.prevent="apply">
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
      <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">{{ $t('Terapkan') }}</button>
    </form>
    <dl class="grid grid-cols-3 gap-3">
      <div v-for="metric in metrics" :key="metric.key" class="rounded-xl border bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <dt class="text-sm text-slate-500 dark:text-slate-400">{{ metric.label }}</dt>
        <dd class="text-xl font-bold">{{ summary[metric.key] ?? 0 }}</dd>
      </div>
    </dl>
    <div class="rounded-2xl border bg-white dark:border-slate-700 dark:bg-slate-900">
      <div :key="items.current_page" class="overflow-x-auto rounded-t-2xl"
        :class="{ 'max-h-[min(55dvh,36rem)] overflow-y-auto': kind === 'ticket' }"
        :tabindex="kind === 'ticket' ? 0 : undefined" :role="kind === 'ticket' ? 'region' : undefined"
        :aria-label="kind === 'ticket' ? heading : undefined">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-600 dark:bg-slate-800 dark:text-slate-300"
            :class="{ 'sticky top-0 z-10': kind === 'ticket' }">
            <tr>
              <th scope="col" class="px-4 py-3">{{ $t('Nomor') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Judul') }}</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th v-if="kind !== 'project'" scope="col" class="px-4 py-3">{{ $t('Prioritas') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Deadline') }}</th>
              <th v-if="kind === 'ticket'" scope="col" class="px-4 py-3">{{ $t('Mulai dikerjakan') }}</th>
              <th scope="col" class="px-4 py-3">{{ $t('Dibuat') }}</th>
              <th v-if="kind === 'ticket'" scope="col" class="px-4 py-3">{{ $t('Penilaian') }}</th>
              <th v-if="!archived" scope="col" class="px-4 py-3">{{ $t('Aksi') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="item in items.data" :key="item.id">
              <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ item[kind + '_no'] || '—' }}</td>
              <td class="min-w-40 px-4 py-3 font-semibold"><Link class="hover:underline" :href="item.links.show">{{ item.title }}</Link></td>
              <td class="whitespace-nowrap px-4 py-3"><StatusPill :status="item.status" :label="item.status_label" size="sm" /></td>
              <td v-if="kind !== 'project'" class="px-4 py-3 capitalize">{{ item.priority ? $t(formatStatusLabel(item.priority)) : '—' }}</td>
              <td class="whitespace-nowrap px-4 py-3">{{ item.due_display || '—' }}</td>
              <td v-if="kind === 'ticket'" class="whitespace-nowrap px-4 py-3">{{ item.worked_on_display || '—' }}</td>
              <td class="whitespace-nowrap px-4 py-3">{{ item.created_display || '—' }}</td>
              <td v-if="kind === 'ticket'" class="whitespace-nowrap px-4 py-3">
                <Link v-if="item.feedback_rating != null || item.status === 'done'" :href="item.links.show + '#ticket-review'"
                  :aria-label="item.feedback_rating != null ? $t(':count dari 5 bintang', { count: item.feedback_rating }) : undefined"
                  class="inline-flex items-center font-medium text-indigo-700 hover:underline dark:text-indigo-300">
                  <template v-if="item.feedback_rating != null">
                    <span v-for="star in 5" :key="star" aria-hidden="true" class="material-icons text-base"
                      :class="star <= item.feedback_rating ? 'text-amber-500 dark:text-amber-300' : 'text-slate-400 dark:text-slate-500'"
                    >{{ star <= item.feedback_rating ? 'star' : 'star_outline' }}</span>
                  </template>
                  <template v-else>{{ $t('Belum dinilai') }}</template>
                </Link>
                <span v-else>—</span>
              </td>
              <td v-if="!archived" class="space-x-3 whitespace-nowrap px-4 py-3">
                <Link v-if="item.links.edit" class="font-medium text-indigo-700 hover:underline dark:text-indigo-300"
                  :href="item.links.edit">{{ $t('Edit') }}</Link>
                <button v-if="item.links.delete" type="button" class="font-medium text-rose-700 hover:underline dark:text-rose-300"
                  @click="remove(item)">{{ $t('Hapus') }}</button>
              </td>
            </tr>
            <tr v-if="!items.data.length">
              <td :colspan="kind === 'ticket' ? (archived ? 8 : 9) : kind === 'task' ? 7 : 6" class="p-6 text-center text-slate-500">{{ $t('Belum ada data') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav v-if="items.links?.length > 3" class="flex flex-wrap justify-end gap-2 border-t p-4 dark:border-slate-700" :aria-label="$t('Halaman')">
        <template v-for="(link, index) in items.links" :key="index">
          <Link v-if="link.url" :href="link.url" :aria-current="link.active ? 'page' : undefined" preserve-scroll
            class="rounded-lg border px-3 py-1.5 text-sm dark:border-slate-700" :class="{ 'bg-indigo-600 text-white': link.active }">
            {{ index === 0 ? $t('Sebelumnya') : index === items.links.length - 1 ? $t('Berikutnya') : link.label }}
          </Link>
        </template>
      </nav>
    </div>

    <dialog v-if="kind === 'ticket'" ref="deleteDialog" aria-labelledby="ticket-delete-title" @cancel.prevent="closeDelete"
      class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
      <form v-if="selectedTicket" class="space-y-4 p-5" @submit.prevent="deleteTicket">
        <header>
          <h2 id="ticket-delete-title" class="text-lg font-semibold">{{ $t('Hapus Tiket?') }}</h2>
          <p class="mt-1 break-words text-sm text-slate-600 dark:text-slate-300">{{ selectedTicket.title }}</p>
        </header>
        <div>
          <label for="ticket-deletion-reason" class="text-sm font-medium">{{ $t('Alasan penghapusan') }}</label>
          <textarea id="ticket-deletion-reason" v-model="deleteForm.deletion_reason" rows="4" maxlength="2000" required autofocus
            :disabled="deleteForm.processing" :aria-invalid="Boolean(deleteForm.errors.deletion_reason)"
            :aria-describedby="deleteForm.errors.deletion_reason ? 'ticket-deletion-error' : undefined"
            class="mt-1 block w-full rounded-lg border-slate-300 bg-transparent text-sm dark:border-slate-600" />
          <p v-if="deleteForm.errors.deletion_reason" id="ticket-deletion-error" role="alert"
            class="mt-1 text-sm text-rose-700 dark:text-rose-300">{{ deleteForm.errors.deletion_reason }}</p>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" :disabled="deleteForm.processing" class="rounded-lg border px-4 py-2 text-sm font-semibold dark:border-slate-700"
            @click="closeDelete">{{ $t('Batal') }}</button>
          <button type="submit" :disabled="!canDelete" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
            {{ $t('Hapus') }}
          </button>
        </div>
      </form>
    </dialog>
  </div>
</template>

<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, reactive, ref } from 'vue'
import { useI18n } from '../i18n'
import AppLayout from '../Layouts/AppLayout.vue'
import StatusPill from '../Components/StatusPill.vue'
import { formatStatusLabel } from '../utils/statusTheme'
import resolveRoute from '../utils/resolveRoute'

defineOptions({ layout: AppLayout })
const props = defineProps({
  kind: { type: String, required: true },
  items: { type: Object, required: true },
  summary: { type: Object, required: true },
  statusOptions: { type: Array, required: true },
  filters: { type: Object, default: () => ({}) },
})
const { t } = useI18n()
const archived = computed(() => props.kind === 'ticket' && props.filters.deleted === 1)
const heading = computed(() => t(archived.value ? 'Tiket Dihapus' : { ticket: 'Laporan Tiket', task: 'Laporan Task', project: 'Laporan Project' }[props.kind]))
const metrics = computed(() => [
  { key: 'total', label: t('Total Data') },
  { key: 'in_progress', label: t('In Progress') },
  { key: 'done', label: t('Done') },
])
const form = reactive({ q: '', status: '', from: '', to: '', ...props.filters })
const report = computed(() => props.kind + 's.report')
const downloadUrl = computed(() => resolveRoute(report.value + '.download', props.filters))
const archiveToggleUrl = computed(() => resolveRoute(report.value, archived.value ? {} : { deleted: 1 }))
const deleteDialog = ref(null)
const selectedTicket = ref(null)
const deleteForm = useForm({ deletion_reason: '', from: '' })
const canDelete = computed(() => Boolean(deleteForm.deletion_reason.trim()) && !deleteForm.processing)

function apply() {
  router.get(resolveRoute(report.value), { ...form, ...(archived.value ? { deleted: 1 } : {}) }, { preserveState: true, preserveScroll: true })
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
