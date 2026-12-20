<template>
  <section class="audit-panel">
    <header class="audit-heading">
      <div>
        <h2>{{ $t('Audit Log') }}</h2>
        <p>{{ $t('Inspect portal requests, security events, and record changes.') }}</p>
      </div>
      <div class="audit-links">
        <button type="button" class="audit-button" :aria-pressed="live" @click="live = !live">
          <span class="material-icons" aria-hidden="true">{{ live ? 'pause_circle' : 'play_circle' }}</span>{{ $t(live ? 'Pause live updates' : 'Resume live updates') }}
        </button>
        <button type="button" class="audit-button" :disabled="loading" @click="load(meta.current_page)">
          <span class="material-icons" aria-hidden="true">refresh</span>{{ $t('Refresh') }}
        </button>
      </div>
    </header>

    <div class="audit-metrics">
      <div v-for="metric in metricCards" :key="metric.key">
        <span class="material-icons" aria-hidden="true">{{ metric.icon }}</span>
        <div><p>{{ $t(metric.label) }}</p><strong>{{ (recent[metric.key] ?? 0).toLocaleString() }}</strong></div>
      </div>
    </div>
    <p v-if="lastUpdated" class="mt-2 text-xs text-slate-600 dark:text-slate-300">
      {{ $t(live && meta.current_page === 1 ? 'Live updates every 5 seconds' : 'Live updates paused') }} · {{ $t('Last updated') }} {{ lastUpdated }}
    </p>
    <p v-if="liveError" class="mt-2 text-sm text-amber-800 dark:text-amber-200" role="status">{{ liveError }}</p>

    <form class="audit-filters" @submit.prevent="applyFilters">
      <label class="wide">{{ $t('Search activity') }}<input v-model.trim="filters.q" type="search" :placeholder="$t('Record, reference, keyword or IP')" maxlength="190" /></label>
      <div class="filter-field">{{ $t('Module') }}<FancySelect v-model="filters.group" :options="groupChoices" :aria-label="$t('Module')" /></div>
      <div class="filter-field">{{ $t('Activity') }}<FancySelect v-model="filters.action" :options="actionChoices" :aria-label="$t('Activity')" /></div>
      <div class="filter-field">{{ $t('Actor type') }}<FancySelect v-model="filters.actor_scope" :options="actorChoices" :aria-label="$t('Actor type')" /></div>
      <label>{{ $t('Actor') }}<input v-model.trim="filters.actor" type="search" :placeholder="$t('Name, email or user ID')" maxlength="190" /></label>
      <label>{{ $t('From') }}<input v-model="filters.from" type="date" :max="filters.to || undefined" /></label>
      <label>{{ $t('To') }}<input v-model="filters.to" type="date" :min="filters.from || undefined" /></label>
      <label>{{ $t('HTTP status') }}<input v-model="filters.http_status" type="number" min="100" max="599" placeholder="403" /></label>
      <label class="wide">{{ $t('Request ID') }}<input v-model.trim="filters.request_id" maxlength="36" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" /></label>
      <div class="filter-actions">
        <button type="submit" class="audit-button primary">{{ $t('Apply filters') }}</button>
        <button type="button" class="audit-button" @click="clearFilters">{{ $t('Reset') }}</button>
      </div>
    </form>

    <div class="audit-toolbar">
      <p aria-live="polite">{{ meta.total.toLocaleString() }} {{ $t('activities') }}</p>
      <div class="audit-links">
        <a class="audit-button" :href="exportUrl('pdf')">{{ $t('PDF · all logs') }}</a>
        <a class="audit-button" :href="exportUrl('xlsx')">{{ $t('Excel · all logs') }}</a>
        <template v-if="hasFilters">
          <a class="audit-button" :href="exportUrl('pdf', null, true)">{{ $t('PDF · filtered') }}</a>
          <a class="audit-button" :href="exportUrl('xlsx', null, true)">{{ $t('Excel · filtered') }}</a>
        </template>
      </div>
    </div>
    <p v-if="error" class="audit-error" role="alert">{{ error }}</p>
    <p v-else-if="loading" role="status" class="audit-empty">{{ $t('Loading audit activity…') }}</p>
    <div v-else class="audit-table" tabindex="0" :aria-label="$t('Audit Log')">
      <table>
        <thead><tr><th>{{ $t('Time') }}</th><th>{{ $t('Module') }}</th><th>{{ $t('Activity') }}</th><th>{{ $t('Actor') }}</th><th>{{ $t('Result') }}</th><th>{{ $t('Details') }}</th></tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id" class="audit-row">
            <td><time :datetime="row.created_at">{{ row.display_time || '—' }}</time><small>#{{ row.id }}</small></td>
            <td><span class="module" :data-module="row.group">{{ $t(row.module || 'Portal') }}</span></td>
            <td>{{ $t(actions[row.action] || row.action) }}<small>{{ row.key }}</small></td>
            <td>{{ row.actor?.name || row.actor?.email || $t('System / Guest') }}<small>{{ row.actor?.unit || row.ip_address }}</small></td>
            <td><span class="result" :data-status="row.http_status >= 400 ? 'error' : 'ok'">{{ row.http_status ? 'HTTP ' + row.http_status : $t(row.source) }}</span></td>
            <td><button type="button" class="audit-button" @click="inspect(row.id)">{{ $t('View') }}</button></td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="audit-empty">
            {{ $t(hasFilters ? 'No records match these filters. Try another keyword or clear the filters.' : 'No activity recorded yet. Keep live updates on to see new events.') }}
            <button v-if="hasFilters" type="button" class="audit-button" @click="clearFilters">{{ $t('Clear filters') }}</button>
          </td></tr>
        </tbody>
      </table>
    </div>
    <footer class="audit-toolbar">
      <div class="page-size">{{ $t('Rows per page') }}
        <FancySelect v-model="pageSize" :options="pageSizeChoices" :aria-label="$t('Rows per page')" @update:model-value="load(1)" />
      </div>
      <div class="audit-links">
        <button type="button" class="audit-button" :disabled="loading || meta.current_page < 2" @click="load(meta.current_page - 1)">{{ $t('Previous') }}</button>
        <span>{{ meta.current_page }} / {{ meta.last_page }}</span>
        <button type="button" class="audit-button" :disabled="loading || meta.current_page >= meta.last_page" @click="load(meta.current_page + 1)">{{ $t('Next') }}</button>
      </div>
    </footer>

    <Teleport to="body">
      <dialog ref="dialog" class="audit-detail" aria-labelledby="audit-detail-title" @click.self="dialog.close()">
        <div class="detail-body">
          <header class="audit-heading">
            <div><h2 id="audit-detail-title">{{ $t('Activity details') }} #{{ detailId }}</h2><p v-if="entry">{{ $t(entry.module) }} · {{ $t(actions[entry.action] || entry.action) }}</p></div>
            <button type="button" class="audit-button" autofocus @click="dialog.close()" :aria-label="$t('Close')"><span class="material-icons" aria-hidden="true">close</span></button>
          </header>
          <p v-if="detailError" class="audit-error" role="alert">{{ detailError }}</p>
          <p v-else-if="!entry" role="status">{{ $t('Loading audit activity…') }}</p>
          <template v-else>
            <div class="audit-links">
              <a class="audit-button primary" :href="exportUrl('pdf', detailId)">{{ $t('Download PDF') }}</a>
              <a class="audit-button" :href="exportUrl('xlsx', detailId)">{{ $t('Download Excel') }}</a>
            </div>
            <dl class="detail-fields">
              <div v-for="(value, key) in detailFields" :key="key">
                <dt>{{ $t(key) }}</dt><dd>{{ value ?? '—' }}</dd>
              </div>
            </dl>
            <div v-if="changes.length" class="audit-table">
              <table>
                <thead><tr><th>{{ $t('Field') }}</th><th>{{ $t('Before') }}</th><th>{{ $t('After') }}</th></tr></thead>
                <tbody><tr v-for="change in changes" :key="change.key"><th scope="row">{{ change.key }}</th>
                  <td><pre>{{ pretty(change.before) }}</pre></td><td><pre>{{ pretty(change.after) }}</pre></td>
                </tr></tbody>
              </table>
            </div>
            <div v-else-if="entry.old_value != null || entry.new_value != null" class="diff">
              <div><h3>{{ $t('Before') }}</h3><pre>{{ pretty(entry.old_value) }}</pre></div>
              <div><h3>{{ $t('After') }}</h3><pre>{{ pretty(entry.new_value) }}</pre></div>
            </div>
            <p v-else class="text-sm text-slate-600 dark:text-slate-300">{{ $t('This activity did not change any stored fields.') }}</p>
            <details class="audit-context">
              <summary>{{ $t('Request and record context') }}</summary>
              <pre>{{ pretty(entry.context) }}</pre>
            </details>
            <template v-if="related.length">
              <h3>{{ $t('Related entries') }}</h3>
              <ul class="related"><li v-for="item in related" :key="item.id"><button type="button" class="audit-button" @click="inspect(item.id)">#{{ item.id }} · {{ $t(actions[item.action] || item.action) }} · {{ item.key }}</button></li></ul>
              <button v-if="entry.request_id" type="button" class="audit-button" @click="filterCurrentRequest">{{ $t('Show all entries for this request') }}</button>
            </template>
          </template>
        </div>
      </dialog>
    </Teleport>
  </section>
