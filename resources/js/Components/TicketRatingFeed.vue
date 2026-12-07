<template>
  <div v-if="ratings.recent.length" class="rating-feed">
    <div class="rating-overview">
      <p class="rating-average">
        <span class="sr-only">{{ label('average', { score: average }) }}</span>
        <span aria-hidden="true">{{ average }}<small> / 5</small></span>
      </p>
      <div>
        <span class="rating-stars" aria-hidden="true">
          <span>★★★★★</span>
          <span class="rating-stars-filled" :style="{ width: ratings.average / 5 * 100 + '%' }">★★★★★</span>
        </span>
        <p class="rating-count">{{ label('count', { count: reviewCount }) }}</p>
      </div>
    </div>

    <div class="rating-toolbar">
      <h3 id="recent-ticket-ratings">{{ label('recent') }}</h3>
      <button
        v-if="hasOverflow && !prefersReducedMotion"
        type="button"
        :aria-label="label(paused ? 'resume' : 'pause')"
        :title="label(paused ? 'resume' : 'pause')"
        aria-controls="ticket-rating-list"
        @click="paused = !paused"
      >
        <span class="material-icons" aria-hidden="true">{{ paused ? 'play_arrow' : 'pause' }}</span>
      </button>
    </div>
    <div
      id="ticket-rating-list"
      ref="viewport"
      class="rating-viewport"
      :tabindex="hasOverflow ? 0 : undefined"
      role="region"
      aria-labelledby="recent-ticket-ratings"
      @scroll.passive="rememberScroll"
    >
      <ul ref="list" class="rating-list">
        <li v-for="entry in ratings.recent" :key="entry.id">
          <Link :href="entry.url" class="rating-entry">
            <span class="rating-ticket">
              <strong>{{ entry.title }}</strong>
              <small><span v-if="entry.number">{{ entry.number }}</span><time v-if="entry.date" :datetime="entry.datetime">{{ entry.date }}</time></small>
            </span>
            <span class="rating-score" role="img" :aria-label="label('stars', { score: entry.rating })">
              <span class="material-icons" aria-hidden="true">star</span>
              {{ entry.rating }}<span aria-hidden="true">/5</span>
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
import { computed, onMounted, onUnmounted, ref, watch, watchEffect } from 'vue'
import { useI18n } from '../i18n'

const props = defineProps({
  ratings: { type: Object, required: true },
})

const { t, locale } = useI18n()
const label = (key, params) => t('dashboard.workspace.ticket.ratings.' + key, params)
const average = computed(() => new Intl.NumberFormat(locale.value, {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
}).format(props.ratings.average))
const reviewCount = computed(() => new Intl.NumberFormat(locale.value).format(props.ratings.count))

const viewport = ref(null)
const list = ref(null)
const hasOverflow = ref(false)
const paused = ref(false)
const prefersReducedMotion = ref(false)
let motionPreference
let lastScroll = 0

function syncMotionPreference() {
  prefersReducedMotion.value = motionPreference.matches
}

onMounted(() => {
  motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)')
  syncMotionPreference()
  motionPreference.addEventListener('change', syncMotionPreference)
})
onUnmounted(() => motionPreference?.removeEventListener('change', syncMotionPreference))

watch([viewport, list], ([element, entries], _, onCleanup) => {
  if (!element || !entries) {
    hasOverflow.value = false
    return
  }

  const measure = () => { hasOverflow.value = element.scrollHeight - element.clientHeight > 1 }
  const observer = new ResizeObserver(measure)
  observer.observe(element)
  observer.observe(entries)
  measure()
  onCleanup(() => observer.disconnect())
}, { flush: 'post' })

function rememberScroll() {
  lastScroll = performance.now()
}

function advance() {
  const element = viewport.value
  if (!element || document.hidden || element.matches(':hover, :focus-within') || performance.now() - lastScroll < 1800) return

  const end = element.scrollHeight - element.clientHeight
  const next = Array.from(list.value.children).find(row => row.offsetTop > element.scrollTop + 2)
  const target = element.scrollTop >= end - 2 ? 0 : Math.min(next?.offsetTop ?? end, end)
  element.scrollTo({ top: target, behavior: 'smooth' })
}

watchEffect(onCleanup => {
  if (!viewport.value || !list.value || !hasOverflow.value || paused.value || prefersReducedMotion.value) return

  const timer = window.setInterval(advance, 4000)
  onCleanup(() => window.clearInterval(timer))
})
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
  position: relative;
  max-height: 14rem;
  overflow-y: auto;
  overscroll-behavior: contain;
  border: 1px solid var(--line);
  border-radius: .85rem;
  scrollbar-width: thin;
}
.rating-viewport:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.rating-list { margin: 0; padding: 0; list-style: none; }
.rating-list li + li { border-top: 1px solid var(--line); }
.rating-entry {
  display: flex;
  min-height: 4.25rem;
  align-items: center;
  justify-content: space-between;
  gap: .65rem;
  padding: .65rem .75rem;
  color: var(--text);
}
.rating-entry:is(:hover, :focus-visible) { background: var(--header); }
.rating-entry:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
.rating-ticket { min-width: 0; }
.rating-ticket strong { display: block; overflow-wrap: anywhere; font-size: .84rem; font-weight: 700; }
.rating-ticket small { display: flex; flex-wrap: wrap; gap: .12rem .65rem; margin-top: .18rem; color: var(--muted); font-size: .72rem; }
.rating-score {
  display: inline-flex;
  flex-shrink: 0;
  align-items: center;
  gap: .16rem;
  padding: .24rem .4rem;
  border-radius: .45rem;
  background: var(--star-surface);
  color: var(--star);
  font-size: .78rem;
  font-weight: 700;
}
.rating-score .material-icons { font-size: .85rem; }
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
