<template>
  <fieldset class="space-y-3 rounded-xl border border-indigo-200 p-4 dark:border-indigo-800">
    <legend class="px-2 text-sm font-semibold">{{ $t(confirmation ? 'Bukti konfirmasi' : 'Catatan dan lampiran') }}</legend>
    <div>
      <p class="mb-1 text-sm font-medium">{{ $t('Keterangan') }}</p>
      <RichTextQuill v-if="confirmation" :model-value="note" :aria-label="$t('Keterangan')" :placeholder="$t('Tulis keterangan atau tempel tangkapan layar…')"
        :disabled="disabled" inline-images @update:model-value="$emit('update:note', $event)"
        @image-processing="$emit('image-processing', $event)" />
      <textarea v-else :value="note" :aria-label="$t('Keterangan')" rows="3" maxlength="5000" :disabled="disabled"
        class="block w-full rounded-xl border-slate-300 bg-transparent text-sm dark:border-slate-600"
        @input="$emit('update:note', $event.target.value)" />
    </div>
    <p v-if="confirmation" class="text-xs text-slate-500">{{ $t('Unggah file bukti atau tempel tangkapan layar di keterangan.') }}</p>
    <p v-else class="text-xs text-slate-500">{{ $t('Lampiran') }}</p>
    <p v-if="errors.confirmation_note" role="alert" class="text-sm text-rose-600">{{ errors.confirmation_note }}</p>
    <p v-if="errors.status_note" role="alert" class="text-sm text-rose-600">{{ errors.status_note }}</p>
    <FileUploaderPond multiple :disabled="disabled" :max-files="10" require-successful-uploads
      @uploaded="uploaded" @removed="removed" @error="uploadError = true" />
    <p v-if="evidenceError || uploadError" role="alert" class="text-sm text-rose-600">
      {{ evidenceError || $t('Selesaikan atau hapus unggahan yang belum selesai sebelum menyimpan.') }}
    </p>
  </fieldset>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import FileUploaderPond from './FileUploaderPond.vue'
import RichTextQuill from './RichTextQuill.vue'

const props = defineProps({
  note: { type: String, default: '' },
  evidence: { type: Array, default: () => [] },
  confirmation: { type: Boolean, default: true },
  disabled: Boolean,
  errors: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:note', 'update:evidence', 'update:ready', 'image-processing'])
const uploadError = ref(false)
const evidenceError = computed(() => props.errors.evidence
  || Object.entries(props.errors).find(([field]) => field.startsWith('evidence.'))?.[1])
const inlineImage = /<img\s[^>]*\bsrc=["']data:image\/(?:png|jpeg);base64,/i
watch(() => props.evidence.length > 0 || inlineImage.test(props.note), ready => emit('update:ready', ready), { immediate: true })

function uploaded({ id }) {
  if (id) {
    uploadError.value = false
    emit('update:evidence', [...new Set([...props.evidence, id])])
  }
}

function removed(id) {
  uploadError.value = false
  emit('update:evidence', props.evidence.filter(file => file !== id))
}
</script>