</template>

<script setup>
import FancySelect from '@/Components/FancySelect.vue'
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { translateUi } from '@/i18n'

const actions = {
  'page.view': 'Page viewed', 'request.action': 'Request submitted', 'request.rejected': 'Request rejected',
  'request.error': 'Request error', 'record.created': 'Record created', 'record.updated': 'Record updated',
  'record.deleted': 'Record deleted', 'record.restored': 'Record restored', 'login.succeeded': 'Signed in',
  'login.failed': 'Sign-in failed', 'login.locked': 'Sign-in locked', 'login.restricted': 'Sign-in blocked by IP policy', logout: 'Signed out', update: 'Settings changed',
  'impersonation.start': 'Impersonation started', 'impersonation.stop': 'Impersonation ended', 'roles.update': 'Permissions changed',
  'system.cache.clear': 'Caches cleared', 'system.index.rebuild': 'Application caches rebuilt',
}
const page = usePage()
const root = computed(() => '/' + (page.props.locale || 'en') + '/dashboard/settings/audit')
const emptyFilters = () => ({ q: '', group: '', action: '', actor_scope: '', actor: '', from: '', to: '', http_status: '', request_id: '' })
const filters = reactive(emptyFilters())
const applied = ref({})
const rows = ref([])
const groups = ref({})
const pageSize = ref(25)
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const recent = ref({})
const live = ref(true)
const liveError = ref('')
const lastUpdated = ref('')
const error = ref('')
const dialog = ref(null)
const detailId = ref(null)
const entry = ref(null)
const related = ref([])
const detailError = ref('')
let listRequest = 0
let detailRequest = 0
let poll
let pendingRequest
const metricCards = [
  { key: 'events', icon: 'timeline', label: 'Events in the last 24 hours' },
  { key: 'actors', icon: 'groups', label: 'Active users in the last 24 hours' },
  { key: 'failures', icon: 'warning_amber', label: 'Errors in the last 24 hours' },
]
const makeChoices = (all, entries) => [{ value: '', label: translateUi(all) },
  ...Object.entries(entries).map(([value, label]) => ({ value, label: translateUi(label) }))]
