<template>
  <div v-if="ratings.recent.length" class="rating-feed">
    <div class="rating-overview">
      <p class="rating-average">
        <span class="sr-only">{{ label('average', { score: average }) }}</span>
        <span aria-hidden="true" class="tabular-nums">{{ averageFormat.format(animatedAverage) }}<small> / 5</small></span>
      </p>
      <div>
        <span class="rating-stars" aria-hidden="true">
          <span>★★★★★</span>
          <span class="rating-stars-filled" :style="{ width: animatedAverage / 5 * 100 + '%' }">★★★★★</span>
        </span>
        <p class="rating-count"><AnimatedNumber :value="ratings.count" :progress="countProgress" :format="formatReviewCount" /></p>
      </div>
    </div>

    <div class="rating-toolbar">
      <h3 :id="headingId">{{ label('recent') }}</h3>
      <button
        v-if="looping"
        type="button"
        :aria-label="label(paused ? 'resume' : 'pause')"
        :title="label(paused ? 'resume' : 'pause')"
        :aria-controls="listId"
        @click="paused = !paused"
      >
        <span class="material-icons" aria-hidden="true">{{ paused ? 'play_arrow' : 'pause' }}</span>
      </button>
    </div>
    <div
      :id="listId"
      class="rating-viewport"
      :class="{ 'is-looping': looping, 'is-paused': paused || touching }"
      :style="{ '--visible-rows': visibleRows }"
      :tabindex="!looping && ratings.recent.length > visibleRows ? 0 : undefined"
      role="region"
      :aria-labelledby="headingId"
      @focusin="revealFocusedRating"
      @wheel="browseWithWheel"
      @touchstart.passive="rememberTouch"
      @touchmove="browseWithTouch"
      @touchend.passive="endTouch"
      @touchcancel.passive="endTouch"
    >
      <ul
        ref="list"
        class="rating-list"
        :style="{ '--rating-count': ratings.recent.length, '--cycle-duration': cycleDuration + 'ms' }"
      >
        <li
          v-for="(entry, index) in ratings.recent"
          :key="entry.id"
          :style="{ '--start-delay': (index + 1 - ratings.recent.length) * timePerRating + 'ms' }"
        >
          <Link :href="entry.url" class="rating-entry">
            <span class="rating-avatar" aria-hidden="true">
              <template v-if="entry.reviewer">{{ initials(entry.reviewer) }}</template>
              <span v-else class="material-icons">person_outline</span>
            </span>
            <span class="rating-ticket">
              <strong :title="entry.reviewer">{{ entry.reviewer ?? label(entry.anonymous ? 'anonymous' : 'unknownReviewer') }}</strong>
              <span class="rating-ticket-title" :title="entry.title">{{ entry.title }}</span>
              <small>
                <span>{{ entry.number }}</span>
                <time v-if="entry.date" :datetime="entry.datetime">{{ entry.date }}</time>
              </small>
            </span>
            <span class="rating-score" role="img" :aria-label="label('stars', { score: entry.rating })">
              <span class="rating-entry-stars" aria-hidden="true">
                <span v-for="star in 5" :key="star" :class="{ 'is-filled': star <= entry.rating }">★</span>
              </span>
              <span aria-hidden="true">{{ entry.rating }}/5</span>
            </span>
          </Link>
        </li>
      </ul>
    </div>
  </div>
  <div v-else class="rating-empty">
    <span class="material-icons" aria-hidden="true">star_outline</span>
    <p>{{ label('empty') }}</p>
  </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { computed, onMounted, onUnmounted, ref, useId } from 'vue'
import AnimatedNumber from './AnimatedNumber.vue'
import { useI18n } from '../i18n'
import { prefersReducedMotion } from '../utils/appearance'

const props = defineProps({
  ratings: { type: Object, required: true },
  countProgress: { type: Number, default: 1 },
})

const { t, locale } = useI18n()
const label = (key, params) => t('dashboard.workspace.ticket.ratings.' + key, params)
const averageFormat = computed(() => new Intl.NumberFormat(locale.value, {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
}))
const average = computed(() => averageFormat.value.format(props.ratings.average))
const reducedMotion = ref(prefersReducedMotion())
const animatedAverage = computed(() => props.ratings.average * props.countProgress)
const countFormat = computed(() => new Intl.NumberFormat(locale.value))
const formatReviewCount = value => label('count', { count: countFormat.value.format(Math.round(value)) })

