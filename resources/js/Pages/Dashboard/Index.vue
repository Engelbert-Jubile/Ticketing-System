<template>
  <div class="workspace-dashboard" :class="'workspace-dashboard--' + workspace">
    <header class="dashboard-header">
      <div class="dashboard-heading">
        <span class="workspace-icon material-icons" aria-hidden="true">{{ workspaceIcon }}</span>
        <div>
          <h1>{{ label(workspace + '.title') }}</h1>
          <p>{{ label(workspace + '.description') }}</p>
        </div>
      </div>
      <span class="dashboard-date">{{ dateLabel }}</span>
    </header>

    <dl class="dashboard-stats">
      <div v-for="(stat, index) in stats" :key="stat.key" class="dashboard-card stat" :class="'stat--' + stat.key" :style="{ '--entry-order': index }">
        <dt><span class="material-icons" aria-hidden="true">{{ stat.icon }}</span>{{ label(stat.key) }}</dt>
        <dd>{{ formatNumber(summary[stat.key]) }}</dd>
      </div>
    </dl>

    <div class="dashboard-grid">
      <section v-if="activity" class="dashboard-card activity" aria-labelledby="activity-heading">
        <div class="panel-heading">
          <h2 id="activity-heading">{{ label(workspace + '.activity') }}</h2>
          <p>{{ label('sixMonths') }}</p>
        </div>
        <div v-if="hasActivity" class="activity-chart">
          <div class="chart-legend">
            <span v-for="series in activitySeries" :key="series" :class="series">{{ label(workspace + '.' + series) }}</span>
          </div>
          <ul class="chart-months">
            <li v-for="(month, index) in activity" :key="month.key" :style="{ '--entry-order': index }">
              <span class="sr-only">{{ month.label }}</span>
              <div class="chart-bars">
                <div
                  v-for="series in activitySeries"
                  :key="series"
                  class="chart-column"
                  :class="series"
                  :title="month.label + ' · ' + label(workspace + '.' + series) + ' ' + formatNumber(month[series])"
                >
                  <span class="sr-only">{{ label(workspace + '.' + series) }} {{ formatNumber(month[series]) }}</span>
                  <span class="chart-bar" :style="{ '--bar-height': percent(month[series], activityMax) + '%' }" aria-hidden="true">
                    <span v-if="month[series]" class="chart-value">{{ formatNumber(month[series]) }}</span>
                  </span>
                </div>
              </div>
              <span class="chart-month" aria-hidden="true">{{ month.month }}</span>
            </li>
          </ul>
        </div>
        <p v-else class="empty-panel">{{ label('noActivity') }}</p>
      </section>

      <section v-if="timeline" class="dashboard-card timeline" aria-labelledby="timeline-heading">
        <div class="panel-heading">
          <h2 id="timeline-heading">{{ label('project.timeline') }}</h2>
          <p>{{ label('project.timelineDescription') }}</p>
        </div>
        <dl class="timeline-grid">
          <div v-for="(bucket, index) in timelineBuckets" :key="bucket.key" class="timeline-cell" :class="'timeline-cell--' + bucket.key" :style="{ '--entry-order': index }">
            <dt><span class="material-icons" aria-hidden="true">{{ bucket.icon }}</span>{{ label('project.' + bucket.key) }}</dt>
            <dd>{{ formatNumber(timeline[bucket.key]) }}</dd>
          </div>
        </dl>
      </section>

      <section class="dashboard-card statuses" aria-labelledby="status-heading">
        <div class="panel-heading">
          <h2 id="status-heading">{{ label('statuses') }}</h2>
          <p>{{ label('allStatuses') }}</p>
        </div>
        <template v-if="summary.total">
          <div class="status-strip" aria-hidden="true">
            <span
              v-for="status in visibleStatuses"
              :key="status.key"
              :class="'status--' + status.key"
              :style="{ flexGrow: status.count }"
            ></span>
          </div>
          <dl class="status-list">
            <div v-for="status in statuses" :key="status.key">
              <dt><span class="status-dot" :class="'status--' + status.key" aria-hidden="true"></span>{{ status.label }}</dt>
              <dd>{{ formatNumber(status.count) }}</dd>
            </div>
          </dl>
        </template>
        <p v-else class="empty-panel">{{ label(workspace + '.empty') }}</p>
      </section>

      <section class="dashboard-card deadlines" aria-labelledby="deadlines-heading">
        <div class="panel-heading">
          <h2 id="deadlines-heading">{{ label(workspace + '.deadlines') }}</h2>
          <p>{{ label('deadlineWindow') }}</p>
        </div>
        <ul v-if="deadlines.length" class="deadline-list">
          <li v-for="item in deadlines" :key="item.id">
            <Link :href="item.url" class="deadline-row">
              <span class="deadline-item">
                <strong>{{ item.title }}</strong>
                <small>
                  <span v-if="item.number">{{ item.number }} <span aria-hidden="true">·</span> </span>
                  {{ item.statusLabel }}
                </small>
              </span>
              <span class="deadline-date" :class="{ 'deadline-date--overdue': item.overdue }">
                <span v-if="item.overdue" class="deadline-flag">{{ label('overdue') }}</span>
                {{ item.date }}
              </span>
              <span class="material-icons deadline-arrow" aria-hidden="true">chevron_right</span>
            </Link>
          </li>
        </ul>
        <p v-else class="empty-panel">{{ label('noDeadlines') }}</p>
      </section>

      <section v-if="priorities" class="dashboard-card priorities" aria-labelledby="priority-heading">
        <div class="panel-heading">
          <h2 id="priority-heading">{{ label('ticket.priorities') }}</h2>
          <p>{{ label('ticket.priorityDescription') }}</p>
        </div>
        <ul v-if="summary.active" class="priority-list">
          <li v-for="priority in visiblePriorities" :key="priority">
            <span>{{ label('ticket.' + priority) }}</span>
            <strong>{{ formatNumber(priorities[priority]) }}</strong>
            <span class="priority-track" aria-hidden="true">
              <span :class="'priority--' + priority" :style="{ width: percent(priorities[priority], summary.active) + '%' }"></span>
            </span>
          </li>
        </ul>
        <p v-else class="empty-panel">{{ label('ticket.noActive') }}</p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from '../../i18n'

