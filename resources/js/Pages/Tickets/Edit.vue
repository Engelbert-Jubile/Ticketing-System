<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 pt-8 lg:px-6 lg:pt-10">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t("Edit Ticket") }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Perbarui informasi ticket dan tambahkan lampiran baru bila diperlukan.") }}</p>
      </div>
      <Link
        :href="route('tickets.report.detail.view', { ticket: ticket.ticket_no })"
        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
      >
        <span class="material-icons text-base">visibility</span>
        {{ $t("Lihat Ticket") }}
      </Link>
    </header>

    <form class="mt-4 space-y-6 rounded-3xl border border-slate-200 bg-white/90 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70" @submit.prevent="submit">
      <section class="grid gap-4 md:grid-cols-2">
        <h2 class="text-base font-semibold md:col-span-2">{{ $t("Detail tiket") }}</h2>
        <div>
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Judul") }}</label>
          <input
            v-model="form.title"
            type="text"
            :readonly="coreFieldsLocked"
            :disabled="coreFieldsLocked"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200
                   disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 disabled:opacity-70
                   dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40
                   dark:disabled:bg-slate-800/70 dark:disabled:text-slate-400"
          />
          <p v-if="form.errors.title" class="mt-1 text-xs text-red-500">{{ form.errors.title }}</p>
        </div>

        <div>
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Nomor Surat") }}</label>
          <input
            v-model="form.letter_no"
            type="text"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p v-if="form.errors.letter_no" class="mt-1 text-xs text-red-500">{{ form.errors.letter_no }}</p>
        </div>

        <div class="md:col-span-2">
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Reason") }}</label>
          <input
            v-model="form.reason"
            type="text"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          />
          <p v-if="form.errors.reason" class="mt-1 text-xs text-red-500">{{ form.errors.reason }}</p>
        </div>

        <div>
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Prioritas") }}</label>
          <select
            v-model="form.priority"
            :disabled="coreFieldsLocked"
            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:cursor-not-allowed disabled:opacity-70 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500/40"
          >
            <option v-for="option in priorityOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
          </select>
          <p v-if="form.errors.priority" class="mt-1 text-xs text-red-500">{{ form.errors.priority }}</p>
        </div>


        <div>
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">Status</label>
          <div class="relative mt-1 w-full">
            <FancySelect
              v-model="form.status"
              :options="statusSelectOptions"
              :disabled="statusLocked"
              accent="blue"
            />
          </div>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $t("Pilih status yang sesuai dengan progres ticket.") }}</p>
          <p v-if="form.errors.status" class="mt-1 text-xs text-red-500">{{ form.errors.status }}</p>
          <p v-if="shouldShowStatusReminder" class="mt-1 text-xs text-amber-600 dark:text-amber-300">
            {{ $t("Status saat ini:") }} <span class="font-semibold">{{ currentStatusLabel }}</span> {{ $t("(tidak dapat Anda ubah).") }}
          </p>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $t("Status awal:") }} {{ statusDefaultLabel }}.</p>
          <ul v-if="statusGuide" class="mt-1 list-disc space-y-0.5 pl-5 text-xs text-slate-500 dark:text-slate-400">
            <li>{{ statusGuide.agent }}</li>
            <li>{{ statusGuide.requester }}</li>
            <li>{{ statusGuide.admin }}</li>
          </ul>
        </div>

        


        <div class="md:col-span-2 grid gap-4 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60 sm:grid-cols-3">
          <div id="ticket-deadline" class="scroll-mt-24">
            <label for="ticket-due-at" class="block text-sm font-semibold">{{ $t("Deadline") }}</label>
            <DatePickerFlatpickr v-if="meta.canEditDeadline" id="ticket-due-at" v-model="form.due_at"
              :config="dateConfig" :placeholder="$t('Pilih tanggal & waktu')" />
            <p v-else class="mt-1 text-sm">{{ formatDate(ticket.deadline_at) }}</p>
            <p v-if="meta.canEditDeadline" class="mt-1 text-xs text-slate-500">{{ $t('Deadline dapat diubah dalam 48 jam sejak tiket dibuat dan sebelum tenggat.') }}</p>
            <p v-if="form.errors.due_at" role="alert" class="mt-1 text-xs text-red-500">{{ form.errors.due_at }}</p>
          </div>
          <div>
            <p class="text-sm font-semibold">{{ $t("Dibuat") }}</p>
            <p class="mt-1 text-sm">{{ formatDate(ticket.created_at) }}</p>
          </div>
          <div>
            <p class="text-sm font-semibold">{{ $t("Mulai dikerjakan") }}</p>
            <p class="mt-1 text-sm">{{ formatDate(ticket.worked_on_at) }}</p>
          </div>
          <div v-if="deadlineChanged && meta.requiresDeadlineReason" class="sm:col-span-3">
            <label for="ticket-deadline-reason" class="block text-sm font-semibold">{{ $t('Alasan perubahan deadline') }}</label>
            <textarea id="ticket-deadline-reason" v-model="form.deadline_reason" required maxlength="1000" rows="2"
              class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-900" />
            <p class="mt-1 text-xs text-slate-500">{{ $t('Alasan ini akan disampaikan kepada requester.') }}</p>
            <p v-if="form.errors.deadline_reason" role="alert" class="mt-1 text-xs text-red-500">{{ form.errors.deadline_reason }}</p>
          </div>
        </div>

        <TicketConfirmationFields v-if="needsEvidence" class="md:col-span-2"
          v-model:note="form.confirmation_note" v-model:evidence="form.evidence"
          :errors="form.errors" :disabled="form.processing"
          @update:ready="evidenceReady = $event" @image-processing="evidenceImageProcessing = $event" />
      </section>

      <section class="grid gap-4 border-t pt-5 dark:border-slate-700 md:grid-cols-2">
        <h2 class="text-base font-semibold md:col-span-2">{{ $t("Penugasan") }}</h2>
        <div class="md:col-span-2">
          <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Requester") }}</label>
          <template v-if="canSelectRequester">
            <div ref="requesterCardRef" class="relative mt-1 w-full">
              <button
                ref="requesterTriggerRef"
                type="button"
                class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                @click="toggleRequesterDropdown"
              >
                <span class="truncate">
                  {{ selectedRequester?.label || $t("Pilih requester") }}
                </span>
                <span class="material-icons text-base text-slate-400 transition duration-200" :class="requesterDropdownOpen ? 'rotate-180 text-blue-500' : ''">expand_more</span>
              </button>
              <transition name="fade-scale">
                <div
                  v-if="requesterDropdownOpen"
                  ref="requesterDropdownRef"
                  class="absolute left-0 right-0 top-full mt-2 z-[9999] w-full rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl dark:border-slate-700 dark:bg-slate-900"
                  style="width:100%;min-width:100%;max-width:100%;box-sizing:border-box;"
                >
                  <AssignmentUnitFilter
                    v-slot="{ users: visibleUsers }"
                    :unit-options="meta.unitOptions"
                    :plant-options="meta.plantOptions"
                    :users="userOptions"
                  >
                    <button
                      v-for="option in visibleUsers"
                      :key="`requester-option-${option.id}`"
                      type="button"
                      class="flex w-full items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm text-left shadow-sm transition hover:border-blue-400 dark:border-slate-700"
                      :class="form.requester_id === option.id ? 'border-blue-400 dark:border-blue-500' : ''"
                      @click="setRequesterSelection(option.id)"
                    >
                      <div class="space-y-0.5">
                        <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                        <p class="text-xs text-slate-400">{{ option.email || '-' }}</p>
                      </div>
                      <span
                        class="material-icons text-base"
                        :class="form.requester_id === option.id ? 'text-blue-500' : 'text-transparent'"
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
            <div class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200">
              {{ requesterLabel || $t("Menggunakan requester saat ini") }}
            </div>
          </template>
          <p v-if="form.errors.requester_id" class="mt-1 text-xs text-red-500">{{ form.errors.requester_id }}</p>
        </div>
        <div class="md:col-span-2">
          <div class="grid w-full gap-6 items-stretch">
            <div ref="picCardRef" class="relative overflow-visible rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t('Assigned Users') }}</p>
                  <p class="text-xs text-slate-400">{{ $t('Pilih satu atau lebih pengguna dari Unit/Plant mana pun.') }}</p>
                </div>
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                  {{ picSelections.length ? $t(':count PIC dipilih', { count: picSelections.length }) : $t("Belum ada pilihan") }}
                </span>
              </div>
              <div class="relative mt-3 w-full">
                <button
                  ref="picTriggerRef"
                  type="button"
                  class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-emerald-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                  @click="togglePicDropdown"
                >
                  <div class="flex flex-1 flex-wrap gap-1.5">
                    <span
                      v-for="person in selectedPicDetails"
                      :key="`chip-pic-${person.id}`"
                      class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-white px-2 py-1 text-xs font-medium text-emerald-700 dark:border-emerald-500/40 dark:bg-slate-900/70 dark:text-emerald-200"
                    >
                      {{ person.label }}
                      <button type="button" class="text-slate-400 transition hover:text-rose-500" @click.stop="removePicSelection(person.id)">
                        <span class="material-icons text-[13px]">close</span>
                      </button>
                    </span>
                    <span v-if="!selectedPicDetails.length" class="text-xs font-normal text-slate-400">{{ $t("Belum ada PIC dipilih") }}</span>
                  </div>
                  <span class="material-icons text-base text-slate-400 transition duration-200" :class="picDropdownOpen ? 'rotate-180 text-emerald-500' : ''">expand_more</span>
                </button>
                <transition name="fade-scale">
                  <div
                    ref="picDropdownRef"
                    v-if="picDropdownOpen"
                    class="absolute left-0 right-0 z-[9999] w-full min-w-full max-w-full rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl box-border dark:border-slate-700 dark:bg-slate-900"
                    :class="picDropdownPlacement === 'top' ? 'bottom-full mb-2' : 'top-full mt-2'"
                    :style="picDropdownStyle"
                  >
                    <AssignmentUnitFilter
                      v-slot="{ users: visibleUsers }"
                      :unit-options="meta.unitOptions"
                      :plant-options="meta.plantOptions"
                      :users="userOptions"
                      emerald
                      autofocus
                      :style="{ maxHeight: `${picDropdownMaxHeight}px` }"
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
                            :checked="isPicSelected(option.id)"
                            @change="togglePicSelection(option.id)"
                          />
                          <div>
                            <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                            <p class="text-xs text-slate-400">{{ option.email || '-' }} | {{ option.unit || unitPlaceholderLabel }}</p>
                          </div>
                        </div>
                        <button
                          type="button"
                          class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase tracking-wide transition"
                          :class="picPrimary === normalizeSelectionId(option.id) ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-100' : 'text-slate-400 hover:text-emerald-500'"
                          @click.stop="setPicPrimary(option.id)"
                        >
                          {{ picPrimary === normalizeSelectionId(option.id) ? $t("Utama") : $t("Jadikan Utama") }}
                        </button>
                      </label>
                    </AssignmentUnitFilter>
                  </div>
                </transition>
              </div>
              <p class="mt-2 text-xs text-slate-400">{{ picSelections.length ? $t(':count PIC terhubung', { count: picSelections.length }) : $t("Belum ada PIC terpilih") }}</p>
              <p v-if="form.errors.assigned_id" class="mt-2 text-xs text-red-500">{{ form.errors.assigned_id }}</p>
            </div>
          </div>
        </div>

        <div class="md:col-span-2 rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-700 dark:bg-slate-900/60">
          <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t("Ringkasan Pilihan") }}</h3>
          <div class="mt-3 grid gap-3">
            <div class="rounded-xl border border-emerald-200/60 bg-white p-3 dark:border-emerald-500/30 dark:bg-slate-900">
              <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-200">
                <span class="material-icons text-base">verified_user</span>
                <span>{{ $t('Assigned Users') }} ({{ selectedPicDetails.length }})</span>
              </div>
              <div class="flex flex-wrap gap-1">
                <span
                  v-for="person in selectedPicDetails"
                  :key="`summary-pic-${person.id}`"
                  class="text-xs rounded-md border border-emerald-200 bg-white px-2 py-0.5 text-emerald-600 dark:border-emerald-400/40 dark:bg-slate-900 dark:text-emerald-100"
                >
                  {{ person.label }}
                </span>
                <span v-if="!selectedPicDetails.length" class="text-xs text-slate-400">{{ $t("Belum ada data") }}</span>
              </div>
            </div>
            <p v-if="form.errors.assigned_user_ids" class="mt-2 text-xs text-red-500">{{ form.errors.assigned_user_ids }}</p>
          </div>
        </div>
      </section>

      <section>
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Deskripsi") }}</h2>
          <span class="text-xs text-slate-500">{{ $t('Deskripsi terkunci setelah tiket dibuat.') }}</span>
        </div>
        <div class="prose prose-sm mt-2 max-w-none break-words rounded-2xl border border-slate-200/80 p-4 dark:prose-invert dark:border-slate-700/60 [&_img]:max-w-full"
          v-html="ticket.description || '<p>—</p>'"></div>
      </section>

      <section class="space-y-3">
        <div>
          <h2 class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Lampiran Baru") }}</h2>
          <p class="text-xs text-slate-400">{{ $t("Pilih jenis file terlebih dahulu. Batas ukuran 10MB.") }}</p>
        </div>

        <div class="space-y-2">
          <div class="w-full">
            <label class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Jenis File") }}</label>
            <div class="mt-1 w-full">
              <FancySelect v-model="selectedAttachmentFilter" :options="attachmentFilterChoices" accent="emerald" />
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
            <span v-if="attachmentIds.length" class="text-blue-600 dark:text-blue-400">{{ attachmentIds.length }} {{ $t("file baru") }}</span>
          </div>
        </div>

        <p v-if="uploaderDisabled" class="mt-1 text-xs text-amber-600">{{ $t("Pilih jenis file terlebih dahulu sebelum mengunggah.") }}</p>
        <p v-if="form.errors.attachments" class="text-xs text-red-500">{{ form.errors.attachments }}</p>
        <p v-if="uploadError" class="text-xs text-red-500">{{ uploadError }}</p>

        <div v-if="ticket.attachments?.length" class="rounded-2xl border border-slate-200/70 p-4 dark:border-slate-700/60">
          <div class="mb-2 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ $t("Lampiran Saat Ini") }}</h3>
            <Link
              :href="route('tickets.attachments.manage', { ticket: ticket.id })"
              class="text-xs font-semibold text-blue-600 hover:underline dark:text-blue-400"
            >
              {{ $t("Kelola lampiran") }}
            </Link>
          </div>
          <ul class="space-y-2 text-sm text-slate-600 dark:text-slate-300">
            <li v-for="item in ticket.attachments" :key="item.id" class="flex flex-wrap items-center gap-2">
              <span class="material-icons text-base text-slate-400">attach_file</span>
              <span class="font-medium">{{ item.name }}</span>
              <span v-if="item.size" class="text-xs text-slate-400">({{ formatSize(item.size) }})</span>
              <span class="text-slate-400">·</span>
              <a :href="item.view_url" target="_blank" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Lihat") }}</a>
              <span class="text-slate-400">·</span>
              <a :href="item.download_url" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Unduh") }}</a>
            </li>
          </ul>
        </div>
      </section>

      <p v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
        {{ Object.values(form.errors).flat().join(' ') }}
      </p>
      <div class="flex flex-wrap items-center justify-end gap-3">
        <Link
          :href="backLink"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
        >
          {{ $t("Batal") }}
        </Link>
        <SaveButton type="submit" :processing="form.processing" :disabled="needsEvidence && (!evidenceReady || evidenceImageProcessing)">
          {{ $t("Simpan Perubahan") }}
        </SaveButton>
      </div>
    </form>
  </div>
