<template>
  <Teleport to="body">
    <Transition name="ticket-drawer">
      <aside v-show="isOpen" ref="drawer" id="ticket-collaboration" aria-labelledby="ticket-collaboration-title" :inert="!isOpen"
        class="ticket-drawer fixed bottom-0 right-0 z-[35] flex min-h-0 w-full flex-col overflow-hidden border-l border-slate-200 bg-white text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:w-[28rem]"
        @keydown.esc="closeDrawer">
        <header class="shrink-0 space-y-2 border-b border-slate-200 bg-teal-50/80 px-3 py-3 dark:border-slate-700 dark:bg-teal-950/60">
          <div class="flex items-center gap-2">
            <span class="material-icons shrink-0 rounded-lg bg-teal-700 p-1.5 text-base text-white" aria-hidden="true">forum</span>
            <h2 id="ticket-collaboration-title" class="min-w-0 flex-1 text-sm font-semibold leading-tight">{{ $t('Aktivitas dan kolaborasi') }}</h2>
            <button type="button" :aria-label="$t('Segarkan percakapan')" :title="$t('Segarkan percakapan')" :disabled="loading || !ticketId"
              class="material-icons shrink-0 rounded-lg p-1.5 text-lg hover:bg-teal-100 disabled:opacity-50 dark:hover:bg-teal-900"
              @click="load({ scrollToLatest: true })">refresh</button>
            <button ref="closeButton" type="button" :aria-label="$t('Tutup')"
              class="material-icons shrink-0 rounded-lg p-1.5 text-lg hover:bg-teal-100 dark:hover:bg-teal-900" @click="closeDrawer">close</button>
          </div>
          <label v-if="tickets.length" class="block text-xs font-semibold text-teal-900 dark:text-teal-100">
            {{ $t('Tiket yang dibahas') }}
            <select :value="ticketId" class="mt-1 block w-full truncate rounded-xl border-teal-200 bg-white text-sm dark:border-teal-800 dark:bg-slate-900"
              @change="$emit('select-ticket', Number($event.target.value))">
              <optgroup v-for="group in ticketGroups" :key="group.label" :label="$t(group.label)">
                <option v-for="ticket in group.tickets" :key="ticket.id" :value="ticket.id">{{ ticket.ticket_no || '#' + ticket.id }} · {{ ticket.title }}</option>
              </optgroup>
            </select>
          </label>
        </header>

        <div v-if="ticketId" class="flex shrink-0 gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-700">
          <button v-for="item in panes" :key="item.value" type="button"
            class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl px-2 py-2 text-sm font-medium transition"
            :class="pane === item.value ? 'bg-teal-100 text-teal-900 dark:bg-teal-950 dark:text-teal-100' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
            :aria-pressed="pane === item.value" @click="pane = item.value">
            <span class="material-icons text-lg" aria-hidden="true">{{ item.icon }}</span>
            {{ $t(item.label) }}
          </button>
        </div>

        <p v-if="!ticketId" class="p-5 text-sm text-slate-500 dark:text-slate-300">{{ $t('Tidak ada tiket dalam hasil laporan ini.') }}</p>
        <p v-else-if="loadError" role="alert" class="mx-4 mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-200">
          {{ $t('Aktivitas belum dapat dimuat.') }}
          <button type="button" class="font-medium underline" @click="load()">{{ $t('Coba lagi') }}</button>
        </p>
        <p v-else-if="!state" role="status" class="p-5 text-sm text-slate-500 dark:text-slate-300">{{ $t('Memuat aktivitas…') }}</p>

        <div v-if="state" v-show="pane === 'messages'" class="flex min-h-0 flex-1 flex-col">
          <div ref="thread" class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-slate-50/80 p-3 dark:bg-slate-950/40">
            <div class="flex min-h-full flex-col gap-4">
              <button v-if="hasOlder" type="button" :disabled="loading" class="self-center rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-teal-800 hover:border-teal-600 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-teal-200"
                @click="load({ before: messages[0]?.id })">{{ $t('Lebih lama') }}</button>
              <div v-if="!messages.length" class="m-auto flex flex-col items-center gap-2 text-sm text-slate-500 dark:text-slate-300">
                <span class="material-icons rounded-2xl bg-white p-3 text-2xl text-teal-700 shadow-sm dark:bg-slate-800 dark:text-teal-300" aria-hidden="true">chat_bubble_outline</span>
                {{ $t('Belum ada percakapan.') }}
              </div>
              <div role="log" :aria-label="$t('Pesan')" aria-relevant="additions" class="mt-auto flex flex-col gap-4">
                <article v-for="message in messages" :key="message.id" class="flex max-w-[92%] items-end gap-2"
                  :class="isOwn(message) ? 'self-end' : 'self-start'">
                  <span v-if="!isOwn(message)" aria-hidden="true" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-100 text-[0.65rem] font-bold text-teal-900 dark:bg-teal-900 dark:text-teal-100">{{ initials(message) }}</span>
                  <div class="min-w-0">
                    <div class="mb-1 flex flex-wrap items-center gap-x-2 px-1 text-xs text-slate-500 dark:text-slate-400" :class="{ 'justify-end': isOwn(message) }">
                      <span class="font-semibold text-slate-700 dark:text-slate-200">{{ author(message) }}</span>
                      <time :datetime="message.created_at">{{ dateTime.format(new Date(message.created_at)) }}</time>
                    </div>
                    <div class="rounded-2xl border px-3.5 py-2.5"
                      :class="message.internal ? 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/60'
                        : isOwn(message) ? 'rounded-br-sm border-teal-200 bg-teal-100 dark:border-teal-800 dark:bg-teal-950'
                        : 'rounded-bl-sm border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800'">
                      <span v-if="message.internal" class="mb-1 inline-flex items-center gap-1 text-xs font-medium text-amber-800 dark:text-amber-200">
                        <span class="material-icons text-sm" aria-hidden="true">lock</span>{{ $t('Internal') }}
                      </span>
                      <p class="whitespace-pre-wrap text-sm leading-relaxed [overflow-wrap:anywhere]">
                        <template v-for="(part, index) in message.body.split(mentionPattern)" :key="index">
                          <strong v-if="index % 2" class="font-bold">{{ part }}</strong><template v-else>{{ part }}</template>
                        </template>
                      </p>
                    </div>
                  </div>
                </article>
              </div>
            </div>
          </div>

          <form v-if="!readOnly" class="shrink-0 border-t border-slate-200 p-3 dark:border-slate-700" @submit.prevent="send">
            <div class="relative rounded-2xl border border-slate-300 bg-white focus-within:border-teal-600 focus-within:ring-1 focus-within:ring-teal-600 dark:border-slate-600 dark:bg-slate-800">
              <ul v-if="mention" id="ticket-mention-list" role="listbox" :aria-label="$t('Peserta tiket')"
                class="absolute inset-x-0 bottom-full z-10 mb-2 max-h-52 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-xl dark:border-slate-700 dark:bg-slate-800">
                <li v-for="(user, index) in suggestions" :id="'ticket-mention-' + user.id" :key="user.id" role="option"
                  :aria-selected="index === activeSuggestion" class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2"
                  :class="index === activeSuggestion ? 'bg-teal-100 dark:bg-teal-950' : 'hover:bg-slate-100 dark:hover:bg-slate-700'"
                  @mouseenter="activeSuggestion = index" @mousedown.prevent @click="selectMention(user)">
                  <span class="truncate font-medium">{{ user.name }}</span>
                  <span class="truncate text-xs text-slate-500 dark:text-slate-300">@{{ user.username }}</span>
                </li>
                <li v-if="!suggestions.length" role="presentation" class="px-3 py-2 text-slate-500 dark:text-slate-300">{{ $t('Tidak ada peserta yang bisa disebut.') }}</li>
              </ul>
              <textarea ref="composer" v-model="body" rows="3" maxlength="5000" :readonly="busy"
                :aria-label="$t('Pesan')" aria-autocomplete="list"
                :aria-controls="mention ? 'ticket-mention-list' : undefined"
                :aria-activedescendant="mention && suggestions[activeSuggestion] ? 'ticket-mention-' + suggestions[activeSuggestion].id : undefined"
                :placeholder="$t('Tulis pesan…')"
                class="block w-full resize-none rounded-t-2xl border-0 bg-transparent px-3.5 py-3 text-sm focus:ring-0"
                @input="syncMention" @click="syncMention" @select="syncMention" @blur="mention = null"
                @keyup.left="syncMention" @keyup.right="syncMention" @keyup.home="syncMention" @keyup.end="syncMention"
                @keydown="handleComposerKey" />
              <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 px-2 py-2 dark:border-slate-700">
                <button type="button" :aria-label="$t('Sebut peserta tiket')" :title="$t('Sebut peserta tiket')" :disabled="busy"
                  class="material-icons rounded-lg p-2 text-lg text-teal-700 hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-slate-700" @mousedown.prevent @click="insertAt">alternate_email</button>
                <label v-if="state.can_internal" class="flex min-w-0 items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                  <input v-model="internal" type="checkbox" :disabled="busy" class="rounded text-teal-700 focus:ring-teal-600"
                    :aria-label="$t('Catatan internal untuk agent/admin')" />
                  {{ $t('Internal') }}
                </label>
                <button type="submit" :disabled="busy || !body.trim()" class="ml-auto inline-flex items-center gap-1 rounded-lg bg-teal-700 px-2.5 py-2 text-xs font-semibold text-white hover:bg-teal-800 disabled:opacity-50">
                  {{ $t('Kirim pesan') }}<span aria-hidden="true" class="material-icons text-base">send</span>
                </button>
              </div>
            </div>
          </form>
        </div>

        <section v-if="state" v-show="pane === 'checklist'" class="min-h-0 flex-1 overflow-auto p-5">
          <div class="mb-4 flex items-center justify-between gap-3">
            <h3 class="text-sm font-semibold">{{ $t('Checklist penyelesaian') }}</h3>
            <span v-if="state.checklist.length" class="rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800 dark:bg-teal-950 dark:text-teal-200">
              {{ state.checklist.filter(item => item.done).length }} / {{ state.checklist.length }}
            </span>
          </div>
          <p v-if="!state.checklist.length" class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Belum ada checklist.') }}</p>
          <ul v-else class="divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
            <li v-for="item in state.checklist" :key="item.id">
              <label class="flex items-start gap-3 p-3 text-sm">
                <input type="checkbox" class="mt-0.5 rounded text-teal-700 focus:ring-teal-600" :checked="Boolean(item.done)"
                  :disabled="readOnly || !state.can_internal || busy" @change="toggleItem(item, $event)" />
                <span class="min-w-0 break-words" :class="{ 'line-through text-slate-500': item.done }">{{ item.title }}</span>
              </label>
            </li>
          </ul>
          <form v-if="state.can_internal && !readOnly" class="mt-4 flex gap-2" @submit.prevent="addItem">
            <input v-model="checkTitle" required maxlength="255" :aria-label="$t('Checklist baru')" :placeholder="$t('Tambahkan langkah penyelesaian')"
              class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm focus:border-teal-600 focus:ring-teal-600 dark:border-slate-600 dark:bg-slate-800" />
            <button type="submit" :disabled="busy || !checkTitle.trim()" class="rounded-xl bg-teal-700 px-3 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-50">{{ $t('Tambah') }}</button>
          </form>
        </section>
        <p v-if="saveError" role="alert" class="px-4 pb-3 text-sm text-rose-700 dark:text-rose-300">{{ saveError }}</p>
        <p v-if="ticketId && readOnly" role="status" class="border-t border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
          {{ $t(archived ? 'Tiket Telah Dihapus' : 'Tiket selesai. Riwayat kolaborasi hanya dapat dibaca.') }}
        </p>
      </aside>
    </Transition>
  </Teleport>
