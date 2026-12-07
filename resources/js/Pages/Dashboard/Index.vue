<template>
  <div class="workspace-dashboard" :class="'workspace-dashboard--' + workspace">
    <header class="dashboard-header">
      <div class="hero-copy">
        <p class="dashboard-date">
          <span class="material-icons" aria-hidden="true">calendar_today</span>{{ dateLabel }}
        </p>
        <div class="dashboard-heading">
          <span class="workspace-icon material-icons" aria-hidden="true">{{ workspaceIcon }}</span>
          <h1>{{ label(workspace + '.title') }}</h1>
        </div>
        <p v-if="workspace !== 'ticket'" class="hero-description">{{ label(workspace + '.description') }}</p>
      </div>
      <div v-if="workspace === 'ticket'" class="ticket-completion">
        <div class="ticket-completion-heading">
          <p>{{ label('completionRate') }}</p>
          <strong>{{ completionLabel }}</strong>
        </div>
        <progress :value="summary.done" :max="summary.total || 1" :aria-label="label('completionRate')"></progress>
        <p class="ticket-completion-detail">{{ summary.total ? label('completionDetail', {
          done: formatNumber(summary.done),
          total: formatNumber(summary.total),
        }) : label('noRecords') }}</p>
      </div>
      <div v-else class="hero-completion">
        <div class="completion-ring" :style="{ '--completion': percent(summary.done, summary.total) + '%' }">
          <strong>{{ completionLabel }}</strong>
        </div>
        <div>
          <p class="completion-title">{{ label('completionRate') }}</p>
          <p v-if="summary.total" class="completion-detail">{{ label('completionDetail', {
            done: formatNumber(summary.done),
            total: formatNumber(summary.total),
          }) }}</p>
          <p v-else class="completion-detail">{{ label('noRecords') }}</p>
        </div>
      </div>
    </header>

    <dl class="dashboard-stats">
      <div
        v-for="(stat, index) in stats"
        :key="stat.key"
        class="dashboard-card stat"
        :class="'stat--' + stat.key"
        :style="{ '--entry-order': index }"
      >
        <dt><span class="material-icons" aria-hidden="true">{{ stat.icon }}</span>{{ label(stat.key) }}</dt>
        <dd>{{ formatNumber(summary[stat.key]) }}</dd>
      </div>
    </dl>

    <div class="dashboard-grid">
      <section v-if="activity" class="dashboard-card activity" aria-labelledby="activity-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">insights</span>
          <div class="panel-copy">
            <h2 id="activity-heading">{{ label(workspace + '.activity') }}</h2>
            <p>{{ label('activityPeriod') }}</p>
          </div>
          <div v-if="hasRecordedActivity" class="range-switch" role="group" :aria-label="label('chartRange')">
            <button
              v-for="range in activityRanges"
              :key="range"
              type="button"
              :aria-pressed="activityRange === range"
              @click="activityRange = range"
            >{{ label('months', { count: range }) }}</button>
          </div>
        </div>
        <div v-if="activityPeak" class="activity-chart">
          <div class="chart-legend">
            <span v-for="series in activitySeries" :key="series" :class="'series--' + series">{{ label(workspace + '.' + series) }}</span>
          </div>
          <div class="chart-plot">
            <div class="chart-axis" aria-hidden="true">
              <span v-for="tick in chartTicks" :key="tick">{{ formatNumber(tick) }}</span>
            </div>
            <div class="chart-scale" aria-hidden="true"></div>
            <ul class="chart-months" :style="{ '--month-count': chartMonths.length }">
              <li v-for="(month, index) in chartMonths" :key="month.key" :style="{ '--entry-order': index }">
                <button
                  type="button"
                  class="chart-month-button"
                  :class="{ 'is-previewed': previewMonth?.key === month.key }"
                  :aria-label="monthSummary(month)"
                  :aria-pressed="selectedMonth?.key === month.key"
                  @pointerenter="hoveredMonthKey = month.key"
                  @pointerleave="clearActivityHover"
                  @focus="focusedMonthKey = month.key"
                  @blur="focusedMonthKey = null"
                  @click="selectedMonthKey = month.key"
                >
                  <span
                    class="chart-bars"
                    :class="{ 'has-highlighted-bar': hoveredMonthKey === month.key && hoveredSeries }"
                    aria-hidden="true"
                  >
                    <span
                      v-for="series in activitySeries"
                      :key="series"
                      class="chart-bar"
                      :class="['series--' + series, { 'is-highlighted': hoveredMonthKey === month.key && hoveredSeries === series }]"
                      :style="{ '--bar-height': percent(month[series], chartTicks[0]) + '%' }"
                      @pointerenter="hoveredSeries = series"
                      @pointerleave="hoveredSeries = null"
                    >
                      <span v-if="hoveredMonthKey === month.key && hoveredSeries === series" class="chart-tooltip">
                        {{ label(workspace + '.' + series) }} <strong>{{ formatNumber(month[series]) }}</strong>
                      </span>
                    </span>
                  </span>
                  <span class="chart-month">{{ month.month }}</span>
                </button>
              </li>
            </ul>
          </div>
          <div v-if="previewMonth" :key="previewMonth.key" class="chart-detail">
            <strong class="chart-detail-month">{{ previewMonth.label }}</strong>
            <dl>
              <div v-for="series in activitySeries" :key="series" :class="'series--' + series">
                <dt>{{ label(workspace + '.' + series) }}</dt>
                <dd>{{ formatNumber(previewMonth[series]) }}</dd>
              </div>
            </dl>
          </div>
        </div>
        <div v-else class="empty-panel">
          <span class="material-icons" aria-hidden="true">bar_chart</span>
          <p>{{ label('noActivity') }}</p>
        </div>
      </section>

      <section v-if="ratings" class="dashboard-card ratings" aria-labelledby="ratings-heading">
        <div class="panel-heading">
          <span class="panel-icon rating-panel-icon material-icons" aria-hidden="true">star_outline</span>
          <h2 id="ratings-heading">{{ label('ticket.ratings.title') }}</h2>
        </div>
        <TicketRatingFeed :ratings="ratings" />
      </section>

      <section v-if="timeline" class="dashboard-card timeline" aria-labelledby="timeline-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">date_range</span>
          <div class="panel-copy">
            <h2 id="timeline-heading">{{ label(workspace + '.timeline') }}</h2>
            <p>{{ label(workspace + '.timelineDescription') }}</p>
          </div>
        </div>
        <dl class="timeline-grid">
          <div
            v-for="(bucket, index) in timelineBuckets"
            :key="bucket.key"
            class="timeline-cell"
            :class="'timeline-cell--' + bucket.key"
            :style="{ '--entry-order': index, '--scheduled-share': percent(timeline[bucket.key], summary.active) + '%' }"
          >
            <dt><span class="material-icons" aria-hidden="true">{{ bucket.icon }}</span>{{ label('schedule.' + bucket.key) }}</dt>
            <dd>
              {{ formatNumber(timeline[bucket.key]) }}
              <span class="timeline-track" aria-hidden="true"></span>
            </dd>
          </div>
        </dl>
      </section>

      <section class="dashboard-card statuses" aria-labelledby="status-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">donut_small</span>
          <div class="panel-copy">
            <h2 id="status-heading">{{ label('statuses') }}</h2>
            <p>{{ label('allStatuses') }}</p>
          </div>
        </div>
        <div v-if="summary.total" class="status-content">
          <div
            class="status-donut"
            :class="{ 'has-highlighted-slice': activeStatus }"
            :style="{ '--status-segments': statusSegments, '--highlighted-slice': highlightedSlice }"
            aria-hidden="true"
            @pointermove="previewStatusSlice"
            @pointerleave="hoveredStatusKey = null"
          >
            <div class="status-donut-center">
              <div :key="activeStatus?.key ?? 'total'" class="status-donut-value">
                <strong>{{ formatNumber(activeStatus?.count ?? summary.total) }}</strong>
                <span>{{ activeStatus?.label ?? label('total') }}</span>
              </div>
            </div>
          </div>
          <dl class="status-list">
            <div
              v-for="status in statuses"
              :key="status.key"
              :class="['status--' + status.key, { 'status-empty': !status.count, 'is-highlighted': activeStatus?.key === status.key }]"
              :tabindex="status.count ? 0 : undefined"
              @pointerenter="hoveredStatusKey = status.count ? status.key : null"
              @pointerleave="hoveredStatusKey = null"
              @focus="focusedStatusKey = status.key"
              @blur="focusedStatusKey = null"
            >
              <dt><span class="status-dot" aria-hidden="true"></span>{{ status.label }}</dt>
              <dd>{{ formatNumber(status.count) }}</dd>
            </div>
          </dl>
        </div>
        <div v-else class="empty-panel">
          <span class="material-icons" aria-hidden="true">inbox</span>
          <p>{{ label(workspace + '.empty') }}</p>
        </div>
      </section>

      <section v-if="resolutionSla" class="dashboard-card sla" aria-labelledby="sla-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">timer</span>
          <div class="panel-copy">
            <h2 id="sla-heading">{{ label('ticket.resolutionSla') }}</h2>
            <p>{{ label('ticket.resolutionSlaDescription') }}</p>
          </div>
        </div>
        <ul v-if="slaTotal" class="bar-list">
          <li v-for="key in slaBuckets" :key="key">
            <span>{{ label('ticket.sla.' + key) }}</span>
            <strong>{{ formatNumber(resolutionSla[key]) }}</strong>
            <span class="bar-track" aria-hidden="true">
              <span :class="'sla--' + key" :style="{ width: percent(resolutionSla[key], slaTotal) + '%' }"></span>
            </span>
          </li>
        </ul>
        <div v-else class="empty-panel">
          <span class="material-icons" aria-hidden="true">timer</span>
          <p>{{ label('ticket.noResolved') }}</p>
        </div>
      </section>

      <section class="dashboard-card deadlines" aria-labelledby="deadlines-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">event</span>
          <div class="panel-copy">
            <h2 id="deadlines-heading">{{ label(workspace + '.deadlines') }}</h2>
            <p>{{ label('deadlineWindow') }}</p>
          </div>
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
        <div v-else class="empty-panel">
          <span class="material-icons" aria-hidden="true">event_available</span>
          <p>{{ label('noDeadlines') }}</p>
        </div>
      </section>

      <section v-if="priorities" class="dashboard-card priorities" aria-labelledby="priority-heading">
        <div class="panel-heading">
          <span class="panel-icon material-icons" aria-hidden="true">flag</span>
          <div class="panel-copy">
            <h2 id="priority-heading">{{ label('ticket.priorities') }}</h2>
            <p>{{ label('ticket.priorityDescription') }}</p>
          </div>
        </div>
        <ul v-if="summary.active" class="bar-list">
          <li v-for="priority in visiblePriorities" :key="priority">
            <span>{{ label('ticket.' + priority) }}</span>
            <strong>{{ formatNumber(priorities[priority]) }}</strong>
            <span class="bar-track" aria-hidden="true">
              <span :class="'priority--' + priority" :style="{ width: percent(priorities[priority], summary.active) + '%' }"></span>
            </span>
          </li>
        </ul>
        <div v-else class="empty-panel">
          <span class="material-icons" aria-hidden="true">outlined_flag</span>
          <p>{{ label('ticket.noActive') }}</p>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import TicketRatingFeed from '../../Components/TicketRatingFeed.vue'
