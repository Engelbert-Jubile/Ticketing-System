<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 lg:px-6">

    <MenuPageHeader icon="confirmation_number" :title="ticket.title" :description="`${$t('Ticket No:')} ${ticket.ticket_no ?? '—'}`">
      <template #summary>
        <a href="#ticket-review" class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium !text-white hover:underline">
          <span aria-hidden="true" class="material-icons text-base">star_outline</span>
          {{ $t('Lihat penilaian') }}
        </a>
      </template>
      <div class="flex flex-col items-start gap-3 md:items-end">
        <div class="flex flex-wrap gap-2">
          <Link v-if="ticket.links?.edit" :href="ticket.links.edit" class="menu-page-action">
            <span class="material-icons text-base" aria-hidden="true">edit</span>
            {{ $t('Edit Tiket') }}
          </Link>
          <Link v-else-if="ticket.deletion" :href="ticket.links.index" class="menu-page-action">
            <span class="material-icons text-base" aria-hidden="true">arrow_back</span>
            {{ $t('Tiket Dihapus') }}
          </Link>
          <button type="button" class="menu-page-action" aria-controls="ticket-collaboration"
            :aria-expanded="collaboration?.isOpen ?? false" @click="collaboration?.toggleDrawer($event)">
            <span class="material-icons text-base" aria-hidden="true">forum</span>
            {{ $t('Aktivitas dan kolaborasi') }}
          </button>
          <a v-if="ticket.links?.pdf" :href="ticket.links.pdf" target="_blank" rel="noopener" class="menu-page-action">
            <span class="material-icons text-base" aria-hidden="true">picture_as_pdf</span>
            {{ $t('Unduh PDF') }}
          </a>
        </div>
        <div class="flex flex-wrap gap-2">
          <StatusPill :status="ticket.status" :label="ticket.status_label" size="sm" />
          <StatusPill :status="ticket.priority" :label="ticket.priority ?? $t(&quot;Priority&quot;)" variant="priority" size="sm" />
        </div>
      </div>
    </MenuPageHeader>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
      <dl class="grid gap-4 text-sm text-slate-600 dark:text-slate-300 md:grid-cols-3">
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Status ID") }}</dt>
          <dd>
            {{ ticket.status_id ?? '—' }}
            <span v-if="ticket.status_id_label" class="ml-1 text-xs text-slate-400">({{ ticket.status_id_label }})</span>
          </dd>
        </div>
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Deadline") }}</dt>
          <dd>{{ formatDate(ticket.timeline?.due_at, true) }}</dd>
          <dd v-if="meta.canEditDeadline">
            <a :href="`${ticket.links.edit}#ticket-deadline`" class="text-xs text-blue-600 hover:underline dark:text-blue-400">{{ $t('Ubah deadline') }}</a>
          </dd>
        </div>
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Mulai dikerjakan") }}</dt>
          <dd>{{ ticket.closed_without_work ? $t('Tidak dikerjakan') : formatDate(ticket.timeline?.worked_on_at, true) }}</dd>
        </div>
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">SLA</dt>
          <dd>{{ formatSla(ticket.sla) }}</dd>
        </div>
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Dibuat") }}</dt>
          <dd>{{ formatDate(ticket.timeline?.created_at, true) }}</dd>
        </div>
        <div>
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Diperbarui") }}</dt>
          <dd>{{ formatDate(ticket.timeline?.updated_at, true) }}</dd>
        </div>
        <div v-if="ticket.status === 'done'">
          <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $t("Selesai") }}</dt>
          <dd>{{ formatDate(ticket.timeline?.finish_at, true) }}</dd>
        </div>
      </dl>
    </section>

    <section v-if="ticket.deletion" class="rounded-2xl border border-rose-200 bg-rose-50 p-5 dark:border-rose-900 dark:bg-rose-950/30">
      <h2 class="font-semibold text-rose-800 dark:text-rose-200">{{ $t('Tiket Telah Dihapus') }}</h2>
      <dl class="mt-3 grid gap-4 text-sm text-slate-700 dark:text-slate-200 sm:grid-cols-2">
        <div>
          <dt class="font-semibold">{{ $t('Dihapus oleh') }}</dt>
          <dd>{{ ticket.deletion.by || '—' }}</dd>
        </div>
        <div>
          <dt class="font-semibold">{{ $t('Waktu penghapusan') }}</dt>
          <dd><time :datetime="ticket.deletion.at">{{ ticket.deletion.display_at }}</time></dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="font-semibold">{{ $t('Alasan penghapusan') }}</dt>
          <dd class="whitespace-pre-wrap break-words">{{ ticket.deletion.reason || '—' }}</dd>
        </div>
      </dl>
    </section>

    <section class="grid gap-6 md:grid-cols-2">
      <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Pemilik Ticket") }}</h2>
        <dl class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
          <div>
            <dt class="font-medium text-slate-500 dark:text-slate-400">{{ $t("Requester") }}</dt>
            <dd>{{ ticket.requester?.name ?? '—' }}</dd>
          </div>
          <div>
            <dt class="font-medium text-slate-500 dark:text-slate-400">{{ $t("Assigned Users") }}</dt>
            <dd>
              <template v-if="ticket.assigned_users?.length">
                <ul class="list-disc list-inside space-y-1">
                  <li v-for="user in ticket.assigned_users" :key="user.id">
                    {{ user.name }}
                    <span class="text-xs text-slate-400">{{ user.email }}</span>
                  </li>
                </ul>
              </template>
              <span v-else>—</span>
            </dd>
          </div>
        </dl>
      </article>

      <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Detail Tambahan") }}</h2>
        <dl class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
          <div>
            <dt class="font-medium text-slate-500 dark:text-slate-400">{{ $t("Reason") }}</dt>
            <dd>{{ ticket.reason ?? '—' }}</dd>
          </div>
          <div>
            <dt class="font-medium text-slate-500 dark:text-slate-400">{{ $t("Letter No") }}</dt>
            <dd>{{ ticket.letter_no ?? '—' }}</dd>
          </div>
        </dl>
      </article>
    </section>

    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
      <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Deskripsi") }}</h2>
      <div class="prose prose-sm max-w-none text-slate-700 dark:text-slate-200 dark:prose-invert" v-html="ticket.description || '<p>—</p>'"></div>
    </article>

    <article v-if="ticket.attachments?.length" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
      <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Lampiran") }}</h2>
      <ul class="space-y-2 text-sm text-slate-600 dark:text-slate-300">
        <li v-for="attachment in ticket.attachments" :key="attachment.id" class="flex flex-wrap items-center gap-2">
          <a :href="attachment.view_url" target="_blank" rel="noopener" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Lihat") }}</a>
          <span class="text-slate-400">·</span>
          <a :href="attachment.download_url" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Unduh") }}</a>
          <span class="text-slate-600 dark:text-slate-400">{{ attachment.name }}</span>
          <span v-if="attachment.size" class="text-xs text-slate-400">({{ formatSize(attachment.size) }})</span>
        </li>
      </ul>
    </article>
    <TicketProgressHistory :confirmations="ticket.confirmations" :deadline-changes="ticket.deadline_changes" />

    <TicketFeedback :key="ticket.id" :ticket-id="ticket.id" />
    <TicketCollaboration ref="collaboration" :key="'collaboration-' + ticket.id" :ticket-id="ticket.id" :ticket-number="ticket.ticket_no"
      :edit-url="ticket.links?.edit ? meta.collaborationUrl : undefined" />
  </div>
