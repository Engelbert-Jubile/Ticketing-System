<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 pt-8 lg:px-6 lg:pt-10">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t(isTask ? 'nav.createTask' : 'Create Ticket') }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t(isTask ? 'Lengkapi detail task dan pilih pengguna yang ditugaskan.' : 'Lengkapi detail tiket dan pilih pengguna yang ditugaskan.') }}</p>
      </div>
    </header>
    <DraftNotice :draft="draft" />
    <p v-if="defaults.assignment_reason" class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800 dark:bg-blue-950 dark:text-blue-200">{{ defaults.assignment_reason }}</p>

    <section
      v-if="flash.success"
      class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/30 dark:text-emerald-200"
    >
      {{ flash.success }}
    </section>
    <section
      v-else-if="flash.error || submitError"
      class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-900/30 dark:text-rose-200"
    >
      {{ flash.error || submitError }}
    </section>

    <form class="mt-4 space-y-8 rounded-3xl border border-slate-200 bg-white/90 p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70 sm:p-7" @submit.prevent="submit">
      <section class="grid gap-4 md:grid-cols-2" aria-labelledby="ticket-info">
        <h2 id="ticket-info" class="text-base font-semibold md:col-span-2">{{ $t(isTask ? 'Detail task' : 'Detail tiket') }}</h2>
        <div>
          <label for="ticket-title" class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Judul") }} <span class="text-red-500">*</span></label>
          <input
            id="ticket-title"
            :aria-invalid="Boolean(form.errors.title)"
            aria-describedby="ticket-title-error"
            v-model="form.title"
            type="text"
            :maxlength="isTask ? 255 : 100"
            :placeholder="$t(isTask ? 'Masukkan judul task' : 'Masukkan judul ticket')"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p id="ticket-title-error" role="alert" v-if="form.errors.title" class="mt-1 text-xs text-red-500">{{ form.errors.title }}</p>
        </div>

        <div>
          <label for="ticket-letter_no" class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Nomor Referensi Dokumen/Memo") }}</label>
          <input
            id="ticket-letter_no"
            :aria-invalid="Boolean(form.errors.letter_no)"
            aria-describedby="ticket-letter_no-error"
            v-model="form.letter_no"
            maxlength="255"
            type="text"
            :placeholder="$t(&quot;Opsional&quot;)"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p id="ticket-letter_no-error" role="alert" v-if="form.errors.letter_no" class="mt-1 text-xs text-red-500">{{ form.errors.letter_no }}</p>
        </div>

        <div class="md:col-span-2">
          <label for="ticket-reason" class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Reason") }}</label>
          <input
            id="ticket-reason"
            :aria-invalid="Boolean(form.errors.reason)"
            aria-describedby="ticket-reason-error"
            v-model="form.reason"
            type="text"
            :maxlength="255"
            :placeholder="$t(isTask ? 'Ringkas alasan dibuatnya task' : 'Ringkas alasan dibuatnya ticket')"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p id="ticket-reason-error" role="alert" v-if="form.errors.reason" class="mt-1 text-xs text-red-500">{{ form.errors.reason }}</p>
        </div>

        <div class="grid gap-4 md:col-span-2 md:grid-cols-2">
          <div>
            <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Prioritas") }} <span class="text-red-500">*</span></label>
            <div class="mt-1 w-full">
              <FancySelect :aria-label="$t('Prioritas')" v-model="form.priority" :options="priorityOptions" :auto-highlight="false" accent="subtle" />
            </div>
            <p v-if="form.errors.priority" class="mt-1 text-xs text-red-500">{{ form.errors.priority }}</p>
          </div>

          <div v-if="isTask">
            <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Tanggal Mulai") }}</label>
            <DatePickerFlatpickr v-model="form.start_at" :aria-label="$t('Tanggal Mulai')" class="mt-1" :config="startDateConfig" :placeholder="$t('Pilih tanggal')" />
            <p v-if="form.errors.start_at || form.errors.start_date" class="mt-1 text-xs text-red-500">{{ form.errors.start_at || form.errors.start_date }}</p>
          </div>
          <div>
            <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Deadline") }} <span class="text-red-500">*</span></label>
            <DatePickerFlatpickr
              :aria-label="$t(&quot;Deadline&quot;)" class="mt-1"
              v-model="form.due_at"
              :config="dueDateConfig"
              :placeholder="$t(&quot;Pilih tanggal&quot;)"
            />
            <p v-if="form.errors.due_at" class="mt-1 text-xs text-red-500">{{ form.errors.due_at }}</p>
          </div>
        </div>
      </section>

      <section class="space-y-4 border-t pt-5 dark:border-slate-700">
        <h2 class="text-base font-semibold">{{ $t("Penugasan") }}</h2>
        <WorkItemAssignment :id="kind" v-model:requester-id="form.requester_id" v-model:assigned-ids="form.assigned_user_ids" v-model:primary-id="form.assigned_id"
          :users="userOptions" :unit-options="meta.unitOptions" :plant-options="meta.plantOptions"
          :can-select-requester="meta.canSelectRequester" :requester-label="meta.requesterLabel" :requester-error="form.errors.requester_id"
          :assigned-error="assignedError" />
      </section>

      <section>
        <div class="flex items-center justify-between">
          <label class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Deskripsi") }}</label>
          <span class="text-xs tabular-nums" :class="descriptionOverLimit ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">
            {{ $t(':count / :max karakter', descriptionCountLabel) }}
          </span>
        </div>
        <div class="mt-2 overflow-hidden rounded-2xl border border-slate-200/80 dark:border-slate-700/60">
          <RichTextQuill v-model="form.description" :aria-label="$t('Deskripsi')" inline-images count-characters
            @character-count="descriptionCharacterCount = $event" @image-processing="descriptionImageProcessing = $event" />
        </div>
        <p v-if="descriptionOverLimit || form.errors.description" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert">
          {{ descriptionOverLimit ? $t('Deskripsi maksimal :max karakter.', { max: descriptionCountLabel.max }) : form.errors.description }}
        </p>
      </section>

      <section class="space-y-3">
        <div>
          <h2 class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Lampiran") }}</h2>
          <p class="text-xs text-slate-400">{{ $t("Pilih ekstensi terlebih dahulu. Batas ukuran 10MB.") }}</p>
        </div>

        <div class="space-y-2">
          <div class="w-full">
            <label class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Jenis File") }}</label>
            <div class="mt-1 w-full">
              <FancySelect v-model="selectedAttachmentFilter" :options="attachmentFilterChoices" accent="emerald" clear-on-reselect />
            </div>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ attachmentFilterHint }}</p>
          </div>
          <FileUploaderPond
            ref="uploaderRef"
            multiple
            :accepted-file-types="attachmentMimeTypes"
            :allowed-extensions="attachmentAllowedExtensions"
            :disabled="uploaderDisabled"
            @uploaded="handleUploaded"
            @removed="handleRemoved"
            @error="handleUploadError"
          />
          <div class="flex flex-wrap items-center justify-between text-xs text-slate-500 dark:text-slate-400">
            <span>{{ attachmentIds.length ? attachmentIds.length + ' file siap diunggah' : $t("Belum ada file siap diunggah") }}</span>
            <button
              v-if="attachmentIds.length"
              type="button"
              class="text-blue-600 hover:underline dark:text-blue-400"
              @click="clearAttachments"
            >
              {{ $t("Bersihkan Lampiran") }}
            </button>
          </div>
        </div>

        <p v-if="uploaderDisabled" class="mt-1 text-xs text-amber-600">{{ $t("Pilih jenis file terlebih dahulu sebelum mengunggah.") }}</p>
        <p v-if="form.errors.attachments" class="mt-1 text-xs text-red-500">{{ form.errors.attachments }}</p>
        <p v-if="uploadError" class="mt-2 text-xs text-red-500">{{ uploadError }}</p>
      </section>

      <div class="flex flex-wrap items-center justify-end gap-3">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
          @click="resetForm"
        >
          {{ $t("Reset") }}
        </button>
        <SaveButton type="submit" :processing="form.processing" :disabled="descriptionImageProcessing || descriptionOverLimit">
          {{ $t(isTask ? 'Simpan Task' : 'Simpan Ticket') }}
        </SaveButton>
      </div>
    </form>
  </div>
