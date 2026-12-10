<template>
  <div class="space-y-3">
    <div>
      <slot name="heading" />
      <p class="text-xs text-slate-500 dark:text-slate-400">{{ $t('Pilih ekstensi terlebih dahulu. Batas ukuran 10MB.') }}</p>
    </div>
    <div>
      <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t('Jenis File') }}</p>
      <FancySelect v-model="fileType" :options="localizedAttachmentFilterOptions" :aria-label="$t('Jenis File')" accent="emerald" clear-on-reselect />
      <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
        {{ activeFilter ? $t('Hanya :type', { type: activeFilter.label }) : $t('Pilih jenis file untuk mengaktifkan unggahan.') }}
      </p>
    </div>
    <FileUploaderPond ref="uploader" multiple :accepted-file-types="activeFilter?.mimeTypes ?? []"
      :allowed-extensions="activeFilter?.extensions ?? []" :disabled="!activeFilter"
      @uploaded="fileUploaded" @removed="fileRemoved" @error="uploadFailed" />
    <div v-if="attachments.length" class="flex flex-wrap justify-between gap-2 text-xs text-slate-600 dark:text-slate-300">
      <span>{{ $t(':count lampiran siap disimpan', { count: attachments.length }) }}</span>
      <button type="button" class="font-medium text-teal-700 hover:underline dark:text-teal-300" @click="clearFiles">{{ $t('Bersihkan Lampiran') }}</button>
    </div>
    <p v-if="error || uploadError" role="alert" class="text-xs text-rose-700 dark:text-rose-300">{{ error || uploadError }}</p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { translateUi as t } from '../i18n'
import FancySelect from './FancySelect.vue'
import FileUploaderPond from './FileUploaderPond.vue'
import { localizedAttachmentFilterOptions } from '../utils/attachmentFilters'

defineProps({ error: String })
const attachments = defineModel({ type: Array, required: true })
const uploader = ref(null)
const fileType = ref('')
const uploadError = ref('')
const activeFilter = computed(() => localizedAttachmentFilterOptions.value.find(option => option.value === fileType.value))

function fileUploaded(payload) {
  uploadError.value = ''
  if (payload?.id && !attachments.value.includes(payload.id)) attachments.value = [...attachments.value, payload.id]
}

function fileRemoved(id) {
  attachments.value = attachments.value.filter(value => String(value) !== String(id))
}

function uploadFailed(error) {
  uploadError.value = typeof error === 'string' ? error : error?.response?.data?.message || t('Gagal mengunggah file.')
}

function clearFiles() {
  attachments.value = []
  uploadError.value = ''
  uploader.value?.reset()
}

function reset() {
  if (fileType.value) fileType.value = ''
  else clearFiles()
}

watch(fileType, clearFiles)
defineExpose({ reset })
</script>
