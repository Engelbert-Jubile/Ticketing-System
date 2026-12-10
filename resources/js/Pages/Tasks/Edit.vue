<template>
  <div class="mx-auto max-w-6xl space-y-6 px-4 py-8 pb-28 lg:px-6">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-3xl font-semibold text-slate-900 dark:text-slate-100">{{ $t("Edit Task") }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Perbarui informasi task, penanggung jawab, dan lampiran.") }}</p>
      </div>
      <Link
        :href="taskShowUrl"
        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
      >
        <span class="material-icons text-base">visibility</span>
        {{ $t("Lihat Task") }}
      </Link>
    </header>

    <form class="space-y-6" @submit.prevent="submit">
      <section class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t("Informasi Utama") }}</h2>
        <div class="grid gap-4 md:grid-cols-2">
          <div>
            <label class="field-label" for="title">{{ $t("Judul Task") }}</label>
            <input id="title" v-model="form.title" type="text" class="field-input" />
            <p v-if="form.errors.title" class="field-error">{{ form.errors.title }}</p>
          </div>
          <div>
            <label class="field-label">Status</label>
            <FancySelect v-model="form.status" :options="statusDropdownOptions" :disabled="statusLocked" />
            <p v-if="form.errors.status" class="field-error">{{ form.errors.status }}</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $t("Status awal:") }} {{ statusDefaultLabel }}.</p>
            <ul v-if="statusGuide" class="mt-1 list-disc space-y-0.5 pl-5 text-xs text-slate-500 dark:text-slate-400">
              <li>{{ statusGuide.agent }}</li>
              <li>{{ statusGuide.requester }}</li>
              <li>{{ statusGuide.admin }}</li>
            </ul>
          </div>
          <div>
            <label class="field-label">{{ $t("Prioritas") }}</label>
            <FancySelect v-model="form.priority" :options="priorityOptions" />
            <p v-if="form.errors.priority" class="field-error">{{ form.errors.priority }}</p>
          </div>
        </div>

        <div class="mt-4 relative z-0">
          <label class="field-label">{{ $t("Deskripsi") }}</label>
          <div class="rounded-2xl border border-slate-200/80 dark:border-slate-700/60">
            <RichTextQuill v-model="form.description" inline-images @image-processing="descriptionImageProcessing = $event" />
          </div>
          <p v-if="form.errors.description" class="field-error">{{ form.errors.description }}</p>
        </div>
      </section>

      <section class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t("Penugasan & Timeline") }}</h2>
        <div>
          <div>
            <label class="field-label">{{ $t("Requester") }}</label>
            <template v-if="canSelectRequester">
              <div ref="requesterCardRef" class="relative mt-1 w-full overflow-visible">
                <button
                  type="button"
                  class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                  @click="toggleRequesterDropdown"
                >
                  <span class="truncate">{{ selectedRequesterLabel }}</span>
                  <span class="material-icons text-base text-slate-400 transition duration-200" :class="requesterDropdownOpen ? 'rotate-180 text-blue-500' : ''">expand_more</span>
                </button>
                <transition name="fade-scale">
                  <div
                    v-if="requesterDropdownOpen"
                    class="absolute left-0 right-0 top-full mt-2 z-[9999] w-full rounded-2xl border border-slate-200 bg-white p-3 shadow-2xl md:p-4 dark:border-slate-700 dark:bg-slate-900"
                  >
                    <AssignmentUnitFilter
                      v-slot="{ users: visibleUsers }"
                      :unit-options="meta.unitOptions"
                      :plant-options="meta.plantOptions"
                      :users="requesterOptions"
                    >
                      <button
                        v-for="option in visibleUsers"
                        :key="`requester-option-${option.id}`"
                        type="button"
                        class="flex w-full items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-left text-sm shadow-sm transition hover:border-blue-400 hover:bg-indigo-50 dark:border-slate-700 dark:hover:bg-indigo-500/10"
                        :class="normalizeSelectionId(form.requester_id) === normalizeSelectionId(option.id) ? 'border-blue-400 dark:border-blue-500' : ''"
                        @click="setRequesterSelection(option.id)"
                      >
                        <div class="space-y-0.5">
                          <p class="font-semibold text-slate-700 dark:text-slate-100">{{ formatRequesterTitle(option) }}</p>
                          <p class="text-xs text-slate-400">{{ formatRequesterMeta(option) }}</p>
                        </div>
                        <span
                          class="material-icons text-base"
                          :class="normalizeSelectionId(form.requester_id) === normalizeSelectionId(option.id) ? 'text-blue-500' : 'text-transparent'"
                        >
                          check
                        </span>
                      </button>
                    </AssignmentUnitFilter>
                  </div>
                </transition>
              </div>
            </template>
            <template v-else>
              <div class="field-input bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                {{ requesterLabel || $t("Requester mengikuti data saat ini.") }}
              </div>
            </template>
            <p v-if="form.errors.requester_id" class="field-error">{{ form.errors.requester_id }}</p>
          </div>
        </div>

        <div ref="picCardRef" class="relative mt-4 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
          <div class="flex items-start justify-between gap-3">
            <div>
              <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">PIC</p>
              <p class="text-xs text-slate-400">{{ $t('Select the primary assignee from any Unit/Plant.') }}</p>
            </div>
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
              {{ form.assignees.length ? $t(':count PIC dipilih', { count: form.assignees.length }) : $t("Belum ada pilihan") }}
            </span>
          </div>
          <div class="relative mt-3 w-full">
            <button
              type="button"
              class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-emerald-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
              :class="picDropdownOpen ? 'rounded-b-none border-emerald-400' : ''"
              @click="togglePicDropdown"
            >
              <div class="flex flex-1 flex-wrap gap-1.5">
                <span
                  v-for="person in selectedPicDetails"
                  :key="`chip-pic-${person.id}`"
                  class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-white px-2 py-1 text-xs font-medium text-emerald-700 dark:border-emerald-500/40 dark:bg-slate-900/70 dark:text-emerald-200"
                >
                  {{ person.label }}
                  <button type="button" class="text-slate-400 transition hover:text-rose-500" @click.stop="removePic(person.id)">
                    <span class="material-icons text-[13px]">close</span>
                  </button>
                </span>
                <span v-if="!selectedPicDetails.length" class="text-xs font-normal text-slate-400">{{ $t("Belum ada PIC") }}</span>
              </div>
              <span class="material-icons text-base text-slate-400 transition duration-200" :class="picDropdownOpen ? 'rotate-180 text-emerald-500' : ''">expand_more</span>
            </button>
            <transition name="fade-scale">
              <div
                v-if="picDropdownOpen"
                class="absolute left-0 right-0 top-full z-[9999] mt-2 w-full rounded-2xl rounded-t-none border border-slate-200 bg-white p-3 shadow-2xl md:p-4 dark:border-slate-700 dark:bg-slate-900"
                :class="picDropdownOpen ? 'border-emerald-400' : ''"
              >
                <AssignmentUnitFilter
                  v-slot="{ users: visibleUsers }"
                  :unit-options="meta.unitOptions"
                  :plant-options="meta.plantOptions"
                  :users="userOptions"
                  emerald
                >
                  <label
                    v-for="option in visibleUsers"
                    :key="`pic-option-${option.id}`"
                    class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm shadow-sm transition hover:border-emerald-400 dark:border-slate-700"
                  >
                    <div class="flex items-start gap-3">
                      <input
                        type="checkbox"
                        class="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                        :checked="form.assignees.includes(normalizeSelectionId(option.id))"
                        @change="togglePicSelection(option.id)"
                      />
                      <div>
                        <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                        <p class="text-xs text-slate-400">{{ option.email || '—' }} · {{ option.unit || unitPlaceholderLabel }}</p>
                      </div>
                    </div>
                    <button
                      type="button"
                      class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase tracking-wide transition"
                      :class="form.assignee_id === normalizeSelectionId(option.id) ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-100' : 'text-slate-400 hover:text-emerald-500'"
                      @click.stop="setPicPrimary(option.id)"
                    >
                      {{ form.assignee_id === normalizeSelectionId(option.id) ? $t("Utama") : $t("Jadikan Utama") }}
                    </button>
                  </label>
                </AssignmentUnitFilter>
              </div>
            </transition>
          </div>
          <p class="mt-2 text-xs text-slate-400">
            {{ form.assignees.length ? $t(':count PIC terhubung', { count: form.assignees.length }) : $t("Belum ada PIC") }}
          </p>
          <p v-if="form.errors.assignees || form.errors.assignee_id" class="field-error">{{ form.errors.assignees || form.errors.assignee_id }}</p>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <div>
            <label class="field-label">{{ $t("Tenggat") }}</label>
            <DatePickerFlatpickr v-model="form.due_at" :config="dateConfig" :placeholder="$t(&quot;Pilih tanggal & waktu&quot;)" />
            <p v-if="form.errors.due_at || form.errors.due_date" class="field-error">{{ form.errors.due_at || form.errors.due_date }}</p>
          </div>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <div>
            <label class="field-label">{{ $t("Mulai") }}</label>
            <DatePickerFlatpickr v-model="form.start_date" :config="dateOnlyConfig" :placeholder="$t(&quot;Pilih tanggal mulai&quot;)" />
            <p v-if="form.errors.start_date" class="field-error">{{ form.errors.start_date }}</p>
          </div>
          <div>
            <label class="field-label">{{ $t("Selesai") }}</label>
            <DatePickerFlatpickr v-model="form.end_date" :config="dateOnlyConfig" :placeholder="$t(&quot;Pilih tanggal selesai&quot;)" />
            <p v-if="form.errors.end_date" class="field-error">{{ form.errors.end_date }}</p>
          </div>
        </div>

      </section>

      <section class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t('Rencana kerja') }}</h2>
        <div class="mb-4 max-w-xs">
          <label class="field-label" for="task-edit-estimate">{{ $t('Estimasi kerja (jam)') }}</label>
          <input id="task-edit-estimate" v-model.number="form.estimated_hours" type="number" min="0.25" max="999" step="0.25" class="field-input"
            :aria-invalid="Boolean(form.errors.estimated_minutes)" />
          <p v-if="form.errors.estimated_minutes" class="field-error" role="alert">{{ form.errors.estimated_minutes }}</p>
        </div>
        <TaskStepsField v-model="form.steps" :errors="form.errors" />
      </section>

      <section class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t("Lampiran") }}</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $t("Unggah lampiran baru atau kelola lampiran yang sudah ada.") }}</p>
        <div v-if="existingAttachments.length" class="mt-3 space-y-2">
          <div
            v-for="attachment in existingAttachments"
            :key="attachment.id"
            class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/60"
          >
            <div>
              <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ attachment.name }}</div>
              <div v-if="formatSize(attachment.size)" class="text-xs text-slate-400">{{ formatSize(attachment.size) }}</div>
            </div>
            <div class="flex items-center gap-2">
              <a :href="attachment.view_url" target="_blank" class="inline-flex items-center gap-1 rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-600 transition hover:bg-blue-50 dark:border-blue-400/40 dark:text-blue-200 dark:hover:bg-blue-500/10">{{ $t("Lihat") }}</a>
              <a :href="attachment.download_url" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800">{{ $t("Unduh") }}</a>
              <button
                v-if="attachment.delete_url"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 dark:border-red-400/40 dark:text-red-300 dark:hover:bg-red-500/10"
                :disabled="deletingId === attachment.id"
                @click="removeExisting(attachment)"
              >
                <span class="material-icons text-xs" v-if="deletingId === attachment.id">hourglass_top</span>
                <span class="material-icons text-xs" v-else>delete</span>
                {{ $t("Hapus") }}
              </button>
            </div>
          </div>
        </div>
        <div class="mt-4 space-y-2">
          <div>
            <label class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Jenis File") }}</label>
            <FancySelect v-model="selectedAttachmentFilter" :options="attachmentFilterChoices" />
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ attachmentFilterHint }}</p>
          </div>
          <div>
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
            <div class="mt-2 flex flex-wrap items-center justify-between text-xs text-slate-500 dark:text-slate-400">
              <span>{{ attachmentIds.length ? attachmentIds.length + ' file siap diunggah' : $t("Belum ada file siap diunggah") }}</span>
            </div>
          </div>
        </div>
        <p v-if="uploaderDisabled" class="field-error text-amber-600">{{ $t("Pilih jenis file terlebih dahulu sebelum mengunggah.") }}</p>
        <p v-if="form.errors.attachments" class="field-error">{{ form.errors.attachments }}</p>
        <p v-if="uploadError" class="field-error">{{ uploadError }}</p>
      </section>

      <div class="flex flex-wrap items-center justify-end gap-3">
        <Link
          :href="cancelHref"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
        >
          {{ $t("Batal") }}
        </Link>
        <SaveButton type="submit" :processing="form.processing" :disabled="descriptionImageProcessing">
          {{ $t("Simpan Perubahan") }}
        </SaveButton>
      </div>
    </form>
  </div>
