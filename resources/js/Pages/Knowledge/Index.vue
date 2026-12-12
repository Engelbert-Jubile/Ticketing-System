<template>
  <div class="mx-auto max-w-7xl text-slate-900 dark:text-slate-100">
    <Head :title="entry?.title || $t('Panduan dan template')" />

    <template v-if="entry">
      <Link :href="index_url" class="mb-5 inline-flex items-center gap-2 text-sm font-semibold text-teal-700 hover:underline dark:text-teal-300">
        <span class="material-icons text-lg" aria-hidden="true">arrow_back</span>
        {{ $t('Panduan dan template') }}
      </Link>

      <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <header class="flex flex-wrap items-start justify-between gap-5 border-b border-slate-200 bg-teal-50/70 px-6 py-7 dark:border-slate-700 dark:bg-teal-950/40 sm:px-8">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 text-sm font-medium text-teal-800 dark:text-teal-200">
              <span class="material-icons text-xl" aria-hidden="true">{{ kindIcon(entry.kind) }}</span>
              {{ kindLabel(entry.kind) }}
              <span aria-hidden="true">·</span>
              {{ entry.category || $t('Umum') }}
              <span v-if="!entry.published" :class="draftBadge">{{ $t('Draf') }}</span>
            </div>
            <h1 class="mt-3 break-words text-3xl font-bold tracking-tight sm:text-4xl">{{ entry.title }}</h1>
            <p class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-sm text-slate-600 dark:text-slate-300">
              <span>{{ $t(entry.published ? 'Terbuka untuk semua pengguna' : 'Akses penulis dan superadmin') }}</span>
              <span v-if="entry.unit">{{ $t('Disusun oleh unit :unit', { unit: entry.unit }) }}</span>
              <time :datetime="entry.updated_at">{{ formatDate(entry.updated_at) }}</time>
            </p>
          </div>
          <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <Link v-if="entry.use_url" :href="entry.use_url" :class="primaryButton">
              <span class="material-icons text-lg" aria-hidden="true">confirmation_number</span>
              {{ $t('Gunakan template') }}
            </Link>
            <button v-if="entry.can_edit" type="button" :class="secondaryButton" @click="editor?.open(entry)">
              <span class="material-icons text-lg" aria-hidden="true">edit</span>{{ $t('Edit') }}
            </button>
            <button v-if="entry.can_edit" type="button" :class="secondaryButton" @click="deleteDialog?.showModal()">
              <span class="material-icons text-lg text-rose-600 dark:text-rose-400" aria-hidden="true">delete_outline</span>{{ $t('Hapus') }}
            </button>
          </div>
        </header>

        <div class="grid gap-6 p-6 sm:p-8" :class="entry.body && entry.documents.length ? 'xl:grid-cols-[minmax(0,1fr)_19rem]' : ''">
          <div v-if="entry.body || entry.checklist.length" class="min-w-0 space-y-7">
            <p v-if="entry.body" class="whitespace-pre-wrap break-words text-[0.95rem] leading-7 text-slate-700 dark:text-slate-200">{{ entry.body }}</p>
            <div v-if="entry.checklist.length">
              <h2 class="text-lg font-semibold">{{ $t('Checklist') }}</h2>
              <ol class="mt-3 divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                <li v-for="(item, index) in entry.checklist" :key="index" class="flex gap-3 px-4 py-3 text-sm">
                  <span class="material-icons text-lg text-teal-700 dark:text-teal-300" aria-hidden="true">check_circle_outline</span>
                  <span class="min-w-0 break-words">{{ item }}</span>
                </li>
              </ol>
            </div>
          </div>

          <section v-if="entry.documents.length" aria-labelledby="knowledge-documents" class="min-w-0 self-start rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/70">
            <h2 id="knowledge-documents" class="mb-3 text-base font-semibold">{{ $t('Dokumen terlampir') }}</h2>
            <ul class="space-y-3">
              <li v-for="file in entry.documents" :key="file.id" class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start gap-3">
                  <span class="material-icons rounded-lg bg-teal-50 p-2 text-xl text-teal-700 dark:bg-teal-950 dark:text-teal-300" aria-hidden="true">{{ file.preview_url ? 'picture_as_pdf' : 'description' }}</span>
                  <div class="min-w-0">
                    <p class="break-words text-sm font-semibold">{{ file.name }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ formatSize(file.size) }}</p>
                  </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm font-semibold text-teal-700 dark:text-teal-300">
                  <a v-if="file.preview_url" :href="file.preview_url" target="_blank" rel="noopener" class="hover:underline">{{ $t('Pratinjau PDF') }}</a>
                  <a :href="file.download_url" class="inline-flex items-center gap-1 hover:underline">
                    <span class="material-icons text-base" aria-hidden="true">download</span>{{ $t('Unduh') }}
                  </a>
                </div>
              </li>
            </ul>
          </section>
        </div>
      </div>

      <dialog v-if="entry.can_edit" ref="deleteDialog" aria-labelledby="knowledge-delete-title" :class="dialogClass" @cancel="preventDeleteCancel">
        <form class="p-6" @submit.prevent="deleteEntry">
          <h2 id="knowledge-delete-title" class="text-xl font-bold">{{ $t('Hapus panduan atau template?') }}</h2>
          <p class="mt-2 break-words text-sm text-slate-600 dark:text-slate-300">{{ entry.title }} · {{ $t('Dokumen terlampir ikut dihapus.') }}</p>
          <div class="mt-6 flex flex-wrap justify-end gap-2">
            <button type="button" autofocus :class="secondaryButton" :disabled="removal.processing" @click="deleteDialog.close()">{{ $t('Batal') }}</button>
            <button type="submit" :disabled="removal.processing" class="rounded-xl bg-rose-700 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-60">{{ $t('Hapus') }}</button>
          </div>
        </form>
      </dialog>
    </template>

    <template v-else>
      <header class="knowledge-hero flex flex-wrap items-center justify-between gap-6 overflow-hidden rounded-3xl px-6 py-8 text-white sm:px-9 sm:py-10">
        <div class="flex min-w-0 items-start gap-4 sm:items-center sm:gap-5">
          <span aria-hidden="true" class="material-icons hidden rounded-2xl border border-white/25 bg-white/10 p-3 text-4xl sm:inline-flex">auto_stories</span>
          <div class="min-w-0">
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('Panduan dan template') }}</h1>
            <p class="mt-2 max-w-xl text-sm leading-6 text-teal-50 sm:text-base">{{ $t('Cari panduan kerja, unduh dokumen, atau mulai ticket dengan template tim.') }}</p>
          </div>
        </div>
        <button v-if="can_manage" type="button" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-teal-900 shadow-sm hover:bg-teal-50" @click="editor?.open()">
          <span class="material-icons text-xl" aria-hidden="true">add</span>{{ $t('Tambah panduan atau template') }}
        </button>
      </header>

      <div class="mt-6 rounded-2xl border border-slate-200 bg-white px-4 pt-2 dark:border-slate-700 dark:bg-slate-900 sm:px-6">
        <nav :aria-label="$t('Jenis panduan')" class="flex flex-wrap gap-x-4 border-b border-slate-200 dark:border-slate-700 sm:gap-x-7">
          <Link v-for="tab in tabs" :key="tab.kind" :href="index_url" :data="query({ kind: tab.kind })" :aria-current="activeKind === tab.kind ? 'page' : undefined" preserve-scroll
            class="inline-flex items-center gap-2 border-b-2 px-0.5 py-3 text-sm font-semibold transition-colors"
            :class="activeKind === tab.kind ? 'border-teal-600 text-teal-800 dark:border-teal-400 dark:text-teal-200' : 'border-transparent text-slate-600 hover:text-teal-800 dark:text-slate-300 dark:hover:text-teal-200'">
            <span class="material-icons hidden text-lg sm:inline" aria-hidden="true">{{ tab.icon }}</span>
            {{ tab.label }}
            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ tab.count }}</span>
          </Link>
        </nav>

        <form class="grid gap-3 py-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(8rem,0.8fr)_minmax(15rem,1fr)]" @submit.prevent="applyFilters">
          <div class="flex min-w-0 flex-wrap items-stretch gap-2 sm:flex-nowrap">
            <label class="relative min-w-40 flex-1">
              <span class="sr-only">{{ $t('Cari panduan') }}</span>
              <span class="material-icons pointer-events-none absolute left-3 top-2.5 text-xl text-slate-500" aria-hidden="true">search</span>
              <input v-model="searchText" type="search" maxlength="150" :placeholder="$t('Cari judul, isi, atau nama dokumen')" :class="[fieldClass, 'pl-10']" />
            </label>
            <button type="submit" :class="primaryButton">{{ $t('Cari') }}</button>
          </div>
          <label>
            <span class="sr-only">{{ $t('Kategori') }}</span>
            <select v-model="category" :class="fieldClass" @change="applyFilters()">
              <option value="">{{ $t('Semua kategori') }}</option>
              <option v-if="category && !categories.includes(category)" :value="category">{{ category }}</option>
              <option v-for="item in categories" :key="item" :value="item">{{ item }}</option>
            </select>
          </label>
          <div class="flex min-w-0 gap-2">
            <label v-if="has_drafts || status" class="min-w-0 flex-1">
              <span class="sr-only">{{ $t('Status') }}</span>
              <select v-model="status" :class="fieldClass" @change="applyFilters()">
                <option value="">{{ $t('Semua status') }}</option>
                <option value="published">{{ $t('Terbit') }}</option>
                <option value="draft">{{ $t('Draf') }}</option>
              </select>
            </label>
            <label class="min-w-0 flex-1">
              <span class="sr-only">{{ $t('Urutkan') }}</span>
              <select v-model="sort" :class="fieldClass" @change="applyFilters()">
                <option value="updated">{{ $t('Terakhir diperbarui') }}</option>
                <option value="title">{{ $t('Judul A–Z') }}</option>
              </select>
            </label>
          </div>
        </form>
      </div>

      <div class="my-5 flex flex-wrap items-center justify-between gap-2 text-sm">
        <p class="font-medium text-slate-600 dark:text-slate-300" aria-live="polite">{{ $t(':count hasil', { count: entries.total }) }}</p>
        <Link v-if="hasFilters" :href="index_url" preserve-scroll class="font-semibold text-teal-700 hover:underline dark:text-teal-300">{{ $t('Reset filter') }}</Link>
      </div>

      <div v-if="entries.data.length" class="grid gap-4 xl:grid-cols-2">
        <article v-for="item in entries.data" :key="item.id" class="flex min-w-0 flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition-colors hover:border-teal-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-teal-700">
          <div class="flex items-start gap-3">
            <span class="material-icons rounded-xl p-2.5 text-2xl" :class="item.kind === 'template' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' : 'bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-300'" aria-hidden="true">{{ kindIcon(item.kind) }}</span>
            <div class="min-w-0 flex-1">
              <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold text-slate-600 dark:text-slate-300">
                <span>{{ kindLabel(item.kind) }}</span><span aria-hidden="true">·</span><span class="break-words">{{ item.category || $t('Umum') }}</span>
                <span v-if="!item.published" :class="draftBadge">{{ $t('Draf') }}</span>
              </p>
              <h2 class="mt-1.5 break-words text-lg font-bold leading-snug">
                <Link :href="item.url" class="hover:text-teal-700 hover:underline dark:hover:text-teal-300">{{ item.title }}</Link>
              </h2>
            </div>
          </div>
          <p v-if="item.excerpt" class="mt-3 break-words text-sm leading-6 text-slate-600 dark:text-slate-300">{{ item.excerpt }}</p>
          <div class="grow"></div>
          <footer class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
            <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600 dark:text-slate-300">
              <time :datetime="item.updated_at">{{ formatDate(item.updated_at) }}</time>
              <span v-if="item.documents_count" class="inline-flex items-center gap-1"><span class="material-icons text-base" aria-hidden="true">attach_file</span>{{ $t(':count dokumen', { count: item.documents_count }) }}</span>
            </div>
            <Link v-if="item.use_url" :href="item.use_url" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-800 hover:bg-indigo-100 dark:bg-indigo-950 dark:text-indigo-200 dark:hover:bg-indigo-900">
              {{ $t('Gunakan template') }}<span class="material-icons text-base" aria-hidden="true">arrow_forward</span>
            </Link>
            <Link v-else :href="item.url" class="inline-flex items-center gap-1 font-semibold text-teal-700 hover:underline dark:text-teal-300">
              <span class="text-sm">{{ $t('Lihat detail') }}</span><span class="material-icons text-lg" aria-hidden="true">arrow_forward</span>
            </Link>
          </footer>
        </article>
      </div>
      <div v-else class="rounded-3xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center dark:border-slate-700 dark:bg-slate-900">
        <span class="material-icons rounded-2xl bg-teal-50 p-4 text-3xl text-teal-700 dark:bg-teal-950 dark:text-teal-300" aria-hidden="true">{{ hasFilters ? 'search_off' : 'auto_stories' }}</span>
        <h2 class="mt-4 text-lg font-bold">{{ hasFilters ? $t('Tidak ada hasil yang cocok') : $t('Koleksi ini masih kosong') }}</h2>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ hasFilters ? $t('Coba kata kunci atau filter lain.') : $t('Panduan dan template kerja akan tampil di sini setelah ditambahkan.') }}</p>
        <button v-if="can_manage && !hasFilters" type="button" :class="[primaryButton, 'mt-5']" @click="editor?.open(activeKind || 'article')">{{ $t('Tambah panduan atau template') }}</button>
      </div>

      <nav v-if="entries.last_page > 1" :aria-label="$t('Halaman hasil')" class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
        <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" :class="secondaryButton">{{ $t('Sebelumnya') }}</Link>
        <span v-else></span>
        <span>{{ $t('Halaman :page dari :total', { page: entries.current_page, total: entries.last_page }) }}</span>
        <Link v-if="entries.next_page_url" :href="entries.next_page_url" :class="secondaryButton">{{ $t('Berikutnya') }}</Link>
        <span v-else></span>
      </nav>
    </template>

    <Editor v-if="can_manage" ref="editor" :save-url="save_url" :assignees="assignees" />
  </div>
