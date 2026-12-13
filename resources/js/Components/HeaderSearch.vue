<template>
  <form ref="searchBox" class="relative w-full max-w-[34rem]" role="search" :aria-label="placeholder"
    @submit.prevent="submit" @focusout="onFocusOut">
    <div class="flex h-11 min-w-0 items-center gap-2 rounded-xl border border-white/50 bg-white/95 px-2.5 text-slate-900 shadow-sm transition-shadow focus-within:ring-2 focus-within:ring-white/70 dark:border-white/20 dark:bg-slate-950/70 dark:text-slate-100">
      <button type="submit" :aria-label="t('Pencarian')"
        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-indigo-600 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-indigo-300 dark:hover:bg-white/10">
        <span class="material-icons !text-xl" aria-hidden="true">search</span>
      </button>
      <input id="header-search" ref="input" v-model="query" type="text" name="query" maxlength="150" autocomplete="off" enterkeyhint="search"
        role="combobox" aria-autocomplete="list" aria-keyshortcuts="Control+K Meta+K" :aria-expanded="expanded" :aria-controls="expanded ? 'header-search-options' : undefined"
        :aria-activedescendant="expanded && activeIndex >= 0 ? `header-search-option-${activeIndex}` : undefined"
        :placeholder="placeholder" :aria-label="placeholder"
        class="min-w-0 flex-1 truncate !border-0 !bg-transparent !p-0 !text-sm !text-inherit !shadow-none !ring-0 placeholder:text-slate-600 dark:placeholder:text-slate-300"
        @focus="open = true" @input="open = true" @keydown="navigate" />
      <button v-if="query" type="button" :aria-label="t('Hapus kata kunci')" :title="t('Hapus kata kunci')"
        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-slate-300 dark:hover:bg-white/10"
        @click="clear">
        <span class="material-icons !text-[18px]" aria-hidden="true">close</span>
      </button>
      <kbd v-else aria-hidden="true" class="hidden shrink-0 rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[11px] font-medium text-slate-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 md:inline-flex">{{ shortcut }}</kbd>
    </div>

    <div v-if="expanded" class="absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-xl shadow-slate-950/15 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
      <div id="header-search-options" role="listbox" :aria-label="placeholder" :aria-busy="loading"
        class="max-h-[min(22rem,45dvh)] overflow-y-auto overscroll-contain p-1.5 [scrollbar-width:thin]">
        <Link v-for="(item, index) in items" :id="`header-search-option-${index}`" :key="`${item.type}-${item.id}`"
          :href="localUrl(item.url)" role="option" tabindex="-1" :aria-selected="activeIndex === index"
          class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-left !text-inherit !no-underline"
          :class="activeIndex === index ? 'bg-indigo-50 dark:bg-indigo-950/70' : 'hover:bg-slate-50 dark:hover:bg-slate-800'"
          @mousedown.prevent @click="open = false">
          <span aria-hidden="true" class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-400/15 dark:text-indigo-200">
            <span class="material-icons !text-[18px]">{{ scopes[item.type].icon }}</span>
          </span>
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold">
              <template v-for="(part, partIndex) in item.title.split(highlightPattern)" :key="partIndex">
                <mark v-if="partIndex % 2" class="rounded-sm bg-indigo-100 text-indigo-950 dark:bg-indigo-500/35 dark:text-indigo-100">{{ part }}</mark>
                <template v-else>{{ part }}</template>
              </template>
            </span>
            <span class="mt-0.5 block truncate text-xs text-slate-500 dark:text-slate-400">
              {{ t(scopes[item.type].label) }}<template v-if="item.number"> · {{ item.number }}</template>
            </span>
          </span>
          <StatusPill :status="item.status" :label="item.status_label" size="sm" class="hidden shrink-0 sm:inline-flex" />
          <span v-if="activeIndex === index" class="material-icons hidden shrink-0 !text-base text-indigo-600 dark:text-indigo-300 sm:inline-flex" aria-hidden="true">subdirectory_arrow_left</span>
        </Link>
        <p v-if="!items.length" class="flex items-center gap-2 px-3 py-4 text-sm text-slate-600 dark:text-slate-300" role="status">
          <span v-if="loading" aria-hidden="true" class="h-4 w-4 shrink-0 rounded-full border-2 border-slate-300 border-t-indigo-600 motion-safe:animate-spin dark:border-slate-600 dark:border-t-indigo-300"></span>
          {{ t(loading ? 'Mencari…' : failed ? 'Pencarian belum bisa dimuat.' : 'Tidak ada hasil yang cocok') }}
        </p>
      </div>
      <button type="submit" class="flex w-full items-center justify-between gap-2 border-t border-slate-200 px-4 py-2.5 text-left text-sm font-semibold text-indigo-700 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-indigo-500 dark:border-slate-700 dark:text-indigo-300 dark:hover:bg-slate-800">
        {{ t('Lihat semua hasil') }}
        <span class="material-icons !text-lg" aria-hidden="true">arrow_forward</span>
      </button>
    </div>
  </form>