</template>

<script setup>
import TaskStepsField from '@/Components/TaskStepsField.vue';
import { translateUi as uiText } from '../../i18n'

import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import resolveRoute from '@/utils/resolveRoute';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FileUploaderPond from '@/Components/FileUploaderPond.vue';
import RichTextQuill from '@/Components/RichTextQuill.vue';
import FancySelect from '@/Components/FancySelect.vue';
import AssignmentUnitFilter from '@/Components/AssignmentUnitFilter.vue';
import { localizedAttachmentFilterOptions } from '@/utils/attachmentFilters';

const props = defineProps({
  task: { type: Object, required: true },
  statusOptions: { type: Array, default: () => [] },
  priorityOptions: { type: Array, default: () => [] },
  userOptions: { type: Array, default: () => [] },
  meta: { type: Object, default: () => ({}) },
});

const normalizeMetaUrl = (candidate, fallbackName, fallbackParams = {}) => {
  if (typeof candidate === 'string') {
    const trimmed = candidate.trim();
    if (trimmed) {
      if (trimmed.startsWith('http')) {
        if (typeof window !== 'undefined') {
          try {
            const currentOrigin = window.location.origin;
            if (trimmed.startsWith(currentOrigin)) {
              return trimmed;
            }
          } catch (error) {
            // ignore and fallback
          }
        }
        return resolveRoute(fallbackName, fallbackParams);
      }
      return trimmed;
    }
  }
  return resolveRoute(fallbackName, fallbackParams);
};

