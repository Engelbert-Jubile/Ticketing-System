<template>
  <WorkItemProgress
    header-icon="pending_actions"
    :heading="$t('Project In Progress')"
    :subtitle="$t('Daftar project yang sedang berjalan.')"
    :empty-message="$t('Tidak ada project yang sedang berjalan.')"
    :report-url="resolveRoute('projects.report')"
    :report-label="$t('Laporan Project')"
    :items="items"
    :first-row="projects.from ?? 1"
    :pagination="projects"
    :busy="loading"
    show-deadline
    @refresh="refresh"
  >
    <template #controls>
      <label class="flex items-center gap-2 text-sm text-white">
        {{ $t('Tampilkan') }}
        <select class="rounded-lg border-slate-300 py-1 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"
          :value="filters.per_page" :disabled="loading" @change="changePerPage">
          <option v-for="size in pageSizes" :key="size" :value="size">{{ size }}</option>
        </select>
      </label>
    </template>
  </WorkItemProgress>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import WorkItemProgress from '@/Components/WorkItemProgress.vue'
import resolveRoute from '@/utils/resolveRoute'

const props = defineProps({
  projects: { type: Object, required: true },
  filters: { type: Object, required: true },
})

const loading = ref(false)
const items = computed(() => props.projects.data.map(project => ({ ...project, number: project.project_no })))
const pageSizes = computed(() => [...new Set([6, 12, 24, props.filters.per_page])].sort((left, right) => left - right))

const visitOptions = {
  preserveScroll: true,
  onStart: () => { loading.value = true },
  onFinish: () => { loading.value = false },
}

function changePerPage(event) {
  router.get(resolveRoute('projects.on-progress'), { per_page: Number(event.target.value) }, {
    ...visitOptions,
    preserveState: true,
    replace: true,
  })
}

function refresh() {
  router.reload({ ...visitOptions, only: ['projects', 'sidebarMetrics'] })
}
</script>