</template>

<script setup>
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { translateUi, uiLocale } from '../i18n'
import resolveRoute from '../utils/resolveRoute'

const props = defineProps({
  ticketId: Number,
  tickets: { type: Array, required: true },
  archived: Boolean,
  openOnLoad: Boolean,
})
defineEmits(['select-ticket'])

const page = usePage()
const panes = [
  { value: 'messages', icon: 'chat_bubble_outline', label: 'Pesan' },
  { value: 'checklist', icon: 'checklist', label: 'Checklist' },
]
const allMention = 'all'
const refreshInterval = 4000
const pane = ref('messages')
const drawer = ref(null)
const closeButton = ref(null)
const thread = ref(null)
const composer = ref(null)
const isOpen = ref(false)
const state = ref(null)
const messages = ref([])
const hasOlder = ref(false)
const loading = ref(false)
const loadError = ref(false)
const busy = ref(false)
const saveError = ref('')
const body = ref('')
const internal = ref(false)
const checkTitle = ref('')
const mention = ref(null)
const activeSuggestion = ref(0)
let pendingLoad
let refreshTimer
let opener
let requests = new AbortController()

const ticketGroups = computed(() => {
  if (props.archived) return [{ label: 'Tiket Dihapus', tickets: props.tickets }]
  return [
    { label: 'Tiket aktif', tickets: props.tickets.filter(ticket => !['done', 'cancelled'].includes(ticket.status)) },
    { label: 'Cancelled', tickets: props.tickets.filter(ticket => ticket.status === 'cancelled') },
    { label: 'Tiket selesai', tickets: props.tickets.filter(ticket => ticket.status === 'done') },
  ].filter(group => group.tickets.length)
})
const readOnly = computed(() => props.archived || state.value?.read_only
  || props.tickets.some(ticket => ticket.id === props.ticketId && ticket.status === 'done'))