const groupChoices = computed(() => makeChoices('All modules', groups.value))
const actionChoices = computed(() => makeChoices('All activities', actions))
const actorChoices = computed(() => makeChoices('All actors', { member: 'Users and admins', superadmin: 'Superadmins', system: 'System / Guest' }))
const pageSizeChoices = [15, 25, 50, 100].map(value => ({ value, label: String(value) }))
const hasFilters = computed(() => Object.keys(applied.value).length > 0)
const detailFields = computed(() => !entry.value ? {} : ({
  Time: entry.value.display_time, 'Record / Route': entry.value.key,
  Actor: entry.value.actor ? [entry.value.actor.name, entry.value.actor.email, '#' + entry.value.actor.id].filter(Boolean).join(' · ') : translateUi('System / Guest'),
  'Unit / Plant': [entry.value.actor?.unit, entry.value.actor?.plant].filter(Boolean).join(' / ') || null,
  'IP address': entry.value.ip_address, 'User agent': entry.value.user_agent, Source: entry.value.source,
  'HTTP status': entry.value.http_status, 'Request ID': entry.value.request_id,
  Roles: entry.value.actor?.roles?.join(', ') || null,
  Method: entry.value.context?.method, Path: entry.value.context?.path,
  'Duration (ms)': entry.value.context?.duration_ms, Reference: entry.value.context?.reference ?? entry.value.context?.subject_id,
  'Impersonator ID': entry.value.context?.impersonator_id, 'Effective user': entry.value.context?.effective_user_email,
}))