const props = defineProps({
  workspace: { type: String, required: true },
  dateLabel: { type: String, required: true },
  summary: { type: Object, required: true },
  statuses: { type: Array, required: true },
  deadlines: { type: Array, required: true },
  activity: { type: Array, default: null },
  priorities: { type: Object, default: null },
  timeline: { type: Object, default: null },
})

const { t } = useI18n()
const label = key => t('dashboard.workspace.' + key)
const workspaceIcons = { ticket: 'confirmation_number', task: 'task_alt', project: 'folder' }
const workspaceIcon = computed(() => workspaceIcons[props.workspace])
const page = usePage()
const numberFormat = computed(() => new Intl.NumberFormat(page.props.locale === 'id' ? 'id-ID' : 'en-US'))
const formatNumber = value => numberFormat.value.format(value)
const percent = (value, total) => total ? value * 100 / total : 0

const stats = [
  { key: 'total', icon: 'layers' },
  { key: 'active', icon: 'pending_actions' },
  { key: 'done', icon: 'check_circle_outline' },
  { key: 'overdue', icon: 'schedule' },
]
const timelineBuckets = [
  { key: 'overdue', icon: 'schedule' },
  { key: 'soon', icon: 'event_available' },
  { key: 'later', icon: 'date_range' },
  { key: 'unscheduled', icon: 'event_busy' },
]
const activitySeries = ['created', 'completed']
const visibleStatuses = computed(() => props.statuses.filter(status => status.count))
const visiblePriorities = computed(() => ['high', 'medium', 'low', 'other']
  .filter(key => key !== 'other' || props.priorities?.other))
const activityMax = computed(() => Math.max(0, ...(props.activity ?? [])
  .flatMap(month => [month.created, month.completed])))
const hasActivity = computed(() => activityMax.value > 0)
</script>

<style scoped>
.workspace-dashboard {
  --accent: #4f46c8;
  --header: #ebedff;
  --header-ink: #242467;
  --surface: #fff;
  --line: #e0e6ef;
  --text: #162139;
  --muted: #53637b;
  --track: #ebeff5;
  --completed: #187665;
  --warning: #a34822;
  --warning-bg: #fff1e8;
  display: grid;
  gap: 1rem;
  max-width: 74rem;
  margin-inline: auto;
  color: var(--text);
  font-variant-numeric: tabular-nums;
}