const dateTime = computed(() => new Intl.DateTimeFormat(uiLocale.value, { dateStyle: 'medium', timeStyle: 'short' }))
const isOwn = message => Number(message.user_id) === Number(page.props.auth?.user?.id)
const author = message => [message.first_name, message.last_name].filter(Boolean).join(' ') || '—'
const initials = message => author(message).split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase()
const url = name => resolveRoute(name, { ticket: props.ticketId })
const mentionPattern = computed(() => {
  const handles = [...new Set([allMention, ...(state.value?.mention_handles ?? [])])]
    .sort((left, right) => right.length - left.length)
    .map(handle => handle.replace(/[.*+?^$\{\}()|[\]\\]/g, '\\$&'))
  const prefix = /(?<![\p{L}\p{N}_.@-])@/.source
  const suffix = /(?![\p{L}\p{N}_@-]|\.[\p{L}\p{N}_.@-])/.source
  return new RegExp('(' + prefix + '(?:' + handles.join('|') + ')' + suffix + ')', 'iu')
})
const suggestions = computed(() => {
  if (!mention.value) return []
  const query = mention.value.query.toLowerCase()
  const users = (state.value?.mentionable ?? []).filter(user => !internal.value || user.can_read_internal)
  const canMentionAll = state.value?.mention_all?.[internal.value ? 'internal' : 'public']
  const candidates = canMentionAll
    ? [{ id: allMention, username: allMention, name: translateUi('Semua peserta tiket') }, ...users]
    : users
  return candidates.filter(user => user.name.toLowerCase().includes(query) || user.username.toLowerCase().includes(query))
})

