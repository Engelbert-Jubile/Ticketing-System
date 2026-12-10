<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 pt-8 lg:px-6 lg:pt-10">
    <header class="space-y-1">
      <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t("nav.createTask") }}</h1>
      <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Lengkapi informasi task, tentukan penanggung jawab, dan tambahkan lampiran jika diperlukan.") }}</p>
    </header>
    <DraftNotice :draft="draft" />

    <form class="space-y-6" @submit.prevent="handleSubmit">
      <WorkItemStepper :steps="steps" :current="currentStep" :disabled="form.processing || descriptionImageProcessing" @select="selectStep" />

      <section v-show="showStep('info')" class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t("Informasi Utama") }}</h2>
        <div class="grid gap-4 md:grid-cols-2">
          <div>
            <label class="field-label" for="title">{{ $t("Judul Task") }} <span class="text-rose-600" aria-hidden="true">*</span></label>
            <input
              id="title"
              v-model="form.title"
              type="text"
              maxlength="255"
              aria-required="true"
              :aria-invalid="Boolean(form.errors.title)"
              :aria-describedby="form.errors.title ? 'task-title-error' : undefined"
              class="field-input"
              :placeholder="$t(&quot;Contoh: Implementasi modul autentikasi&quot;)"
            />
            <p v-if="form.errors.title" id="task-title-error" role="alert" class="field-error">{{ form.errors.title }}</p>
          </div>
          <div>
            <label class="field-label">Status</label>
            <FancySelect v-model="form.status" :options="displayStatusOptions" :disabled="statusLocked" />
            <p v-if="form.errors.status" class="field-error">{{ form.errors.status }}</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
              {{ $t("Status awal diset ke") }} {{ statusDefaultLabel }}.
            </p>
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

      <section v-show="showStep('assignment')" class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t("Penugasan & Timeline") }}</h2>
        <div class="grid gap-4 md:grid-cols-2">
          <div class="md:col-span-2">
            <div class="grid gap-6 lg:grid-cols-2">
              <div ref="assigneeCardRef" class="relative rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t("Agent") }}</p>
                    <p class="text-xs text-slate-400">{{ $t('Select assignees from any Unit/Plant and mark the primary assignee.') }}</p>
                  </div>
                  <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                    {{ assigneeSelections.length ? $t(':count agent dipilih', { count: assigneeSelections.length }) : $t("Belum ada pilihan") }}
                  </span>
                </div>
                <div class="relative mt-3 w-full">
                  <button
                    type="button"
                    class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                    :class="assigneeDropdownOpen ? 'rounded-b-none border-blue-400' : ''"
                    @click="toggleAssigneeDropdown"
                  >
                    <div class="flex flex-1 flex-wrap gap-1.5">
                      <span
                        v-for="person in selectedAssigneeDetails"
                        :key="`chip-assignee-${person.id}`"
                        class="inline-flex items-center gap-1 rounded-lg border border-blue-200/70 bg-white px-2 py-1 text-xs font-medium text-blue-700 dark:border-blue-500/40 dark:bg-slate-900/70 dark:text-blue-200"
                      >
                        {{ person.label }}
                        <button type="button" class="text-slate-400 transition hover:text-rose-500" @click.stop="removeAssigneeSelection(person.id)">
                          <span class="material-icons text-[13px]">close</span>
                        </button>
                      </span>
                      <span v-if="!selectedAssigneeDetails.length" class="text-xs font-normal text-slate-400">{{ $t("Belum ada agent dipilih") }}</span>
                    </div>
                    <span class="material-icons text-base text-slate-400 transition duration-200" :class="assigneeDropdownOpen ? 'rotate-180 text-blue-500' : ''">expand_more</span>
                  </button>
                  <transition name="fade-scale">
                    <div
                      v-if="assigneeDropdownOpen"
                      class="absolute left-0 right-0 top-full z-[9999] mt-2 w-full rounded-2xl rounded-t-none border border-slate-200 bg-white p-3 shadow-2xl md:p-4 dark:border-slate-700 dark:bg-slate-900"
                      :class="assigneeDropdownOpen ? 'border-blue-400' : ''"
                    >
                      <AssignmentUnitFilter
                        v-slot="{ users: visibleUsers }"
                        :unit-options="meta.unitOptions"
                        :plant-options="meta.plantOptions"
                        :users="userOptions"
                      >
                        <label
                          v-for="option in visibleUsers"
                          :key="`assignee-option-${option.id}`"
                          class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm shadow-sm transition hover:border-blue-400 dark:border-slate-700"
                        >
                          <div class="flex items-start gap-3">
                            <input
                              type="checkbox"
                              class="mt-1 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                              :checked="isAssigneeSelected(option.id)"
                              @change="toggleAssigneeSelection(option.id)"
                            />
                            <div>
                              <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                              <p class="text-xs text-slate-400">{{ option.email || '—' }} · {{ option.unit || unitPlaceholderLabel }}</p>
                            </div>
                          </div>
                          <button
                            type="button"
                            class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase tracking-wide transition"
                            :class="assigneePrimary === normalizeSelectionId(option.id) ? 'bg-blue-50 text-blue-600 dark:bg-blue-500/20 dark:text-blue-100' : 'text-slate-400 hover:text-blue-500'"
                            @click.stop="setAssigneePrimary(option.id)"
                          >
                            {{ assigneePrimary === normalizeSelectionId(option.id) ? $t("Utama") : $t("Jadikan Utama") }}
                          </button>
                        </label>
                      </AssignmentUnitFilter>
                    </div>
                  </transition>
                </div>
                <p class="mt-2 text-xs text-slate-400">
                  {{ assigneeSelections.length ? $t(':count agent terhubung', { count: assigneeSelections.length }) : $t("Belum ada agent terpilih") }}
                </p>
                <p v-if="form.errors.assignee_id" class="mt-2 text-xs text-red-500">{{ form.errors.assignee_id }}</p>
              </div>

              <div ref="additionalCardRef" class="relative rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">PIC</p>
                    <p class="text-xs text-slate-400">{{ $t('Add supporting assignees from any Unit/Plant.') }}</p>
                  </div>
                  <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                    {{ additionalSelections.length ? $t(':count PIC dipilih', { count: additionalSelections.length }) : $t("Belum ada pilihan") }}
                  </span>
                </div>
                <div class="relative mt-3 w-full">
                  <button
                    type="button"
                    class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-emerald-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                    :class="additionalDropdownOpen ? 'rounded-b-none border-emerald-400' : ''"
                    @click="toggleAdditionalDropdown"
                  >
                    <div class="flex flex-1 flex-wrap gap-1.5">
                      <span
                        v-for="person in selectedAdditionalDetails"
                        :key="`chip-additional-${person.id}`"
                        class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-white px-2 py-1 text-xs font-medium text-emerald-700 dark:border-emerald-500/40 dark:bg-slate-900/70 dark:text-emerald-200"
                      >
                        {{ person.label }}
                        <button type="button" class="text-slate-400 transition hover:text-rose-500" @click.stop="removeAdditionalSelection(person.id)">
                          <span class="material-icons text-[13px]">close</span>
                        </button>
                      </span>
                      <span v-if="!selectedAdditionalDetails.length" class="text-xs font-normal text-slate-400">{{ $t("Belum ada PIC") }}</span>
                    </div>
                    <span class="material-icons text-base text-slate-400 transition duration-200" :class="additionalDropdownOpen ? 'rotate-180 text-emerald-500' : ''">expand_more</span>
                  </button>
                  <transition name="fade-scale">
                    <div
                      v-if="additionalDropdownOpen"
                      class="absolute left-0 right-0 top-full z-[9999] mt-2 w-full rounded-2xl rounded-t-none border border-slate-200 bg-white p-3 shadow-2xl md:p-4 dark:border-slate-700 dark:bg-slate-900"
                      :class="additionalDropdownOpen ? 'border-emerald-400' : ''"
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
                          :key="`additional-option-${option.id}`"
                          class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm shadow-sm transition hover:border-emerald-400 dark:border-slate-700"
                        >
                          <div class="flex items-start gap-3">
                            <input
                              type="checkbox"
                              class="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                              :checked="isAdditionalSelected(option.id)"
                              @change="toggleAdditionalSelection(option.id)"
                            />
                            <div>
                              <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                              <p class="text-xs text-slate-400">{{ option.email || '—' }} · {{ option.unit || unitPlaceholderLabel }}</p>
                            </div>
                          </div>
                          <button
                            type="button"
                            class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400 transition hover:text-emerald-500"
                            @click.stop="setAdditionalPrimary(option.id)"
                          >
                            {{ $t("Jadikan Utama") }}
                          </button>
                        </label>
                      </AssignmentUnitFilter>
                    </div>
                  </transition>
                </div>
                <p class="mt-2 text-xs text-slate-400">
                  {{ additionalSelections.length ? $t(':count PIC terhubung', { count: additionalSelections.length }) : $t("Belum ada PIC") }}
                </p>
              </div>
            </div>
          </div>
          <div>
            <label class="field-label">{{ $t("Requester") }}</label>
            <template v-if="canSelectRequester">
              <div ref="requesterCardRef" class="relative mt-1 w-full overflow-visible">
                <button
                  ref="requesterTriggerRef"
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
                    ref="requesterDropdownRef"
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
                {{ requesterLabel || $t("Requester mengikuti pengguna yang sedang login.") }}
              </div>
            </template>
            <p v-if="form.errors.requester_id" class="field-error">{{ form.errors.requester_id }}</p>
          </div>
        </div>

        <div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-700 dark:bg-slate-900/60">
          <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t("Ringkasan Penugasan") }}</h3>
          <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl border border-blue-200/60 bg-white p-3 dark:border-blue-500/30 dark:bg-slate-900">
              <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-blue-700 dark:text-blue-200">
                <span class="material-icons text-base">verified_user</span>
                <span>{{ $t("Agent (") }}{{ selectedAssigneeDetails.length }})</span>
              </div>
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="person in selectedAssigneeDetails"
                  :key="`summary-main-${person.id}`"
                  class="text-xs rounded-md border border-blue-200 bg-white px-2 py-0.5 text-blue-600 dark:border-blue-400/40 dark:bg-slate-900 dark:text-blue-100"
                >
                  {{ person.label }}
                  <span v-if="assigneePrimary === normalizeSelectionId(person.id)" class="font-semibold text-blue-500"> {{ $t("· Utama") }}</span>
                </span>
                <span v-if="!selectedAssigneeDetails.length" class="text-xs text-slate-400">{{ $t("Belum ada data") }}</span>
              </div>
            </div>
            <div class="rounded-xl border border-emerald-200/60 bg-white p-3 dark:border-emerald-500/30 dark:bg-slate-900">
              <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-200">
                <span class="material-icons text-base">groups</span>
                <span>PIC ({{ selectedAdditionalDetails.length }})</span>
              </div>
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="person in selectedAdditionalDetails"
                  :key="`summary-additional-${person.id}`"
                  class="text-xs rounded-md border border-emerald-200 bg-white px-2 py-0.5 text-emerald-600 dark:border-emerald-400/40 dark:bg-slate-900 dark:text-emerald-100"
                >
                  {{ person.label }}
                </span>
                <span v-if="!selectedAdditionalDetails.length" class="text-xs text-slate-400">{{ $t("Belum ada data") }}</span>
              </div>
            </div>
          </div>
          <p v-if="form.errors.assignees" class="field-error">{{ form.errors.assignees }}</p>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <div>
            <label class="field-label">{{ $t("Mulai") }}</label>
            <DatePickerFlatpickr v-model="form.start_at" :config="dateConfig" :placeholder="$t(&quot;Pilih tanggal & waktu&quot;)" />
            <p v-if="form.errors.start_at || form.errors.start_date" class="field-error">{{ form.errors.start_at || form.errors.start_date }}</p>
          </div>
          <div>
            <label class="field-label">{{ $t("Tenggat") }}</label>
            <DatePickerFlatpickr v-model="form.end_at" :config="dateConfig" :placeholder="$t(&quot;Pilih tanggal & waktu&quot;)" />
            <p v-if="form.errors.end_at || form.errors.end_date || form.errors.due_at" role="alert" class="field-error">{{ form.errors.end_at || form.errors.end_date || form.errors.due_at }}</p>
          </div>
        </div>


      </section>

      <section v-show="showStep('attachments')" class="rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/80">
        <h2 class="section-title">{{ $t('Ringkasan Task') }}</h2>
        <dl class="mb-5 grid gap-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-slate-800/70 sm:grid-cols-2">
          <div>
            <dt class="field-label">{{ $t('Judul Task') }}</dt>
            <dd class="break-words">{{ form.title.trim() || '—' }}</dd>
          </div>
          <div>
            <dt class="field-label">{{ $t('Prioritas') }}</dt>
            <dd>{{ priorityOptions.find(option => option.value === form.priority)?.label ?? '—' }}</dd>
          </div>
          <div>
            <dt class="field-label">{{ $t('Penugasan') }}</dt>
            <dd class="break-words">{{ assignmentSummary || $t('Belum ditentukan') }}</dd>
          </div>
          <div>
            <dt class="field-label">{{ $t('Tenggat') }}</dt>
            <dd>{{ form.end_at || $t('Belum ditentukan') }}</dd>
          </div>
        </dl>
        <h3 class="section-title">{{ $t("Lampiran") }}</h3>
        <div class="mt-3 space-y-2">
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
        </div>
        <p v-if="form.errors.attachments" class="field-error">{{ form.errors.attachments }}</p>
        <p v-if="uploadError" class="field-error">{{ uploadError }}</p>
      </section>

      <div class="flex flex-wrap items-center justify-end gap-3">
        <button v-if="currentStep > 0" type="button"
          class="mr-auto inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
          :disabled="form.processing" @click="selectStep(currentStep - 1)">
          <span class="material-icons !text-base" aria-hidden="true">arrow_back</span>
          {{ $t('Sebelumnya') }}
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
          :disabled="form.processing || descriptionImageProcessing"
          @click="resetForm"
        >
          {{ $t("Reset") }}
        </button>
        <SaveButton v-if="isLastStep" type="submit" :processing="form.processing" :disabled="descriptionImageProcessing">
          {{ primaryButtonLabel }}
        </SaveButton>
        <button v-else
          type="submit"
          class="btn-filter-apply inline-flex items-center gap-2 disabled:cursor-not-allowed disabled:opacity-70"
          :disabled="form.processing || descriptionImageProcessing"
        >
          <span class="material-icons text-base" v-if="form.processing">hourglass_top</span>
          <span class="material-icons text-base" v-else>{{ primaryButtonIcon }}</span>
          {{ primaryButtonLabel }}
        </button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { translateUi as uiText } from '../../i18n'

