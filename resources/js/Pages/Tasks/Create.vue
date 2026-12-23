<template>
  <div class="mx-auto max-w-5xl px-4 pb-8 pt-2 lg:px-6">
    <MenuPageHeader workspace="task" icon="task_alt" :title="$t('nav.createTask')" />
    <DraftNotice :draft="draft" class="mt-4" />
    <p v-if="form.hasErrors" role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
      {{ $t('Gagal membuat task. Periksa kembali kolom yang ditandai.') }}
    </p>

    <form class="mt-5 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white shadow-sm dark:divide-slate-700 dark:border-slate-700 dark:bg-slate-900"
      @submit.prevent="submit">
      <section class="space-y-5 p-5 sm:p-7" aria-labelledby="task-scope">
        <h2 id="task-scope" class="text-base font-semibold">{{ $t('Detail task') }}</h2>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
          <div>
            <label for="task-title" :class="labelClass">{{ $t('Judul Task') }} <span class="text-rose-600" aria-hidden="true">*</span></label>
            <input id="task-title" v-model="form.title" maxlength="255" :class="inputClass" aria-required="true"
              :aria-invalid="Boolean(form.errors.title)" :aria-describedby="form.errors.title ? 'task-title-error' : undefined"
              :placeholder="$t('Contoh: Rekonsiliasi stok gudang')"/>
            <p v-if="form.errors.title" id="task-title-error" role="alert" :class="errorClass">{{ form.errors.title }}</p>
          </div>
          <div>
            <label :class="labelClass">{{ $t('Prioritas') }}</label>
            <FancySelect v-model="form.priority" :options="priorityOptions" :aria-label="$t('Prioritas')"
              class="mt-1 [&>button]:h-11 [&>button]:rounded-lg [&>button]:py-0" accent="subtle" :auto-highlight="false" />
            <p v-if="form.errors.priority" role="alert" :class="errorClass">{{ form.errors.priority }}</p>
          </div>
        </div>
        <WorkItemDescriptionField v-model="form.description" :label="$t('Uraian tugas')" :max-length="descriptionMaxLength" :error="form.errors.description"
          class="[&_.ql-editor]:min-h-[7.5rem]"
          @image-processing="descriptionImageProcessing = $event" @limit-change="descriptionOverLimit = $event" />
      </section>

      <section class="space-y-5 p-5 sm:p-7" aria-labelledby="task-plan">
        <h2 id="task-plan" class="text-base font-semibold">{{ $t('Rencana kerja') }}</h2>
        <div class="grid gap-4 rounded-xl bg-slate-50 px-4 py-4 dark:bg-slate-800/60 sm:grid-cols-3">
          <div>
            <label :class="labelClass">{{ $t('Tanggal Mulai') }}</label>
            <DatePickerFlatpickr v-model="form.start_at" :config="dateConfig" :aria-label="$t('Tanggal Mulai')" :placeholder="$t('Pilih tanggal')" class="mt-1 [&_input]:h-11" />
            <p v-if="form.errors.start_at || form.errors.start_date" role="alert" :class="errorClass">{{ form.errors.start_at || form.errors.start_date }}</p>
          </div>
          <div>
            <label :class="labelClass">{{ $t('Deadline') }} <span class="text-rose-600" aria-hidden="true">*</span></label>
            <DatePickerFlatpickr v-model="form.due_at" :config="deadlineConfig" :aria-label="$t('Deadline')" :placeholder="$t('Pilih tanggal')" class="mt-1 [&_input]:h-11" />
            <p v-if="form.errors.due_at || form.errors.end_date" role="alert" :class="errorClass">{{ form.errors.due_at || form.errors.end_date }}</p>
          </div>
          <div>
            <label for="task-estimate" :class="labelClass">{{ $t('Estimasi kerja (jam)') }}</label>
            <input id="task-estimate" v-model.number="form.estimated_hours" type="number" min="0.25" max="999" step="0.25" :class="inputClass"
              :placeholder="$t('Opsional')" :aria-invalid="Boolean(form.errors.estimated_minutes)" :aria-describedby="form.errors.estimated_minutes ? 'task-estimate-error' : undefined" />
            <p v-if="form.errors.estimated_minutes" id="task-estimate-error" role="alert" :class="errorClass">{{ form.errors.estimated_minutes }}</p>
          </div>
          <p v-if="scheduleDays" class="flex items-center gap-1.5 text-xs font-medium text-slate-600 dark:text-slate-300 sm:col-span-3" role="status">
            <span class="material-icons !text-[15px]" aria-hidden="true">date_range</span>
            {{ $t('Durasi rencana (hari kalender) · :count', { count: scheduleDays }) }}
          </p>
        </div>
        <TaskStepsField v-model="form.steps" :errors="form.errors" />
      </section>

      <section class="space-y-4 p-5 sm:p-7" aria-labelledby="task-assignment">
        <h2 id="task-assignment" class="text-base font-semibold">{{ $t('Penugasan') }}</h2>
        <WorkItemAssignment id="task" v-model:requester-id="form.requester_id" v-model:assigned-ids="form.assignees" v-model:primary-id="form.assignee_id"
          :users="userOptions" :unit-options="meta.unitOptions" :plant-options="meta.plantOptions" compact
          :assigned-title="$t('Ditugaskan kepada')" :can-select-requester="meta.canSelectRequester" :requester-label="meta.requesterLabel"
          :requester-error="form.errors.requester_id" :assigned-error="assignedError"/>
      </section>

      <details :open="attachmentOpen" class="group px-5 py-4 sm:px-7" @toggle="toggleAttachments">
        <summary class="flex cursor-pointer items-center justify-between gap-3 rounded-lg py-1 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600 [&::-webkit-details-marker]:hidden">
          <span class="flex items-center gap-2">
            <span class="material-icons !text-lg text-slate-500" aria-hidden="true">attach_file</span>
            {{ $t('Lampiran') }} <span v-if="form.attachments.length" class="text-xs font-medium text-slate-500">({{ form.attachments.length }})</span>
          </span>
          <span class="material-icons !text-lg text-slate-500 transition-transform group-open:rotate-180" aria-hidden="true">expand_more</span>
        </summary>
        <WorkItemAttachments v-if="attachmentMounted" ref="uploader" v-model="form.attachments" :error="form.errors.attachments" :disabled="form.processing" class="pt-3" />
      </details>

      <footer class="flex flex-wrap items-center justify-end gap-2 rounded-b-2xl bg-slate-50 px-5 py-4 dark:bg-slate-800/40 sm:px-7">
        <button type="button" :disabled="form.processing || descriptionImageProcessing"
          class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-60 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800" @click="reset">
          {{ $t('Reset') }}
        </button>
        <SaveButton type="submit" :processing="form.processing" :disabled="descriptionImageProcessing || descriptionOverLimit">{{ $t('Simpan Task') }}</SaveButton>
      </footer>
    </form>
  </div>