import { useI18n } from '../../i18n'

const props = defineProps({
  workspace: { type: String, required: true },
  dateLabel: { type: String, required: true },
  summary: { type: Object, required: true },
  statuses: { type: Array, required: true },
  deadlines: { type: Array, required: true },
  activity: { type: Array, default: null },
  priorities: { type: Object, default: null },
  resolutionSla: { type: Object, default: null },
  ratings: { type: Object, default: null },
  timeline: { type: Object, default: null },
})

const { t } = useI18n()
const label = (key, params) => t('dashboard.workspace.' + key, params)
const workspaceIcons = { ticket: 'confirmation_number', task: 'task_alt', project: 'folder' }
const workspaceIcon = computed(() => workspaceIcons[props.workspace])
const page = usePage()
const locale = computed(() => page.props.locale === 'id' ? 'id-ID' : 'en-US')
const numberFormat = computed(() => new Intl.NumberFormat(locale.value))
const rateFormat = computed(() => new Intl.NumberFormat(locale.value, { style: 'percent', maximumFractionDigits: 1 }))
const formatNumber = value => numberFormat.value.format(value)
const percent = (value, total) => total ? value * 100 / total : 0
const completionLabel = computed(() => props.summary.total
  ? rateFormat.value.format(props.summary.done / props.summary.total)
  : '—')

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
const activitySeries = computed(() => props.workspace === 'project' ? ['created'] : ['created', 'completed'])
const activityRanges = [3, 6]
const activityRange = ref(6)
const selectedMonthKey = ref(null)
const hoveredMonthKey = ref(null)
const focusedMonthKey = ref(null)
const hoveredSeries = ref(null)
const clearActivityHover = () => {
  hoveredMonthKey.value = null
  hoveredSeries.value = null
}
const hasRecordedActivity = computed(() => props.activity?.some(month => activitySeries.value.some(series => month[series])))
const chartMonths = computed(() => props.activity?.slice(-activityRange.value) ?? [])
const selectedMonth = computed(() => chartMonths.value.find(month => month.key === selectedMonthKey.value)
  ?? chartMonths.value.at(-1))
