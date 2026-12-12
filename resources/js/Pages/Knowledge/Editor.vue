<template>
  <dialog ref="dialog" aria-labelledby="knowledge-editor-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-3xl overflow-visible rounded-3xl border border-slate-200 bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" @cancel="preventCancel">
    <form class="flex max-h-[calc(100dvh-2rem-2px)] flex-col overflow-hidden rounded-[inherit]" @submit.prevent="save">
      <header class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-5 py-5 dark:border-slate-700 sm:px-7">
        <h2 id="knowledge-editor-title" class="text-xl font-bold">{{ form.id ? $t('Edit panduan atau template') : $t('Tambah panduan atau template') }}</h2>
        <button type="button" :disabled="form.processing" :aria-label="$t('Tutup')" class="inline-flex rounded-xl p-1 text-slate-600 disabled:opacity-50 dark:text-slate-300" @click="dialog.close()">
          <span class="material-icons" aria-hidden="true">close</span>
        </button>
      </header>

      <div class="knowledge-editor-scroll min-h-0 flex-auto overflow-y-auto overscroll-contain">
        <fieldset :disabled="form.processing" class="min-w-0 space-y-5 px-5 py-5 sm:px-7">
          <label class="block text-sm font-medium">
            {{ $t('Judul') }}
            <input v-model="form.title" required maxlength="255" autofocus :class="fieldClass" />
          </label>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label for="knowledge-entry-kind" class="text-sm font-medium">{{ $t('Jenis') }}</label>
              <WorkflowSelect id="knowledge-entry-kind" v-model="form.kind" class="mt-1" :options="kinds" :aria-label="$t('Jenis')" :teleport-to="dialog" :disabled="form.processing" required no-color-hover />
            </div>
            <label class="text-sm font-medium">
              {{ $t('Kategori') }}
              <input v-model="form.category" :class="fieldClass" maxlength="100" />
            </label>
          </div>

          <label class="block text-sm font-medium">
            {{ $t(descriptionLabels[form.kind] ?? 'Isi panduan') }}
            <textarea v-model="form.body" :required="isTemplate" maxlength="20000" rows="6" :class="fieldClass"></textarea>
            <span v-if="!isTemplate" class="mt-1 block text-xs text-slate-600 dark:text-slate-300">{{ $t('Isi panduan atau unggah satu dokumen.') }}</span>
          </label>

          <div v-if="isTemplate" class="grid gap-4 rounded-2xl border border-indigo-100 bg-indigo-50/70 p-4 dark:border-indigo-900 dark:bg-indigo-950/60" :class="{ 'sm:grid-cols-2': form.kind === 'template' }">
            <label class="text-sm font-medium">
              {{ $t(checklistLabels[form.kind] ?? 'Checklist (satu per baris)') }}
              <textarea v-model="checklist" rows="3" :class="fieldClass"></textarea>
            </label>
            <div v-if="form.kind === 'template'">
              <label for="knowledge-entry-assignee" class="text-sm font-medium">{{ $t('PIC yang disarankan') }}</label>
              <WorkflowSelect id="knowledge-entry-assignee" v-model="form.default_assignee_id" class="mt-1" :options="assigneeOptions"
                :aria-label="$t('PIC yang disarankan')" :teleport-to="dialog" :disabled="form.processing" :search-placeholder="$t('Cari PIC')" searchable no-color-hover />
              <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ $t('PIC masih bisa diubah saat memakai template.') }}</p>
            </div>
          </div>

          <section aria-labelledby="knowledge-editor-documents" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/70">
            <h3 id="knowledge-editor-documents" class="font-semibold">{{ $t('Dokumen terlampir') }}</h3>
            <ul v-if="documents.length" class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
              <li v-for="file in documents" :key="file.id" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2 text-sm">
                <span class="min-w-0 break-words" :class="form.remove_documents.includes(file.id) ? 'text-slate-500 line-through' : ''">{{ file.name }}</span>
                <div class="flex flex-wrap items-center gap-3">
                  <a v-if="file.preview_url && !form.remove_documents.includes(file.id)" :href="file.preview_url" :data-attachment-download="file.download_url" class="font-semibold text-teal-700 hover:underline dark:text-teal-200">{{ $t('Pratinjau dokumen') }}</a>
                  <button type="button" class="font-semibold text-rose-700 hover:underline dark:text-rose-300" @click="toggleRemove(file.id)">
                    {{ form.remove_documents.includes(file.id) ? $t('Urungkan') : $t('Hapus dokumen') }}
                  </button>
                </div>
              </li>
            </ul>
            <div class="mt-3 rounded-xl border border-dashed border-slate-300 bg-white p-3 text-sm dark:border-slate-600 dark:bg-slate-900">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <label class="knowledge-file-picker inline-flex shrink-0 cursor-pointer items-center gap-2 rounded-lg bg-teal-700 px-3.5 py-2.5 font-semibold text-white">
                  <input :key="fileKey" type="file" accept=".pdf,.doc,.docx" class="sr-only" aria-describedby="knowledge-upload-help" @change="chooseFile" />
                  <span class="material-icons !text-xl" aria-hidden="true">upload_file</span>
                  {{ $t(form.document ? 'Ganti file' : 'Pilih file') }}
                </label>
                <span class="min-w-0 break-all text-slate-700 dark:text-slate-200" role="status">{{ form.document?.name || $t('Belum ada file yang dipilih') }}</span>
                <button v-if="canPreviewSelected" type="button" class="text-sm font-semibold text-teal-700 hover:underline dark:text-teal-200" @click="previewSelected">{{ $t('Pratinjau dokumen') }}</button>
                <button v-if="form.document" type="button" class="text-sm font-semibold text-slate-700 hover:underline dark:text-slate-200" @click="clearFile">{{ $t('Batal unggah') }}</button>
              </div>
              <p id="knowledge-upload-help" class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ $t('PDF atau Word (.doc, .docx), maksimal 10 MB per unggahan.') }}</p>
            </div>
            <progress v-if="form.progress" :value="form.progress.percentage" max="100" :aria-label="$t('Progres unggahan')" class="mt-2 h-2 w-full accent-teal-700"></progress>
          </section>

          <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm dark:border-slate-700">
            <input v-model="form.published" type="checkbox" class="mt-0.5 rounded border-slate-300 text-teal-700 focus:ring-teal-600 dark:border-slate-600 dark:bg-slate-800" />
            <span>
              <span class="block font-semibold">{{ $t('Terbitkan') }}</span>
              <span class="mt-1 block text-xs text-slate-600 dark:text-slate-300">{{ form.published ? $t('Semua pengguna yang masuk bisa membuka entri dan mengunduh dokumennya.') : $t('Draf hanya bisa dibuka penulis dan superadmin.') }}</span>
            </span>
          </label>

          <ul v-if="form.hasErrors" role="alert" class="space-y-1 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-950 dark:text-rose-200">
            <li v-for="(message, field) in form.errors" :key="field">{{ message }}</li>
          </ul>
        </fieldset>
      </div>

      <footer class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-700 sm:px-7">
        <button type="button" :disabled="form.processing" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold disabled:opacity-60 dark:border-slate-600" @click="dialog.close()">{{ $t('Batal') }}</button>
        <SaveButton :processing="form.processing">{{ $t('Simpan') }}</SaveButton>
      </footer>
    </form>
  </dialog>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from '@/i18n'