async function openDrawer(event) {
  if (event?.currentTarget) opener = event.currentTarget
  if (isOpen.value) return
  isOpen.value = true
  await nextTick()
  if (!isOpen.value) return
  closeButton.value?.focus({ preventScroll: true })
  load({ scrollToLatest: true })
}

function closeDrawer(event, restoreFocus = true) {
  if (event?.defaultPrevented) return
  if (restoreFocus) {
    const focusTarget = opener?.isConnected ? opener : document.querySelector('button[aria-controls="ticket-collaboration"]')
    focusTarget?.focus({ preventScroll: true })
  }
  isOpen.value = false
  mention.value = null
}

function closeOnOutsideClick(event) {
  const target = event.target
  if (!isOpen.value || !(target instanceof Element) || drawer.value?.contains(target)
    || target.closest('[aria-controls="ticket-collaboration"]')) return

  closeDrawer(event, false)
}

function toggleDrawer(event) {
  if (isOpen.value) {
    opener = event.currentTarget
    closeDrawer(event)
  } else {
    openDrawer(event)
  }
}

defineExpose({ isOpen, toggleDrawer, openDrawer })

function load(options = {}) {
  if (!props.ticketId) return
  if (pendingLoad) return pendingLoad
  const { signal } = requests
  loading.value = true
  pendingLoad = fetchActivity(options, signal).finally(() => {
    if (signal.aborted) return
    loading.value = false
    pendingLoad = null
  })
  return pendingLoad
}