import { useFormDraft } from '@/composables/useFormDraft';
import DraftNotice from '@/Components/DraftNotice.vue';
import WorkItemStepper from '@/Components/WorkItemStepper.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import { useForm } from '@inertiajs/vue3';
import resolveRoute from '@/utils/resolveRoute';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FileUploaderPond from '@/Components/FileUploaderPond.vue';
import RichTextQuill from '@/Components/RichTextQuill.vue';
import FancySelect from '@/Components/FancySelect.vue';
import AssignmentUnitFilter from '@/Components/AssignmentUnitFilter.vue';
import { localizedAttachmentFilterOptions } from '@/utils/attachmentFilters';

const props = defineProps({
  statusOptions: { type: Array, default: () => [] },
  priorityOptions: { type: Array, default: () => [] },
  userOptions: { type: Array, default: () => [] },
  defaults: { type: Object, default: () => ({}) },
  meta: { type: Object, default: () => ({}) },
});

const steps = [
  { key: 'info', label: 'Informasi Utama' },
  { key: 'assignment', label: 'Penugasan & Timeline' },
  { key: 'attachments', label: 'Ringkasan & lampiran' },
];

const stepFieldGroups = {
  info: ['title', 'status', 'priority', 'description'],
  assignment: [
    'assignee_id',
    'assignees',
    'assigned_to',
    'requester_id',
    'due_at',
    'due_date',
    'start_at',
    'end_at',
    'start_date',
    'end_date',
  ],
  attachments: ['attachments'],
};

