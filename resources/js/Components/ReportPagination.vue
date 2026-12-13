<template>
  <nav v-if="pagination.last_page > 1" :aria-label="label" :aria-busy="loading"
    class="flex flex-wrap items-center justify-end gap-2 rounded-b-[inherit] border-t border-slate-200 p-4 dark:border-slate-700">
    <template v-for="(link, index) in pagination.links" :key="index">
      <span v-if="link.active" aria-current="page" class="rounded-lg border border-indigo-600 bg-indigo-600 px-3 py-1.5 text-sm text-white">
        {{ link.label }}
      </span>
      <a v-else-if="link.url" :href="`${pageHref(link.url)}#${target}`" @click="visit($event, link.url)"
        class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-indigo-600 dark:border-slate-700 dark:text-indigo-300"
        :rel="index === 0 ? 'prev' : index === pagination.links.length - 1 ? 'next' : undefined">
        {{ index === 0 ? $t('Sebelumnya') : index === pagination.links.length - 1 ? $t('Berikutnya') : link.label }}
      </a>
      <span v-else-if="index > 0 && index < pagination.links.length - 1" class="px-1 text-sm text-slate-500 dark:text-slate-300">{{ link.label }}</span>
    </template>
    <p v-if="failed" role="alert" class="w-full text-right text-sm text-rose-700 dark:text-rose-300">
      {{ $t('Gagal memuat halaman. Silakan coba lagi.') }}
    </p>
  </nav>
</template>

<script setup>
import axios from 'axios'
import { router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
  pagination: { type: Object, required: true },
  label: { type: String, required: true },
  target: { type: String, required: true },
  table: { type: String, default: 'items' },
})

const page = usePage()
const loading = ref(false)
const failed = ref(false)
const isMembers = computed(() => props.table === 'members')
const pageParam = computed(() => isMembers.value ? 'members_page' : 'page')
const paginatorKey = computed(() => isMembers.value ? 'breakdownPagination' : props.table)
let activeRequest

function pageHref(url) {
  const currentUrl = new URL(page.url, window.location.origin)
  const linkedPage = new URL(url, currentUrl).searchParams.get(pageParam.value)
  currentUrl.searchParams.set(pageParam.value, linkedPage ?? '1')
  return currentUrl.pathname + currentUrl.search
}

async function visit(event, link) {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
  event.preventDefault()

  activeRequest?.abort()
  const request = new AbortController()
  activeRequest = request
  loading.value = true
  failed.value = false

  const url = new URL(pageHref(link), window.location.origin)

  try {
    const { data } = await axios.get(url.pathname + url.search, {
      headers: { Accept: 'application/json', 'X-Report-Page': props.table },
      signal: request.signal,
    })
    if (request.signal.aborted) return

    const pagination = data?.[paginatorKey.value]
    if (!Number.isInteger(pagination?.current_page)) {
      failed.value = true
      return
    }

    url.searchParams.set(pageParam.value, pagination.current_page)
    router.push({
      url: url.pathname + url.search,
      props: current => ({ ...current, ...data }),
      preserveState: true,
      preserveScroll: true,
    })
  } catch {
    if (!request.signal.aborted) failed.value = true
  } finally {
    if (activeRequest === request) {
      activeRequest = null
      loading.value = false
    }
  }
}

watch(() => page.url, () => {
  activeRequest?.abort()
  failed.value = false
}, { flush: 'sync' })
onBeforeUnmount(() => activeRequest?.abort())
</script>
