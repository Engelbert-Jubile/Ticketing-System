<template>
  <Teleport to="body">
    <dialog ref="dialog" class="ticket-update-dialog" aria-labelledby="ticket-update-heading"
      @cancel.prevent="close" @close="selection = null">
      <form v-if="selection" :aria-busy="form.processing" @submit.prevent="save">
        <header class="flex items-start gap-3 border-b border-slate-200 bg-slate-50 p-5 dark:border-slate-700 dark:bg-slate-800/70">
          <span class="material-icons grid size-11 shrink-0 place-items-center rounded-xl bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200" aria-hidden="true">{{ fields[selection.field].icon }}</span>
          <div class="min-w-0 flex-1">
            <h2 id="ticket-update-heading" class="text-lg font-bold tracking-tight">{{ $t(fields[selection.field].title) }}</h2>
            <p class="break-words text-sm text-slate-600 dark:text-slate-300">{{ selection.ticket.title }}</p>
            <p class="mt-0.5 font-mono text-xs text-slate-500 dark:text-slate-400">{{ selection.ticket.ticket_no }}</p>
          </div>
          <button type="button" :aria-label="$t('Tutup')" :disabled="form.processing" @click="close"
            class="material-icons rounded-lg p-1.5 text-xl text-slate-500 transition-colors hover:bg-slate-200 dark:text-slate-300 dark:hover:bg-slate-700">close</button>
        </header>

        <div class="space-y-4 p-5">
          <p class="text-sm text-slate-600 dark:text-slate-300">
            {{ $t('Nilai saat ini') }} <strong class="ml-1 text-slate-900 dark:text-slate-100">{{ currentValue }}</strong>
          </p>
          <label v-if="options.length" class="block text-sm font-semibold">
            {{ $t(fields[selection.field].label) }}
            <select v-model="value" required autofocus :disabled="form.processing" class="ticket-update-input">
              <option value="" disabled>{{ $t('Pilih opsi') }}</option>
              <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </label>

          <TicketConfirmationFields v-if="selection.field === 'status' && value" v-model:note="note" v-model:evidence="form.evidence"
            :confirmation="isConfirmation" :errors="form.errors" :disabled="form.processing"
            @update:ready="evidenceReady = $event" @image-processing="imageProcessing = $event" />

          <template v-if="selection.field === 'due_at'">
            <label class="block text-sm font-semibold">
              {{ $t('Deadline baru') }}
              <input v-model="value" type="date" :min="minDeadline" required autofocus :disabled="form.processing" class="ticket-update-input" />
            </label>
            <label class="block text-sm font-semibold">
              {{ $t('Alasan perubahan deadline') }}
              <textarea v-model="form.deadline_reason" rows="3" maxlength="1000" required :disabled="form.processing" class="ticket-update-input" />
            </label>
          </template>

          <p v-for="message in fieldErrors" :key="message" role="alert" class="text-sm text-rose-700 dark:text-rose-300">{{ message }}</p>
        </div>

        <footer class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/70">
          <button type="button" :disabled="form.processing" @click="close"
            class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold transition-colors hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-700">{{ $t('Batal') }}</button>
          <button type="submit" :disabled="!canSave"
            class="inline-flex items-center gap-2 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white transition-colors enabled:hover:bg-indigo-800 disabled:opacity-50">
            <span v-if="form.processing" aria-hidden="true" class="size-4 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin"></span>
            {{ $t('Simpan perubahan') }}
          </button>
        </footer>
      </form>
    </dialog>
  </Teleport>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'
import TicketConfirmationFields from './TicketConfirmationFields.vue'

const props = defineProps({
  statusOptions: { type: Array, required: true },
  priorityOptions: { type: Array, required: true },
  minDeadline: String,
})