</template>

<script setup>
import MenuPageHeader from '@/Components/MenuPageHeader.vue'
import { Link } from '@inertiajs/vue3'
import { ref } from 'vue'
import { translateUi as uiText, uiLocale } from '../../i18n'

import StatusPill from '@/Components/StatusPill.vue';
import TicketCollaboration from '@/Components/TicketCollaboration.vue';
import TicketFeedback from '@/Components/TicketFeedback.vue';
import TicketProgressHistory from '@/Components/TicketProgressHistory.vue';


const props = defineProps({
  ticket: { type: Object, required: true },
  meta: { type: Object, default: () => ({}) },
});
const collaboration = ref(null);

function formatDate(value, withTime = false) {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '—';
  const options = withTime
    ? { dateStyle: 'medium', timeStyle: 'short' }
    : { dateStyle: 'medium' };
  return new Intl.DateTimeFormat(uiLocale.value, options).format(date);
}

function formatSla(value) {
  return { ontime: uiText('On Time'), late: uiText('Late') }[value] ?? '-';
}

function formatSize(size) {
  if (!size || Number.isNaN(Number(size))) return '';
  const kb = Number(size) / 1024;
  if (kb < 1024) return `${kb.toFixed(0)} KB`;
  const mb = kb / 1024;
  return `${mb.toFixed(1)} MB`;
}
</script>
