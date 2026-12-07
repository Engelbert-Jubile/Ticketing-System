<template>
  <section id="ticket-review" aria-labelledby="ticket-review-title" class="scroll-mt-28 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 id="ticket-review-title" class="flex items-center gap-2 text-lg font-semibold">
        <span aria-hidden="true" class="material-icons text-lg text-amber-600 dark:text-amber-300">star_outline</span>
        {{ $t('Ulasan penyelesaian') }}
      </h2>
      <button v-if="state?.feedback && state.can_feedback && !editingReview" type="button" @click="editReview"
        class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
        {{ $t('Ubah penilaian') }}
      </button>
    </div>

    <template v-if="state">
      <article v-if="state.feedback" class="space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div role="img" :aria-label="$t(':count dari 5 bintang', { count: state.feedback.rating })" class="flex items-center">
            <span v-for="star in 5" :key="star" aria-hidden="true" class="material-icons text-xl"
              :class="star <= state.feedback.rating ? 'text-amber-500 dark:text-amber-300' : 'text-slate-400 dark:text-slate-500'"
            >{{ star <= state.feedback.rating ? 'star' : 'star_outline' }}</span>
          </div>
          <p class="text-sm text-slate-500 dark:text-slate-300">
            <span v-if="state.feedback.reviewer">{{ state.feedback.reviewer }}<template v-if="state.feedback.hide_name"> ({{ $t('Nama disembunyikan') }})</template></span>
            <span v-else-if="state.feedback.hide_name">{{ $t('Nama disembunyikan') }}</span>
            <template v-if="reviewDate">
              <span v-if="state.feedback.reviewer || state.feedback.hide_name" aria-hidden="true"> · </span>
              {{ $t('Terakhir disimpan') }}
              <time :datetime="reviewDate">{{ formatReviewDate(reviewDate) }}</time>
            </template>
          </p>
        </div>
        <dl v-if="state.feedback.details_visible" class="space-y-3 text-sm">
          <div v-if="state.feedback.quick_tags.length">
            <dt class="font-medium">{{ $t('Pilihan ulasan cepat') }}</dt>
            <dd class="mt-1 flex flex-wrap gap-1.5">
              <span v-for="tag in state.feedback.quick_tags" :key="tag"
                class="rounded-full border border-slate-200 px-2.5 py-1 dark:border-slate-600">{{ $t(tag) }}</span>
            </dd>
          </div>
          <div>
            <dt class="font-medium">{{ $t('Komentar') }}</dt>
            <dd class="mt-1 whitespace-pre-wrap break-words text-slate-600 dark:text-slate-300">{{ state.feedback.comment || $t('Tidak ada komentar.') }}</dd>
          </div>
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <dt class="font-medium">{{ $t('Tindak lanjut') }}</dt>
            <dd :class="state.feedback.reopen_requested ? 'font-medium text-amber-700 dark:text-amber-300' : 'text-slate-600 dark:text-slate-300'">
              {{ $t(state.feedback.reopen_requested ? 'Diminta' : 'Tidak diminta') }}
            </dd>
          </div>
        </dl>
      </article>
      <p v-else-if="!state.can_feedback" class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Belum ada penilaian.') }}</p>

      <TicketReviewForm v-if="state.can_feedback && (!state.feedback || editingReview)"
        :ticket-id="ticketId" :initial-review="state.feedback" :cancellable="editingReview"
        @saved="onReviewSaved" @cancel="editingReview = false" />
      <p v-if="reviewSaved" role="status" class="text-sm text-emerald-700 dark:text-emerald-300">{{ $t('Penilaian tersimpan.') }}</p>
    </template>
    <p v-else-if="error" role="alert" class="text-sm text-rose-700 dark:text-rose-300">
      {{ $t('Penilaian belum dapat dimuat.') }} <button type="button" class="underline" @click="load()">{{ $t('Coba lagi') }}</button>
    </p>
    <p v-else role="status" class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Memuat penilaian…') }}</p>
  </section>

  <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="text-lg font-semibold">{{ $t("Aktivitas dan kolaborasi") }}</h2>
    <p v-if="error" role="alert" class="text-sm text-rose-600">{{ error }} <button type="button" class="underline" @click="load()">{{ $t("Coba lagi") }}</button></p>
    <p v-if="!state && !error" role="status">{{ $t("Memuat aktivitas…") }}</p>
    <template v-if="state">
      <div>
        <h3 class="font-semibold">{{ $t("Checklist penyelesaian") }}</h3>
        <p v-if="!state.checklist.length" class="mt-2 text-sm text-slate-500">{{ $t("Belum ada checklist.") }}</p>
        <label v-for="item in state.checklist" :key="item.id" class="mt-2 flex items-center gap-3 text-sm">
          <input type="checkbox" :checked="Boolean(item.done)" :disabled="state.read_only || !state.can_internal || busy" @change="toggleItem(item, $event.target.checked)" />
          <span :class="{ 'line-through text-slate-500': item.done }">{{ item.title }}</span>
        </label>
        <form v-if="state.can_internal && !state.read_only" @submit.prevent="addItem" class="mt-3 flex gap-2"><input v-model="checkTitle" :aria-label="$t(&quot;Checklist baru&quot;)" required maxlength="255" :placeholder="$t(&quot;Tambahkan langkah penyelesaian&quot;)" class="min-w-0 flex-1 rounded-lg dark:bg-slate-800" /><button :disabled="busy" class="rounded-lg border px-3 py-2">{{ $t("Tambah") }}</button></form>
      </div>
      <form v-if="!state.read_only" @submit.prevent="send" class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
        <label class="block text-sm font-semibold">{{ $t("Pesan") }}<textarea v-model="body" required maxlength="5000" rows="3" class="mt-2 w-full rounded-xl dark:bg-slate-800" :placeholder="$t(&quot;Tulis pembaruan. Gunakan @username untuk menyebut peserta ticket.&quot;)" /></label>
        <label v-if="state.can_internal" class="flex items-center gap-2 text-sm"><input v-model="internal" type="checkbox" />{{ $t("Catatan internal untuk agent/admin") }}</label>
        <button :disabled="busy || !body.trim()" class="rounded-lg bg-blue-600 px-4 py-2 text-white disabled:opacity-50">{{ busy ? $t('Menyimpan…') : $t('Kirim pesan') }}</button>
      </form>
      <div class="space-y-3">
        <p v-if="!state.messages.data.length" class="text-sm text-slate-500">{{ $t("Belum ada percakapan.") }}</p>
        <article v-for="message in state.messages.data" :key="message.id" class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
          <p class="text-sm font-semibold">{{ message.first_name }} {{ message.last_name }} <span v-if="message.internal" class="ml-2 text-amber-700 dark:text-amber-300">Internal</span></p>
          <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ message.body }}</p><time class="mt-2 block text-xs text-slate-500">{{ message.created_at }}</time>
        </article>
        <div class="flex justify-between"><button v-if="state.messages.prev_page_url" class="text-sm text-blue-600" @click="load(state.messages.prev_page_url)">{{ $t("Lebih baru") }}</button><button v-if="state.messages.next_page_url" class="text-sm text-blue-600" @click="load(state.messages.next_page_url)">{{ $t("Lebih lama") }}</button></div>
      </div>
      <p role="status" class="text-sm text-emerald-700 dark:text-emerald-300">{{ success }}</p>
    </template>
  </section>