</template>

<script setup>
import { translateUi as uiText, uiLocale } from '../i18n'

import { useFormDraft } from '@/composables/useFormDraft';
import DraftNotice from '@/Components/DraftNotice.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import resolveRoute from '@/utils/resolveRoute';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FileUploaderPond from '@/Components/FileUploaderPond.vue';
import RichTextQuill from '@/Components/RichTextQuill.vue';
import FancySelect from '@/Components/FancySelect.vue';
import WorkItemAssignment from './WorkItemAssignment.vue';
import { localizedAttachmentFilterOptions } from '@/utils/attachmentFilters';

const props = defineProps({
  defaults: { type: Object, default: () => ({}) },
  kind: { type: String, default: 'ticket' },
  priorityOptions: { type: Array, default: () => [] },
  descriptionMaxLength: { type: Number, required: true },
  userOptions: { type: Array, default: () => [] },
  meta: { type: Object, default: () => ({}) },
});

const isTask = computed(() => props.kind === 'task');
const page = usePage();
const flash = computed(() => page.props.flash || {});
const submitError = ref('');
const createSubmissionToken = () => {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  const hex = length => Math.random().toString(16).slice(2).padEnd(length, '0').slice(0, length);
  return `${hex(8)}-${hex(4)}-4${hex(3)}-8${hex(3)}-${hex(12)}`;
};