</template>

<script setup>
import MenuPageHeader from '@/Components/MenuPageHeader.vue'
import { computed, ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue'
import DraftNotice from '@/Components/DraftNotice.vue'
import FancySelect from '@/Components/FancySelect.vue'
import TaskStepsField from '@/Components/TaskStepsField.vue'
import WorkItemAssignment from '@/Components/WorkItemAssignment.vue'
import WorkItemAttachments from '@/Components/WorkItemAttachments.vue'
import WorkItemDescriptionField from '@/Components/WorkItemDescriptionField.vue'
import { useFormDraft } from '@/composables/useFormDraft'
import { translateUi as t } from '../../i18n'
import resolveRoute from '@/utils/resolveRoute'

defineOptions({ inheritAttrs: false })
const props = defineProps({
  defaults: { type: Object, required: true },
  priorityOptions: { type: Array, required: true },
  descriptionMaxLength: { type: Number, required: true },
  userOptions: { type: Array, required: true },
  meta: { type: Object, required: true },
})

const labelClass = 'block text-sm font-semibold text-slate-700 dark:text-slate-200'
const inputClass = 'mt-1 h-11 w-full rounded-lg border-slate-300 bg-white px-3 text-sm focus:border-teal-500 focus:ring-teal-500 dark:border-slate-600 dark:bg-slate-900'
const errorClass = 'mt-1 text-xs text-rose-700 dark:text-rose-300'
const form = useForm({
  title: '',
  description: '',
  priority: props.defaults.priority ?? 'normal',
  requester_id: props.defaults.requester_id,
  assignees: [],
  assignee_id: null,
  start_at: null,
  due_at: null,
  end_at: null,
  estimated_hours: null,
  steps: [{ title: '' }],
  attachments: [],
})
const draft = useFormDraft(form, 'task', ['title', 'description', 'priority', 'start_at', 'due_at', 'end_at', 'estimated_hours', 'steps'])
const descriptionImageProcessing = ref(false)
const descriptionOverLimit = ref(false)
const attachmentOpen = ref(false)
const attachmentMounted = ref(false)
const uploader = ref(null)
const dateConfig = { altInput: true, altFormat: 'd M Y', dateFormat: 'Y-m-d' }
const deadlineConfig = { ...dateConfig, minDate: props.meta.today }
const normalizeDate = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0, 10) : null
const assignedError = computed(() => Object.entries(form.errors).find(([key]) => /^assignees(\.\d+)?$|^assignee_id$/.test(key))?.[1])
const scheduleDays = computed(() => {
  const start = normalizeDate(form.start_at)
  const end = normalizeDate(form.due_at)
  if (!start || !end || end < start) return null
  return Math.round((Date.parse(end) - Date.parse(start)) / 86400000) + 1
})