const changes = computed(() => {
  const parse = value => {
    try {
      const data = typeof value === 'string' ? JSON.parse(value) : value
      return data && typeof data === 'object' && !Array.isArray(data) ? data : {}
    } catch { return {} }
  }
  const before = parse(entry.value?.old_value)
  const after = parse(entry.value?.new_value)
  return [...new Set([...Object.keys(before), ...Object.keys(after)])].map(key => ({ key, before: before[key], after: after[key] }))
})

async function load(number = 1, background = false) {
  if (background && pendingRequest) return
  pendingRequest?.abort()
  const controller = new AbortController()
  pendingRequest = controller
  const request = ++listRequest
  loading.value = !background
  if (!background) error.value = ''
  try {
    const { data } = await axios.get(root.value, {
      params: { ...applied.value, page: number, per_page: pageSize.value },
      headers: { Accept: 'application/json', ...(background ? { 'X-Background-Poll': '1' } : {}) }, signal: controller.signal,
    })
    if (request !== listRequest) return
    if (!Array.isArray(data.data) || !data.meta) throw new Error('Invalid audit response')
    rows.value = data.data
    meta.value = data.meta
    groups.value = data.groups
    recent.value = data.recent
    error.value = ''
    liveError.value = ''
    lastUpdated.value = new Date().toLocaleTimeString()
  } catch (failure) {
    if (request !== listRequest || controller.signal.aborted) return
    if ([401, 403, 419].includes(failure.response?.status)) live.value = false
    if (background) liveError.value = translateUi('Live update failed. Try Refresh to reconnect.')
    else error.value = failure.response?.data?.message || translateUi('Unable to load the audit log. Check your connection and try Refresh.')
  } finally {
    if (request === listRequest) {
      pendingRequest = null
      loading.value = false
    }
  }
}

function applyFilters() {
  applied.value = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''))
  load()
}

function clearFilters() {
  Object.assign(filters, emptyFilters())
  applyFilters()
}

function filterCurrentRequest() {
  Object.assign(filters, emptyFilters(), { request_id: entry.value.request_id })
  dialog.value.close()
  applyFilters()
}

async function inspect(id) {
  const request = ++detailRequest
  detailId.value = id
  entry.value = null
  related.value = []
  detailError.value = ''
  if (!dialog.value.open) dialog.value.showModal()
  try {
    const { data } = await axios.get(root.value + '/' + id, { headers: { Accept: 'application/json' } })
    if (request !== detailRequest) return
    entry.value = data.data
    related.value = data.related
  } catch (failure) {
    if (request === detailRequest) detailError.value = failure.response?.data?.message || translateUi('Unable to load activity details.')
  }
}

function exportUrl(format, id = null, filtered = false) {
  const query = filtered ? new URLSearchParams(applied.value).toString() : ''
  return root.value + '/export/' + format + (id ? '/' + id : '') + (query ? '?' + query : '')
}

function pretty(value) {
  if (value == null) return '—'
  if (typeof value !== 'string') return JSON.stringify(value, null, 2)
  try { return JSON.stringify(JSON.parse(value), null, 2) } catch { return value }
}

onMounted(() => {
  load()
  poll = window.setInterval(() => {
    if (live.value && !document.hidden && meta.value.current_page === 1) load(1, true)
  }, 5000)
})
onBeforeUnmount(() => {
  window.clearInterval(poll)
  pendingRequest?.abort()
})
</script>

