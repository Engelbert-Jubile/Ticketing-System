<template>
  <fieldset class="space-y-3 rounded-xl border border-indigo-200 p-4 dark:border-indigo-800">
    <legend class="px-2 text-sm font-semibold">{{ $t('Bukti konfirmasi') }}</legend>
    <div>
      <p class="mb-1 text-sm font-medium">{{ $t('Keterangan') }}</p>
      <RichTextQuill :model-value="note" :aria-label="$t('Keterangan')" :placeholder="$t('Tulis keterangan atau tempel tangkapan layar…')"
        :disabled="disabled" inline-images @update:model-value="$emit('update:note', $event)"
        @image-processing="$emit('image-processing', $event)" />
    </div>
    <p class="text-xs text-slate-500">{{ $t('Unggah file bukti atau tempel tangkapan layar di keterangan.') }}</p>
    <p v-if="errors.confirmation_note" role="alert" class="text-sm text-rose-600">{{ errors.confirmation_note }}</p>
    <FileUploaderPond multiple :disabled="disabled"
      :allowed-extensions="['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'rar', 'txt', 'csv']"
      @uploaded="uploaded" @removed="removed" @error="uploadError = true" />
    <p v-if="errors.evidence || uploadError" role="alert" class="text-sm text-rose-600">
      {{ errors.evidence || $t('Lampiran bukti gagal disimpan.') }}
    </p>
  </fieldset>
</template>

<script setup>
import { ref, watch } from 'vue'
import FileUploaderPond from './FileUploaderPond.vue'
import RichTextQuill from './RichTextQuill.vue'

const props = defineProps({
  note: { type: String, default: '' },
  evidence: { type: Array, default: () => [] },
  disabled: Boolean,
  errors: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:note', 'update:evidence', 'update:ready', 'image-processing'])
const uploadError = ref(false)
const inlineImage = /<img\s[^>]*\bsrc=["']data:image\/(?:png|jpeg);base64,/i
watch(() => props.evidence.length > 0 || inlineImage.test(props.note), ready => emit('update:ready', ready), { immediate: true })

function uploaded({ id }) {
  if (id) {
    uploadError.value = false
    emit('update:evidence', [...new Set([...props.evidence, id])])
  }
}

function removed(id) {
  emit('update:evidence', props.evidence.filter(file => file !== id))
}
</script>