</template>

<script setup>
import TicketConfirmationFields from "../../Components/TicketConfirmationFields.vue";
import { translateUi as uiText, uiLocale } from '../../i18n'

import { Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import route from '@/utils/resolveRoute';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FileUploaderPond from '@/Components/FileUploaderPond.vue';
import FancySelect from '@/Components/FancySelect.vue';
import AssignmentUnitFilter from '@/Components/AssignmentUnitFilter.vue';
import { localizedAttachmentFilterOptions } from '@/utils/attachmentFilters';

const props = defineProps({
  ticket: { type: Object, required: true },
  statusOptions: { type: Array, default: () => [] },
  priorityOptions: { type: Array, default: () => [] },
  userOptions: { type: Array, default: () => [] },
  meta: { type: Object, default: () => ({}) },
});

const routeWithFrom = (name, params = {}) => {
  const finalParams = { ...params };
  if (props.meta?.from) {
    finalParams.from = props.meta.from;
  }

  return route(name, finalParams, false);
};

const toInputDateTime = value => {
  if (!value) return null;
  if (typeof value === 'string' && value.includes('T')) {
    return value.replace('T', ' ').slice(0, 16);
  }
  if (typeof value === 'string') {
    return value.slice(0, 16);
  }
  return null;
};

const form = useForm({
  title: props.ticket.title ?? '',
  reason: props.ticket.reason ?? '',
  letter_no: props.ticket.letter_no ?? '',
  priority: props.ticket.priority ?? 'medium',
  status: props.ticket.status ?? 'new',
  due_at: toInputDateTime(props.ticket.due_at),
  deadline_reason: '',
  requester_id: props.ticket.requester_id ?? null,
  assigned_id: props.ticket.assigned_id ?? null,
  assigned_user_ids: props.ticket.assigned_user_ids ?? [],
  attachments: [],
  confirmation_note: "",
  evidence: [],
});

const needsEvidence = computed(() => form.status === 'confirmation' && props.ticket.status !== 'confirmation');
const deadlineChanged = computed(() => props.meta.canEditDeadline && form.due_at !== toInputDateTime(props.ticket.due_at));
const formatDate = value => value ? new Intl.DateTimeFormat(uiLocale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';
const attachmentIds = ref([]);
const uploadError = ref('');
const evidenceReady = ref(false);
const evidenceImageProcessing = ref(false);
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
const backLink = computed(() => props.meta?.from || route('tickets.report'));

const userOptions = computed(() => props.userOptions ?? []);
const canSelectRequester = computed(() => Boolean(props.meta?.canSelectRequester));
const requesterLabel = computed(() => props.meta?.requesterLabel ?? '');
const statusGuide = computed(() => props.meta?.statusGuide ?? null);
const statusLocked = computed(() => Boolean(props.meta?.lockStatus));
const coreFieldsLocked = computed(() => Boolean(props.meta?.lockCoreFields));
const statusDefaultLabel = computed(() => props.meta?.statusDefault ?? uiText("New"));
watchEffect(() => {
  if (statusLocked.value) {
    form.status = props.ticket.status ?? 'new';
  }
});
const allowedStatusValues = computed(() => (Array.isArray(props.meta?.allowedStatuses) ? props.meta.allowedStatuses : []));
const statusOptionMap = computed(() => {
  const map = new Map();
  (props.statusOptions ?? []).forEach(option => {
    map.set(option.value, option);
  });

  return map;
});
const humanizeStatus = status => {
  if (!status) return '';
  const base = status.replace(/_/g, ' ');
  return base.replace(/\b\w/g, char => char.toUpperCase());
};
const currentStatusValue = computed(() => props.ticket.status ?? 'new');
const currentStatusLabel = computed(() => statusOptionMap.value.get(currentStatusValue.value)?.label ?? humanizeStatus(currentStatusValue.value));
const displayStatusOptions = computed(() => {
  // Jika ada daftar allowed -> filter sesuai peran.
  if (allowedStatusValues.value.length) {
    const allowedSet = new Set(allowedStatusValues.value);
    return (props.statusOptions ?? [])
      .filter(option => allowedSet.has(option.value))
      .map(option => ({ ...option }));
  }
  // Jika tidak ada allowed (form terkunci), tampilkan hanya status saat ini.
  return (props.statusOptions ?? [])
    .filter(option => option.value === currentStatusValue.value)
    .map(option => ({ ...option }));
});
const shouldShowStatusReminder = computed(() => allowedStatusValues.value.length > 0 && !allowedStatusValues.value.includes(currentStatusValue.value));
const statusSelectOptions = computed(() => displayStatusOptions.value ?? []);

watch(allowedStatusValues, allowed => {
  if (!allowed?.length) {
    return;
  }
  if (form.status && !allowed.includes(form.status)) {
    form.status = '';
  }
}, { immediate: true });
const userLookup = computed(() => {
  const map = new Map();
  userOptions.value.forEach(option => {
    map.set(String(option.id), option);
  });
  return map;
});

const unitPlaceholderLabel = uiText("Unit Tidak Tercatat");
const picCardRef = ref(null);
const picTriggerRef = ref(null);
const picDropdownRef = ref(null);
const picDropdownPlacement = ref('bottom');
const picDropdownStyle = ref({});
const picDropdownMaxHeight = ref(320);
const requesterCardRef = ref(null);
const requesterTriggerRef = ref(null);
const requesterDropdownRef = ref(null);
const picDropdownOpen = ref(false);
const requesterDropdownOpen = ref(false);

const picSelections = ref([]);
const picPrimary = ref(form.assigned_id ?? null);
const requesterOptions = computed(() => userOptions.value.map(option => ({
  ...option,
  label: formatUserOptionLabel(option),
})));
const selectedRequester = computed(() => requesterOptions.value.find(option => option.id === form.requester_id) || null);
const scrollToTop = () => {
  if (typeof window === 'undefined' || typeof window.scrollTo !== 'function') {
    return;
  }
  const execute = () => {
    try {
      window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    } catch (error) {
      window.scrollTo(0, 0);
    }
  };
  requestAnimationFrame(() => {
    execute();
    setTimeout(execute, 50);
  });
};

const normalizeSelectionId = value => {
  if (typeof value === 'number') {
    return value;
  }
  if (typeof value === 'string' && value.trim() !== '') {
    const numeric = Number(value);
    return Number.isFinite(numeric) ? numeric : value.trim();
  }
  return null;
};

const selectedPicDetails = computed(() => {
  const lookup = userLookup.value;
  return picSelections.value
    .map(id => lookup.get(String(normalizeSelectionId(id))))
    .filter(Boolean);
});

const isPicSelected = id => picSelections.value
  .map(normalizeSelectionId)
  .includes(normalizeSelectionId(id));

const syncAssignedUsers = () => {
  form.assigned_user_ids = Array.from(new Set(picSelections.value.map(normalizeSelectionId)))
    .filter(value => value !== null && value !== '');
};

watch(picDropdownOpen, open => {
  if (open) nextTick(positionPicDropdown);
});

watch(requesterDropdownOpen, open => {
  if (open) nextTick(() => syncDropdownWidth(requesterTriggerRef, requesterDropdownRef));
});

watch(picSelections, value => {
  const normalized = value.map(normalizeSelectionId).filter(val => val !== null && val !== '');
  if (normalized.length !== value.length) {
    picSelections.value = normalized;
    return;
  }
  if (!normalized.length) {
    picPrimary.value = null;
  } else if (!normalized.includes(normalizeSelectionId(picPrimary.value))) {
    picPrimary.value = normalized[0];
  }
  syncAssignedUsers();
}, { deep: true });

watch(picPrimary, value => {
  const normalized = normalizeSelectionId(value);
  if (normalized && !picSelections.value.map(normalizeSelectionId).includes(normalized)) {
    return;
  }
  form.assigned_id = normalized ?? null;
}, { immediate: true });

watch(selectedAttachmentFilter, () => {
  attachmentIds.value = [];
  form.attachments = [];
  uploadError.value = '';
  uploaderRef.value?.reset();
});

function togglePicSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null || id === '') return;
  const set = new Set(picSelections.value.map(normalizeSelectionId));
  if (set.has(id)) {
    set.delete(id);
  } else {
    set.add(id);
  }
  picSelections.value = Array.from(set);
}

function removePicSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  picSelections.value = picSelections.value.filter(value => normalizeSelectionId(value) !== id);
  if (normalizeSelectionId(picPrimary.value) === id) {
    picPrimary.value = picSelections.value[0] ?? null;
  }
}

function setPicPrimary(rawId) {
  const id = normalizeSelectionId(rawId);
  if (id === null) return;
  if (!isPicSelected(id)) {
    togglePicSelection(id);
  }
  picPrimary.value = id;
  form.assigned_id = id;
}

function setRequesterSelection(rawId) {
  const id = normalizeSelectionId(rawId);
  form.requester_id = id;
  requesterDropdownOpen.value = false;
}

const syncDropdownWidth = (triggerRef, dropdownRef) => {
  const trigger = triggerRef?.value;
  const dropdown = dropdownRef?.value;
  if (!trigger || !dropdown) return;
  const { width } = trigger.getBoundingClientRect();
  dropdown.style.width = `${width}px`;
  dropdown.style.minWidth = `${width}px`;
  dropdown.style.maxWidth = `${width}px`;
};

function positionPicDropdown() {
  syncDropdownWidth(picTriggerRef, picDropdownRef);
  const trigger = picTriggerRef?.value;
  if (!trigger) return;
  const rect = trigger.getBoundingClientRect();
  const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
  const spaceBelow = Math.max(viewportHeight - rect.bottom - 16, 160);
  const spaceAbove = Math.max(rect.top - 16, 160);
  const openUpward = spaceBelow < 340 && spaceAbove > spaceBelow;
  picDropdownPlacement.value = openUpward ? 'top' : 'bottom';
  picDropdownStyle.value = {
    width: `${rect.width}px`,
    minWidth: `${rect.width}px`,
    maxWidth: `${rect.width}px`,
  };
  const availableSpace = openUpward ? spaceAbove : spaceBelow;
  picDropdownMaxHeight.value = Math.min(availableSpace - 34, 448);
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

function handleOutsideClick(event) {
  const target = event.target;
  if (picDropdownOpen.value && picCardRef.value && !picCardRef.value.contains(target)) {
    picDropdownOpen.value = false;
  }
  if (requesterDropdownOpen.value && requesterCardRef.value && !requesterCardRef.value.contains(target)) {
    requesterDropdownOpen.value = false;
  }
}

const handleResize = () => {
  if (picDropdownOpen.value) {
    positionPicDropdown();
  }
  if (requesterDropdownOpen.value) {
    syncDropdownWidth(requesterTriggerRef, requesterDropdownRef);
  }
};

function initializeAssignmentSelections() {
  const baseAssigned = Array.isArray(form.assigned_user_ids)
    ? form.assigned_user_ids.map(normalizeSelectionId).filter(val => val !== null && val !== '')
    : [];

  const picSeed = new Set(baseAssigned);
  const assignedId = normalizeSelectionId(form.assigned_id);
  if (assignedId !== null && assignedId !== '') {
    picSeed.add(assignedId);
  }
  picSelections.value = Array.from(picSeed);

  picPrimary.value = assignedId ?? (picSelections.value[0] ?? null);

  syncAssignedUsers();
}

onMounted(() => {
  if (window.location.hash === '#ticket-deadline') {
    nextTick(() => document.getElementById('ticket-deadline')?.scrollIntoView());
  } else {
    scrollToTop();
  }
  window.addEventListener('click', handleOutsideClick, true);
  window.addEventListener('resize', handleResize);
  window.addEventListener('scroll', handleResize, true);
  initializeAssignmentSelections();
});

onBeforeUnmount(() => {
  window.removeEventListener('click', handleOutsideClick, true);
  window.removeEventListener('resize', handleResize);
  window.removeEventListener('scroll', handleResize, true);
});

const formatUserOptionLabel = option => {
  if (!option) return '';
  const parts = [];
  if (option.unit) {
    parts.push(`[${option.unit}]`);
  }
  if (option.label) {
    parts.push(option.label);
  }
  if (option.agent_label && option.agent_label !== '—') {
    parts.push(`(${option.agent_label})`);
  }
  const base = parts.join(' ').replace(/\s+/g, ' ').trim();
  if (!base) {
    return option.email ?? '';
  }
  return option.email ? `${base} · ${option.email}` : base;
};

const dateConfig = computed(() => ({
  enableTime: true,
  minDate: props.meta.minTicketDate,
  altInput: true,
  altFormat: 'd M Y, H:i',
  dateFormat: 'Y-m-d H:i',
}));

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

const normalizeNumber = value => {
  if (value === null || typeof value === 'undefined' || value === '') return null;
  const numeric = Number(value);
  return Number.isFinite(numeric) ? numeric : null;
};

const sanitizeDateTime = value => {
  if (typeof value === 'string') {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
  }

  return null;
};

function prepareSubmission() {
  ['requester_id', 'assigned_id'].forEach(field => {
    form[field] = normalizeNumber(form[field]);
  });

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
  if (form.processing || (needsEvidence.value && (!evidenceReady.value || evidenceImageProcessing.value))) return;
  uploadError.value = '';
  form.clearErrors();
  prepareSubmission();
  const fallbackStatus = props.ticket.status ?? 'new';
  const currentStatus = typeof form.status === 'string' && form.status.trim() !== '' ? form.status : fallbackStatus;
  const updateUrl = routeWithFrom('tickets.update', { ticket: props.ticket.id });
  if (!updateUrl || updateUrl === '#') {
    form.setError('_submission', uiText('Unable to save changes. Please reload the page and try again.'));
    return;
  }

  form
    .transform(data => ({
      ...data,
      status: currentStatus !== fallbackStatus ? currentStatus : undefined,
      due_at: deadlineChanged.value ? sanitizeDateTime(form.due_at) : undefined,
      deadline_reason: deadlineChanged.value && props.meta.requiresDeadlineReason ? data.deadline_reason : undefined,
      confirmation_note: needsEvidence.value ? data.confirmation_note : undefined,
      evidence: needsEvidence.value ? data.evidence : undefined,
    }))
    .put(updateUrl, {
      preserveScroll: true,
      onSuccess: () => {
        attachmentIds.value = [];
        selectedAttachmentFilter.value = '';
        uploaderRef.value?.reset();
        uploadError.value = '';
      },
    });
}

const formatSize = size => {
  if (!size) return '';
  const value = Number(size);
  if (Number.isNaN(value)) return '';
  const kb = value / 1024;
  if (kb < 1024) return `${kb.toFixed(0)} KB`;
  const mb = kb / 1024;
  return `${mb.toFixed(1)} MB`;
};
</script>

<style scoped>
.material-icons {
  font-size: inherit;
}

.fade-scale-enter-active,
.fade-scale-leave-active {
  transition: opacity 0.15s ease, transform 0.15s ease;
}

.fade-scale-enter-from,
.fade-scale-leave-to {
  opacity: 0;
  transform: scale(0.98);
}

.fade-scale-enter-to,
.fade-scale-leave-from {
  opacity: 1;
  transform: scale(1);
}
</style>