const fieldStepLookup = Object.entries(stepFieldGroups).reduce((acc, [stepKey, fields]) => {
  fields.forEach(field => {
    acc[field] = stepKey;
  });
  return acc;
}, {});

const form = useForm({
  title: '',
  description: '',
  status: props.defaults.status ?? 'new',
  priority: props.defaults.priority ?? 'normal',
  assignees: [],
  assignee_id: null,
  assigned_to: [],
  requester_id: props.defaults.requester_id ?? null,
  start_at: null,
  end_at: null,
  due_at: null,
  start_date: null,
  end_date: null,
  attachments: [],
});
const draft = useFormDraft(form, 'task', ["title","description","priority","start_at","end_at"], true);


const statusGuide = computed(() => props.meta?.statusGuide ?? null);
const statusDefaultLabel = computed(() => props.meta?.statusDefault ?? uiText("New"));
const allowedStatusValues = computed(() => (Array.isArray(props.meta?.allowedStatuses) ? props.meta.allowedStatuses : []));
const statusLocked = computed(() => Boolean(props.meta?.lockStatus) || allowedStatusValues.value.length <= 1);
watchEffect(() => {
  if (statusLocked.value) {
    form.status = props.defaults.status ?? 'new';
  }
});
const canSelectRequester = computed(() => Boolean(props.meta?.canSelectRequester));
const requesterLabel = computed(() => props.meta?.requesterLabel ?? '');
const displayStatusOptions = computed(() => {
  const baseOptions = props.statusOptions ?? [];
  if (!allowedStatusValues.value.length) {
    return baseOptions;
  }
  const allowedSet = new Set([
    ...allowedStatusValues.value,
    form.status ?? null,
  ].filter(Boolean));
  const filtered = baseOptions.filter(option => allowedSet.has(option.value));

  return filtered.length ? filtered : baseOptions;
});
const userOptions = computed(() => props.userOptions ?? []);
const unitPlaceholderLabel = uiText("Unit Tidak Tercatat");
const userLookup = computed(() => {
  const map = new Map();
  userOptions.value.forEach(option => {
    map.set(String(option.id), option);
  });

  return map;
});
const requesterCardRef = ref(null);
const requesterTriggerRef = ref(null);
const requesterDropdownRef = ref(null);
const requesterDropdownOpen = ref(false);
const requesterOptions = computed(() => (userOptions.value ?? []).map(option => ({
  ...option,
  label: formatRequesterLabel(option),
})));
const selectedRequester = computed(() => requesterOptions.value.find(
  option => normalizeSelectionId(option.id) === normalizeSelectionId(form.requester_id)
) ?? null);
const selectedRequesterLabel = computed(() => selectedRequester.value?.label ?? uiText("Pilih requester"));
const normalizeSelectionId = value => {
  if (typeof value === 'number' && Number.isFinite(value)) {
    return value;
  }
  if (typeof value === 'string' && value.trim() !== '' && !Number.isNaN(Number(value))) {
    return Number(value);
  }

  return null;
};
const assigneeCardRef = ref(null);
const additionalCardRef = ref(null);
const assigneeDropdownOpen = ref(false);
const additionalDropdownOpen = ref(false);
const assigneeSelections = ref([]);
const additionalSelections = ref([]);
const assigneePrimary = ref(normalizeSelectionId(form.assignee_id) ?? null);
const selectedAssigneeDetails = computed(() => {
  const lookup = userLookup.value;

  return assigneeSelections.value
    .map(id => lookup.get(String(normalizeSelectionId(id))))
    .filter(Boolean);
});
const selectedAdditionalDetails = computed(() => {
  const lookup = userLookup.value;

  return additionalSelections.value
    .map(id => lookup.get(String(normalizeSelectionId(id))))
    .filter(Boolean);
});
const assignmentSummary = computed(() => [...new Set([...selectedAssigneeDetails.value, ...selectedAdditionalDetails.value]
  .map(person => person.name || person.label))].filter(Boolean).join(', '));