const form = useForm({
  title: props.defaults.title ?? '',
  description: props.defaults.description ?? '',
  template_id: props.defaults.template_id ?? null,
  reason: '',
  letter_no: '',
  priority: props.defaults.priority ?? null,
  status: 'new',
  due_at: props.defaults.due_at ?? null,
  requester_id: props.defaults.requester_id ?? null,
  agent_id: null,
  assigned_id: props.defaults.assigned_user_ids?.[0] ?? null,
  assigned_user_ids: [...(props.defaults.assigned_user_ids ?? [])],
  ...(isTask.value ? { start_at: null, end_at: null } : {}),
  attachments: [],
  ...(isTask.value ? {} : { submission_token: createSubmissionToken() }),
});
const draftFields = ['title', 'description', 'reason', 'letter_no', 'priority', 'due_at'];
if (isTask.value) draftFields.push('start_at', 'end_at');
const draft = useFormDraft(form, props.kind, draftFields);


const toDateOnly = value => {
  if (!value) return null;
  const raw = String(value).trim();
  if (!raw) return null;
  return raw.slice(0, 10);
};

const normalizeDateValue = value => {
  const normalized = toDateOnly(value);
  return normalized && /^\d{4}-\d{2}-\d{2}$/.test(normalized) ? normalized : null;
};

const isDateBefore = (left, right) => Boolean(left && right && left < right);

const uploadError = ref('');
const descriptionImageProcessing = ref(false);
const descriptionCharacterCount = ref(0);
const descriptionOverLimit = computed(() => descriptionCharacterCount.value > props.descriptionMaxLength);
const descriptionCountLabel = computed(() => {
  const format = new Intl.NumberFormat(uiLocale.value);
  return { count: format.format(descriptionCharacterCount.value), max: format.format(props.descriptionMaxLength) };
});
const attachmentIds = ref([]);
const attachmentFilterChoices = localizedAttachmentFilterOptions;
const selectedAttachmentFilter = ref('');
const activeAttachmentFilter = computed(
  () => attachmentFilterChoices.value.find(option => option.value === selectedAttachmentFilter.value) ?? null
);
const attachmentMimeTypes = computed(() => activeAttachmentFilter.value?.mimeTypes ?? []);
const attachmentAllowedExtensions = computed(() => activeAttachmentFilter.value?.extensions ?? []);
const uploaderDisabled = computed(() => !activeAttachmentFilter.value);
const attachmentFilterHint = computed(() => (
  activeAttachmentFilter.value ? uiText("Hanya :type", { type: activeAttachmentFilter.value.label }) : uiText("Pilih jenis file untuk mengaktifkan unggahan.")
));
const uploaderRef = ref(null);

const minDate = computed(() => props.meta.minTicketDate ?? new Date().toISOString().slice(0, 10));
const assignedError = computed(() => Object.entries(form.errors).find(([key]) => /^(assigned_id|assignee_id|assignees|assigned_user_ids)(\.|$)/.test(key))?.[1]);
const startDateConfig = { enableTime: false, altInput: true, altFormat: 'd M Y', dateFormat: 'Y-m-d' };
const dueDateConfig = computed(() => ({ ...startDateConfig, minDate: minDate.value }));

watch(() => form.due_at, value => {
  const normalized = normalizeDateValue(value);
  if (normalized !== value) form.due_at = normalized;
}, { immediate: true });

if (isTask.value) {
  watch(() => form.start_at, value => {
    const normalized = normalizeDateValue(value);
    if (normalized !== value) form.start_at = normalized;
  });
  watch(() => form.end_at, value => {
    if (value && !form.due_at) form.due_at = normalizeDateValue(value);
    form.end_at = null;
  });
}

function handleUploaded(payload) {
  uploadError.value = '';
  const id = payload?.id ?? null;
  if (!id) return;
  if (!attachmentIds.value.includes(id)) {
    attachmentIds.value.push(id);
  }
  form.attachments = [...attachmentIds.value];
}

function handleRemoved(id) {
  attachmentIds.value = attachmentIds.value.filter(value => value !== id);
  form.attachments = [...attachmentIds.value];
}

function handleUploadError(error) {
  if (typeof error === 'string') {
    uploadError.value = error;
  } else if (error?.response?.data?.message) {
    uploadError.value = error.response.data.message;
  } else {
    uploadError.value = uiText("Gagal mengunggah file.");
  }
}