const taskShowUrl = computed(() => resolveRoute('tasks.show', { taskSlug: props.task.slug }));
const cancelHref = computed(() => normalizeMetaUrl(props.meta?.backUrl ?? '', 'tasks.index'));
const submitUrl = computed(() => normalizeMetaUrl(props.meta?.submitUrl ?? '', 'tasks.update', { task: props.task.id }));
const initialPicIds = [...new Set([props.task.assignee_id, ...(props.task.assignees ?? [])]
  .map(normalizeSelectionId).filter(id => id !== null))];
const originalPlan = (props.task.steps ?? []).map(({ id, title }) => ({ id, title }));

const form = useForm({
  title: props.task.title ?? '',
  description: props.task.description ?? '',
  status: props.task.status ?? 'new',
  priority: props.task.priority ?? 'normal',
  assignees: [...initialPicIds],
  assignee_id: initialPicIds[0] ?? null,
  assigned_to: [...initialPicIds],
  requester_id: props.task.requester_id ?? null,
  due_at: props.task.due_at ?? null,
  start_date: props.task.start_date ?? null,
  end_date: props.task.end_date ?? null,
  estimated_hours: props.task.estimated_minutes ? props.task.estimated_minutes / 60 : null,
  steps: originalPlan.map(step => ({ ...step })),
  attachments: [],
});

