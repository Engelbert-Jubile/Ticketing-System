<template>
  <Teleport to="body">
    <div class="flash-notices">
      <Transition name="flash-notice">
        <div
          v-if="notice"
          class="flash-notice"
          :class="'flash-notice--' + notice.type"
          :role="notice.type === 'error' ? 'alert' : 'status'"
          aria-atomic="true"
        >
          <span class="material-icons flash-notice__icon" aria-hidden="true">{{ notice.type === 'success' ? 'check_circle' : notice.type === 'error' ? 'error' : 'warning' }}</span>
          <p>{{ $t(notice.message) }}</p>
          <button type="button" :aria-label="$t('Tutup')" @click="dismiss">
            <span class="material-icons" aria-hidden="true">close</span>
          </button>
        </div>
      </Transition>
      <Transition name="flash-notice">
        <div
          v-if="deadlineNotice"
          class="flash-notice"
          :class="deadlineNotice.event === 'deadline_overdue' ? 'flash-notice--error' : 'flash-notice--warning'"
        >
          <span class="material-icons flash-notice__icon" aria-hidden="true">schedule</span>
          <div class="flash-notice__body">
            <div role="status" aria-atomic="true">
              <p class="font-semibold">{{ deadlineNotice.title }}</p>
              <p v-if="deadlineNotice.message">{{ deadlineNotice.message }}</p>
            </div>
            <button v-if="deadlineNotice.url" type="button" class="flash-notice__action" @click="openDeadline">
              {{ deadlineNotice.open_label || $t('Lihat detail') }}
            </button>
          </div>
          <button type="button" :aria-label="$t('Tutup')" @click="dismissDeadline">
            <span class="material-icons" aria-hidden="true">close</span>
          </button>
        </div>
      </Transition>
    </div>
  </Teleport>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
  flash: { type: Object, default: () => ({}) },
  notifications: { type: Array, default: () => [] },
  notificationUserId: [Number, String],
});
const emit = defineEmits(['open-deadline']);
const notice = ref(null);
const deadlineNotice = ref(null);
let seenDeadlines = new Set();
let timer;

function dismiss() {
  clearTimeout(timer);
  notice.value = null;
}

function showDeadline() {
  if (deadlineNotice.value || !props.notificationUserId || typeof window === 'undefined') return;

  const storageKey = 'notifications:seen-deadlines:' + props.notificationUserId;
  try {
    const saved = JSON.parse(window.localStorage.getItem(storageKey) ?? '[]');
    if (Array.isArray(saved)) saved.forEach(id => seenDeadlines.add(id));
  } catch {}

  const next = props.notifications.find(item => item.is_unread && !seenDeadlines.has(item.id)
    && ['deadline_due', 'deadline_overdue'].includes(item.event));
  if (!next) return;

  deadlineNotice.value = next;
  seenDeadlines.add(next.id);
  seenDeadlines = new Set([...seenDeadlines].slice(-100));
  try {
    window.localStorage.setItem(storageKey, JSON.stringify([...seenDeadlines]));
  } catch {}
}

function dismissDeadline() {
  deadlineNotice.value = null;
  showDeadline();
}

function openDeadline() {
  const item = deadlineNotice.value;
  dismissDeadline();
  emit('open-deadline', item);
}

watch([() => props.notificationUserId, () => props.notifications], ([userId, items], [previousUserId]) => {
  if (userId !== previousUserId) {
    seenDeadlines.clear();
    deadlineNotice.value = null;
  }
  if (deadlineNotice.value) {
    deadlineNotice.value = items.find(item => item.id === deadlineNotice.value.id && item.is_unread) ?? null;
  }
  showDeadline();
}, { immediate: true });

// Watch each response so consecutive saves with the same message also notify.
watch(() => props.flash, flash => {
  dismiss();
  const type = ['error', 'warning', 'success'].find(key => typeof flash?.[key] === 'string' && flash[key].trim());
  if (!type) return;
  notice.value = { type, message: flash[type] };
  if (type === 'success') timer = setTimeout(dismiss, 6000);
}, { immediate: true });

onBeforeUnmount(dismiss);
</script>

<style scoped>
.flash-notices {
  position: fixed;
  top: 6rem;
  right: 1rem;
  z-index: 200;
  display: grid;
  justify-items: end;
  gap: 0.625rem;
  pointer-events: none;
}
.flash-notice {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  width: max-content;
  max-width: min(28rem, calc(100vw - 2rem));
  padding: 1rem;
  border: 1px solid;
  border-radius: 0.875rem;
  box-shadow: 0 12px 32px #0f172a26;
  font-size: 0.875rem;
  line-height: 1.5;
  pointer-events: auto;
}
.flash-notice p { margin: 0; overflow-wrap: anywhere; }
.flash-notice__body { min-width: 0; }
.flash-notice--success { background: #ecfdf5; border-color: #6ee7b7; color: #065f46; }
.flash-notice--error { background: #fff1f2; border-color: #fda4af; color: #9f1239; }
.flash-notice--warning { background: #fffbeb; border-color: #fcd34d; color: #92400e; }
.flash-notice__icon { font-size: 1.25rem; margin-top: 0.125rem; }
.flash-notice button { display: flex; flex-shrink: 0; margin-left: 0.25rem; padding: 0.125rem; border-radius: 0.25rem; color: inherit; }
.flash-notice button.flash-notice__action { margin: 0.25rem 0 0; padding-inline: 0; font-weight: 600; text-decoration: underline; text-underline-offset: 0.2em; }
.flash-notice button .material-icons { font-size: 1.125rem; }
.flash-notice button:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
.flash-notice-enter-active, .flash-notice-leave-active { transition: opacity 0.2s, transform 0.2s; }
.flash-notice-enter-from, .flash-notice-leave-to { opacity: 0; transform: translateY(-0.5rem); }
@media (prefers-reduced-motion: reduce) { .flash-notice-enter-active, .flash-notice-leave-active { transition: none; } }
</style>