const previewMonth = computed(() => chartMonths.value.find(month => month.key === (hoveredMonthKey.value ?? focusedMonthKey.value))
  ?? selectedMonth.value)
const activityPeak = computed(() => Math.max(0, ...chartMonths.value.flatMap(month => activitySeries.value.map(series => month[series]))))
const chartTicks = computed(() => {
  const rawStep = Math.max(1, activityPeak.value / 4)
  const magnitude = 10 ** Math.floor(Math.log10(rawStep))
  const step = [1, 2, 5, 10].find(value => value * magnitude >= rawStep) * magnitude
  return [4, 3, 2, 1, 0].map(tick => tick * step)
})
const monthSummary = month => [
  month.label,
  ...activitySeries.value.map(series => label(props.workspace + '.' + series) + ' ' + formatNumber(month[series])),
].join(', ')
const hoveredStatusKey = ref(null)
const focusedStatusKey = ref(null)
const statusSlices = computed(() => {
  let offset = 0
  return props.statuses.filter(status => status.count > 0).map(status => {
    const start = percent(offset, props.summary.total)
    offset += status.count
    return { ...status, start, end: percent(offset, props.summary.total) }
  })
})
const sliceColorStop = ({ key, start, end }) => `var(--status-${key}) ${start}% ${end}%`
const statusSegments = computed(() => ['var(--track) 0%', ...statusSlices.value.map(sliceColorStop)].join(', '))
const activeStatus = computed(() => statusSlices.value.find(status => status.key === (hoveredStatusKey.value ?? focusedStatusKey.value)))
const highlightedSlice = computed(() => {
  const slice = activeStatus.value
  return slice ? `transparent 0% ${slice.start}%, ${sliceColorStop(slice)}, transparent ${slice.end}% 100%` : undefined
})
const previewStatusSlice = event => {
  if (event.pointerType === 'touch') return

  const bounds = event.currentTarget.getBoundingClientRect()
  const radius = bounds.width / 2
  const x = event.clientX - bounds.left - radius
  const y = event.clientY - bounds.top - radius
  const distance = Math.hypot(x, y) / radius
  if (distance < .72 || distance > 1) {
    hoveredStatusKey.value = null
    return
  }

  const position = ((Math.atan2(x, -y) / (2 * Math.PI) + 1) % 1) * 100
  hoveredStatusKey.value = statusSlices.value.find(slice => position >= slice.start && position < slice.end)?.key ?? null
}
const slaBuckets = ['met', 'breached', 'missing']
const slaTotal = computed(() => slaBuckets.reduce((total, key) => total + (props.resolutionSla?.[key] ?? 0), 0))
const visiblePriorities = computed(() => ['high', 'medium', 'low', 'other']
  .filter(key => key !== 'other' || props.priorities?.other))