import WorkflowSelect from '@/Components/WorkflowSelect.vue'
import { openAttachmentPreview } from '@/attachmentPreview'

const props = defineProps({
  saveUrl: { type: String, required: true },
  kinds: { type: Array, required: true },
  assignees: { type: Array, default: () => [] },
})
const { t } = useI18n()
const dialog = ref(null)
const checklist = ref('')
const documents = ref([])
const fileKey = ref(0)
const form = useForm({ id: null, title: '', kind: 'article', category: '', body: '', published: false, checklist: [], default_assignee_id: null, document: null, remove_documents: [] })
const maxUploadBytes = 10 * 1024 * 1024
const canPreviewSelected = computed(() => form.document && form.document.size <= maxUploadBytes && /\.(pdf|docx)$/i.test(form.document.name))
const isTemplate = computed(() => form.kind !== 'article')
const descriptionLabels = { template: 'Deskripsi ticket', task_template: 'Deskripsi task', project_template: 'Deskripsi project' }
const checklistLabels = { task_template: 'Langkah task (satu per baris)', project_template: 'Action project (satu per baris)' }
const assigneeOptions = computed(() => [
  { value: null, label: t('Pilih PIC saat memakai template') },
  ...props.assignees.map(user => ({
    value: user.id,
    label: [`${user.first_name} ${user.last_name || ''}`.trim(), user.unit].filter(Boolean).join(' · '),
  })),
])
const fieldClass = 'mt-1 block w-full rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-teal-600 focus:ring-teal-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100'

function open(entry = 'article') {
  form.reset()
  form.clearErrors()
  clearFile()

  if (typeof entry === 'string') {
    form.kind = entry
    checklist.value = ''
    documents.value = []
  } else {
    Object.assign(form, {
      id: entry.id,
      title: entry.title,
      kind: entry.kind,
      category: entry.category || '',
      body: entry.body || '',
      published: entry.published,
      default_assignee_id: entry.default_assignee_id,
    })
    checklist.value = entry.checklist.join('\n')
    documents.value = entry.documents
  }

  dialog.value.showModal()
}

function chooseFile(event) {
  form.document = event.target.files[0] || null
  form.clearErrors('document')
  if (form.document?.size > maxUploadBytes) {
    form.setError('document', t('Ukuran dokumen melebihi 10 MB.'))
  }
}

function previewSelected(event) {
  void openAttachmentPreview({ file: form.document, trigger: event.currentTarget, noColorHover: true })
}

function clearFile() {
  form.document = null
  form.clearErrors('document')
  fileKey.value++
}

function toggleRemove(id) {
  form.remove_documents = form.remove_documents.includes(id)
    ? form.remove_documents.filter(value => value !== id)
    : [...form.remove_documents, id]
}

function preventCancel(event) {
  if (form.processing) event.preventDefault()
}

function save() {
  if (form.processing || form.document?.size > maxUploadBytes) return

  form.checklist = isTemplate.value ? checklist.value.split('\n').map(item => item.trim()).filter(Boolean) : []
  if (form.kind !== 'template') form.default_assignee_id = null
  form.post(props.saveUrl, {
    preserveScroll: true,
    onSuccess: () => {
      dialog.value?.close()
      clearFile()
    },
  })
}

defineExpose({ open })
</script>

<style scoped>
.knowledge-editor-scroll { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
.dark .knowledge-editor-scroll { scrollbar-color: #64748b transparent; }
.knowledge-file-picker:focus-within { outline: 2px solid #0f766e; outline-offset: 3px; }
.knowledge-file-picker .material-icons { color: inherit; }
:deep(.app-save-button:hover:not(:disabled)) { filter: none; }
</style>
