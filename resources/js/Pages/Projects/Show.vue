<template>
  <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 lg:px-6">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <h1 class="text-3xl font-bold text-slate-900 dark:text-slate-100">{{ project.title }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Nomor Project:") }} {{ project.project_no || '—' }}</p>
      </div>
      <div class="flex w-full flex-col items-start gap-2 sm:w-auto sm:items-end">
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
          <Link
            v-if="project.links?.edit"
            :href="project.links.edit"
            class="inline-flex items-center gap-2 rounded-lg border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50 dark:border-blue-500/40 dark:text-blue-200 dark:hover:bg-blue-500/10"
          >
            <span class="material-icons text-base" aria-hidden="true">edit</span>
            {{ $t("Edit Project") }}
          </Link>
          <a
            v-if="project.links?.pdf"
            :href="project.links.pdf"
            target="_blank"
            rel="noopener"
            class="btn-download"
          >
            <span class="material-icons text-base" aria-hidden="true">picture_as_pdf</span>
            {{ $t("Unduh PDF") }}
          </a>
        </div>
        <StatusBadge :status="project.status" :label="project.status_label" />
        <span class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ $t("Status ID:") }} {{ project.status_id || '—' }}</span>
      </div>
    </header>

    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
      <dl class="grid gap-4 text-sm text-slate-600 dark:text-slate-300 sm:grid-cols-2 lg:grid-cols-3">
        <div><dt class="font-semibold text-slate-800 dark:text-slate-100">{{ $t("Dimulai") }}</dt><dd>{{ project.timeline.start }}</dd></div>
        <div><dt class="font-semibold text-slate-800 dark:text-slate-100">{{ $t("Target Selesai") }}</dt><dd>{{ project.timeline.end }}</dd></div>
        <div><dt class="font-semibold text-slate-800 dark:text-slate-100">{{ $t("Dibuat") }}</dt><dd>{{ project.timeline.created }}</dd></div>
        <div><dt class="font-semibold text-slate-800 dark:text-slate-100">{{ $t("Diupdate") }}</dt><dd>{{ project.timeline.updated }}</dd></div>
      </dl>

      <div class="mt-6 space-y-2">
        <h3 class="text-base font-semibold text-slate-800 dark:text-slate-100">{{ $t("Deskripsi") }}</h3>
        <article
          class="prose prose-sm max-w-none text-slate-700 dark:prose-invert dark:text-slate-200"
          v-html="project.description || ($t(&quot;\u003cp class='text-slate-400'\u003eTidak ada deskripsi.\u003c/p\u003e&quot;))"
        ></article>
      </div>
    </section>



    <section v-if="hasTeam" class="rounded-3xl border border-emerald-200 bg-emerald-50/80 p-6 shadow-sm dark:border-emerald-900/60 dark:bg-emerald-950/40">
      <h2 class="text-lg font-semibold text-emerald-900 dark:text-emerald-200">{{ $t("Tim Project") }}</h2>
      <div class="mt-4 grid gap-6 md:grid-cols-2">
        <div v-if="teamAgents.length" class="team-group">
          <header class="team-group__header">
            <span class="team-group__title">{{ $t("Agent") }}</span>
            <span class="team-group__hint">{{ $t("Penanggung jawab utama") }}</span>
          </header>
          <div class="team-member-grid">
            <article v-for="agent in teamAgents" :key="`agent-${agent.id}`" class="team-card">
              <div class="team-card__head">
                <span class="team-card__name">{{ agent.name }}</span>
                <span v-if="agent.is_primary" class="team-chip">{{ $t("Utama") }}</span>
              </div>
              <p class="team-card__role">{{ agent.position || '—' }}</p>
            </article>
          </div>
        </div>
        <div v-if="teamPics.length" class="team-group">
          <header class="team-group__header">
            <span class="team-group__title">PIC</span>
            <span class="team-group__hint">{{ $t("Pelaksana harian project") }}</span>
          </header>
          <div class="team-member-grid">
            <article v-for="pic in teamPics" :key="`pic-${pic.id}`" class="team-card">
              <div class="team-card__head">
                <span class="team-card__name">{{ pic.name }}</span>
                <span v-if="pic.is_primary" class="team-chip team-chip--emerald">{{ $t("Utama") }}</span>
              </div>
              <p class="team-card__role">{{ pic.position || '—' }}</p>
            </article>
          </div>
        </div>
      </div>
    </section>

    <section v-if="project.actions.length" class="rounded-3xl border border-indigo-200 bg-indigo-50/80 p-6 shadow-sm dark:border-indigo-900/60 dark:bg-indigo-950/40">
      <h2 class="text-lg font-semibold text-indigo-900 dark:text-indigo-200">{{ $t("Action Plan") }}</h2>
      <div class="mt-4 space-y-4">
        <details v-for="action in project.actions" :key="action.id" class="overflow-hidden rounded-2xl border border-indigo-200 bg-white shadow-sm transition dark:border-indigo-800 dark:bg-indigo-900/60">
          <summary class="flex cursor-pointer items-center justify-between gap-4 px-4 py-3 text-sm text-indigo-900 dark:text-indigo-100">
            <div class="font-semibold">{{ action.title }}</div>
            <div class="flex items-center gap-3 text-xs text-indigo-700/80 dark:text-indigo-200/80">
              <span>Status: {{ action.status_id || '—' }}</span>
              <span>{{ $t("Progress:") }} {{ action.progress ?? 0 }}%</span>
            </div>
          </summary>
          <div class="space-y-3 border-t border-indigo-100 px-4 py-4 text-sm text-slate-700 dark:border-indigo-800 dark:text-slate-200">
            <div class="grid gap-3 text-xs text-slate-500 dark:text-slate-300 sm:grid-cols-2">
              <div>{{ $t("Mulai:") }} {{ action.start }}</div>
              <div>{{ $t("Selesai:") }} {{ action.end }}</div>
              <div v-if="action.owner"><strong>{{ $t('Penanggung Jawab') }}</strong> · {{ action.owner }}</div>
            </div>
            <p v-if="action.description" class="whitespace-pre-wrap rounded-xl bg-indigo-50/80 p-3 text-sm text-indigo-900 dark:bg-indigo-900/50 dark:text-indigo-100">{{ action.description }}</p>
            <div v-if="action.subactions?.length" class="space-y-2 border-l-2 border-indigo-200 pl-4 dark:border-indigo-800">
              <div class="text-xs font-semibold uppercase text-indigo-700/80 dark:text-indigo-200/80">{{ $t("Sub Aksi") }}</div>
              <div v-for="sub in action.subactions" :key="sub.id" class="rounded-xl bg-white px-3 py-2 text-sm text-slate-700 shadow-sm dark:bg-slate-900/70 dark:text-slate-200">
                <div class="font-semibold text-slate-900 dark:text-slate-100">{{ sub.title }}</div>
                <div class="mt-1 grid gap-2 text-xs text-slate-500 dark:text-slate-300 sm:grid-cols-2">
                  <div>Status: {{ sub.status_id || '—' }}</div>
                  <div>{{ $t("Progress:") }} {{ sub.progress ?? 0 }}%</div>
                  <div>{{ $t("Mulai:") }} {{ sub.start }}</div>
                  <div>{{ $t("Selesai:") }} {{ sub.end }}</div>
                  <div v-if="sub.owner"><strong>{{ $t('Penanggung Jawab') }}</strong> · {{ sub.owner }}</div>
                </div>
                <p v-if="sub.description" class="mt-2 whitespace-pre-wrap rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-900/60">{{ sub.description }}</p>
              </div>
            </div>
          </div>
        </details>
      </div>
    </section>

    <section v-if="project.costs.length" class="rounded-3xl border border-amber-200 bg-amber-50/80 p-6 shadow-sm dark:border-amber-900/60 dark:bg-amber-950/40">
      <h2 class="text-lg font-semibold text-amber-900 dark:text-amber-200">{{ $t("Rincian Biaya") }}</h2>
      <div class="mt-4 overflow-x-auto">
        <table class="min-w-[760px] divide-y divide-amber-200 text-sm text-amber-900 dark:divide-amber-800 dark:text-amber-100">
          <thead class="bg-amber-100/80 text-xs uppercase dark:bg-amber-900/60">
            <tr>
              <th class="px-3 py-2 text-left">Item</th>
              <th class="px-3 py-2 text-left">{{ $t("Kategori") }}</th>
              <th class="px-3 py-2 text-right">{{ $t("Estimasi") }}</th>
              <th class="px-3 py-2 text-right">{{ $t("Aktual") }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-amber-100 dark:divide-amber-900">
            <tr v-for="cost in project.costs" :key="cost.id" class="bg-white dark:bg-amber-950/40">
              <td class="px-3 py-2">
                {{ cost.item || '—' }}
                <p v-if="cost.notes" class="whitespace-pre-wrap text-xs text-slate-600 dark:text-slate-300">{{ cost.notes }}</p>
              </td>
              <td class="px-3 py-2">{{ cost.category || '—' }}</td>
              <td class="px-3 py-2 text-right">{{ formatCurrency(cost.estimated) }}</td>
              <td class="px-3 py-2 text-right">{{ formatCurrency(cost.actual) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="project.risks.length" class="rounded-3xl border border-rose-200 bg-rose-50/80 p-6 shadow-sm dark:border-rose-900/60 dark:bg-rose-950/40">
      <h2 class="text-lg font-semibold text-rose-900 dark:text-rose-200">{{ $t("Mitigasi Risiko") }}</h2>
      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <article v-for="risk in project.risks" :key="risk.id" class="rounded-2xl border border-rose-200 bg-white p-4 text-sm text-rose-900 shadow-sm dark:border-rose-800 dark:bg-rose-900/60 dark:text-rose-100">
          <h3 class="font-semibold">{{ risk.name }}</h3>
          <dl class="mt-2 space-y-1 text-xs">
            <div><dt class="font-semibold">Status</dt><dd>{{ risk.status_id || '—' }}</dd></div>
            <div><dt class="font-semibold">{{ $t("Dampak") }}</dt><dd>{{ risk.impact || '—' }}</dd></div>
            <div><dt class="font-semibold">{{ $t("Kemungkinan") }}</dt><dd>{{ risk.likelihood || '—' }}</dd></div>
            <div v-if="risk.mitigation_owner"><dt class="font-semibold">{{ $t('PIC mitigasi') }}</dt><dd>{{ risk.mitigation_owner }}</dd></div>
            <div v-if="risk.mitigation_due"><dt class="font-semibold">{{ $t('Target mitigasi') }}</dt><dd>{{ risk.mitigation_due }}</dd></div>
          </dl>
          <p v-if="risk.description" class="mt-3 whitespace-pre-wrap text-xs">{{ risk.description }}</p>
          <div v-if="risk.mitigation" class="mt-3 rounded-lg bg-rose-100/70 p-2 text-xs dark:bg-rose-900/40">
            <h4 class="font-semibold">{{ $t('Rencana Mitigasi') }}</h4>
            <p class="whitespace-pre-wrap">{{ risk.mitigation }}</p>
          </div>
        </article>
      </div>
    </section>

    <section v-if="project.deliverables.length" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
      <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Deliverables") }}</h2>
      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <article v-for="deliverable in project.deliverables" :key="deliverable.id" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-200">
          <header class="flex items-start justify-between">
            <h3 class="font-semibold text-slate-900 dark:text-slate-100">{{ deliverable.name }}</h3>
            <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ deliverable.status_id || '—' }}</span>
          </header>
          <dl class="mt-3 grid gap-2 text-xs text-slate-500 dark:text-slate-300 sm:grid-cols-2">
            <div><dt class="font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-200">Target</dt><dd>{{ deliverable.due || '—' }}</dd></div>
            <div><dt class="font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-200">{{ $t("Selesai") }}</dt><dd>{{ deliverable.completed || '—' }}</dd></div>
            <div><dt class="font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-200">{{ $t("Verifikasi") }}</dt><dd>{{ deliverable.verified || '—' }}</dd></div>
            <div><dt class="font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-200">{{ $t("Verifier") }}</dt><dd>{{ deliverable.verifier || deliverable.verified_by_label || '—' }}</dd></div>
          </dl>
          <p v-if="deliverable.description" class="mt-3 whitespace-pre-wrap">{{ deliverable.description }}</p>
          <div v-if="deliverable.acceptance_criteria" class="mt-3 rounded-lg bg-white p-3 dark:bg-slate-800">
            <h4 class="font-semibold">{{ $t('Kriteria penerimaan') }}</h4>
            <p class="mt-1 whitespace-pre-wrap">{{ deliverable.acceptance_criteria }}</p>
          </div>
        </article>
      </div>
    </section>

    <section v-if="project.attachments.length" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
      <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Lampiran Project") }}</h2>
      <ul class="mt-4 space-y-2 text-sm">
        <li v-for="file in project.attachments" :key="file.id" class="flex flex-col items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 sm:flex-row sm:items-center sm:justify-between dark:border-slate-600 dark:bg-slate-800">
          <span class="text-slate-700 dark:text-slate-200">{{ file.name }}</span>
          <div class="flex w-full flex-wrap items-center gap-3 text-xs sm:w-auto sm:justify-end">
            <span class="text-slate-400 dark:text-slate-500">{{ formatSize(file.size) }}</span>
            <a :href="file.view_url" target="_blank" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Preview") }}</a>
            <a :href="file.download_url" class="text-blue-600 hover:underline dark:text-blue-400">{{ $t("Download") }}</a>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { uiLocale } from '../../i18n'

import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import StatusBadge from '@/Components/StatusBadge.vue';
import TasksAssigneePill from '@/Components/TasksAssigneePill.vue';

const props = defineProps({
  project: { type: Object, required: true },
  meta: { type: Object, default: () => ({}) },
});

const project = computed(() => props.project);


const fallbackTeam = computed(() => project.value.pics || []);

const teamAgents = computed(() => {
  if (project.value.team?.agents) {
    return project.value.team.agents;
  }

  return fallbackTeam.value.filter(member => (member.role_type ?? 'pic') === 'agent');
});

const teamPics = computed(() => {
  if (project.value.team?.pics) {
    return project.value.team.pics;
  }

  return fallbackTeam.value.filter(member => (member.role_type ?? 'pic') !== 'agent');
});

const hasTeam = computed(() => teamAgents.value.length || teamPics.value.length);

function formatCurrency(value) {
  if (value === null || value === undefined) {
    return '—';
  }
  try {
    return new Intl.NumberFormat(uiLocale.value, { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
  } catch (error) {
    return value;
  }
}

function formatSize(bytes) {
  if (!bytes) return '—';
  const units = ['B', 'KB', 'MB', 'GB'];
  let size = bytes;
  let unitIndex = 0;
  while (size >= 1024 && unitIndex < units.length - 1) {
    size /= 1024;
    unitIndex += 1;
  }
  return `${size.toFixed(unitIndex === 0 ? 0 : 1)} ${units[unitIndex]}`;
}
</script>

<style scoped>
.material-icons {
  font-size: inherit;
}

.rich-description :global(p) {
  margin-bottom: 0.6rem;
  color: inherit;
  line-height: 1.5;
}

.rich-description :global(p:last-child) {
  margin-bottom: 0;
}

.rich-description :global(ul),
.rich-description :global(ol) {
  padding-left: 1.25rem;
  margin-bottom: 0.6rem;
}

.rich-description :global(li) {
  margin-bottom: 0.25rem;
}

.rich-description :global(a) {
  color: inherit;
  text-decoration: none;
}

.team-group {
  border-radius: 1rem;
  border: 1px solid rgba(16, 185, 129, 0.35);
  background-color: rgba(255, 255, 255, 0.85);
  padding: 1rem;
}

.dark .team-group {
  background-color: rgba(4, 47, 46, 0.35);
  border-color: rgba(16, 185, 129, 0.4);
}

.team-group__header {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  margin-bottom: 0.75rem;
}

.team-group__title {
  font-size: 0.9rem;
  font-weight: 600;
  color: #065f46;
}

.dark .team-group__title {
  color: #a7f3d0;
}

.team-group__hint {
  font-size: 0.8rem;
  color: rgba(5, 150, 105, 0.8);
}

.dark .team-group__hint {
  color: rgba(187, 247, 208, 0.8);
}

.team-member-grid {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.team-card {
  border-radius: 0.9rem;
  border: 1px solid rgba(16, 185, 129, 0.3);
  background-color: #fff;
  padding: 0.85rem 1rem;
  color: #065f46;
}

.dark .team-card {
  background-color: rgba(6, 95, 70, 0.25);
  border-color: rgba(16, 185, 129, 0.4);
  color: #ecfdf5;
}

.team-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.team-card__name {
  font-weight: 600;
}

.team-card__role {
  margin-top: 0.3rem;
  font-size: 0.8rem;
  color: rgba(6, 95, 70, 0.75);
}

.dark .team-card__role {
  color: rgba(236, 253, 245, 0.75);
}

.team-chip {
  border-radius: 999px;
  padding: 0.1rem 0.65rem;
  font-size: 0.7rem;
  font-weight: 600;
  background-color: rgba(59, 130, 246, 0.15);
  color: #1d4ed8;
}

.team-chip--emerald {
  background-color: rgba(16, 185, 129, 0.15);
  color: #047857;
}
</style>