</script>

<style scoped>
.workspace-dashboard {
  --accent: #4f46c8;
  --header: #ebedff;
  --hero-start: #131a38;
  --hero-end: #302653;
  --hero-glow: #594ca2;
  --hero-ring: #c0b6ff;
  --surface: #fff;
  --line: #e0e6ef;
  --text: #162139;
  --muted: #53637b;
  --track: #ebeff5;
  --completed: #187665;
  --warning: #a34822;
  --warning-bg: #fff1e8;
  --status-new: #5e82e6;
  --status-in_progress: #bd7a20;
  --status-confirmation: #a457bd;
  --status-revision: #7e6ad8;
  --status-done: #299681;
  --status-on_hold: #7b8ca9;
  --status-cancelled: #cf5c67;
  display: grid;
  gap: clamp(.85rem, 1.6vw, 1.25rem);
  max-width: 80rem;
  margin-inline: auto;
  color: var(--text);
  font-variant-numeric: tabular-nums;
}

.workspace-dashboard--task {
  --accent: #0b716e;
  --header: #e2f6f1;
  --hero-start: #102a34;
  --hero-end: #123c3c;
  --hero-glow: #247468;
  --hero-ring: #8ae5d2;
  --completed: #4f46c8;
}

.workspace-dashboard--project {
  --accent: #9b4d1a;
  --header: #fff1df;
  --hero-start: #2d2028;
  --hero-end: #512f25;
  --hero-glow: #945030;
  --hero-ring: #ffc28e;
}

.dark .workspace-dashboard {
  --surface: #182337;
  --line: #33425a;
  --text: #f3f6fd;
  --muted: #adbbd0;
  --track: #283750;
  --accent: #bab5ff;
  --header: #252651;
  --completed: #75d9c5;
  --warning: #ffb493;
  --warning-bg: #422c29;
}

.dark .workspace-dashboard--task {
  --accent: #81ddd1;
  --header: #173c3d;
  --completed: #bab5ff;
}

.dark .workspace-dashboard--project {
  --accent: #ffc38c;
  --header: #433020;
}

.dashboard-header {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  min-height: 12.25rem;
  gap: 1.4rem 2rem;
  padding: clamp(1.35rem, 3.2vw, 2.4rem);
  border: 1px solid #ffffff15;
  border-radius: 1.5rem;
  background:
    radial-gradient(ellipse at 91% -8%, var(--hero-glow), transparent 67%),
    linear-gradient(120deg, var(--hero-start), var(--hero-end));
  color: #fff;
  box-shadow: 0 16px 30px -22px var(--hero-start);
}

