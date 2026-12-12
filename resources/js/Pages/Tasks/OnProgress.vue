<template>
  <WorkItemProgress
    header-icon="pending_actions"
    :heading="$t('Task sedang dikerjakan')"
    :subtitle="$t('Daftar task yang sedang dikerjakan.')"
    :empty-message="$t('Tidak ada pekerjaan untuk filter ini')"
    :report-url="resolveRoute('tasks.report')"
    :report-label="$t('Laporan Task')"
    :items="items"
    :first-row="results.from ?? 1"
    :pagination="results"
    :busy="loading"
    show-deadline
    @refresh="refresh"
  >
    <template #filters>
      <form class="grid items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-[2fr_1fr_auto]" @submit.prevent="apply">
        <label class="min-w-0 text-sm">
          {{ $t('Kata Kunci') }}
          <input v-model="form.query" maxlength="150" type="search" :placeholder="$t('Nomor atau judul pekerjaan')"
            class="mt-1 w-full rounded-lg border-slate-300 bg-transparent text-sm dark:border-slate-600" />
        </label>
        <label class="min-w-0 text-sm">
          Status
          <select v-model="form.status" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-900">
            <option value="">{{ $t('Dikerjakan / konfirmasi') }}</option>
            <option v-for="(label, value) in statuses" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
        <div class="flex flex-wrap gap-2">
          <button type="submit" class="btn-filter-apply" :disabled="loading">{{ $t('Terapkan') }}</button>
          <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm dark:border-slate-600" :disabled="loading" @click="reset">{{ $t('Reset') }}</button>
        </div>
      </form>
    </template>
  </WorkItemProgress>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import WorkItemProgress from '@/Components/WorkItemProgress.vue'
import resolveRoute from '@/utils/resolveRoute'

const props = defineProps({
  filters: { type: Object, required: true },
  statuses: { type: Object, required: true },
  results: { type: Object, required: true },
})

const page = usePage()
const form = reactive({ query: '', status: '' })
const loading = ref(false)

watch(() => props.filters, filters => {
  form.query = filters.query ?? ''
  form.status = filters.status ?? ''
}, { immediate: true })

const dateFormatter = computed(() => new Intl.DateTimeFormat(page.props.locale === 'id' ? 'id-ID' : 'en-GB', {
  dateStyle: 'medium', timeStyle: 'short',
}))
const items = computed(() => props.results.data.map(task => ({
  ...task,
  due_display: task.due_at ? dateFormatter.value.format(new Date(task.due_at)) : null,
  links: { show: task.url },
})))

const visitOptions = {
  preserveScroll: true,
  onStart: () => { loading.value = true },
  onFinish: () => { loading.value = false },
}

function apply() {
  router.get(resolveRoute('tasks.on-progress'), { ...form }, { ...visitOptions, preserveState: true })
}

function reset() {
  Object.assign(form, { query: '', status: '' })
  apply()
}

function refresh() {
  router.reload({ ...visitOptions, only: ['results', 'sidebarMetrics'] })
}
</script>