</template>

<script setup>
import axios from 'axios'
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import StatusPill from './StatusPill.vue'
import { useI18n } from '../i18n'

const props = defineProps({
  initialSearch: { type: String, default: '' },
  scope: { type: String, default: '' },
  url: { type: String, required: true },
})

const scopes = {
  ticket: { placeholder: 'Cari tiket…', label: 'Ticket', icon: 'confirmation_number' },
  task: { placeholder: 'Cari tugas…', label: 'Task', icon: 'task' },
  project: { placeholder: 'Cari proyek…', label: 'Project', icon: 'folder' },
}
const { t } = useI18n()
const page = usePage()
const searchBox = ref(null)
const input = ref(null)
const query = ref(props.initialSearch)
const open = ref(false)
const items = ref([])
const loading = ref(false)
const failed = ref(false)
const activeIndex = ref(-1)
const shortcut = ref('Ctrl K')
const keyword = computed(() => query.value.trim())
const expanded = computed(() => open.value && keyword.value.length >= 2)
const placeholder = computed(() => t(scopes[props.scope]?.placeholder ?? 'topbar.searchPlaceholder'))
const highlightPattern = computed(() => {
  const words = [...new Set(keyword.value.match(/[\p{L}\p{N}]+/gu) ?? [])].sort((a, b) => b.length - a.length)
  return words.length ? new RegExp(`(${words.join('|')})`, 'giu') : undefined
})

function searchParams() {
  return { query: keyword.value, ...(props.scope ? { type: props.scope } : {}) }
}

watch([expanded, keyword, () => props.scope, () => props.url], ([visible], _, onCleanup) => {
  items.value = []
  activeIndex.value = -1
  failed.value = false
  loading.value = visible
  if (!visible) return

  const controller = new AbortController()
  const timer = setTimeout(async () => {
    try {
      const { data } = await axios.get(props.url, {
        params: { ...searchParams(), suggest: 1 },
        headers: { Accept: 'application/json' },
        signal: controller.signal,
      })
      if (controller.signal.aborted) return
      if (!Array.isArray(data.items)) {
        failed.value = true
        return
      }
      items.value = data.items
    } catch {
      if (!controller.signal.aborted) failed.value = true
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  }, 220)

  onCleanup(() => {
    clearTimeout(timer)
    controller.abort()
  })
})

watch([() => props.initialSearch, () => props.scope, () => page.url], ([initial]) => {
  open.value = false
  query.value = initial
})

function submit() {
  if (!keyword.value) {
    input.value?.focus()
    return
  }

  open.value = false
  router.get(props.url, searchParams())
}

function clear() {
  query.value = ''
  input.value?.focus()
}

function localUrl(href) {
  const url = new URL(href, window.location.href)
  return url.pathname + url.search + url.hash
}

function navigate(event) {
  if (event.isComposing) return
  if (event.key === 'Escape') {
    if (open.value) event.preventDefault()
    open.value = false
    return
  }
  if (event.key === 'Enter' && expanded.value && activeIndex.value >= 0) {
    event.preventDefault()
    const item = items.value[activeIndex.value]
    open.value = false
    router.visit(localUrl(item.url))
    return
  }
  if (!['ArrowDown', 'ArrowUp'].includes(event.key) || keyword.value.length < 2) return
  event.preventDefault()
  open.value = true
  if (!items.value.length) return
  const direction = event.key === 'ArrowDown' ? 1 : -1
  const count = items.value.length
  activeIndex.value = (activeIndex.value < 0 && direction < 0) ? count - 1 : (activeIndex.value + direction + count) % count
  nextTick(() => document.getElementById(`header-search-option-${activeIndex.value}`)?.scrollIntoView({ block: 'nearest' }))
}

function onFocusOut(event) {
  if (!searchBox.value?.contains(event.relatedTarget)) open.value = false
}

function closeOutside(event) {
  if (!searchBox.value?.contains(event.target)) open.value = false
}

function openShortcut(event) {
  if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'k' || event.isComposing) return
  event.preventDefault()
  input.value?.focus()
  input.value?.select()
  open.value = true
}

onMounted(() => {
  if (/Mac|iPhone|iPad/i.test(navigator.platform)) shortcut.value = '⌘ K'
  document.addEventListener('pointerdown', closeOutside)
  document.addEventListener('keydown', openShortcut)
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', closeOutside)
  document.removeEventListener('keydown', openShortcut)
})
</script>