.dashboard-header::before {
  position: absolute;
  z-index: -1;
  right: -6rem;
  top: -20rem;
  width: min(75%, 43rem);
  aspect-ratio: 1;
  border: 1px solid #ffffff26;
  border-radius: 50%;
  box-shadow: 0 0 0 2.7rem #ffffff0b, 0 0 0 5.7rem #ffffff08;
  content: '';
  pointer-events: none;
}
.hero-copy { min-width: 0; }
.dashboard-heading { display: flex; align-items: center; gap: clamp(.8rem, 3vw, 1.25rem); }
.workspace-icon {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: clamp(2.7rem, 6vw, 3.5rem);
  aspect-ratio: 1;
  border-radius: 1rem;
  border: 1px solid #ffffff29;
  background: #ffffff14;
  color: var(--hero-ring);
}
.dashboard-heading h1 { color: #fff; font-size: clamp(1.8rem, 3.7vw, 2.85rem); font-weight: 750; letter-spacing: -.045em; line-height: 1.08; }
.hero-description { margin: .7rem 0 0; color: #e3e6f5; font-size: .92rem; }
.dashboard-date {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  margin: 0 0 .75rem;
  padding: .32rem .65rem;
  border: 1px solid #ffffff24;
  border-radius: 2rem;
  background: #ffffff0d;
  color: #eef0f9;
  font-size: .76rem;
}
.dashboard-date .material-icons { color: var(--hero-ring); font-size: .9rem; }
.hero-completion {
  display: flex;
  align-items: center;
  gap: .9rem;
  padding: .8rem 1rem;
  border: 1px solid #ffffff32;
  border-radius: 1rem;
  background: #ffffff12;
}
.completion-ring {
  position: relative;
  isolation: isolate;
  display: grid;
  place-items: center;
  width: 4.6rem;
  aspect-ratio: 1;
  flex-shrink: 0;
  border-radius: 50%;
}
.completion-ring::before, .completion-ring::after {
  position: absolute;
  border-radius: inherit;
  content: '';
  z-index: -1;
}
.completion-ring::before {
  inset: 0;
  background: conic-gradient(var(--hero-ring) var(--completion), #ffffff24 0);
}
.completion-ring::after {
  inset: .33rem;
  background: var(--hero-end);
}
.completion-ring strong { color: #fff; font-size: 1rem; font-weight: 750; letter-spacing: -.04em; }
.completion-title { margin: 0; color: #fff; font-size: .9rem; font-weight: 700; }
.completion-detail { margin: .2rem 0 0; color: #e4e8f5; font-size: .77rem; }
.workspace-dashboard :is(button, a):focus-visible,
.status-list > div:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }

.dashboard-stats, .dashboard-grid { display: grid; gap: inherit; }
.dashboard-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 0; }
.dashboard-card {
  min-width: 0;
  padding: clamp(1rem, 2.6vw, 1.4rem);
  border: 1px solid var(--line);
  border-radius: 1.2rem;
  background: var(--surface);
  box-shadow: 0 8px 24px -18px #101e3a50;
}

.stat { background: linear-gradient(145deg, color-mix(in srgb, var(--header) 23%, var(--surface)), var(--surface) 62%); }
.stat dt, .timeline-cell dt { display: flex; align-items: center; gap: .55rem; color: var(--muted); font-size: .88rem; font-weight: 650; }
.stat dt { flex-direction: row-reverse; justify-content: space-between; }
.stat dt .material-icons { border-radius: .65rem; padding: .42rem; background: var(--header); color: var(--accent); font-size: 1.05rem; }
.stat dd { margin: .45rem 0 0; font-size: clamp(1.7rem, 4vw, 2.25rem); font-weight: 750; letter-spacing: -.055em; line-height: 1; }
.stat--overdue dt .material-icons { background: var(--warning-bg); color: var(--warning); }
.stat--done dt .material-icons { background: color-mix(in srgb, var(--completed) 12%, var(--surface)); color: var(--completed); }

.dashboard-grid {
  grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr);
  grid-template-areas: 'activity statuses' 'sla priorities' 'deadlines deadlines';
}
.workspace-dashboard--task .dashboard-grid { grid-template-areas: 'activity statuses' 'timeline deadlines'; }
.workspace-dashboard--project .dashboard-grid { grid-template-areas: 'timeline statuses' 'activity deadlines'; }
.activity { grid-area: activity; }
.timeline { grid-area: timeline; }
.statuses { grid-area: statuses; }
.sla { grid-area: sla; }
.deadlines { grid-area: deadlines; }
.priorities { grid-area: priorities; }
.panel-heading { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem .75rem; margin-bottom: 1.2rem; }
.panel-copy { flex: 1 1 auto; }
.panel-heading h2 { margin: 0; color: var(--text); font-size: clamp(1.05rem, 1.6vw, 1.25rem); font-weight: 750; letter-spacing: -.025em; line-height: 1.25; }
.panel-heading p { margin: .2rem 0 0; color: var(--muted); font-size: .8rem; }
.panel-icon {
  display: grid;
  place-items: center;
  width: 2.35rem;
  aspect-ratio: 1;
  flex-shrink: 0;
  align-self: flex-start;
  border-radius: .7rem;
  background: var(--header);
  color: var(--accent);
  font-size: 1.2rem;
}
.empty-panel {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: .6rem;
  min-height: 8.6rem;
  padding: .9rem;
  border: 1px solid var(--line);
  border-radius: .9rem;
  background: color-mix(in srgb, var(--track) 45%, var(--surface));
  color: var(--muted);
  text-align: center;
  font-size: .85rem;
}
.empty-panel p { margin: 0; }
.empty-panel .material-icons { padding: .5rem; border-radius: .75rem; background: var(--header); color: var(--accent); font-size: 1.3rem; }
.activity .empty-panel { min-height: 14rem; }

.status-content { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: .8rem 1.1rem; }
.status-donut {
  position: relative;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: clamp(6.6rem, 8.65vw, 9.4rem);
  aspect-ratio: 1;
  border-radius: 50%;
}
.status-donut::before, .status-donut::after {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  content: '';
  pointer-events: none;
}
.status-donut::before { background: var(--track) conic-gradient(var(--status-segments)); }
.status-donut::after { opacity: 0; background: conic-gradient(var(--highlighted-slice, transparent 0%, transparent 100%)); }
.status-donut.has-highlighted-slice::before { opacity: .38; }
.status-donut.has-highlighted-slice::after { opacity: 1; }
.status-donut-center {
  position: absolute;
  inset: 14%;
  z-index: 1;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: var(--surface);
}
.status-donut-value {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-width: 0;
  max-width: 100%;
  padding-inline: .45rem;
  text-align: center;
}
.status-donut strong {
  color: var(--text);
  font-size: clamp(1rem, 1.65vw, 1.65rem);
  font-weight: 750;
  letter-spacing: -.03em;
  overflow-wrap: anywhere;
  text-align: center;
}
.status-donut span { color: var(--muted); font-size: .7rem; line-height: 1.15; overflow-wrap: anywhere; }
.status-list { display: grid; flex: 1 1 9.25rem; margin: 0; }
.status-list > div { display: flex; align-items: center; justify-content: space-between; gap: .65rem; padding: .48rem .15rem; }
.status-list > div.is-highlighted {
  border-radius: .5rem;
  background-color: color-mix(in srgb, var(--status-color) 9%, var(--surface));
}
.status-list > div + div { border-top: 1px solid color-mix(in srgb, var(--line) 68%, transparent); }
.status-list dt, .status-list dd { margin: 0; font-size: .83rem; }
.status-list dt { display: flex; align-items: center; gap: .6rem; color: var(--text); }
.status-list dd {
  min-width: 2rem;
  padding: .16rem .43rem;
  border-radius: .42rem;
  background: color-mix(in srgb, var(--status-color) 14%, var(--surface));
  text-align: center;
  font-weight: 750;
}
.status-empty dd { background: var(--track); color: var(--muted); }
.status-dot { flex-shrink: 0; width: .57rem; height: .57rem; border-radius: 50%; background: var(--status-color); }
.status--new { --status-color: var(--status-new); }
.status--in_progress { --status-color: var(--status-in_progress); }
.status--confirmation { --status-color: var(--status-confirmation); }
.status--revision { --status-color: var(--status-revision); }
.status--done { --status-color: var(--status-done); }
.status--on_hold { --status-color: var(--status-on_hold); }
.status--cancelled { --status-color: var(--status-cancelled); }

.range-switch {
  display: flex;
  flex-shrink: 0;
  gap: .2rem;
  padding: .2rem;
  border: 1px solid var(--line);
  border-radius: .7rem;
  background: var(--track);
}
.range-switch button {
  min-height: 2rem;
  padding: .28rem .64rem;
  border: 1px solid transparent;
  border-radius: .5rem;
  color: var(--muted);
  font-size: .76rem;
  font-weight: 650;
}
.range-switch button:is(:hover, [aria-pressed='true']) { color: var(--accent); }
.range-switch button[aria-pressed='true'] { border-color: var(--line); background: var(--surface); }
.chart-legend { display: flex; flex-wrap: wrap; gap: .45rem 1rem; margin: 0 0 1rem; }
.chart-legend span, .chart-detail dt { display: inline-flex; align-items: center; gap: .38rem; color: var(--muted); font-size: .77rem; }
.chart-legend span::before, .chart-detail dt::before { width: .55rem; height: .55rem; flex-shrink: 0; border-radius: .2rem; background: var(--series); content: ''; }
.series--created { --series: var(--accent); }
.series--completed { --series: var(--completed); }
.chart-plot {
  --plot-height: clamp(9rem, 13vw, 12rem);
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  grid-template-rows: auto;
}
.chart-axis {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  height: calc(var(--plot-height) + 1em);
  margin-top: -.5em;
  padding-right: .6rem;
  color: var(--muted);
  text-align: right;
  font-size: .67rem;
  line-height: 1;
}
.chart-scale {
  grid-area: 1 / 2;
  height: var(--plot-height);
  border-bottom: 1px solid var(--line);
  background-image: repeating-linear-gradient(to bottom, var(--line) 0 1px, transparent 1px 25%);
}
.chart-months {
  grid-area: 1 / 2;
  display: grid;
  grid-template-columns: repeat(var(--month-count), minmax(0, 1fr));
  gap: .14rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.chart-month-button {
  display: block;
  width: 100%;
  padding: 0;
  border-radius: .5rem;
  color: var(--muted);
}
.chart-bars {
  display: flex;
  justify-content: center;
  align-items: flex-end;
  gap: clamp(.12rem, .5vw, .45rem);
  height: var(--plot-height);
  border-radius: .45rem .45rem 0 0;
}
.chart-bar { position: relative; width: min(38%, 1.7rem); height: var(--bar-height); border-radius: .42rem .42rem 0 0; }
.chart-bar::before {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: linear-gradient(to top, var(--series), color-mix(in srgb, var(--series) 72%, var(--surface)));
  content: '';
  pointer-events: none;
}
.chart-bars.has-highlighted-bar .chart-bar:not(.is-highlighted) { opacity: .48; }
.chart-bar.is-highlighted { z-index: 2; }
.chart-bar.is-highlighted::before {
  background: var(--series);
  box-shadow: 0 0 .75rem color-mix(in srgb, var(--series) 42%, transparent);
}
.chart-tooltip {
  position: absolute;
  bottom: calc(100% + .45rem);
  inset-inline-start: 50%;
  translate: -50% 0;
  padding: .3rem .6rem;
  border: 1px solid var(--line);
  border-radius: .45rem;
  background: var(--surface);
  color: var(--text);
  box-shadow: 0 6px 14px -7px #101e3a70;
  font-size: .75rem;
  white-space: nowrap;
  pointer-events: none;
}
.chart-tooltip strong { margin-inline-start: .22rem; color: var(--series); font-weight: 750; }
.chart-months > li:first-child .chart-tooltip { inset-inline-start: 0; translate: 0; }
.chart-months > li:last-child .chart-tooltip { inset-inline-start: auto; inset-inline-end: 0; translate: 0; }
.chart-months > li:only-child .chart-tooltip {
  inset-inline-start: 50%;
  inset-inline-end: auto;
  translate: -50% 0;
}
.chart-month { display: block; padding: .42rem .1rem; font-size: .72rem; overflow-wrap: anywhere; }
.chart-month-button:is(:hover, :focus-visible, .is-previewed) { color: var(--accent); }
.chart-month-button:is(:hover, :focus-visible, .is-previewed) .chart-bars {
  background-color: color-mix(in srgb, var(--accent) 8%, transparent);
}
.chart-month-button[aria-pressed='true'] .chart-month { font-weight: 750; }
.chart-detail {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: .5rem .85rem;
  margin-top: .75rem;
  padding: .65rem .8rem;
  border: 1px solid var(--line);
  border-radius: .8rem;
  background: color-mix(in srgb, var(--track) 62%, var(--surface));
}
.chart-detail-month { color: var(--text); font-size: .84rem; }
.chart-detail dl { display: flex; flex-wrap: wrap; gap: .4rem .95rem; margin: 0; }
.chart-detail dl > div { display: flex; align-items: center; gap: .4rem; }
.chart-detail dd { margin: 0; color: var(--text); font-size: .84rem; font-weight: 750; }

.timeline-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem; margin: 0; }
.timeline-cell {
  --timeline-color: var(--accent);
  min-width: 0;
  padding: clamp(.72rem, 1.55vw, 1.15rem);
  border: 1px solid var(--line);
  border-radius: .95rem;
  background: color-mix(in srgb, var(--timeline-color) 5%, var(--surface));
}
.timeline-cell dt .material-icons { color: var(--timeline-color); font-size: 1.12rem; }
.timeline-cell dd { margin: .7rem 0 0; font-size: 1.7rem; font-weight: 750; line-height: 1.1; }
.timeline-cell--overdue { --timeline-color: var(--warning); background: var(--warning-bg); }
.timeline-cell--soon { --timeline-color: var(--completed); }
.timeline-cell--unscheduled { --timeline-color: var(--muted); }
.timeline-cell--overdue dt, .timeline-cell--overdue dd { color: var(--warning); }
.timeline-track {
  position: relative;
  display: block;
  height: .28rem;
  margin-top: .7rem;
  overflow: hidden;
  border-radius: 1rem;
  background: color-mix(in srgb, var(--timeline-color) 15%, transparent);
}
.timeline-track::before {
  display: block;
  width: var(--scheduled-share);
  height: 100%;
  border-radius: inherit;
  background: var(--timeline-color);
  content: '';
}
.timeline-cell:hover {
  border-color: color-mix(in srgb, var(--timeline-color) 38%, var(--line));
  box-shadow: 0 6px 16px -11px var(--timeline-color);
}

.deadline-list { margin: 0; padding: 0; list-style: none; }
.deadline-list li + li { margin-top: .4rem; }
.deadline-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: .5rem;
  padding: .75rem .8rem;
  border: 1px solid var(--line);
  border-radius: .65rem;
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
.deadline-flag { display: table; margin: 0 0 .18rem auto; padding: .08rem .35rem; border-radius: .35rem; background: var(--warning-bg); font-weight: 700; }
.deadline-arrow { font-size: 1.05rem; }

.bar-list { display: grid; gap: .3rem; margin: 0; padding: 0; list-style: none; }
.bar-list li {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: baseline;
  gap: .4rem .5rem;
  padding: .42rem .45rem;
  border-radius: .5rem;
  color: var(--muted);
  font-size: .86rem;
}
.bar-list li:hover { background-color: color-mix(in srgb, var(--accent) 7%, var(--surface)); color: var(--text); }
.bar-list strong { color: var(--text); font-weight: 700; }
.bar-track { grid-column: 1 / -1; height: .55rem; overflow: hidden; border-radius: 1rem; background: var(--track); }
.bar-track span { display: block; height: 100%; border-radius: inherit; background: var(--bar-color); }
.priority--high, .sla--breached { --bar-color: var(--status-cancelled); }
.priority--medium { --bar-color: var(--status-in_progress); }
.priority--low { --bar-color: var(--status-new); }
.priority--other, .sla--missing { --bar-color: var(--status-on_hold); }
.sla--met { --bar-color: var(--status-done); }

@media (prefers-reduced-motion: no-preference) {
  .workspace-dashboard { --motion-ease: cubic-bezier(.22, 1, .36, 1); }

  .hero-copy, .stat, .dashboard-grid > section, .timeline-cell {
    animation: dashboard-arrive 420ms var(--motion-ease) backwards;
  }
  .stat { animation-delay: calc(55ms + var(--entry-order) * 35ms); }
  .dashboard-grid > section { animation-delay: var(--panel-delay, 170ms); }
  .statuses { --panel-delay: 210ms; }
  .sla, .priorities, .deadlines, .workspace-dashboard--task .timeline, .workspace-dashboard--project .activity { --panel-delay: 250ms; }
  .timeline-cell { animation-delay: calc(225ms + var(--entry-order) * 35ms); }

  .chart-months li { --bar-delay: calc(var(--panel-delay, 170ms) + 85ms + var(--entry-order) * 24ms); }
  .chart-bar::before {
    transform-origin: center bottom;
    animation: dashboard-grow-up 540ms var(--motion-ease) var(--bar-delay) backwards;
  }
  .status-donut::before {
    animation: dashboard-donut-in 560ms var(--motion-ease) calc(var(--panel-delay) + 85ms) backwards;
    transition: opacity 180ms ease-out;
  }
  .status-donut::after { transform: scale(.96); transition: transform 230ms var(--motion-ease), opacity 180ms ease-out; }
  .status-donut.has-highlighted-slice::after { transform: scale(1.075); }
  .status-list > div { transition: background-color 180ms ease-out; }
  .status-dot { transition: transform 210ms var(--motion-ease); }
  .status-list > div.is-highlighted .status-dot { transform: scale(1.3); }
  .bar-track > span, .timeline-track::before {
    transform-origin: left center;
    animation: dashboard-grow-across 480ms var(--motion-ease) calc(var(--panel-delay, 170ms) + 110ms) backwards;
  }

  .chart-bars { transition: background-color 160ms ease-out; }
  .chart-bar { transition: height 260ms var(--motion-ease), opacity 180ms ease-out; }
  .chart-bar::before { transition: transform 220ms var(--motion-ease), box-shadow 180ms ease-out; }
  .chart-bar.is-highlighted::before { transform: scaleX(1.16); }
  .chart-tooltip, .chart-detail, .status-donut-value { animation: dashboard-hint-in 180ms var(--motion-ease); }
  .chart-month-button, .range-switch button { transition: color 160ms ease-out, background-color 160ms ease-out; }
  .bar-list li, .timeline-cell { transition: background-color 180ms ease-out, border-color 180ms ease-out, box-shadow 180ms ease-out; }
  .bar-track, .timeline-track { transition: transform 220ms var(--motion-ease); }
  .bar-list li:hover .bar-track, .timeline-cell:hover .timeline-track { transform: scaleY(1.4); }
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
@keyframes dashboard-hint-in {
  from { opacity: 0; transform: translateY(.2rem); }
  to { opacity: 1; transform: translateY(0); }
}
@keyframes dashboard-donut-in {
  from { opacity: 0; transform: scale(.9) rotate(-18deg); }
  to { opacity: 1; transform: scale(1) rotate(0); }
}

@media (max-width: 820px) {
  .dashboard-grid, .workspace-dashboard--task .dashboard-grid, .workspace-dashboard--project .dashboard-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .dashboard-grid { grid-template-areas: 'activity' 'statuses' 'sla' 'priorities' 'deadlines'; }
  .workspace-dashboard--task .dashboard-grid { grid-template-areas: 'activity' 'statuses' 'timeline' 'deadlines'; }
  .workspace-dashboard--project .dashboard-grid { grid-template-areas: 'timeline' 'statuses' 'activity' 'deadlines'; }
  .dashboard-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
}

@media (max-width: 540px) {
  .dashboard-header { gap: 1rem; }
  .hero-completion { width: 100%; padding: .65rem .8rem; }
  .completion-ring { width: 3.7rem; }
  .completion-ring strong { font-size: .88rem; }
  .activity .panel-copy { flex: 1; }
  .range-switch { margin-left: auto; }
  .deadline-row { padding-inline: .55rem; }
}

@media (max-width: 375px) {
  .dashboard-heading { align-items: flex-start; }
  .stat dt, .timeline-cell dt { font-size: .75rem; }
  .chart-month { font-size: .65rem; }
}

.workspace-dashboard--ticket {
  max-width: 85rem;
  container: ticket-dashboard / inline-size;
}
.workspace-dashboard--ticket .dashboard-header {
  min-height: auto;
  padding: clamp(1rem, 2.5vw, 1.6rem);
  border-color: var(--line);
  border-radius: 1.2rem;
  background: linear-gradient(110deg, var(--surface) 50%, color-mix(in srgb, var(--header) 55%, var(--surface)));
  color: var(--text);
  box-shadow: none;
}
.workspace-dashboard--ticket .dashboard-header::before { content: none; }
.workspace-dashboard--ticket .workspace-icon {
  width: 2.9rem;
  background: var(--header);
  border-color: var(--line);
  color: var(--accent);
}
.workspace-dashboard--ticket .dashboard-heading h1 {
  color: var(--text);
  font-size: clamp(1.65rem, 3vw, 2.45rem);
}
.workspace-dashboard--ticket .dashboard-date {
  width: fit-content;
  margin: 0 0 .65rem;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--muted);
}
.workspace-dashboard--ticket .dashboard-date .material-icons { color: var(--accent); }
.ticket-completion {
  flex: 0 1 20rem;
  min-width: 0;
  max-width: 100%;
  padding: .85rem 1rem;
  border: 1px solid var(--line);
  border-radius: .9rem;
  background: var(--surface);
}
.ticket-completion-heading { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .3rem .65rem; }
.ticket-completion-heading p { margin: 0; color: var(--muted); font-size: .81rem; font-weight: 700; }
.ticket-completion-heading strong { color: var(--completed); font-size: 1.35rem; line-height: 1; letter-spacing: -.04em; }
.ticket-completion progress {
  display: block;
  width: 100%;
  height: .42rem;
  margin: .7rem 0 .45rem;
  overflow: hidden;
  border: 0;
  border-radius: 1rem;
  background: var(--track);
  appearance: none;
}
.ticket-completion progress::-webkit-progress-bar { background: var(--track); }
.ticket-completion progress::-webkit-progress-value { border-radius: 1rem; background: var(--completed); }
.ticket-completion progress::-moz-progress-bar { border-radius: 1rem; background: var(--completed); }
.ticket-completion-detail { margin: 0; color: var(--muted); font-size: .76rem; }
.workspace-dashboard--ticket .dashboard-stats {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
  overflow: hidden;
  padding: 1px;
  border-radius: 1.2rem;
  background: var(--line);
}
.workspace-dashboard--ticket .stat { border: 0; border-radius: 0; background: var(--surface); box-shadow: none; }
.workspace-dashboard--ticket .stat dt { flex-direction: row; justify-content: flex-start; }
.workspace-dashboard--ticket .stat dd { margin-top: .6rem; }
.workspace-dashboard--ticket .dashboard-grid {
  grid-template-columns: minmax(0, 1fr);
  grid-template-areas: 'activity' 'ratings' 'statuses' 'deadlines' 'sla' 'priorities';
}
.ratings { grid-area: ratings; --panel-delay: 205ms; }
.rating-panel-icon {
  background: color-mix(in srgb, var(--warning-bg) 85%, var(--surface));
  color: var(--warning);
}
@container ticket-dashboard (min-width: 47rem) {
  .workspace-dashboard--ticket .dashboard-grid {
    grid-template-columns: minmax(0, 1.48fr) minmax(0, 1fr);
    grid-template-areas: 'activity ratings' 'statuses deadlines' 'sla priorities';
  }
  .workspace-dashboard--ticket .dashboard-stats {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}
@container ticket-dashboard (max-width: 37rem) {
  .workspace-dashboard--ticket .ticket-completion { flex: 1 1 100%; }
}
</style>