async function fetchActivity({ before, after, quiet, scrollToLatest }, signal) {
  try {
    const { data } = await axios.get(url('tickets.collaboration'), {
      params: { section: 'chat', before, after },
      headers: quiet ? { 'X-Background-Poll': '1' } : undefined,
      signal,
    })
    if (signal.aborted) return
    if (after !== undefined && state.value?.can_internal !== data.can_internal) {
      if (!data.can_internal) messages.value = messages.value.filter(message => !message.internal)
      return await fetchActivity({ quiet, scrollToLatest }, signal)
    }
    const scroller = thread.value
    const previousHeight = scroller?.scrollHeight ?? 0
    const previousTop = scroller?.scrollTop ?? 0
    const nearBottom = previousHeight - previousTop - (scroller?.clientHeight ?? 0) < 64
    const incoming = after === undefined ? [...data.messages.data].reverse() : data.messages.data
    const existing = data.can_internal ? messages.value : messages.value.filter(message => !message.internal)
    state.value = data
    if (!data.can_internal) internal.value = false
    if (before) {
      messages.value = [...incoming, ...existing]
      hasOlder.value = Boolean(data.messages.next_page_url)
    } else if (after !== undefined) {
      if (incoming.length) messages.value = [...existing, ...incoming]
    } else if (incoming.some(message => message.id === existing.at(-1)?.id)) {
      messages.value = [...existing, ...incoming.filter(message => message.id > existing.at(-1).id)]
    } else {
      messages.value = incoming
      hasOlder.value = Boolean(data.messages.next_page_url)
    }
    loadError.value = false
    await nextTick()
    if (signal.aborted || !thread.value || pane.value !== 'messages' || !isOpen.value) return
    if (before) {
      thread.value.scrollTop = previousTop + thread.value.scrollHeight - previousHeight
    } else if (scrollToLatest || nearBottom) {
      thread.value.scrollTop = thread.value.scrollHeight
    }
  } catch (error) {
    if (signal.aborted || axios.isCancel(error)) return
    if ([401, 403, 404].includes(error.response?.status)) {
      state.value = null
      messages.value = []
    }
    if (!quiet || !state.value) loadError.value = true
  }
}

