<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 pt-8 lg:px-6 lg:pt-10">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('Create Ticket') }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Lengkapi detail tiket dan pilih pengguna yang ditugaskan.') }}</p>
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

    <form class="mt-4 flex flex-col gap-8 rounded-3xl border border-slate-200 bg-white/90 p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70 sm:p-7" @submit.prevent="submit">
      <section class="grid gap-4 md:grid-cols-2" aria-labelledby="ticket-info">
        <h2 id="ticket-info" class="col-span-full text-base font-semibold">{{ $t('Detail tiket') }}</h2>
        <div>
          <label for="ticket-title" class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Judul") }} <span class="text-red-500">*</span></label>
          <input
            id="ticket-title"
            :aria-invalid="Boolean(form.errors.title)"
            aria-describedby="ticket-title-error"
            v-model="form.title"
            type="text"
            maxlength="100"
            :placeholder="$t('Masukkan judul ticket')"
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
            :placeholder="$t('Ringkas alasan dibuatnya ticket')"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p id="ticket-reason-error" role="alert" v-if="form.errors.reason" class="mt-1 text-xs text-red-500">{{ form.errors.reason }}</p>
        </div>

        <div class="col-span-full grid gap-4 md:grid-cols-2">
          <div>
            <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Prioritas") }} <span class="text-red-500">*</span></label>
            <div class="mt-1 w-full">
              <FancySelect :aria-label="$t('Prioritas')" v-model="form.priority" :options="priorityOptions" :auto-highlight="false" accent="subtle" />
            </div>
            <p v-if="form.errors.priority" class="mt-1 text-xs text-red-500">{{ form.errors.priority }}</p>
          </div>

          <div>
            <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Deadline") }} <span class="text-red-500">*</span></label>
            <DatePickerFlatpickr
              :aria-label="$t(&quot;Deadline&quot;)" class="mt-1"
              v-model="form.due_at"
              :config="dueDateConfig"
              :placeholder="$t(&quot;Pilih tanggal&quot;)"
            />
            <p v-if="form.errors.due_at || form.errors.end_date" class="mt-1 text-xs text-red-500">{{ form.errors.due_at || form.errors.end_date }}</p>
          </div>
        </div>
      </section>

      <section class="space-y-4 border-t pt-5 dark:border-slate-700">
        <h2 class="text-base font-semibold">{{ $t("Penugasan") }}</h2>
        <WorkItemAssignment id="ticket" v-model:requester-id="form.requester_id" v-model:assigned-ids="form.assigned_user_ids" v-model:primary-id="form.assigned_id"
          :users="userOptions" :unit-options="meta.unitOptions" :plant-options="meta.plantOptions"
          :can-select-requester="meta.canSelectRequester" :requester-label="meta.requesterLabel" :requester-error="form.errors.requester_id"
          :assigned-error="assignedError" />
      </section>

      <section>
        <WorkItemDescriptionField v-model="form.description" :max-length="descriptionMaxLength" :error="form.errors.description"
          @image-processing="descriptionImageProcessing = $event" @limit-change="descriptionOverLimit = $event" />
      </section>

      <section>
        <WorkItemAttachments ref="uploader" v-model="form.attachments" :error="form.errors.attachments">
          <template #heading><h2 class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Lampiran") }}</h2></template>
        </WorkItemAttachments>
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
          {{ $t('Simpan Ticket') }}
        </SaveButton>
      </div>
    </form>
  </div>
</template>

<script setup>
import { translateUi as uiText } from '../i18n'

import { useFormDraft } from '@/composables/useFormDraft';
import DraftNotice from '@/Components/DraftNotice.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import resolveRoute from '@/utils/resolveRoute';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FancySelect from '@/Components/FancySelect.vue';
import WorkItemAssignment from './WorkItemAssignment.vue';
import WorkItemDescriptionField from './WorkItemDescriptionField.vue';
import WorkItemAttachments from './WorkItemAttachments.vue';

const props = defineProps({
  defaults: { type: Object, default: () => ({}) },
  priorityOptions: { type: Array, default: () => [] },
  descriptionMaxLength: { type: Number, required: true },
  userOptions: { type: Array, default: () => [] },
  meta: { type: Object, default: () => ({}) },
});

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
  priority: props.defaults.priority ?? null,
  status: 'new',
  due_at: props.defaults.due_at ?? null,
  requester_id: props.defaults.requester_id ?? null,
  agent_id: null,
  assigned_id: props.defaults.assigned_user_ids?.[0] ?? null,
  assigned_user_ids: [...(props.defaults.assigned_user_ids ?? [])],
  attachments: [],
  reason: '',
  letter_no: '',
  submission_token: createSubmissionToken(),
});
const draft = useFormDraft(form, 'ticket', ['title', 'description', 'priority', 'due_at', 'reason', 'letter_no']);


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
const descriptionImageProcessing = ref(false);
const descriptionOverLimit = ref(false);
const uploader = ref(null);

const minDate = computed(() => props.meta.minTicketDate ?? new Date().toISOString().slice(0, 10));
const assignedError = computed(() => Object.entries(form.errors).find(([key]) => /^(assigned_id|assignee_id|assignees|assigned_user_ids)(\.|$)/.test(key))?.[1]);
const startDateConfig = { enableTime: false, altInput: true, altFormat: 'd M Y', dateFormat: 'Y-m-d' };
const dueDateConfig = computed(() => ({ ...startDateConfig, minDate: minDate.value }));

watch(() => form.due_at, value => {
  const normalized = normalizeDateValue(value);
  if (normalized !== value) form.due_at = normalized;
}, { immediate: true });

function resetForm() {
  draft.clear();
  form.reset();
  form.priority = props.defaults.priority ?? null;
  form.status = 'new';
  form.due_at = props.defaults.due_at ?? null;
  form.agent_id = null;
  form.submission_token = createSubmissionToken();
  submitError.value = '';
  uploader.value?.reset();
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
    form.clearErrors('title', 'priority', 'due_at');
  }

  const errors = {};
  const dueDate = normalizeDateValue(form.due_at);

  if (!String(form.title ?? '').trim()) {
    errors.title = uiText("Judul ticket wajib diisi.");
  }
  if (!form.priority) {
    errors.priority = uiText("Pilih prioritas ticket.");
  }
  if (!dueDate) {
    errors.due_at = uiText("Deadline wajib diisi.");
  } else if (isDateBefore(dueDate, minDate.value)) {
    errors.due_at = uiText("Deadline tidak boleh sebelum hari ini.");
  }

  if (Object.keys(errors).length) {
    if (typeof form.setError === 'function') {
      form.setError(errors);
    }
    submitError.value = uiText("Gagal membuat ticket. Periksa kembali input yang berwarna merah.");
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
}

function submit() {
  if (descriptionImageProcessing.value || descriptionOverLimit.value) return;
  submitError.value = '';
  prepareSubmission();
  if (!validateForm()) {
    return;
  }
  form.post(resolveRoute('tickets.store'), {
    forceFormData: true,
    preserveScroll: false,
    preserveState: true,
    onError: errors => {
      const messages = Object.values(errors ?? {})
        .flatMap(value => Array.isArray(value) ? value : [value])
        .filter(Boolean);
      submitError.value = messages.length
        ? [uiText("Gagal membuat ticket: "), ...messages].join(' ')
        : uiText("Gagal membuat ticket. Periksa kembali input yang berwarna merah.");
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