</template>

<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from '@/i18n'
import Editor from './Editor.vue'

const props = defineProps({
  entry: Object,
  entries: Object,
  categories: { type: Array, default: () => [] },
  counts: { type: [Object, Array], default: () => ({}) },
  filters: { type: [Object, Array], default: () => ({}) },
  has_drafts: Boolean,
  can_manage: Boolean,
  index_url: { type: String, required: true },
  save_url: String,
  assignees: { type: Array, default: () => [] },
})

const { t } = useI18n()
const page = usePage()
const editor = ref(null)
const deleteDialog = ref(null)
const removal = useForm({})
const searchText = ref('')
const category = ref('')
const status = ref('')
const sort = ref('updated')

watch(() => props.filters, filters => {
  searchText.value = filters.q || ''
  category.value = filters.category || ''
  status.value = filters.status || ''
  sort.value = filters.sort || 'updated'
}, { immediate: true })

const activeKind = computed(() => props.filters.kind || '')
const hasFilters = computed(() => Boolean(props.filters.q || props.filters.category || props.filters.status || props.filters.sort === 'title'))
const tabs = computed(() => [
  { kind: '', label: t('Semua'), icon: 'apps', count: (Number(props.counts.article) || 0) + (Number(props.counts.template) || 0) },
  { kind: 'article', label: t('Panduan'), icon: 'menu_book', count: props.counts.article || 0 },
  { kind: 'template', label: t('Template ticket'), icon: 'assignment', count: props.counts.template || 0 },
])

