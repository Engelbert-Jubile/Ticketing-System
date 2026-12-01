<template>
  <Teleport to="body">
    <dialog
      ref="dialog" aria-labelledby="required-ticket-review-title" class="ticket-review-dialog m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl bg-white p-6 text-slate-900 shadow-xl dark:bg-slate-900 dark:text-white"
      @cancel.prevent
    >
      <h2 id="required-ticket-review-title" class="text-xl font-bold">{{ $t('Ulasan penyelesaian') }}</h2>
      <p class="mt-3 text-sm font-semibold">{{ ticket.ticket_no }} · {{ ticket.title }}</p>
      <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $t('Berikan penilaian untuk melanjutkan.') }}</p>

      <form class="mt-5 space-y-4" @submit.prevent="save">
        <label class="block text-sm font-medium">
          {{ $t('Penilaian') }}
          <select v-model="rating" required autofocus :disabled="saving"
            class="mt-1 block w-full rounded-lg border-slate-300 bg-transparent dark:border-slate-600 dark:bg-slate-800">
            <option value="" disabled>{{ $t('Pilih penilaian') }}</option>
            <option v-for="value in 5" :key="value" :value="value">{{ value }} / 5</option>
          </select>
        </label>
        <label class="block text-sm font-medium">
          {{ $t('Catatan (opsional)') }}
          <textarea v-model="comment" rows="3" maxlength="2000" :disabled="saving"
            class="mt-1 block w-full rounded-lg border-slate-300 bg-transparent dark:border-slate-600 dark:bg-slate-800"
            :placeholder="$t('Masukan untuk tim')" />
        </label>
        <label class="flex items-center gap-2 text-sm">
          <input v-model="reopenRequested" type="checkbox" :disabled="saving" />
          {{ $t('Saya membutuhkan tindak lanjut kembali') }}
        </label>
        <p v-if="error" role="alert" class="text-sm text-rose-700 dark:text-rose-300">{{ error }}</p>
        <div class="flex justify-end">
          <SaveButton :disabled="!rating" :processing="saving">{{ $t('Simpan penilaian') }}</SaveButton>
        </div>
      </form>
    </dialog>
  </Teleport>
</template>

<script setup>
import axios from 'axios'
import { onMounted, ref } from 'vue'
import { translateUi } from '../i18n'
import resolveRoute from '../utils/resolveRoute'

const props = defineProps({ ticket: { type: Object, required: true } })
const emit = defineEmits(['saved'])
const dialog = ref(null)
const rating = ref('')
const comment = ref('')
const reopenRequested = ref(false)
const saving = ref(false)
const error = ref('')

onMounted(() => dialog.value.showModal())

async function save() {
  if (!rating.value || saving.value) return
  saving.value = true
  error.value = ''
  try {
    const { data } = await axios.post(resolveRoute('tickets.feedback.store', { ticket: props.ticket.id }), {
      rating: rating.value,
      comment: comment.value,
      reopen_requested: reopenRequested.value,
    })
    emit('saved', { ticketId: props.ticket.id, feedback: data.feedback })
  } catch (e) {
    error.value = Object.values(e.response?.data?.errors ?? {}).flat().join(' ')
      || translateUi('Penilaian gagal disimpan.')
  } finally {
    saving.value = false
  }
}
</script>

<style>
.ticket-review-dialog::backdrop {
  background-color: rgb(2 6 23 / 70%);
}

html:has(.ticket-review-dialog[open]) {
  overflow: hidden;
}
</style>