const isAssigneeSelected = id => assigneeSelections.value
  .map(normalizeSelectionId)
  .includes(normalizeSelectionId(id));
const isAdditionalSelected = id => additionalSelections.value
  .map(normalizeSelectionId)
  .includes(normalizeSelectionId(id));

const uploadError = ref('');
const descriptionImageProcessing = ref(false);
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
const currentStep = ref(0);
const currentStepKey = computed(() => steps[currentStep.value].key);
const isLastStep = computed(() => currentStep.value === steps.length - 1);
const primaryButtonLabel = computed(() => (isLastStep.value ? uiText("Simpan Task") : uiText('Lanjut')));
const primaryButtonIcon = computed(() => (isLastStep.value ? 'check_circle' : 'arrow_forward'));

const dateConfig = computed(() => ({
  enableTime: true,
  altInput: true,
  altFormat: 'd M Y, H:i',
  dateFormat: 'Y-m-d H:i',
}));

const toDatePart = value => {
  if (!value) return null;
  const raw = String(value).trim();
  if (!raw) return null;
  return raw.slice(0, 10);
};

function showStep(key) {
  return currentStepKey.value === key;
}

function goToStep(index) {
  currentStep.value = Math.min(Math.max(index, 0), steps.length - 1);
}

function validateThrough(stepIndex) {
  form.clearErrors('title', 'end_at', 'end_date', 'due_at');
  if (!form.title.trim()) {
    form.setError('title', uiText('Judul wajib diisi.'));
    goToStep(0);
    return false;
  }
  if (stepIndex >= 1 && form.start_at && form.end_at && form.end_at < form.start_at) {
    form.setError('end_at', uiText('Waktu selesai tidak boleh sebelum waktu mulai.'));
    goToStep(1);
    return false;
  }
  return true;
}