.workspace-dashboard--task {
  --accent: #0b716e;
  --header: #e2f6f1;
  --header-ink: #124e4a;
  --completed: #4f46c8;
}

.workspace-dashboard--project {
  --accent: #9b4d1a;
  --header: #fff1df;
  --header-ink: #643514;
}

:global(.dark) .workspace-dashboard {
  --surface: #182337;
  --line: #33425a;
  --text: #f3f6fd;
  --muted: #adbbd0;
  --track: #283750;
  --accent: #bab5ff;
  --header: #252651;
  --header-ink: #eeedff;
  --completed: #75d9c5;
  --warning: #ffb493;
  --warning-bg: #422c29;
}

:global(.dark) .workspace-dashboard--task {
  --accent: #81ddd1;
  --header: #173c3d;
  --header-ink: #dcfaf6;
  --completed: #bab5ff;
}

:global(.dark) .workspace-dashboard--project {
  --accent: #ffc38c;
  --header: #433020;
  --header-ink: #ffeddc;
}

.dashboard-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1.25rem;
  padding: clamp(1.25rem, 3.5vw, 2.1rem);
  border: 1px solid color-mix(in srgb, var(--accent) 18%, var(--header));
  border-radius: 1.35rem;
  background: linear-gradient(118deg, var(--header), color-mix(in srgb, var(--header) 45%, var(--surface)));
  color: var(--header-ink);
}

.dashboard-heading { display: flex; align-items: center; gap: clamp(.8rem, 3vw, 1.25rem); }
.workspace-icon {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: clamp(2.7rem, 6vw, 3.5rem);
  aspect-ratio: 1;
  border-radius: 1rem;
  background: color-mix(in srgb, var(--accent) 12%, var(--surface));
  color: var(--accent);
}
.dashboard-heading h1 { color: inherit; font-size: clamp(1.6rem, 3.5vw, 2.35rem); font-weight: 750; letter-spacing: -.04em; line-height: 1.1; }
.dashboard-heading p { margin-top: .4rem; font-size: .9rem; }
.dashboard-date { font-size: .8rem; }
.deadline-row:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }

.dashboard-stats, .dashboard-grid { display: grid; gap: 1rem; }
.dashboard-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 0; }
.dashboard-card {
  min-width: 0;
  padding: clamp(1rem, 2.6vw, 1.4rem);
  border: 1px solid var(--line);
  border-radius: 1.1rem;
  background: var(--surface);
  box-shadow: 0 3px 8px -5px #101e3a30;
}

.stat dt, .timeline-cell dt { display: flex; align-items: center; gap: .55rem; color: var(--muted); font-size: .85rem; font-weight: 600; }
.stat dt .material-icons { border-radius: .55rem; padding: .28rem; background: var(--header); color: var(--accent); font-size: 1.05rem; }
.stat dd { margin-top: .6rem; font-size: clamp(1.55rem, 4vw, 2rem); font-weight: 750; letter-spacing: -.04em; line-height: 1; }
.stat--overdue dt .material-icons { background: var(--warning-bg); color: var(--warning); }
.stat--done dt .material-icons { background: color-mix(in srgb, var(--completed) 12%, var(--surface)); color: var(--completed); }

.dashboard-grid {
  grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr);
  grid-template-areas: 'activity statuses' 'deadlines priorities';
}
.workspace-dashboard--task .dashboard-grid { grid-template-areas: 'deadlines statuses' 'activity activity'; }
.workspace-dashboard--project .dashboard-grid { grid-template-areas: 'timeline statuses' 'deadlines deadlines'; }
.activity { grid-area: activity; }
.timeline { grid-area: timeline; }
.statuses { grid-area: statuses; }
.deadlines { grid-area: deadlines; }
.priorities { grid-area: priorities; }
.panel-heading { margin-bottom: 1rem; }
.panel-heading h2 { margin: 0; color: var(--text); font-size: 1.05rem; font-weight: 750; letter-spacing: -.015em; }
.panel-heading p { margin: .22rem 0 0; color: var(--muted); font-size: .8rem; }
.empty-panel { display: grid; min-height: 7rem; place-items: center; margin: 0; padding: .9rem; border: 1px dashed var(--line); border-radius: .75rem; color: var(--muted); text-align: center; font-size: .85rem; }