const listId = useId()
const headingId = listId + '-heading'
const list = ref(null)
const paused = ref(false)
const touching = ref(false)
const looping = computed(() => props.ratings.recent.length > 1 && !reducedMotion.value)
const visibleRows = computed(() => Math.max(1, Math.min(2, props.ratings.recent.length - 1)))
const timePerRating = computed(() => Math.max(4500, 12000 / Math.max(1, props.ratings.recent.length)))
const cycleDuration = computed(() => props.ratings.recent.length * timePerRating.value)
let motionPreference
let touchY = null

function initials(name) {
  return name.trim().split(/\s+/u).slice(0, 2)
    .map(word => Array.from(word)[0]).join('').toLocaleUpperCase(locale.value)
}

function syncMotionPreference() {
  reducedMotion.value = prefersReducedMotion()
}

onMounted(() => {
  motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)')
  syncMotionPreference()
  window.addEventListener('tickora:motion-updated', syncMotionPreference)
  motionPreference.addEventListener('change', syncMotionPreference)
})
onUnmounted(() => {
  window.removeEventListener('tickora:motion-updated', syncMotionPreference)
  motionPreference?.removeEventListener('change', syncMotionPreference)
})

function seekByPixels(pixels) {
  const rows = list.value.children
  const rowHeight = rows[0].getBoundingClientRect().height
  const delta = pixels / rowHeight * timePerRating.value
  const duration = cycleDuration.value
  for (const row of rows) {
    const [animation] = row.getAnimations()
    if (animation?.currentTime != null) {
      animation.currentTime = ((animation.currentTime + delta) % duration + duration) % duration
    }
  }
}

function revealFocusedRating(event) {
  const row = event.target.closest('li')
  if (!looping.value || !row || !event.target.matches(':focus-visible')) return

  const viewport = event.currentTarget
  const top = viewport.getBoundingClientRect().top + viewport.clientTop
  const bounds = row.getBoundingClientRect()
  if (bounds.top < top || bounds.bottom > top + viewport.clientHeight) {
    seekByPixels(bounds.top - top)
  }
}

function browseWithWheel(event) {
  if (!looping.value || event.ctrlKey || !event.deltaY || Math.abs(event.deltaX) > Math.abs(event.deltaY)) return

  event.preventDefault()
  const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? event.currentTarget.clientHeight : 1
  seekByPixels(event.deltaY * unit)
}

function rememberTouch(event) {
  if (!looping.value || event.touches.length !== 1) {
    endTouch()
    return
  }

  touchY = event.touches[0].clientY
  touching.value = true
}

function browseWithTouch(event) {
  if (!looping.value || touchY === null || event.touches.length !== 1) return

  const nextY = event.touches[0].clientY
  if (nextY === touchY) return

  if (event.cancelable) event.preventDefault()
  seekByPixels(touchY - nextY)
  touchY = nextY
}

function endTouch() {
  touchY = null
  touching.value = false
}
</script>

