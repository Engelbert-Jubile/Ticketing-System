<template>
  <section id="ticket-review" aria-labelledby="ticket-review-title" class="scroll-mt-28 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 id="ticket-review-title" class="flex items-center gap-2 text-lg font-semibold">
        <span aria-hidden="true" class="material-icons text-lg text-amber-600 dark:text-amber-300">star_outline</span>
        {{ $t('Ulasan penyelesaian') }}
      </h2>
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

      <TicketReviewForm v-if="state.can_feedback && !state.feedback" :ticket-id="ticketId" @saved="onReviewSaved" />
      <p v-if="reviewSaved" role="status" class="text-sm text-emerald-700 dark:text-emerald-300">{{ $t('Penilaian tersimpan.') }}</p>
    </template>
    <p v-else-if="error" role="alert" class="text-sm text-rose-700 dark:text-rose-300">
      {{ $t('Penilaian belum dapat dimuat.') }} <button type="button" class="underline" @click="load()">{{ $t('Coba lagi') }}</button>
    </p>
    <p v-else role="status" class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Memuat penilaian…') }}</p>
  </section>

</template>
<script setup>
import { uiLocale } from '../i18n'

import axios from 'axios'
import { computed, inject, onMounted, ref, watch } from 'vue'
import resolveRoute from '@/utils/resolveRoute'
import TicketReviewForm from './TicketReviewForm.vue'
const props = defineProps({ ticketId: { type: Number, required: true } })
const state = ref(null)
const error = ref(false)
const savedReview = ref(null)
const savedTicketReview = inject('savedTicketReview')
const reviewDate = computed(() => state.value?.feedback?.updated_at || state.value?.feedback?.created_at)
const reviewSaved = ref(false)
async function load() {
  const reviewAtStart = savedReview.value
  try {
    error.value = false
    const { data } = await axios.get(resolveRoute('tickets.collaboration', { ticket: props.ticketId }), {
      params: { section: 'feedback' },
    })
    state.value = { ...data, feedback: reviewAtStart === savedReview.value ? data.feedback : savedReview.value }
  } catch (_) {
    error.value = true
  }
}
function formatReviewDate(value) {
  return new Intl.DateTimeFormat(uiLocale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

function onReviewSaved(feedback) {
  savedReview.value = feedback
  if (state.value) state.value.feedback = feedback
  reviewSaved.value = true
}

watch(savedTicketReview, review => {
  if (review?.ticketId === props.ticketId) onReviewSaved(review.feedback)
})

onMounted(() => load())
</script>