const unitPlaceholderLabel = uiText("Unit Tidak Tercatat");
const userOptions = computed(() => props.userOptions ?? []);
const statusGuide = computed(() => props.meta?.statusGuide ?? null);
const statusDefaultLabel = computed(() => props.meta?.statusDefault ?? uiText("New"));
const canSelectRequester = computed(() => Boolean(props.meta?.canSelectRequester));
const requesterLabel = computed(() => props.meta?.requesterLabel ?? '');

const uploadError = ref('');
const descriptionImageProcessing = ref(false);
const attachmentIds = ref([]);
const deletingId = ref(null);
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
const picDropdownOpen = ref(false);
const requesterDropdownOpen = ref(false);
const picCardRef = ref(null);
const requesterCardRef = ref(null);

const existingAttachments = ref(props.task.attachments ?? []);

const dateConfig = computed(() => ({
  enableTime: true,
  altInput: true,
  altFormat: 'd M Y, H:i',
  dateFormat: 'Y-m-d H:i',
}));

const dateOnlyConfig = computed(() => ({
  altInput: true,
  altFormat: 'd M Y',
  dateFormat: 'Y-m-d',
}));

const statusChoices = computed(() => props.statusOptions?.map(option => option.value) ?? []);
const defaultStatusValue = computed(() => props.task.status ?? statusChoices.value[0] ?? 'new');
const workflowStatusOptions = computed(() => props.statusOptions?.map(option => ({
  id: option.value,
  name: option.label ?? option.value,
})) ?? []);

const allowedStatuses = computed(() => props.meta?.allowedStatuses ?? []);
const statusLocked = computed(() => Boolean(props.meta?.lockStatus));