const fieldClass = 'w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-teal-600 focus:ring-teal-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100'
const primaryButton = 'inline-flex items-center justify-center gap-2 rounded-xl bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 dark:bg-teal-600 dark:hover:bg-teal-700'
const secondaryButton = 'inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-slate-50 disabled:opacity-60 dark:border-slate-600 dark:bg-slate-900 dark:hover:bg-slate-800'
const dialogClass = 'm-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const draftBadge = 'rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200'

const kindLabel = kind => t(kind === 'template' ? 'Template ticket' : 'Panduan')
const kindIcon = kind => kind === 'template' ? 'assignment' : 'menu_book'
const locale = computed(() => page.props.locale === 'id' ? 'id-ID' : 'en-US')
const formatDate = value => value ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(value)) : ''
const formatSize = size => new Intl.NumberFormat(locale.value, {
  style: 'unit',
  unit: size >= 1048576 ? 'megabyte' : 'kilobyte',
  maximumFractionDigits: 1,
}).format(size >= 1048576 ? size / 1048576 : size / 1024)

function query(overrides = {}) {
  return Object.fromEntries(Object.entries({
    q: searchText.value.trim(),
    kind: activeKind.value,
    category: category.value,
    status: status.value,
    sort: sort.value === 'title' ? 'title' : '',
    ...overrides,
  }).filter(([, value]) => value))
}

function applyFilters() {
  router.get(props.index_url, query(), { preserveScroll: true })
}

function preventDeleteCancel(event) {
  if (removal.processing) event.preventDefault()
}

function deleteEntry() {
  removal.delete(props.entry.delete_url, { onSuccess: () => deleteDialog.value?.close() })
}
</script>

<style scoped>
.knowledge-hero {
  background: radial-gradient(ellipse at 85% 0%, #128478 0%, transparent 58%), linear-gradient(110deg, #123638 0%, #14534f 62%, #126c60 100%);
}
</style>