function selectStep(index) {
  if (index <= currentStep.value || validateThrough(index - 1)) {
    goToStep(index);
  }
}

function toggleRequesterDropdown() {
  requesterDropdownOpen.value = !requesterDropdownOpen.value;
  if (requesterDropdownOpen.value) {
    assigneeDropdownOpen.value = false;
    additionalDropdownOpen.value = false;
  }
}

function setRequesterSelection(rawId) {
  const normalized = normalizeSelectionId(rawId);
  form.requester_id = normalized ?? null;
  requesterDropdownOpen.value = false;
}

function sanitizeSelectionList(list) {
  return list
    .map(normalizeSelectionId)
    .filter(id => id !== null && id !== '');
}

function toggleAssigneeSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  const set = new Set(assigneeSelections.value.map(normalizeSelectionId));
  if (set.has(id)) {
    set.delete(id);
  } else {
    set.add(id);
  }
  assigneeSelections.value = Array.from(set);
}

function removeAssigneeSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  assigneeSelections.value = assigneeSelections.value.filter(value => normalizeSelectionId(value) !== id);
  if (normalizeSelectionId(assigneePrimary.value) === id) {
    assigneePrimary.value = assigneeSelections.value[0] ?? null;
  }
}

function setAssigneePrimary(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  if (!isAssigneeSelected(id)) {
    assigneeSelections.value = [...assigneeSelections.value, id];
  }
  assigneePrimary.value = id;
}