watchEffect(() => {
  if (statusLocked.value) {
    form.status = props.task.status ?? 'new';
  }
});
watch(() => form.title, value => {
  if ((value ?? '').toString().trim()) {
    form.clearErrors('title');
  }
});
watch(() => form.status, value => {
  if ((value ?? '').toString().trim()) {
    form.clearErrors('status');
  }
});

const filteredWorkflowStatuses = computed(() => {
  const current = String(form.status ?? '').trim();
  const allowed = allowedStatuses.value;
  const options = workflowStatusOptions.value;

  if (!allowed.length) {
    const currentOption = options.find(opt => opt.id === current);
    return currentOption
      ? [{ ...currentOption, name: `${currentOption.name} (locked)`, disabled: true }]
      : [{ id: 'new', name: 'New (locked)', disabled: true }];
  }

  const normalizedAllowed = allowed.map(String);
  const list = options
    .filter(opt => normalizedAllowed.includes(opt.id) || opt.id === current)
    .map(opt => ({
      ...opt,
      disabled: !normalizedAllowed.includes(opt.id),
    }));

  if (!list.length && options.length) {
    list.push({ ...options[0], disabled: false });
  }

  return list;
});
const statusDropdownOptions = computed(() => (
  filteredWorkflowStatuses.value.map(option => ({
    value: option.id,
    label: option.name,
    disabled: option.disabled,
  }))
));

const userLookup = computed(() => {
  const map = new Map();
  (props.userOptions || []).forEach(user => {
    if (user?.id !== undefined) {
      map.set(Number(user.id), user);
    }
  });
  return map;
});

const selectedPicDetails = computed(() => form.assignees
  .map(id => userLookup.value.get(id))
  .filter(Boolean));

const requesterOptions = computed(() => userOptions.value.map(option => ({
  ...option,
  label: formatRequesterLabel(option),
})));
const selectedRequester = computed(() => requesterOptions.value.find(
  option => normalizeSelectionId(option.id) === normalizeSelectionId(form.requester_id)
) ?? null);
const selectedRequesterLabel = computed(() => selectedRequester.value?.label ?? uiText("Pilih requester"));

function ensureCoreFields() {
  const trimmedTitle = (form.title ?? '').toString().trim();
  if (!trimmedTitle) {
    const fallbackTitle = props.task.title ?? `Task #${props.task.id}`;
    form.title = fallbackTitle;
  } else {
    form.title = trimmedTitle;
    form.clearErrors('title');
  }

  const normalizedStatus = (form.status ?? '').toString().trim();
  if (!normalizedStatus || !statusChoices.value.includes(normalizedStatus)) {
    form.status = defaultStatusValue.value;
  } else {
    form.status = normalizedStatus;
    form.clearErrors('status');
  }
}

function formatSize(size) {
  if (!size || Number.isNaN(Number(size))) return '';
  const kb = Number(size) / 1024;
  if (kb < 1024) return `${kb.toFixed(0)} KB`;
  const mb = kb / 1024;
  return `${mb.toFixed(1)} MB`;
}

function togglePicDropdown() {
  picDropdownOpen.value = !picDropdownOpen.value;
  if (picDropdownOpen.value) {
    requesterDropdownOpen.value = false;
  }
}

function toggleRequesterDropdown() {
  requesterDropdownOpen.value = !requesterDropdownOpen.value;
  if (requesterDropdownOpen.value) {
    picDropdownOpen.value = false;
  }
}

function setRequesterSelection(rawId) {
  const normalized = normalizeSelectionId(rawId);
  form.requester_id = normalized ?? null;
  requesterDropdownOpen.value = false;
}

function togglePicSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  if (form.assignees.includes(id)) {
    removePic(id);
    return;
  }
  form.assignees.push(id);
  syncAssignedArray();
}

function removePic(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  form.assignees = form.assignees.filter(value => value !== id);
  if (form.assignee_id === id) form.assignee_id = null;
  syncAssignedArray();
}

function setPicPrimary(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  if (!form.assignees.includes(id)) form.assignees.push(id);
  form.assignee_id = id;
  syncAssignedArray();
}

function normalizeSelectionId(value) {
  if (typeof value === 'number' && Number.isFinite(value)) return value;
  if (typeof value === 'string' && value.trim() !== '' && !Number.isNaN(Number(value))) return Number(value);
  return null;
}