const fields = {
  status: { title: 'Ubah status', label: 'Status baru', icon: 'sync_alt' },
  priority: { title: 'Ubah prioritas', label: 'Prioritas baru', icon: 'flag' },
  due_at: { title: 'Ubah deadline', icon: 'event' },
}
const dialog = ref(null)
const selection = ref(null)
const value = ref('')
const evidenceReady = ref(false)
const imageProcessing = ref(false)
const form = useForm({ status_note: '', confirmation_note: '', evidence: [], deadline_reason: '' })
const isConfirmation = computed(() => selection.value?.field === 'status' && value.value === 'confirmation')
const note = computed({
  get: () => isConfirmation.value ? form.confirmation_note : form.status_note,
  set: text => {
    if (isConfirmation.value) form.confirmation_note = text
    else form.status_note = text
  },
})
const currentValue = computed(() => {
  const { ticket, field } = selection.value
  if (field === 'status') return ticket.status_label
  if (field === 'priority') return props.priorityOptions.find(option => option.value === ticket.priority)?.label ?? '—'
  return ticket.due_display || '—'
})
const options = computed(() => {
  const { ticket, field } = selection.value
  if (field === 'status') return props.statusOptions.filter(option => ticket.editable.statuses.includes(option.value))
  if (field === 'priority') return props.priorityOptions.filter(option => option.value !== ticket.priority)
  return []
})
const canSave = computed(() => {
  if (!selection.value || !value.value || form.processing || imageProcessing.value) return false
  if (selection.value.field === 'due_at') {
    return value.value !== selection.value.ticket.due_date && Boolean(form.deadline_reason.trim())
  }
  return !isConfirmation.value || evidenceReady.value
})
const fieldErrors = computed(() => [form.errors.status, form.errors.priority, form.errors.due_at, form.errors.deadline_reason].filter(Boolean))

async function open(ticket, field) {
  form.resetAndClearErrors()
  imageProcessing.value = false
  evidenceReady.value = false
  selection.value = { ticket, field }
  value.value = field === 'due_at' ? ticket.due_date ?? '' : ''
  await nextTick()
  dialog.value.showModal()
}

function close() {
  if (!form.processing) dialog.value?.close()
}

function save() {
  if (!canSave.value) return
  const { field, ticket } = selection.value
  form.transform(data => {
    const payload = { [field]: value.value, from: window.location.pathname + window.location.search }
    if (field === 'status') {
      payload.evidence = data.evidence
      payload[isConfirmation.value ? 'confirmation_note' : 'status_note'] = note.value
    }
    if (field === 'due_at') payload.deadline_reason = data.deadline_reason.trim()
    return payload
  }).put(ticket.links.update, {
    preserveScroll: true,
    onSuccess: () => dialog.value?.close(),
  })
}

defineExpose({ open })
</script>

<style scoped>
.ticket-update-input {
  @apply mt-1.5 block w-full rounded-xl border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-900;
}
.ticket-update-dialog {
  @apply fixed inset-0 m-auto h-fit max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto overscroll-contain rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100;
  opacity: 0;
  transform: translateY(8px) scale(.985);
  transition: opacity 180ms ease, transform 180ms ease, display 180ms allow-discrete, overlay 180ms allow-discrete;
}
.ticket-update-dialog::backdrop {
  background: rgb(15 23 42 / 0%);
  transition: background-color 180ms ease, display 180ms allow-discrete, overlay 180ms allow-discrete;
}
.ticket-update-dialog[open] {
  opacity: 1;
  transform: none;
}
.ticket-update-dialog[open]::backdrop {
  background-color: rgb(15 23 42 / 56%);
}
@starting-style {
  .ticket-update-dialog[open] {
    opacity: 0;
    transform: translateY(8px) scale(.985);
  }
  .ticket-update-dialog[open]::backdrop {
    background-color: rgb(15 23 42 / 0%);
  }
}
@media (prefers-reduced-motion: reduce) {
  .ticket-update-dialog, .ticket-update-dialog::backdrop {
    transition: none;
  }
}
</style>