function toggleAssigneeDropdown() {
  assigneeDropdownOpen.value = !assigneeDropdownOpen.value;
  if (assigneeDropdownOpen.value) {
    additionalDropdownOpen.value = false;
    requesterDropdownOpen.value = false;
  }
}

function toggleAdditionalSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  const set = new Set(additionalSelections.value.map(normalizeSelectionId));
  if (set.has(id)) {
    set.delete(id);
  } else {
    set.add(id);
  }
  additionalSelections.value = Array.from(set);
}

function removeAdditionalSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  additionalSelections.value = additionalSelections.value.filter(value => normalizeSelectionId(value) !== id);
}

function setAdditionalPrimary(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  if (!isAdditionalSelected(id)) {
    additionalSelections.value = [...additionalSelections.value, id];
  }
  setAssigneePrimary(id);
}

function toggleAdditionalDropdown() {
  additionalDropdownOpen.value = !additionalDropdownOpen.value;
  if (additionalDropdownOpen.value) {
    assigneeDropdownOpen.value = false;
    requesterDropdownOpen.value = false;
  }
}

function handleOutsideClick(event) {
  const target = event.target;
  if (assigneeDropdownOpen.value && assigneeCardRef.value && !assigneeCardRef.value.contains(target)) {
    assigneeDropdownOpen.value = false;
  }
  if (additionalDropdownOpen.value && additionalCardRef.value && !additionalCardRef.value.contains(target)) {
    additionalDropdownOpen.value = false;
  }
  if (requesterDropdownOpen.value && requesterCardRef.value && !requesterCardRef.value.contains(target)) {
    requesterDropdownOpen.value = false;
  }
}

function handleEscapeKey(event) {
  if (event.key !== 'Escape') return;
  assigneeDropdownOpen.value = false;
  additionalDropdownOpen.value = false;
  requesterDropdownOpen.value = false;
}

function initializeAssigneeSelections() {
  const existing = Array.isArray(form.assignees)
    ? form.assignees.map(normalizeSelectionId).filter(id => id !== null && id !== '')
    : [];
  const primary = normalizeSelectionId(form.assignee_id) ?? existing[0] ?? null;
  assigneePrimary.value = primary;
  assigneeSelections.value = primary ? [primary] : [];
  additionalSelections.value = existing.filter(id => id !== primary);
  updateAssigneePayload();
}