function clearAttachments() {
  if (!attachmentIds.value.length) {
    return;
  }
  attachmentIds.value = [];
  form.attachments = [];
  uploaderRef.value?.reset();
  uploadError.value = '';
}

watch(selectedAttachmentFilter, () => {
  attachmentIds.value = [];
  form.attachments = [];
  uploaderRef.value?.reset();
  uploadError.value = '';
});

function resetForm() {
  draft.clear();
  form.reset();
  form.priority = props.defaults.priority ?? null;
  form.status = 'new';
  form.due_at = props.defaults.due_at ?? null;
  form.agent_id = null;
  if (!isTask.value) form.submission_token = createSubmissionToken();
  attachmentIds.value = [];
  uploadError.value = '';
  submitError.value = '';
  selectedAttachmentFilter.value = '';
  uploaderRef.value?.reset();
  if (typeof form.clearErrors === 'function') {
    form.clearErrors();
  }
}

const normalizeNumber = value => {
  if (value === null || typeof value === 'undefined' || value === '') return null;
  const numeric = Number(value);
  return Number.isFinite(numeric) ? numeric : null;
};

function validateForm() {
  if (typeof form.clearErrors === 'function') {
    form.clearErrors('title', 'priority', 'due_at', 'start_at', 'start_date', 'end_date');
  }

  const errors = {};
  const dueDate = normalizeDateValue(form.due_at);

  if (!String(form.title ?? '').trim()) {
    errors.title = uiText(isTask.value ? "Judul wajib diisi." : "Judul ticket wajib diisi.");
  }
  if (!form.priority) {
    errors.priority = uiText(isTask.value ? "Pilih prioritas task." : "Pilih prioritas ticket.");
  }
  if (!dueDate) {
    errors.due_at = uiText("Deadline wajib diisi.");
  } else if (isDateBefore(dueDate, minDate.value)) {
    errors.due_at = uiText("Deadline tidak boleh sebelum hari ini.");
  } else if (isTask.value && isDateBefore(dueDate, normalizeDateValue(form.start_at))) {
    errors.due_at = uiText("Waktu selesai tidak boleh sebelum waktu mulai.");
  }

  if (Object.keys(errors).length) {
    if (typeof form.setError === 'function') {
      form.setError(errors);
    }
    submitError.value = uiText(isTask.value ? "Gagal membuat task. Periksa kembali kolom yang ditandai." : "Gagal membuat ticket. Periksa kembali input yang berwarna merah.");
    return false;
  }

  return true;
}

function prepareSubmission() {
  ['requester_id', 'agent_id', 'assigned_id'].forEach(field => {
    form[field] = normalizeNumber(form[field]);
  });

  form.status = 'new';
  form.agent_id = null;
  form.due_at = normalizeDateValue(form.due_at);

  const normalizedAssignees = Array.isArray(form.assigned_user_ids)
    ? Array.from(
        new Set(
          form.assigned_user_ids
            .map(normalizeNumber)
            .filter(value => value !== null)
        )
      )
    : [];

  if (form.assigned_id && !normalizedAssignees.includes(form.assigned_id)) {
    normalizedAssignees.push(form.assigned_id);
  }

  form.assigned_user_ids = normalizedAssignees;
  form.attachments = [...attachmentIds.value];
}

function submit() {
  if (descriptionImageProcessing.value || descriptionOverLimit.value) return;
  uploadError.value = '';
  submitError.value = '';
  prepareSubmission();
  if (!validateForm()) {
    return;
  }
  form.transform(data => {
    if (!isTask.value) return data;
    const { assigned_id, assigned_user_ids, end_at, agent_id, template_id, ...fields } = data;
    const assignees = assigned_id ? [assigned_id, ...assigned_user_ids.filter(id => id !== assigned_id)] : assigned_user_ids;
    return { ...fields, assignee_id: assigned_id, assignees, end_date: fields.due_at };
  }).post(resolveRoute(isTask.value ? 'tasks.store' : 'tickets.store'), {
    forceFormData: true,
    preserveScroll: false,
    preserveState: true,
    onError: errors => {
      const messages = Object.values(errors ?? {})
        .flatMap(value => Array.isArray(value) ? value : [value])
        .filter(Boolean);
      submitError.value = messages.length
        ? [uiText(isTask.value ? "Gagal membuat task." : "Gagal membuat ticket: "), ...messages].join(' ')
        : uiText(isTask.value ? "Gagal membuat task. Periksa kembali kolom yang ditandai." : "Gagal membuat ticket. Periksa kembali input yang berwarna merah.");
      try {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (error) {
      }
    },
    onSuccess: () => {
      resetForm();
      try {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (error) {
      }
    },
  });
}

</script>