</template>
<script setup>
import { translateUi as uiText, uiLocale } from '../i18n'

import axios from 'axios'
import { computed, inject, onMounted, ref, watch } from 'vue'
import resolveRoute from '@/utils/resolveRoute'
import TicketReviewForm from './TicketReviewForm.vue'
const props = defineProps({ ticketId: { type: Number, required: true } })
const state = ref(null), error = ref(''), success = ref(''), busy = ref(false), body = ref(''), internal = ref(false), checkTitle = ref('')
const savedReview = ref(null)
const savedTicketReview = inject('savedTicketReview')
const reviewDate = computed(() => state.value?.feedback?.updated_at || state.value?.feedback?.created_at)
const editingReview = ref(false), reviewSaved = ref(false)
const url = name => resolveRoute(name, { ticket: props.ticketId })
async function load(href) {
  const reviewAtStart = savedReview.value
  try {
    error.value = ''
    const { data } = await axios.get(href || url('tickets.collaboration'))
    state.value = { ...data, feedback: reviewAtStart === savedReview.value ? data.feedback : savedReview.value }
  } catch (_) {
    error.value = uiText('Aktivitas belum dapat dimuat.')
  }
}
async function save(name, data, after) { if (busy.value) return; busy.value = true; error.value = ''; success.value = ''; try { await axios.post(url(name), data); after?.(); await load(); success.value = uiText("Perubahan tersimpan.") } catch (e) { error.value = Object.values(e.response?.data?.errors || {}).flat().join(' ') || uiText("Perubahan gagal disimpan. Coba kembali.") } finally { busy.value = false } }
const send = () => save('tickets.messages.store', { body: body.value, internal: internal.value }, () => body.value = '')
const addItem = () => save('tickets.checklist.store', { title: checkTitle.value }, () => checkTitle.value = '')
const toggleItem = (item, done) => save('tickets.checklist.store', { id: item.id, done })
function editReview() {
  reviewSaved.value = false
  editingReview.value = true
}

function formatReviewDate(value) {
  return new Intl.DateTimeFormat(uiLocale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

function onReviewSaved(feedback) {
  savedReview.value = feedback
  if (state.value) state.value.feedback = feedback
  editingReview.value = false
  reviewSaved.value = true
}

watch(savedTicketReview, review => {
  if (review?.ticketId === props.ticketId) onReviewSaved(review.feedback)
})

onMounted(() => load())
</script>