<style scoped>
.audit-panel,.audit-detail { --surface:#fff; --border:#dce6ed; --muted:#52687b; --soft:#f2f6f8; color:#172a3b; background:var(--surface); }
:global(.dark) .audit-panel,:global(.dark) .audit-detail { --surface:#172638; --border:#364a5e; --muted:#b0c4d6; --soft:#22364a; color:#edf5fb; }
.audit-panel { border:1px solid var(--border); border-radius:1.25rem; padding:clamp(1rem,2vw,1.7rem); }
.audit-heading,.audit-toolbar,.audit-links,.filter-actions { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; }
.audit-heading,.audit-toolbar { justify-content:space-between; }
.audit-heading h2 { font-size:1.35rem; font-weight:750; }
.audit-heading p,.audit-toolbar p,small,dt { color:var(--muted); }
.audit-filters { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%, 155px),1fr)); gap:.65rem; padding:.9rem; background:var(--soft); border-radius:.9rem; margin:1rem 0; }
.wide { grid-column:span 2; }
label,.filter-field { display:grid; gap:.3rem; font-size:.78rem; font-weight:650; min-width:0; }
input,select { width:100%; min-width:0; padding:.45rem .55rem; border-radius:.55rem; color:inherit; border:1px solid var(--border); background:var(--surface); }
.filter-actions { grid-column:1/-1; }
.audit-button { display:inline-flex; align-items:center; gap:.3rem; padding:.42rem .65rem; border:1px solid var(--border); border-radius:.6rem; background:var(--surface); color:inherit; font-size:.78rem; font-weight:700; white-space:nowrap; }
.audit-button:hover { border-color:#389782; }
.audit-button:disabled { opacity:.5; cursor:default; }
.audit-button .material-icons { font-size:1rem; }
.audit-button[aria-pressed=true] { border-color:#389782; }
.audit-metrics { display:grid; grid-template-columns:repeat(auto-fit,minmax(12rem,1fr)); gap:.6rem; margin-top:1.1rem; }
.audit-metrics > div { display:flex; align-items:center; gap:.7rem; padding:.8rem; border-radius:.8rem; background:var(--soft); }
.audit-metrics span { color:#348974; }
.audit-metrics p { font-size:.75rem; color:var(--muted); }
.audit-metrics strong { font-size:1.35rem; }
.audit-context { background:var(--soft); padding:.75rem; border-radius:.7rem; }
.audit-context summary { cursor:pointer; font-weight:650; }
@media (prefers-reduced-motion: no-preference) {
  .audit-panel,.audit-detail[open],.audit-row { animation:audit-enter .24s ease-out both; }
  @keyframes audit-enter { from { opacity:0; transform:translateY(5px); } }
}
.audit-button.primary { background:#176651; border-color:#176651; color:white; }
.audit-table { overflow:auto; margin:.85rem 0; border:1px solid var(--border); border-radius:.8rem; }
table { width:100%; min-width:730px; font-size:.83rem; text-align:left; border-collapse:collapse; }
th,td { padding:.68rem .75rem; vertical-align:top; }
th { background:var(--soft); color:var(--muted); font-weight:750; }
td { border-top:1px solid var(--border); }
td small { display:block; margin-top:.2rem; max-width:24rem; overflow-wrap:anywhere; }
time { white-space:nowrap; }
.module,.result { display:inline-block; padding:.19rem .48rem; border-radius:.4rem; background:var(--soft); white-space:nowrap; font-weight:680; }
.module[data-module=tickets] { background:#dceafe; color:#234986; }
.module[data-module=tasks] { background:#d8f7ef; color:#176451; }
.module[data-module=projects] { background:#efe7ff; color:#5f3589; }
.module[data-module=units] { background:#fcebd1; color:#80530a; }
.result[data-status=error],.audit-error { background:#ffe7e7; color:#902525; }
.audit-error,.audit-empty { padding:.85rem; text-align:center; }
.page-size { display:flex; align-items:center; white-space:nowrap; }
.audit-detail { width:min(920px,94vw); max-height:90vh; margin:auto; padding:0; border:1px solid var(--border); border-radius:1rem; }
.audit-detail::backdrop { background:#101d31ae; }
.detail-body { padding:clamp(1rem,3vw,1.6rem); display:grid; gap:.9rem; }
.detail-fields,.diff { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.6rem; }
.detail-fields div,.diff div { border:1px solid var(--border); border-radius:.65rem; padding:.65rem; overflow-wrap:anywhere; }
dt { font-size:.72rem; font-weight:750; }
dd { margin:.2rem 0 0; font-size:.85rem; }
h3 { font-weight:750; }
pre { margin:.35rem 0 0; padding:.6rem; background:var(--soft); border-radius:.4rem; white-space:pre-wrap; overflow-wrap:anywhere; max-height:26rem; overflow:auto; font-size:.78rem; }
.related { display:flex; gap:.4rem; flex-wrap:wrap; margin:0; padding:0; list-style:none; }
@media (max-width:620px) { .wide { grid-column:span 1; } .detail-fields,.diff { grid-template-columns:1fr; } }
</style>
