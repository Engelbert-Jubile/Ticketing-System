<template>
  <form class="space-y-5" @submit.prevent="save">
    <fieldset :disabled="saving" class="text-center">
      <legend class="mx-auto font-semibold">{{ $t('Bagaimana hasil penyelesaiannya?') }}</legend>
      <div class="mt-2 flex justify-center gap-1 sm:gap-2" @pointerleave="hoverRating = 0">
        <label v-for="star in 5" :key="star" class="cursor-pointer" @pointerenter="hoverRating = star">
          <input
            v-model="rating" :value="star" :autofocus="autofocus && star === 1"
            :aria-label="$t(':count dari 5 bintang', { count: star })"
            type="radio" name="resolution-rating" required class="peer sr-only"
          />
          <span
            aria-hidden="true"
            class="material-icons rounded-xl p-1 text-[2.15rem] transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-teal-600 sm:p-2"
            :class="star <= (hoverRating || rating) ? 'text-amber-500' : 'text-slate-300 dark:text-slate-500'"
          >{{ star <= (hoverRating || rating) ? 'star' : 'star_outline' }}</span>
        </label>
      </div>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $t(rating ? ratingLabels[rating - 1] : 'Pilih jumlah bintang') }}</p>
    </fieldset>

    <fieldset v-if="rating && availableTags.length" :disabled="saving" class="border-t border-slate-200 pt-4 text-center dark:border-slate-700">
      <legend class="sr-only">{{ $t('Pilihan ulasan cepat') }}</legend>
      <p aria-hidden="true" class="text-sm font-semibold">{{ $t('Pilihan ulasan cepat') }}</p>
      <div class="mt-2 flex flex-wrap justify-center gap-2">
        <button
          v-for="tag in availableTags" :key="tag" type="button" :aria-pressed="selectedTags.includes(tag)"
          class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors"
          :class="selectedTags.includes(tag)
            ? 'border-teal-700 bg-teal-50 text-teal-800 dark:border-teal-300 dark:bg-teal-950 dark:text-teal-200'
            : 'border-slate-200 text-slate-700 hover:border-teal-600 dark:border-slate-600 dark:text-slate-200'"
          @click="toggleTag(tag)"
        >
          <span aria-hidden="true" class="material-icons text-sm">{{ selectedTags.includes(tag) ? 'check' : 'add' }}</span>
          {{ $t(tag) }}
        </button>
      </div>
    </fieldset>

    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
      <label class="block text-sm font-semibold">
        {{ $t('Catatan (opsional)') }}
        <textarea
          v-model="comment" rows="3" maxlength="2000" :disabled="saving" :placeholder="$t('Masukan untuk tim')"
          class="mt-1 block w-full rounded-xl border-slate-300 bg-slate-50 text-sm dark:border-slate-600 dark:bg-slate-800"
        />
      </label>
      <label class="flex items-center gap-2 text-sm">
        <input v-model="reopenRequested" type="checkbox" :disabled="saving" class="rounded" />
        {{ $t('Saya membutuhkan tindak lanjut kembali') }}
      </label>
    </div>

    <label class="flex cursor-pointer items-center gap-2.5 rounded-xl bg-slate-100 px-3 py-3 text-sm font-medium dark:bg-slate-800">
      <span aria-hidden="true" class="material-icons text-lg text-slate-500 dark:text-slate-300">visibility_off</span>
      <span class="flex-1">{{ $t('Sembunyikan nama dari ulasan') }}</span>
      <input v-model="hideName" type="checkbox" role="switch" :disabled="saving" class="peer sr-only" />
      <span
        aria-hidden="true"
        class="relative h-6 w-11 shrink-0 rounded-full bg-slate-400 transition-colors after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform peer-checked:bg-teal-700 peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-teal-700 peer-focus-visible:ring-offset-2"
      ></span>
    </label>
    <p v-if="hideName" class="text-xs text-slate-600 dark:text-slate-300">{{ $t('Nama tetap terlihat oleh superadmin.') }}</p>

    <p v-if="error" role="alert" class="text-sm text-rose-700 dark:text-rose-300">{{ error }}</p>
    <div class="flex gap-2">
      <button
        v-if="cancellable" type="button" :disabled="saving" class="rounded-xl border border-slate-200 px-4 text-sm dark:border-slate-700"
        @click="emit('cancel')"
      >{{ $t('Batal') }}</button>
      <SaveButton :disabled="!rating" :processing="saving" class="flex-1">{{ $t('Kirim ulasan') }}</SaveButton>
    </div>
  </form>
</template>

<script setup>
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { translateUi } from '../i18n'
import resolveRoute from '../utils/resolveRoute'

const props = defineProps({
  ticketId: { type: Number, required: true },
  initialReview: { type: Object, default: null },
  cancellable: Boolean,
  autofocus: Boolean,
})
const emit = defineEmits(['saved', 'cancel'])
const page = usePage()
const ratingLabels = ['Sangat buruk', 'Buruk', 'Cukup', 'Baik', 'Sangat baik']
const rating = ref(props.initialReview?.rating ?? null)
const hoverRating = ref(0)
const comment = ref(props.initialReview?.comment ?? '')
const selectedTags = ref([...(props.initialReview?.quick_tags ?? [])])
const hideName = ref(props.initialReview?.hide_name ?? false)
const reopenRequested = ref(props.initialReview?.reopen_requested ?? false)
const saving = ref(false)
const error = ref('')
const availableTags = computed(() => page.props.ticketReviewTags?.[rating.value >= 4 ? 'positive' : 'negative'] ?? [])

watch(availableTags, tags => {
  selectedTags.value = selectedTags.value.filter(tag => tags.includes(tag))
})

function toggleTag(tag) {
  if (selectedTags.value.includes(tag)) {
    selectedTags.value = selectedTags.value.filter(selected => selected !== tag)
  } else {
    selectedTags.value.push(tag)
  }
}

async function save() {
  if (!rating.value || saving.value) return
  saving.value = true
  error.value = ''
  try {
    const { data } = await axios.post(resolveRoute('tickets.feedback.store', { ticket: props.ticketId }), {
      rating: rating.value,
      comment: comment.value,
      quick_tags: selectedTags.value,
      hide_name: hideName.value,
      reopen_requested: reopenRequested.value,
    })
    emit('saved', data.feedback)
  } catch (e) {
    error.value = Object.values(e.response?.data?.errors ?? {}).flat().join(' ')
      || translateUi('Penilaian gagal disimpan.')
  } finally {
    saving.value = false
  }
}
</script>