.status-strip { display: flex; gap: 2px; height: .58rem; overflow: hidden; border-radius: 1rem; background: var(--track); }
.status-strip span { flex-basis: 0; min-width: 2px; }
.status-list { display: grid; gap: .45rem; margin: .85rem 0 0; }
.status-list > div { display: flex; align-items: baseline; justify-content: space-between; gap: .65rem; }
.status-list dt, .status-list dd { margin: 0; font-size: .83rem; }
.status-list dt { display: flex; align-items: center; gap: .5rem; color: var(--muted); }
.status-list dd { font-weight: 700; }
.status-dot { flex-shrink: 0; width: .57rem; height: .57rem; border-radius: 100%; }
.status--new { background: #5e82e6; }
.status--in_progress { background: #bd7a20; }
.status--confirmation { background: #a457bd; }
.status--revision { background: #7e6ad8; }
.status--done { background: #299681; }
.status--on_hold { background: #7b8ca9; }
.status--cancelled { background: #cf5c67; }

.chart-legend { display: flex; flex-wrap: wrap; gap: .45rem 1rem; margin-bottom: .85rem; }
.chart-legend span { display: inline-flex; align-items: center; gap: .38rem; color: var(--muted); font-size: .77rem; }
.chart-legend span::before { width: .54rem; height: .54rem; border-radius: .16rem; background: var(--series); content: ''; }
.created { --series: var(--accent); }
.completed { --series: var(--completed); }
.chart-months { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .25rem; margin: 0; padding: 0; list-style: none; }
.chart-bars {
  display: flex;
  justify-content: center;
  align-items: flex-end;
  gap: clamp(.13rem, .45vw, .36rem);
  height: 10rem;
  padding-top: 1.3rem;
  border-bottom: 1px solid var(--line);
  background: repeating-linear-gradient(to top, transparent 0 calc(25% - 1px), var(--line) calc(25% - 1px) 25%);
}
.chart-column { display: flex; align-items: flex-end; width: min(40%, 1.5rem); height: 100%; }
.chart-bar { position: relative; width: 100%; height: var(--bar-height); border-radius: .3rem .3rem 0 0; }
.chart-bar::before { position: absolute; inset: 0; border-radius: inherit; background: var(--series); content: ''; }
.chart-value { position: absolute; bottom: calc(100% + .1rem); left: 50%; transform: translateX(-50%); color: var(--muted); font-size: .67rem; font-weight: 650; }
.chart-month { display: block; margin-top: .4rem; color: var(--muted); text-align: center; font-size: .72rem; }

.timeline-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; margin: 0; }
.timeline-cell { min-width: 0; padding: .8rem; border: 1px solid var(--line); border-radius: .75rem; background: color-mix(in srgb, var(--header) 28%, var(--surface)); }
.timeline-cell dt .material-icons { font-size: 1.05rem; }
.timeline-cell dd { margin: .35rem 0 0; font-size: 1.4rem; font-weight: 750; line-height: 1.1; }
.timeline-cell--overdue { background: var(--warning-bg); }
.timeline-cell--overdue dt, .timeline-cell--overdue dd { color: var(--warning); }

.deadline-list { margin: 0; padding: 0; list-style: none; }
.deadline-list li + li { border-top: 1px solid var(--line); }
.deadline-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: .5rem;
  padding: .65rem .2rem;
  border-radius: .35rem;
  color: var(--text);
  text-decoration: none;
}
.deadline-row:is(:hover, :focus-visible) {
  background-color: color-mix(in srgb, var(--accent) 7%, var(--surface));
  color: var(--accent);
}
.deadline-item strong, .deadline-item small { display: block; }
.deadline-item strong { overflow-wrap: anywhere; font-size: .87rem; font-weight: 700; }
.deadline-item small, .deadline-date, .deadline-arrow { color: var(--muted); font-size: .76rem; }
.deadline-date { text-align: end; }
.deadline-date--overdue { color: var(--warning); }
.deadline-flag { display: block; font-weight: 700; }
.deadline-arrow { font-size: 1.05rem; }

.priority-list { display: grid; gap: .85rem; margin: 0; padding: 0; list-style: none; }
.priority-list li { display: grid; grid-template-columns: 1fr auto; align-items: baseline; gap: .3rem .5rem; color: var(--muted); font-size: .83rem; }
.priority-list strong { color: var(--text); font-weight: 700; }
.priority-track { grid-column: 1 / -1; height: .32rem; overflow: hidden; border-radius: 1rem; background: var(--track); }
.priority-track span { display: block; height: 100%; border-radius: inherit; background: var(--priority); }
.priority--high { --priority: #cf5c67; }
.priority--medium { --priority: #bd7a20; }
.priority--low { --priority: #5e82e6; }
.priority--other { --priority: #7b8ca9; }

@media (hover: hover) {
  .chart-months li:hover .chart-bars { background-color: color-mix(in srgb, var(--accent) 7%, var(--surface)); }
  .chart-months li:hover .chart-month { color: var(--accent); }
}

@media (prefers-reduced-motion: no-preference) {
  .workspace-dashboard { --motion-ease: cubic-bezier(.22, 1, .36, 1); }

  .dashboard-header, .stat, .dashboard-grid > section, .timeline-cell {
    animation: dashboard-arrive 420ms var(--motion-ease) backwards;
  }
  .stat { animation-delay: calc(55ms + var(--entry-order) * 35ms); }
  .dashboard-grid > section { animation-delay: var(--panel-delay, 170ms); }
  .statuses { --panel-delay: 210ms; }
  .priorities, .deadlines, .workspace-dashboard--task .activity { --panel-delay: 250ms; }
  .workspace-dashboard--task .deadlines { --panel-delay: 170ms; }
  .timeline-cell { animation-delay: calc(225ms + var(--entry-order) * 35ms); }

  .chart-months li { --bar-delay: calc(var(--panel-delay, 170ms) + 85ms + var(--entry-order) * 24ms); }
  .chart-bar::before {
    transform-origin: center bottom;
    animation: dashboard-grow-up 540ms var(--motion-ease) var(--bar-delay) backwards;
  }
  .chart-value { animation: dashboard-fade 200ms ease-out calc(var(--bar-delay) + 270ms) backwards; }

  .status-strip {
    animation: dashboard-reveal 540ms var(--motion-ease) calc(var(--panel-delay) + 85ms) backwards;
  }
  .priority-track > span {
    transform-origin: left center;
    animation: dashboard-grow-across 480ms var(--motion-ease) calc(var(--panel-delay) + 85ms) backwards;
  }

  .chart-bars { transition: background-color 160ms ease-out; }
  .chart-month { transition: color 160ms ease-out; }
  .deadline-row { transition: background-color 180ms ease-out, color 180ms ease-out; }
  .deadline-arrow { transition: transform 180ms var(--motion-ease), color 180ms ease-out; }
  .deadline-row:is(:hover, :focus-visible) .deadline-arrow { color: var(--accent); transform: translateX(.15rem); }
}

@keyframes dashboard-arrive {
  from { opacity: 0; transform: translateY(.65rem); }
  to { opacity: 1; transform: translateY(0); }
}
@keyframes dashboard-grow-up { from { transform: scaleY(0); } to { transform: scaleY(1); } }
@keyframes dashboard-grow-across { from { transform: scaleX(0); } to { transform: scaleX(1); } }
@keyframes dashboard-fade { from { opacity: 0; } to { opacity: 1; } }
@keyframes dashboard-reveal {
  from { clip-path: inset(0 100% 0 0); }
  to { clip-path: inset(0); }
}

@media (max-width: 760px) {
  .dashboard-grid, .workspace-dashboard--task .dashboard-grid, .workspace-dashboard--project .dashboard-grid {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: none;
  }
  .dashboard-grid > section { grid-area: auto; }
  .workspace-dashboard--task .deadlines { grid-row: 1; }
  .workspace-dashboard--task .activity { grid-row: 3; }
  .dashboard-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
}

@media (max-width: 375px) {
  .dashboard-heading { align-items: flex-start; }
  .stat dt, .timeline-cell dt { font-size: .75rem; }
  .chart-value { font-size: .6rem; }
}
</style>