function handleOutsideClick(event) {
  const target = event.target;
  if (picDropdownOpen.value && picCardRef.value && !picCardRef.value.contains(target)) {
    picDropdownOpen.value = false;
  }
  if (requesterDropdownOpen.value && requesterCardRef.value && !requesterCardRef.value.contains(target)) {
    requesterDropdownOpen.value = false;
  }
}

function handleEscapeKey(event) {
  if (event.key !== 'Escape') return;
  picDropdownOpen.value = false;
  requesterDropdownOpen.value = false;
}

onMounted(() => {
  document.addEventListener('click', handleOutsideClick);
  document.addEventListener('keydown', handleEscapeKey, true);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleOutsideClick);
  document.removeEventListener('keydown', handleEscapeKey, true);
});

function syncAssignedArray() {
  const primary = form.assignee_id ?? form.assignees[0] ?? null;
  form.assignee_id = primary;
  // The server treats the first assignee as the primary PIC.
  form.assignees = [...new Set([primary, ...form.assignees])].filter(id => id !== null);
  form.assigned_to = [...form.assignees];
}

function handleUploaded(payload) {
  uploadError.value = '';
  const id = payload?.id;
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

watch(selectedAttachmentFilter, () => {
  attachmentIds.value = [];
  form.attachments = [];
  uploaderRef.value?.reset();
  uploadError.value = '';
});

function removeExisting(attachment) {
  if (!attachment?.delete_url) return;
  if (!confirm(uiText("Hapus lampiran ini?"))) {
    return;
  }
  deletingId.value = attachment.id;
  router.delete(attachment.delete_url, {
    preserveScroll: true,
    onFinish: () => {
      deletingId.value = null;
    },
    onSuccess: () => {
      existingAttachments.value = existingAttachments.value.filter(item => item.id !== attachment.id);
    },
  });
}

function submit() {
  if (descriptionImageProcessing.value) return;
  uploadError.value = '';
  form.clearErrors('title', 'status');
  ensureCoreFields();
  syncAssignedArray();
  form.steps = form.steps.filter(step => step.title.trim());
  form.transform(({ estimated_hours, steps, ...data }) => {
    const plan = steps.map(step => ({ ...step, title: step.title.trim() }));
    return {
      ...data,
      title: (data.title ?? '').toString().trim(),
      status: (data.status ?? '').toString().trim() || defaultStatusValue.value,
      estimated_minutes: estimated_hours ? Math.round(estimated_hours * 60) : null,
      ...(JSON.stringify(plan) === JSON.stringify(originalPlan) ? {} : { steps: plan }),
    };
  }).put(submitUrl.value, {
    preserveScroll: true,
    onSuccess: () => {
      attachmentIds.value = [];
    },
  });
}

function formatRequesterTitle(option) {
  const unit = option?.unit?.trim?.() || unitPlaceholderLabel;
  const name = option?.name ?? option?.label ?? `User #${option?.id ?? '-'}`;
  const role = option?.role ? ` (${option.role})` : '';

  return `[${unit}] ${name}${role}`.trim();
}

function formatRequesterMeta(option) {
  return option?.email || uiText("Email tidak tersedia");
}

function formatRequesterLabel(option) {
  const title = formatRequesterTitle(option);
  const email = option?.email ? ` — ${option.email}` : '';

  return `${title}${email}`.trim();
}

const task = props.task;
</script>

<style scoped>
.section-title {
  margin-bottom: 1.25rem;
  font-size: 1.1rem;
  font-weight: 600;
  color: #0f172a;
}

.dark .section-title {
  color: #e2e8f0;
}

.field-label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.9rem;
  font-weight: 600;
  color: #1e293b;
}

.dark .field-label {
  color: #e2e8f0;
}

.field-input {
  width: 100%;
  border-radius: 0.75rem;
  border: 1px solid rgba(148, 163, 184, 0.6);
  background: rgba(255, 255, 255, 0.95);
  padding: 0.65rem 0.85rem;
  font-size: 0.9rem;
  color: #0f172a;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.field-input:focus {
  outline: none;
  border-color: rgba(59, 130, 246, 0.6);
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
}

.dark .field-input {
  background: rgba(15, 23, 42, 0.9);
  color: #e2e8f0;
  border-color: rgba(71, 85, 105, 0.7);
}

.field-error {
  margin-top: 0.35rem;
  font-size: 0.75rem;
  color: #dc2626;
}

.material-icons {
  font-size: inherit;
}

</style>
