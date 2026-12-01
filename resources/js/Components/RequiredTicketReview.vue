<template>
  <Teleport to="body">
    <dialog
      ref="dialog" aria-labelledby="required-ticket-review-title" class="ticket-review-dialog m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-3xl bg-white text-slate-900 shadow-xl dark:bg-slate-900 dark:text-white"
      @cancel.prevent
    >
      <header class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
        <span aria-hidden="true" class="material-icons rounded-xl bg-teal-50 p-2 text-xl text-teal-800 dark:bg-teal-950 dark:text-teal-200">rate_review</span>
        <div class="min-w-0">
          <h2 id="required-ticket-review-title" class="text-lg font-bold">{{ $t('Ulasan penyelesaian') }}</h2>
          <p class="break-words text-sm text-slate-600 dark:text-slate-300">{{ ticket.ticket_no }} · {{ ticket.title }}</p>
        </div>
      </header>
      <TicketReviewForm :ticket-id="ticket.id" autofocus class="p-5" @saved="onSaved" />
    </dialog>
  </Teleport>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import TicketReviewForm from './TicketReviewForm.vue'

const props = defineProps({ ticket: { type: Object, required: true } })
const emit = defineEmits(['saved'])
const dialog = ref(null)
onMounted(() => dialog.value.showModal())

function onSaved(feedback) {
  emit('saved', { ticketId: props.ticket.id, feedback })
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