<style scoped>
.rating-feed {
  --star: #a05d12;
  --star-surface: #fff5df;
  display: grid;
  gap: .85rem;
}
.dark .rating-feed {
  --star: #f6c973;
  --star-surface: #3d3023;
}
.rating-overview {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  column-gap: 1rem;
  row-gap: .35rem;
  padding: .75rem 1rem;
  border: 1px solid color-mix(in srgb, var(--star) 24%, var(--line));
  border-radius: .85rem;
  background: linear-gradient(105deg, var(--star-surface), var(--surface));
}
.rating-average {
  margin: 0;
  font-size: clamp(1.9rem, 3.5vw, 2.55rem);
  font-weight: 760;
  letter-spacing: -.06em;
  line-height: 1.05;
}
.rating-average small { color: var(--muted); font-size: .85rem; font-weight: 600; letter-spacing: 0; }
.rating-stars { position: relative; display: block; width: max-content; color: var(--line); font-size: 1rem; letter-spacing: .13em; }
.rating-stars-filled { position: absolute; inset: 0 auto 0 0; overflow: hidden; color: var(--star); white-space: nowrap; }
.rating-count { margin: 0; color: var(--muted); font-size: .78rem; }
.rating-toolbar { display: flex; min-height: 1.85rem; align-items: center; justify-content: space-between; }
.rating-toolbar h3 { margin: 0; color: var(--muted); font-size: .8rem; font-weight: 700; }
.rating-toolbar button {
  display: grid;
  width: 1.95rem;
  aspect-ratio: 1;
  place-items: center;
  border: 1px solid var(--line);
  border-radius: .55rem;
  color: var(--muted);
}
.rating-toolbar button:hover { color: var(--accent); background: var(--header); }
.rating-toolbar .material-icons { font-size: 1.02rem; }
.rating-viewport {
  --row-height: 5rem;
  --viewport-height: calc(var(--visible-rows) * var(--row-height));
  box-sizing: content-box;
  max-height: var(--viewport-height);
  overflow-y: auto;
  overscroll-behavior: contain;
  border: 1px solid var(--line);
  border-radius: .85rem;
  scrollbar-width: thin;
}
.rating-viewport:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.rating-list { margin: 0; padding: 0; list-style: none; }
.rating-list li { height: var(--row-height); }
.rating-entry {
  display: flex;
  height: 100%;
  align-items: center;
  gap: clamp(.4rem, 1.5vw, .7rem);
  padding: .5rem clamp(.45rem, 1.5vw, .8rem);
  border-bottom: 1px solid var(--line);
  text-decoration: none;
  color: var(--text);
}
.rating-entry:is(:hover, :focus-visible) { background: var(--header); }
.rating-entry:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
.rating-avatar {
  display: grid;
  flex-shrink: 0;
  width: clamp(1.65rem, 5vw, 2.25rem);
  aspect-ratio: 1;
  place-items: center;
  border-radius: 50%;
  background: var(--header);
  color: var(--accent);
  font-size: .76rem;
  font-weight: 750;
}
.rating-avatar .material-icons { font-size: 1rem; }
.rating-ticket { flex: 1; min-width: 0; line-height: 1.3; }
.rating-ticket strong, .rating-ticket-title {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.rating-ticket strong { font-size: .84rem; font-weight: 700; }
.rating-ticket-title { font-size: .74rem; }
.rating-ticket small { display: flex; flex-wrap: wrap; gap: .08rem .45rem; margin-top: .12rem; color: var(--muted); font-size: .69rem; }
.rating-ticket small span, .rating-ticket time { white-space: nowrap; }
.rating-score {
  display: grid;
  flex-shrink: 0;
  justify-items: end;
  line-height: 1.35;
  color: var(--muted);
  font-size: .72rem;
  font-weight: 700;
}
.rating-entry-stars { display: flex; gap: .06rem; white-space: nowrap; color: var(--line); font-size: clamp(.66rem, 1vw, .9rem); }
.rating-entry-stars .is-filled { color: var(--star); }

@media (prefers-reduced-motion: no-preference) {
  .rating-viewport.is-looping {
    height: var(--viewport-height);
    overflow: clip;
    mask-image: linear-gradient(to bottom, transparent, #000 .5rem, #000 calc(100% - .5rem), transparent);
    touch-action: pan-x pinch-zoom;
  }
  .is-looping .rating-list { position: relative; height: 100%; }
  /* Setiap item kembali ke bawah setelah sepenuhnya keluar dari area yang terlihat. */
  .is-looping .rating-list li {
    position: absolute;
    inset: 0 0 auto;
    animation: rating-cycle var(--cycle-duration) linear var(--start-delay) infinite;
  }
  .is-looping:is(.is-paused, :focus-within) .rating-list li { animation-play-state: paused; }
  @media (any-hover: hover) {
    .is-looping:hover .rating-list li { animation-play-state: paused; }
  }
}
@keyframes rating-cycle {
  from { transform: translateY(calc((var(--rating-count) - 1) * 100%)); }
  to { transform: translateY(-100%); }
}

.rating-empty {
  display: grid;
  min-height: 15rem;
  place-content: center;
  justify-items: center;
  gap: .55rem;
  padding: 1rem;
  border: 1px dashed var(--line);
  border-radius: .85rem;
  color: var(--muted);
  text-align: center;
  font-size: .85rem;
}
.rating-empty .material-icons { color: var(--accent); }
</style>