async function save(route, data, after, scrollToLatest = false) {
  if (busy.value || readOnly.value) return
  const { signal } = requests
  busy.value = true
  saveError.value = ''
  try {
    await axios.post(url(route), data, { signal })
    if (signal.aborted) return
    after?.()
    await pendingLoad
    if (!signal.aborted) await load({ scrollToLatest })
  } catch (error) {
    if (signal.aborted || axios.isCancel(error)) return
    saveError.value = Object.values(error.response?.data?.errors ?? {}).flat().join(' ')
      || translateUi('Perubahan gagal disimpan. Coba kembali.')
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

function send() {
  if (!body.value.trim()) return
  mention.value = null
  return save('tickets.messages.store', { body: body.value.trim(), internal: internal.value }, () => { body.value = '' }, true)
}

function addItem() {
  const title = checkTitle.value.trim()
  if (!title) return
  return save('tickets.checklist.store', { title }, () => { checkTitle.value = '' })
}

function toggleItem(item, event) {
  const done = event.target.checked
  event.target.checked = Boolean(item.done)
  return save('tickets.checklist.store', { id: item.id, done })
}

function syncMention() {
  const input = composer.value
  if (!input || document.activeElement !== input || input.selectionStart !== input.selectionEnd) {
    mention.value = null
    return
  }
  const caret = input.selectionStart
  const match = /(?:^|[^\p{L}\p{N}_.@-])@([\p{L}\p{N}_.-]*)$/u.exec(input.value.slice(0, caret))
  if (!match) {
    mention.value = null
    return
  }
  const query = match[1]
  const start = caret - query.length - 1
  const suffix = /^[\p{L}\p{N}_.-]*/u.exec(input.value.slice(caret))[0]
  if (mention.value?.start !== start || mention.value?.query !== query) activeSuggestion.value = 0
  mention.value = { start, end: caret + suffix.length, query }
}

async function replaceDraft(start, end, text, mentionCaret) {
  const next = body.value.slice(0, start) + text + body.value.slice(end)
  if (next.length > 5000) return
  body.value = next
  await nextTick()
  if (!composer.value) return
  composer.value.focus()
  const caret = mentionCaret ?? start + text.length
  composer.value.setSelectionRange(caret, caret)
  if (mentionCaret !== undefined) syncMention()
  else mention.value = null
}

function insertAt() {
  const input = composer.value
  if (!input) return
  const start = input.selectionStart
  const end = input.selectionEnd
  const prefix = /[\p{L}\p{N}_.@-]$/u.test(body.value.slice(0, start)) ? ' @' : '@'
  const separator = /^[\p{L}\p{N}_.@-]/u.test(body.value.slice(end)) ? ' ' : ''
  return replaceDraft(start, end, prefix + separator, start + prefix.length)
}

function selectMention(user) {
  if (!mention.value || busy.value) return
  const { start, end } = mention.value
  const separator = /^\s/u.test(body.value.slice(end)) ? '' : ' '
  return replaceDraft(start, end, '@' + user.username + separator)
}

function handleComposerKey(event) {
  if (event.isComposing) return
  if (mention.value && event.key === 'Escape') {
    event.preventDefault()
    mention.value = null
  } else if (mention.value && suggestions.value.length && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
    event.preventDefault()
    const count = suggestions.value.length
    activeSuggestion.value = (activeSuggestion.value + (event.key === 'ArrowDown' ? 1 : count - 1)) % count
    document.getElementById('ticket-mention-' + suggestions.value[activeSuggestion.value].id)?.scrollIntoView({ block: 'nearest' })
  } else if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault()
    const selected = suggestions.value[activeSuggestion.value]
    if (selected) selectMention(selected)
    else send()
  }
}

function syncNewMessages() {
  if (isOpen.value && !document.hidden && !busy.value && state.value) {
    load({ quiet: true, after: messages.value.at(-1)?.id ?? 0 })
  }
}

watch(suggestions, users => {
  if (activeSuggestion.value >= users.length) activeSuggestion.value = 0
})
watch(() => props.ticketId, () => {
  requests.abort()
  requests = new AbortController()
  pendingLoad = null
  state.value = null
  messages.value = []
  hasOlder.value = false
  loading.value = false
  loadError.value = false
  busy.value = false
  saveError.value = ''
  body.value = ''
  checkTitle.value = ''
  internal.value = false
  mention.value = null
  pane.value = 'messages'
  if (isOpen.value) load({ scrollToLatest: true })
})
watch(() => props.openOnLoad, open => { if (open) openDrawer() })
onMounted(() => {
  if (props.openOnLoad) openDrawer()
  refreshTimer = window.setInterval(syncNewMessages, refreshInterval)
  document.addEventListener('click', closeOnOutsideClick, true)
  document.addEventListener('visibilitychange', syncNewMessages)
})
onBeforeUnmount(() => {
  window.clearInterval(refreshTimer)
  document.removeEventListener('click', closeOnOutsideClick, true)
  document.removeEventListener('visibilitychange', syncNewMessages)
  requests.abort()
})
</script>

<style scoped>
.ticket-drawer {
  top: var(--topbar-h, 72px);
}

.ticket-drawer-enter-active,
.ticket-drawer-leave-active {
  transition: transform 260ms cubic-bezier(0.22, 1, 0.36, 1);
}

.ticket-drawer-enter-from,
.ticket-drawer-leave-to {
  transform: translateX(calc(100% + 2rem));
}

@media (prefers-reduced-motion: reduce) {
  .ticket-drawer-enter-active,
  .ticket-drawer-leave-active {
    transition: none;
  }
}
</style>