watch(() => form.start_at, value => { form.start_at = normalizeDate(value) })
watch(() => form.due_at, value => { form.due_at = normalizeDate(value) })
watch(() => form.end_at, value => {
  if (value && !form.due_at) form.due_at = normalizeDate(value)
  form.end_at = null
})

function toggleAttachments(event) {
  attachmentOpen.value = event.currentTarget.open
  if (attachmentOpen.value) attachmentMounted.value = true
}

function reset() {
  draft.clear()
  form.reset()
  form.clearErrors()
  uploader.value?.reset()
  attachmentOpen.value = false
}

function submit() {
  if (form.processing || descriptionOverLimit.value || descriptionImageProcessing.value) return
  form.clearErrors()
  const start = normalizeDate(form.start_at)
  const deadline = normalizeDate(form.due_at)
  const errors = {}
  if (!form.title.trim()) errors.title = t('Judul wajib diisi.')
  if (!deadline) errors.due_at = t('Deadline wajib diisi.')
  else if (deadline < props.meta.today) errors.due_at = t('Deadline tidak boleh sebelum hari ini.')
  else if (start && deadline < start) errors.due_at = t('Waktu selesai tidak boleh sebelum waktu mulai.')
  if (Object.keys(errors).length) {
    form.setError(errors)
    return
  }

  form.steps = form.steps.filter(step => step.title.trim())
  form.transform(({ estimated_hours, steps, start_at, end_at, ...fields }) => ({
    ...fields,
    title: fields.title.trim(),
    start_date: start,
    end_date: deadline,
    estimated_minutes: estimated_hours ? Math.round(estimated_hours * 60) : null,
    steps: steps.map(step => ({ title: step.title.trim() })),
    assignees: fields.assignee_id
      ? [fields.assignee_id, ...fields.assignees.filter(id => id !== fields.assignee_id)]
      : fields.assignees,
  })).post(resolveRoute('tasks.store'), {
    onSuccess: () => draft.clear(),
    onError: errors => {
      if (errors.attachments) {
        attachmentMounted.value = true
        attachmentOpen.value = true
      }
    },
  })
}
</script>
