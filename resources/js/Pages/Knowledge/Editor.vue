<template>
  <dialog ref="dialog" aria-labelledby="knowledge-editor-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-3xl overflow-auto rounded-3xl border border-slate-200 bg-white text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" @cancel="preventCancel">
    <form @submit.prevent="save">
      <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-5 dark:border-slate-700 sm:px-7">
        <h2 id="knowledge-editor-title" class="text-xl font-bold">{{ form.id ? $t('Edit panduan atau template') : $t('Tambah panduan atau template') }}</h2>
        <button type="button" :disabled="form.processing" :aria-label="$t('Tutup')" class="inline-flex rounded-xl p-1 text-slate-600 hover:bg-slate-100 disabled:opacity-50 dark:text-slate-300 dark:hover:bg-slate-800" @click="dialog.close()">
          <span class="material-icons" aria-hidden="true">close</span>
        </button>
      </header>

      <fieldset :disabled="form.processing" class="space-y-5 px-5 py-5 sm:px-7">
        <label class="block text-sm font-medium">
          {{ $t('Judul') }}
          <input v-model="form.title" required maxlength="255" autofocus :class="fieldClass" />
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
          <label class="text-sm font-medium">
            {{ $t('Jenis') }}
            <select v-model="form.kind" :class="fieldClass">
              <option value="article">{{ $t('Panduan') }}</option>
              <option value="template">{{ $t('Template ticket') }}</option>
            </select>
          </label>
          <label class="text-sm font-medium">
            {{ $t('Kategori') }}
            <input v-model="form.category" :class="fieldClass" maxlength="100" />
          </label>
        </div>

        <label class="block text-sm font-medium">
          {{ $t(form.kind === 'template' ? 'Deskripsi ticket' : 'Isi panduan') }}
          <textarea v-model="form.body" :required="form.kind === 'template'" maxlength="20000" rows="6" :class="fieldClass"></textarea>
          <span v-if="form.kind === 'article'" class="mt-1 block text-xs text-slate-600 dark:text-slate-300">{{ $t('Isi panduan atau unggah satu dokumen.') }}</span>
        </label>

        <div v-if="form.kind === 'template'" class="grid gap-4 rounded-2xl border border-indigo-100 bg-indigo-50/70 p-4 dark:border-indigo-900 dark:bg-indigo-950/60 sm:grid-cols-2">
          <label class="text-sm font-medium">
            {{ $t('Checklist (satu per baris)') }}
            <textarea v-model="checklist" rows="3" :class="fieldClass"></textarea>
          </label>
          <label class="text-sm font-medium">
            {{ $t('PIC yang disarankan') }}
            <select v-model="form.default_assignee_id" :class="fieldClass">
              <option :value="null">{{ $t('Dipilih saat membuat ticket') }}</option>
              <option v-for="user in assignees" :key="user.id" :value="user.id">{{ user.first_name }} {{ user.last_name }}{{ user.unit ? ` · ${user.unit}` : '' }}</option>
            </select>
            <span class="mt-1 block text-xs text-slate-600 dark:text-slate-300">{{ $t('Template akan mengisi PIC ini. Pembuat ticket tetap dapat mengubah pilihan.') }}</span>
          </label>
        </div>

        <section aria-labelledby="knowledge-editor-documents" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/70">
          <h3 id="knowledge-editor-documents" class="font-semibold">{{ $t('Dokumen terlampir') }}</h3>
          <ul v-if="documents.length" class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
            <li v-for="file in documents" :key="file.id" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2 text-sm">
              <span class="min-w-0 break-words" :class="form.remove_documents.includes(file.id) ? 'text-slate-500 line-through' : ''">{{ file.name }}</span>
              <button type="button" class="font-semibold text-rose-700 hover:underline dark:text-rose-300" @click="toggleRemove(file.id)">
                {{ form.remove_documents.includes(file.id) ? $t('Urungkan') : $t('Hapus dokumen') }}
              </button>
            </li>
          </ul>
          <label class="mt-2 block rounded-xl border border-dashed border-slate-300 bg-white p-3 text-sm dark:border-slate-600 dark:bg-slate-900">
            <span class="inline-flex items-center gap-2 font-semibold text-teal-800 dark:text-teal-200"><span class="material-icons text-xl" aria-hidden="true">upload_file</span>{{ $t('Unggah dokumen') }}</span>
            <input :key="fileKey" type="file" accept=".pdf,.doc,.docx" class="mt-2 block w-full min-w-0 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-teal-50 file:px-3 file:py-1.5 file:font-semibold file:text-teal-800 dark:file:bg-teal-950 dark:file:text-teal-200" @change="chooseFile" />
            <span class="mt-2 block text-xs text-slate-600 dark:text-slate-300">{{ $t('PDF atau Word (.doc, .docx), maksimal 10 MB per unggahan.') }}</span>
          </label>
          <button v-if="form.document" type="button" class="mt-2 text-sm font-semibold text-slate-700 hover:underline dark:text-slate-200" @click="clearFile">{{ $t('Batal unggah') }}</button>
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

      <footer class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-700 sm:px-7">
        <button type="button" :disabled="form.processing" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50 disabled:opacity-60 dark:border-slate-600 dark:hover:bg-slate-800" @click="dialog.close()">{{ $t('Batal') }}</button>
        <SaveButton :processing="form.processing">{{ $t('Simpan') }}</SaveButton>
      </footer>
    </form>
  </dialog>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { useI18n } from '@/i18n'

const props = defineProps({ saveUrl: { type: String, required: true }, assignees: { type: Array, default: () => [] } })
const { t } = useI18n()
const dialog = ref(null)
const checklist = ref('')
const documents = ref([])
const fileKey = ref(0)
const form = useForm({ id: null, title: '', kind: 'article', category: '', body: '', published: false, checklist: [], default_assignee_id: null, document: null, remove_documents: [] })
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
  if (form.document?.size > 10 * 1024 * 1024) {
    form.setError('document', t('Ukuran dokumen melebihi 10 MB.'))
  }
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
  if (form.processing || form.document?.size > 10 * 1024 * 1024) return

  form.checklist = form.kind === 'template' ? checklist.value.split('\n').map(item => item.trim()).filter(Boolean) : []
  if (form.kind === 'article') form.default_assignee_id = null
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