watch(assigneeSelections, value => {
  const normalized = sanitizeSelectionList(value);

  if (normalized.length !== value.length || normalized.some((id, idx) => id !== value[idx])) {
    assigneeSelections.value = normalized;
    return;
  }

  if (!normalized.length) {
    assigneePrimary.value = null;
  } else if (!normalized.includes(normalizeSelectionId(assigneePrimary.value))) {
    assigneePrimary.value = normalized[0];
    return;
  }

  updateAssigneePayload();
}, { deep: true });

watch(additionalSelections, value => {
  const normalized = sanitizeSelectionList(value);
  if (normalized.length !== value.length || normalized.some((id, idx) => id !== value[idx])) {
    additionalSelections.value = normalized;
    return;
  }

  updateAssigneePayload();
}, { deep: true });

watch(assigneePrimary, value => {
  const normalized = normalizeSelectionId(value);
  const currentSet = assigneeSelections.value.map(normalizeSelectionId);
  if (normalized && !currentSet.includes(normalized)) {
    assigneeSelections.value = [...assigneeSelections.value, normalized];
    return;
  }
  form.assignee_id = normalized ?? null;
  updateAssigneePayload();
}, { immediate: true });

function updateAssigneePayload() {
  const primary = normalizeSelectionId(assigneePrimary.value);
  const merged = [
    ...assigneeSelections.value,
    ...additionalSelections.value,
  ].map(normalizeSelectionId).filter(id => id !== null && id !== '');

  const ordered = [];
  const seen = new Set();

  if (primary) {
    ordered.push(primary);
    seen.add(primary);
  }

  merged.forEach(id => {
    if (id && !seen.has(id)) {
      seen.add(id);
      ordered.push(id);
    }
  });

  form.assignees = ordered;
  syncAssignedArray();
}

function syncAssignedArray() {
  const ids = new Set([
    ...(Array.isArray(form.assignees) ? form.assignees : []),
    form.assignee_id ?? undefined,
  ].filter(Boolean));
  form.assigned_to = Array.from(ids);
}

function resolveErrorStep(errors) {
  if (!errors) return null;
  for (const key of Object.keys(errors)) {
    const baseKey = key.split('.')[0];
    const stepKey = fieldStepLookup[baseKey];
    if (stepKey) {
      return stepKey;
    }
  }
  return null;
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

onMounted(() => {
  window.addEventListener('click', handleOutsideClick, true);
  window.addEventListener('keydown', handleEscapeKey, true);
  initializeAssigneeSelections();
});

onBeforeUnmount(() => {
  window.removeEventListener('click', handleOutsideClick, true);
  window.removeEventListener('keydown', handleEscapeKey, true);
});

function resetForm() {
  draft.clear();
  form.reset();
  form.clearErrors();
  form.status = props.defaults.status ?? 'new';
  form.priority = props.defaults.priority ?? 'normal';
  form.assignees = [];
  form.assignee_id = null;
  form.assigned_to = [];
  form.start_at = null;
  form.end_at = null;
  form.due_at = null;
  form.start_date = null;
  form.end_date = null;
  form.requester_id = props.defaults.requester_id ?? null;
  attachmentIds.value = [];
  uploadError.value = '';
  selectedAttachmentFilter.value = '';
  uploaderRef.value?.reset();
  currentStep.value = 0;
  assigneeSelections.value = [];
  assigneePrimary.value = null;
  assigneeDropdownOpen.value = false;
  additionalSelections.value = [];
  additionalDropdownOpen.value = false;
  requesterDropdownOpen.value = false;
}

function handleSubmit() {
  if (form.processing || descriptionImageProcessing.value) return;
  if (!isLastStep.value) {
    selectStep(currentStep.value + 1);
    return;
  }

  if (validateThrough(currentStep.value)) submitForm();
}

function submitForm() {
  uploadError.value = '';
  syncAssignedArray();
  form.start_date = toDatePart(form.start_at);
  form.end_date = toDatePart(form.end_at);
  form.due_at = form.end_at || null;
  form.transform(data => ({
    ...data,
    title: (data.title ?? '').toString().trim(),
    status: (data.status ?? '').toString().trim() || (props.defaults.status ?? 'new'),
  })).post(resolveRoute('tasks.store'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      resetForm();
    },
    onError: errors => {
      const stepKey = resolveErrorStep(errors);
      if (stepKey) {
        const idx = steps.findIndex(step => step.key === stepKey);
        if (idx !== -1) {
          goToStep(idx);
        }
      }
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
