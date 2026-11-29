<template>
  <nav
    ref="topbarRef"
    class="topbar"
    :class="{ 'topbar--custom': Boolean(headerColor) }"
    :style="topbarStyle"
    role="banner"
  >
    <div
      class="topbar__inner mx-auto flex h-auto min-h-16 w-full flex-wrap items-center gap-3 px-4 md:grid md:grid-cols-[auto,minmax(0,1fr),auto] md:items-center md:gap-4 md:px-6 lg:gap-5 lg:px-8"
      :class="{ 'topbar__inner--portal': portalMode }">
      <div class="topbar__left order-1 flex items-center gap-3 min-w-0">
        <button
          v-if="!portalMode && !isDesktop"
          type="button"
          class="topbar__mobile-menu-btn topbar-icon-btn sb-ripple"
          :aria-label="sidebarOpen ? t('topbar.menuClose') : t('topbar.menuOpen')"
          :aria-pressed="String(sidebarOpen)"
          @click="emitToggleSidebar"
        >
          <span class="material-icons text-[22px]">menu</span>
        </button>

        <Link :href="brandUrl" class="topbar__brand" :title="brandLabel" :aria-label="brandLabel">
          <BrandLogo style="width: clamp(116px, 18vw, 180px);" />
        </Link>
      </div>

      <div class="topbar__right order-2 flex min-w-0 flex-1 flex-wrap items-center justify-end gap-2 md:order-3 md:flex-nowrap md:gap-3">
        <div class="topbar__welcome">
          <span class="welcome">{{ t('topbar.welcome') }}</span>
          <span class="name">{{ displayName }}</span>
        </div>

        <div class="topbar__actions">
          <div class="relative" ref="notificationsRef">
            <button
              ref="notificationsButton"
              type="button"
              class="header-action topbar-icon-btn"
              :class="{ 'is-active': notificationsOpen }"
              :aria-expanded="String(notificationsOpen)"
              :aria-controls="notificationsOpen ? 'topbar-notifications' : undefined"
              :aria-label="`${t('topbar.notifications')} · ${unreadLabel}`"
              :title="`${t('topbar.notifications')} · ${unreadLabel}`"
              @click="toggleNotifications"
            >
              <i class="material-icons" aria-hidden="true">notifications</i>
              <span v-if="unreadBadge" class="topbar__badge" aria-hidden="true">{{ unreadBadge }}</span>
            </button>

            <transition name="fade">
              <div v-if="notificationsOpen" class="dropdown-backdrop" @click="closeNotifications"></div>
            </transition>

            <transition name="fade">
              <section
                v-if="notificationsOpen"
                id="topbar-notifications"
                aria-labelledby="topbar-notifications-title"
                :aria-busy="notificationBusy"
                class="topbar-dropdown topbar-dropdown--notifications overflow-hidden rounded-2xl"
              >
                <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/70">
                  <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h2 id="topbar-notifications-title" class="text-sm font-bold text-slate-900 dark:text-slate-50">{{ t('topbar.notifications') }}</h2>
                    <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-100" aria-live="polite">{{ unreadLabel }}</span>
                  </div>
                  <button
                    v-if="unreadCount > 0"
                    type="button"
                    class="inline-flex min-h-8 items-center gap-1 rounded-lg px-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100 disabled:opacity-50 dark:text-indigo-200 dark:hover:bg-indigo-400/20"
                    :disabled="notificationBusy"
                    @click="emit('mark-all-notifications')"
                  >
                    <span class="material-icons text-[16px]" aria-hidden="true">done_all</span>
                    {{ t('Mark all as read') }}
                  </button>
                </header>

                <p v-if="notificationError" role="alert" class="mx-3 mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ notificationError }}</p>

                <div v-if="!notificationItems.length" class="grid justify-items-center gap-2 px-4 py-8 text-center text-sm text-slate-600 dark:text-slate-300">
                  <span class="material-icons rounded-2xl bg-slate-100 p-3 text-slate-500 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">notifications_none</span>
                  <p>{{ t('No notifications yet.') }}</p>
                </div>

                <ul v-else class="notification-list space-y-1.5 overflow-y-auto overscroll-contain p-2">
                  <li
                    v-for="item in notificationItems"
                    :key="item.id"
                    class="grid grid-cols-[minmax(0,1fr)_auto] overflow-hidden rounded-xl border"
                    :class="item.read_at
                      ? 'border-slate-200 dark:border-slate-700'
                      : 'border-indigo-200 bg-indigo-50/60 dark:border-indigo-400/40 dark:bg-indigo-400/10'"
                  >
                    <component
                      :is="item.url ? 'a' : 'div'"
                      :href="item.url || undefined"
                      class="flex items-start gap-2.5 py-2.5 pl-2.5 pr-1"
                      :class="{ 'hover:bg-slate-100/70 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-indigo-500 dark:hover:bg-slate-800': item.url }"
                      @click="openNotification($event, item)"
                    >
                      <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg" :class="categoryColors[item.category] || categoryColors.activity" aria-hidden="true">
                        <span class="material-icons text-lg">{{ item.icon }}</span>
                      </span>
                      <div class="min-w-0 flex-1 space-y-0.5 break-words">
                        <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs">
                          <span class="font-bold text-slate-700 dark:text-slate-200">{{ item.category_label }}</span>
                          <span v-if="item.reference" class="text-slate-500 dark:text-slate-400">{{ item.reference }}</span>
                          <span v-if="!item.read_at" :title="t('Unread')">
                            <span class="block h-1.5 w-1.5 rounded-full bg-indigo-600 dark:bg-indigo-300" aria-hidden="true"></span>
                            <span class="sr-only">{{ t('Unread') }}</span>
                          </span>
                        </div>
                        <div class="flex items-start justify-between gap-1">
                          <p class="min-w-0 text-sm font-bold leading-snug text-slate-900 dark:text-slate-100">{{ item.title }}</p>
                          <span v-if="item.url" :title="item.open_label" class="inline-flex shrink-0 text-indigo-700 dark:text-indigo-300">
                            <span class="material-icons text-[18px]" aria-hidden="true">chevron_right</span>
                            <span class="sr-only">{{ item.open_label }}</span>
                          </span>
                        </div>
                        <p v-if="item.message" class="text-sm leading-snug text-slate-700 dark:text-slate-300">{{ item.message }}</p>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-600 dark:text-slate-400">
                          <time v-if="item.created_at" :datetime="item.created_at" :title="item.date_label">{{ item.time_ago }}</time>
                          <span v-if="item.actor">{{ t('From :name', { name: item.actor }) }}</span>
                        </div>
                      </div>
                    </component>
                    <div class="flex flex-col items-center px-1 py-1">
                      <button
                        v-if="!item.read_at"
                        type="button"
                        class="grid h-9 w-9 place-items-center rounded-lg text-slate-700 hover:bg-slate-200/70 disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-700"
                        :aria-label="t('Mark as read')"
                        :title="t('Mark as read')"
                        :disabled="notificationBusy"
                        @click="emit('mark-notification', item.id)"
                      >
                        <span class="material-icons text-lg" aria-hidden="true">done</span>
                      </button>
                      <button
                        type="button"
                        class="grid h-9 w-9 place-items-center rounded-lg text-rose-700 hover:bg-rose-100 disabled:opacity-50 dark:text-rose-300 dark:hover:bg-rose-950"
                        :aria-label="t('Delete notification')"
                        :title="t('Delete notification')"
                        :disabled="notificationBusy"
                        @click="emit('delete-notification', item.id)"
                      >
                        <span class="material-icons text-lg" aria-hidden="true">delete_outline</span>
                      </button>
                    </div>
                  </li>
                </ul>
              </section>
            </transition>
          </div>

          <div class="relative" ref="accountRef">
            <button
              type="button"
              class="topbar-icon-btn topbar-user-btn sb-ripple"
              :class="{ 'is-active': accountOpen }"
              :aria-expanded="String(accountOpen)"
              :aria-label="t('topbar.accountSettings')"
              :title="t('topbar.accountSettings')"
              @click="toggleAccount"
            >
              <ProfileAvatar :src="user?.photo_url" :template="user?.avatar_template || 'male'" :label="displayName" class="h-7 w-7" />
            </button>

            <transition name="fade">
              <div v-if="accountOpen" class="dropdown-backdrop" @click="closeAccount"></div>
            </transition>

            <transition name="fade">
              <div
                v-if="accountOpen"
                class="topbar-dropdown topbar-dropdown--account overflow-hidden rounded-2xl bg-white text-slate-800 shadow-none ring-1 ring-slate-200 z-[100000] dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700"
              >
                <div class="dropdown-account__header">
                  <span class="dropdown-account__heading">{{ t('topbar.account') }}</span>
                </div>
                <div class="dropdown-account__body">
                  <Link :href="accountProfileUrl" class="dropdown-account__link" @click="closeAccount">{{ t('topbar.profile') }}</Link>
                  <Link :href="accountPasswordUrl" class="dropdown-account__link" @click="closeAccount">{{ t('topbar.changePassword') }}</Link>
                </div>
                <div class="dropdown-account__footer">
                  <button type="button" class="dropdown-account__logout" @click="logout">{{ t('topbar.logout') }}</button>
                </div>
              </div>
            </transition>
          </div>

          <div class="relative" ref="colorPickerRef">
            <button
              ref="appearanceButtonRef"
              type="button"
              class="topbar-icon-btn"
              :class="{ 'is-active': colorPickerOpen }"
              :title="$t('Appearance')"
              :aria-label="$t('Appearance')"
              aria-haspopup="dialog"
              aria-controls="appearance-panel"
              :aria-expanded="String(colorPickerOpen)"
              @click="toggleColorPicker"
            >
              <i class="material-icons">palette</i>
            </button>

            <Teleport to="body">
            <transition name="fade">
              <div v-if="colorPickerOpen" id="appearance-panel" ref="appearancePanelRef" class="header-color-picker appearance-panel" role="dialog" :aria-label="$t('Appearance')" @focusout="handleAppearanceFocusOut">
                <div class="appearance-panel__heading"><div><h2>{{ $t('Appearance') }}</h2><p>{{ $t('Make your workspace feel like you.') }}</p></div><button type="button" class="appearance-panel__close" :aria-label="$t('Close appearance settings')" @click="closeAppearance"><span class="material-icons" aria-hidden="true">close</span></button></div>
                <fieldset class="appearance-options">
                  <legend>{{ $t('Interface theme') }}</legend>
                  <label v-for="option in ['default', 'glassy']" :key="option" class="appearance-option" :class="{ 'appearance-option--selected': appearance === option }">
                    <input type="radio" name="interface-appearance" :value="option" :checked="appearance === option" :disabled="themeBusy" @change="emit('update-appearance', option)" />
                    <span class="appearance-option__preview" :class="`appearance-option__preview--${option}`" aria-hidden="true"><span class="appearance-option__mock-header"></span><span class="appearance-option__mock-sidebar"></span><span class="appearance-option__mock-card"></span><span class="appearance-option__mock-card appearance-option__mock-card--small"></span></span>
                    <span class="appearance-option__label">{{ option === 'default' ? $t('Default') : 'Glassy' }}<span v-if="appearance === option" class="material-icons" aria-hidden="true">check_circle</span></span>
                    <span class="appearance-option__caption">{{ option === 'default' ? $t('Classic and familiar') : $t('Soft, frosted surfaces') }}</span>
                  </label>
                </fieldset>
                <p class="appearance-panel__hint"><span class="material-icons" aria-hidden="true">contrast</span>{{ $t('Both themes work with light and dark mode.') }}</p>
                <div class="appearance-panel__colour">
                <label class="header-color-picker__label" for="header-color-input">{{ $t("Header colour") }}</label>
                <div class="appearance-panel__colour-row">
                <input
                  id="header-color-input"
                  :value="pickerColor"
                  type="color"
                  class="header-color-picker__input"
                  @input="changeHeaderColor"
                  @change="changeHeaderColor"
                />
                <div class="header-color-picker__value">{{ pickerColor }}</div>
                </div>
                <button type="button" class="header-color-picker__reset" @click="resetHeaderColor">
                  {{ $t("Use default colour") }}
                </button>
                </div>
              </div>
            </transition>
            </Teleport>
          </div>

          <button
            type="button"
            class="topbar-icon-btn"
            :title="themeToggleTitle"
            :disabled="themeBusy"
            :aria-label="themeToggleTitle"
            @click="emitToggleTheme"
          >
            <i class="material-icons">{{ themeIcon }}</i>
          </button>
          <div v-if="user" class="language-switch" role="group" :aria-label="t('Account language')" :title="t('Language for your account only')">
            <button v-for="code in ['en', 'id']" :key="code" type="button" :disabled="localeBusy" :aria-pressed="locale === code" :class="{ selected: locale === code }" :aria-label="code === 'en' ? 'English' : 'Bahasa Indonesia'" @click="emit('update-locale', code)">{{ code.toUpperCase() }}</button>
          </div>
        </div>
      </div>

      <div v-if="!portalMode" class="topbar__search order-3 flex w-full flex-1 min-w-0 justify-center md:order-2 md:w-auto" role="search">
        <form class="topbar-search max-w-md md:max-w-xl lg:max-w-2xl" role="search" @submit.prevent="submitSearch">
          <span class="material-icons topbar-search__icon">search</span>
          <input
            v-model.trim="search"
            class="topbar-search__input"
            name="search"
            id="topbar-search"
            type="search"
            :placeholder="t('topbar.searchPlaceholder')"
            :aria-label="t('topbar.searchPlaceholder')"
            autocomplete="off"
          />
        </form>
      </div>
    </div>
  </nav>
</template>

<script setup>
import BrandLogo from './BrandLogo.vue'
import { translateUi as uiText } from '../i18n'

import { Link } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from '../i18n'
import ProfileAvatar from './ProfileAvatar.vue'

const props = defineProps({
  notificationBusy: { type: Boolean, default: false },
  notificationError: { type: String, default: '' },
  themeBusy: { type: Boolean, default: false },
  appearance: { type: String, default: 'default' },
  localeBusy: { type: Boolean, default: false },
  user: {
    type: Object,
    default: null,
  },
  theme: {
    type: String,
    default: 'light',
  },
  headerColor: {
    type: String,
    default: null,
  },
  notifications: {
    type: Object,
    default: () => ({ unread_count: 0, items: [] }),
  },
  initialSearch: {
    type: String,
    default: '',
  },
  sidebarOpen: {
    type: Boolean,
    default: false,
  },
  portalMode: { type: Boolean, default: false },
  brandLabel: { type: String, required: true },
  brandUrl: {
    type: String,
    required: true,
  },
  accountProfileUrl: {
    type: String,
    required: true,
  },
  accountPasswordUrl: {
    type: String,
    required: true,
  },
  isDesktop: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits([
  'toggle-sidebar',
  'toggle-theme',
  'update-locale',
  'update-header-color',
  'update-appearance',
  'search',
  'mark-all-notifications',
  'mark-notification',
  'delete-notification',
  'open-notification',
  'refresh-notifications',
  'logout',
])

const { t, locale } = useI18n()

const search = ref(props.initialSearch)
const topbarRef = ref(null)
const notificationsOpen = ref(false)
const accountOpen = ref(false)
const colorPickerOpen = ref(false)

const notificationsRef = ref(null)
const notificationsButton = ref(null)
const accountRef = ref(null)
const colorPickerRef = ref(null)
const appearanceButtonRef = ref(null)
const appearancePanelRef = ref(null)

const notificationItems = computed(() => (Array.isArray(props.notifications?.items) ? props.notifications.items : []))
const unreadCount = computed(() => Math.max(0, Number(props.notifications?.unread_count ?? notificationItems.value.filter(item => item.read_at == null).length) || 0))
const unreadLabel = computed(() => t(':count unread', { count: unreadCount.value }))
const categoryColors = {
  ticket: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-400/20 dark:text-indigo-200',
  task: 'bg-teal-100 text-teal-800 dark:bg-teal-400/20 dark:text-teal-200',
  project: 'bg-amber-100 text-amber-800 dark:bg-amber-400/20 dark:text-amber-200',
  account: 'bg-sky-100 text-sky-800 dark:bg-sky-400/20 dark:text-sky-200',
  activity: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
}
const themeIcon = computed(() => (props.theme === 'dark' ? 'light_mode' : 'dark_mode'))
const themeToggleTitle = computed(() => (props.theme === 'dark' ? uiText("Switch to light mode") : uiText("Switch to dark mode")))
const pickerColor = computed(() => props.headerColor || '#4338ca')
const topbarStyle = computed(() => props.headerColor ? { '--topbar-color': props.headerColor } : {})

const displayName = computed(() => {
  if (!props.user) {
    return uiText("Pengguna")
  }

  const fullFromParts = [props.user.first_name, props.user.last_name]
    .map(value => (typeof value === 'string' ? value.trim() : ''))
    .filter(Boolean)
    .join(' ')

  const candidates = [
    props.user.display_name,
    props.user.full_name,
    fullFromParts,
    props.user.name,
    props.user.first_name,
    props.user.last_name,
    props.user.username,
    props.user.email,
  ]

  const resolved = candidates
    .map(value => (typeof value === 'string' ? value.trim() : ''))
    .find(Boolean)

  return resolved || uiText("Pengguna")
})

const unreadBadge = computed(() => {
  if (unreadCount.value > 99) return '99+'
  return unreadCount.value > 0 ? String(unreadCount.value) : ''
})

const closeNotifications = () => {
  notificationsOpen.value = false
}

const closeAccount = () => {
  accountOpen.value = false
}

const closeColorPicker = () => {
  colorPickerOpen.value = false
}
const closeAppearance = () => {
  closeColorPicker()
  appearanceButtonRef.value?.focus()
}
const handleAppearanceFocusOut = ({ relatedTarget }) => {
  // The native colour picker can take focus without a destination in the document.
  if (!relatedTarget || relatedTarget === document.body || props.themeBusy) return

  if (!colorPickerRef.value?.contains(relatedTarget) && !appearancePanelRef.value?.contains(relatedTarget)) {
    closeColorPicker()
  }
}

const toggleColorPicker = () => {
  colorPickerOpen.value = !colorPickerOpen.value
  if (colorPickerOpen.value) {
    notificationsOpen.value = false
    accountOpen.value = false
  }
}

const changeHeaderColor = event => {
  emit('update-header-color', event.target.value)
}

const resetHeaderColor = () => {
  emit('update-header-color', null)
}

const submitSearch = () => {
  emit('search', search.value)
}

const openNotification = (event, item) => {
  if (!item.url || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
  event.preventDefault()
  closeNotifications()
  emit('open-notification', item)
}

const logout = () => {
  closeAccount()
  emit('logout')
}

const emitToggleSidebar = () => {
  emit('toggle-sidebar')
}

const emitToggleTheme = () => {
  emit('toggle-theme')
}

const toggleNotifications = () => {
  notificationsOpen.value = !notificationsOpen.value
  if (notificationsOpen.value) {
    accountOpen.value = false
    colorPickerOpen.value = false
    emit('refresh-notifications')
  }
}

const toggleAccount = () => {
  accountOpen.value = !accountOpen.value
  if (accountOpen.value) {
    notificationsOpen.value = false
    colorPickerOpen.value = false
  }
}

const handleClickOutside = event => {
  if (
    notificationsOpen.value &&
    notificationsRef.value &&
    !notificationsRef.value.contains(event.target)
  ) {
    closeNotifications()
  }

  if (accountOpen.value && accountRef.value && !accountRef.value.contains(event.target)) {
    closeAccount()
  }

  if (colorPickerOpen.value && colorPickerRef.value && !colorPickerRef.value.contains(event.target) && !appearancePanelRef.value?.contains(event.target)) {
    closeColorPicker()
  }
}

const handleEsc = event => {
  if (event.key === 'Escape') {
    if (colorPickerOpen.value) closeAppearance()
    if (notificationsOpen.value) notificationsButton.value?.focus()
    closeNotifications()
    closeAccount()
    closeColorPicker()
  }
}

const updateTopbarHeight = () => {
  const el = topbarRef.value
  if (!el || !el.getBoundingClientRect) return
  const height = Math.round(el.getBoundingClientRect().height)
  document.documentElement.style.setProperty('--topbar-h', `${height}px`)
}

let topbarHeightRaf = null
const scheduleTopbarHeightUpdate = () => {
  if (typeof window === 'undefined') return
  if (topbarHeightRaf !== null) return
  topbarHeightRaf = window.requestAnimationFrame(() => {
    topbarHeightRaf = null
    updateTopbarHeight()
  })
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside, true)
  document.addEventListener('keydown', handleEsc)
  nextTick(scheduleTopbarHeightUpdate)
  window.addEventListener('resize', scheduleTopbarHeightUpdate, { passive: true })
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleClickOutside, true)
  document.removeEventListener('keydown', handleEsc)
  window.removeEventListener('resize', scheduleTopbarHeightUpdate, { passive: true })
  if (topbarHeightRaf !== null && typeof window !== 'undefined') {
    window.cancelAnimationFrame(topbarHeightRaf)
    topbarHeightRaf = null
  }
})

watch(
  () => props.initialSearch,
  value => {
    search.value = value
  }
)

watch([notificationsOpen, accountOpen, colorPickerOpen], () => {
  nextTick(scheduleTopbarHeightUpdate)
})

watch(colorPickerOpen, async open => {
  if (!open) return
  await nextTick()
  appearancePanelRef.value?.querySelector('input[type="radio"]:checked')?.focus()
})

watch(() => props.themeBusy, async busy => {
  if (busy || !colorPickerOpen.value) return
  await nextTick()
  if (document.activeElement === document.body) appearancePanelRef.value?.querySelector('input[type="radio"]:checked')?.focus()
})

defineExpose({
  setSearch(value) {
    search.value = value
  },
})
</script>

<style scoped>
.language-switch { display: flex; flex-shrink: 0; border: 1px solid rgb(255 255 255 / .55); border-radius: 999px; padding: 2px; }
.language-switch button { padding: 6px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; color: inherit; }
.language-switch button.selected { background: white; color: #1e293b; }
.language-switch button:focus-visible { outline: 2px solid white; outline-offset: 3px; }
.language-switch button:disabled { opacity: .6; cursor: wait; }

.topbar {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 40;
  background: linear-gradient(120deg, #2563eb 0%, #4338ca 45%, #1d4ed8 100%);
  color: #ffffff;
  box-shadow: 0 20px 45px -28px rgba(30, 64, 175, 0.58);
  border-bottom: 1px solid rgba(255, 255, 255, 0.12);
}

.dark .topbar {
  background: linear-gradient(120deg, rgba(15, 23, 42, 0.96) 0%, rgba(30, 41, 59, 0.92) 60%, rgba(30, 64, 175, 0.85) 100%);
  border-bottom-color: rgba(148, 163, 184, 0.18);
  box-shadow: 0 20px 45px -32px rgba(15, 23, 42, 0.9);
}

.topbar.topbar--custom,
.dark .topbar.topbar--custom {
  background: linear-gradient(
    120deg,
    color-mix(in srgb, var(--topbar-color) 88%, white) 0%,
    var(--topbar-color) 48%,
    color-mix(in srgb, var(--topbar-color) 82%, black) 100%
  );
  box-shadow: 0 20px 45px -28px color-mix(in srgb, var(--topbar-color) 70%, transparent);
}

.header-color-picker {
  position: absolute;
  top: calc(100% + 0.65rem);
  right: 0;
  z-index: 100001;
  width: 13rem;
  padding: 0.9rem;
  border: 1px solid rgba(148, 163, 184, 0.3);
  border-radius: 1rem;
  background: #ffffff;
  color: #0f172a;
  box-shadow: 0 24px 55px -24px rgba(15, 23, 42, 0.55);
}

.dark .header-color-picker {
  border-color: rgba(71, 85, 105, 0.65);
  background: #0f172a;
  color: #e2e8f0;
}

.header-color-picker__label {
  display: block;
  margin-bottom: 0.6rem;
  font-size: 0.75rem;
  font-weight: 700;
}

.header-color-picker__input {
  width: 100%;
  height: 3.5rem;
  padding: 0.2rem;
  border: 0;
  border-radius: 0.75rem;
  background: transparent;
  cursor: pointer;
}

.header-color-picker__value {
  margin-top: 0.35rem;
  text-align: center;
  font-size: 0.72rem;
  font-weight: 600;
  text-transform: uppercase;
  color: #64748b;
}

.header-color-picker__reset {
  width: 100%;
  margin-top: 0.7rem;
  padding: 0.5rem 0.7rem;
  border-radius: 0.7rem;
  background: #eef2ff;
  color: #4338ca;
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
}

.dark .header-color-picker__reset {
  background: rgba(99, 102, 241, 0.2);
  color: #c7d2fe;
}

.topbar__inner,
.topbar__brand,
.topbar__brand-text,
.topbar__logo,
.topbar__left,
.topbar__right,
.topbar__welcome,
.topbar__welcome .welcome,
.topbar__welcome .name,
.topbar-icon-btn,
.topbar__search,
.topbar-search,
.topbar-search input,
.topbar-search__icon {
  color: inherit;
}

.topbar__inner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  width: 100%;
  max-width: min(1536px, 100%);
  margin-inline: auto;
  min-height: 4rem;
  padding: 0.75rem 1rem;
  box-sizing: border-box;
}

@media (min-width: 768px) {
  .topbar__inner {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 1rem 1.5rem;
    padding-inline: 1.5rem;
  }
}

@media (min-width: 1024px) {
  .topbar__inner {
    gap: 1.25rem 2rem;
    padding-inline: 2rem;
  }
}

.topbar__inner--portal {
  grid-template-columns: auto minmax(0, 1fr);
}

.topbar__left,
.topbar__right {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
}

.topbar__right {
  margin-left: auto;
  flex: 1 1 auto;
  gap: 0.65rem;
  flex-wrap: wrap;
  justify-content: flex-end;
  white-space: normal;
}

@media (min-width: 768px) {
  .topbar__right {
    flex-wrap: nowrap;
    gap: 0.9rem;
  }
}

.topbar__brand {
  display: flex;
  align-items: center;
  gap: 1.75rem;
  column-gap: 1.75rem;
  color: inherit;
  font-weight: 900;
  font-size: 1.28rem;
  letter-spacing: -0.02em;
  transition: transform 0.18s ease;
  min-width: 0;
}

.topbar__logo {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  color: inherit;
  margin-right: 1.25rem;
  transition: transform 0.18s ease;
}


.topbar__logo-img {
  width: 34px;
  height: 34px;
  display: inline-block;
  object-fit: contain;
  filter: brightness(0) invert(1);
  transition: transform 0.18s ease, filter 0.18s ease;
}

.topbar__brand:hover,
.topbar__brand:focus-visible {
  transform: translateY(-1px);
}

.topbar__brand:active {
  transform: translateY(0);
}


.topbar__brand:hover .topbar__brand-text,
.topbar__brand:focus-visible .topbar__brand-text {
  transform: translateY(-1px);
}

.topbar__brand:hover .topbar__logo-img,
.topbar__brand:focus-visible .topbar__logo-img {
  filter: brightness(0) invert(1);
}

.topbar__brand-text {
  margin-left: 0.35rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: transform 0.18s ease;
  font-family: 'Poppins', 'Inter', 'Segoe UI', 'Helvetica Neue', sans-serif;
  font-weight: 800;
  letter-spacing: -0.03em;
}

.topbar__search {
  flex: 1 1 100%;
  min-width: 0;
  width: 100%;
  display: flex;
  justify-content: center;
}

.topbar-search {
  position: relative;
  width: 100%;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  border-radius: 999px;
  padding: 0.65rem 0.95rem;
  background: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.18);
  transition: background-color 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
  box-sizing: border-box;
}

@media (min-width: 768px) {
  .topbar-search {
    padding: 0.7rem 1.25rem;
  }
}

.topbar-search:focus-within {
  background: rgba(255, 255, 255, 0.18);
  border-color: rgba(255, 255, 255, 0.35);
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.22);
}

.topbar-search__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 1.15rem;
  color: rgba(255, 255, 255, 0.86);
  flex: 0 0 auto;
}

.topbar-search__input {
  flex: 1 1 auto;
  min-width: 0;
  background: transparent;
  border: none;
  color: #ffffff;
  font-size: 0.95rem;
  line-height: 1.35;
  padding: 0;
}

.topbar-search__input::placeholder {
  color: rgba(255, 255, 255, 0.7);
}

.topbar-search__input:focus {
  outline: none;
}

.dark .topbar-search__input,
.dark .topbar-search__input:focus {
  appearance: none;
  background: transparent !important;
  border: 0 !important;
  color: #ffffff !important;
  box-shadow: none !important;
}

.dark .topbar-search__input::placeholder {
  color: rgba(255, 255, 255, 0.72) !important;
}

.dark .topbar-search__input:-webkit-autofill,
.dark .topbar-search__input:-webkit-autofill:hover,
.dark .topbar-search__input:-webkit-autofill:focus {
  -webkit-text-fill-color: #ffffff;
  -webkit-box-shadow: 0 0 0 1000px transparent inset !important;
  transition: background-color 9999s ease-out;
}

.topbar-icon-btn {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 8px;
  background: transparent;
  color: inherit;
  border: 1px solid transparent;
  transition: all 0.2s ease;
}

.topbar-icon-btn .material-icons {
  color: inherit;
}

.topbar-user-btn .material-icons {
  color: #ffffff !important;
}

.dark .topbar-user-btn .material-icons {
  color: #ffffff !important;
}

.topbar-icon-btn:hover {
  background: rgba(255, 255, 255, 0.1);
  transform: translateY(-1px);
}

.topbar-icon-btn.is-active {
  background: rgba(255, 255, 255, 0.15);
  border-color: rgba(255, 255, 255, 0.55);
}

.topbar__welcome {
  display: none;
  min-width: 0;
  text-align: right;
}

@media (min-width: 768px) {
  .topbar__welcome {
    display: inline-flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.15rem;
    max-width: 12rem;
  }
}

.topbar__welcome {
  align-self: center;
}

.topbar__welcome .name {
  max-width: 100%;
}

@media (min-width: 1280px) {
  .topbar__welcome {
    max-width: 14rem;
  }
}

.topbar__welcome .welcome {
  font-size: 0.65rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  opacity: 0.75;
}

.topbar__welcome .name {
  font-weight: 600;
  font-size: 0.9rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.topbar__actions {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
  justify-content: flex-end;
}

@media (min-width: 768px) {
  .topbar__actions {
    gap: 0.65rem;
    flex-wrap: nowrap;
    white-space: nowrap;
  }
}

.topbar__badge {
  position: absolute;
  top: -0.35rem;
  right: -0.1rem;
  min-width: 1.1rem;
  height: 1.1rem;
  border-radius: 999px;
  background: linear-gradient(135deg, #ef4444, #dc2626);
  color: #fff;
  font-size: 0.58rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.75);
}

.topbar-dropdown {
  position: absolute;
  top: calc(100% + 0.5rem);
  right: 0;
  width: 20rem;
  background: #fff;
  color: #0f172a;
  border-radius: 1rem;
  overflow: hidden;
  box-shadow: 0 28px 60px -28px rgba(15, 23, 42, 0.45);
  border: 1px solid rgba(148, 163, 184, 0.2);
  z-index: 100000;
  inset-inline-end: 0;
  width: min(20rem, calc(100vw - 1.5rem));
  max-width: calc(100vw - 1.5rem);
}

.dark .topbar-dropdown {
  background: #0f172a;
  color: #e2e8f0;
  border-color: rgba(71, 85, 105, 0.4);
  box-shadow: 0 28px 60px -28px rgba(0, 0, 0, 0.85);
}

.topbar-dropdown.topbar-dropdown--account {
  width: min(14rem, calc(100vw - 1.5rem));
}

@media (min-width: 640px) {
  .topbar-dropdown {
    width: 20rem;
  }

  .topbar-dropdown.topbar-dropdown--account {
    width: 14rem;
  }
}

.topbar-dropdown.topbar-dropdown--notifications {
  width: min(23rem, calc(100vw - 1.5rem));
  max-height: calc(100dvh - var(--topbar-h, 72px) - 1rem);
  display: flex;
  flex-direction: column;
  white-space: normal;
}

.notification-list {
  min-height: 0;
  max-height: 26rem;
}

@media (max-width: 767px) {
  .topbar-dropdown.topbar-dropdown--notifications {
    position: fixed;
    top: calc(var(--topbar-h, 72px) + 0.5rem);
    right: 0.75rem;
  }
}

.dropdown-item {
  display: flex;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border-bottom: 1px solid rgba(226, 232, 240, 0.6);
}

.dark .dropdown-item {
  border-color: rgba(71, 85, 105, 0.5);
}

.dropdown-item:last-child {
  border-bottom: none;
}

.dropdown-icon {
  flex: 0 0 auto;
  display: flex;
  align-items: center;
  justify-content: center;
}

.dropdown-content {
  flex: 1 1 auto;
  min-width: 0;
}

.dropdown-title {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.9rem;
  font-weight: 600;
}

.dropdown-dot {
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 999px;
  background: #2563eb;
}

.dropdown-message {
  font-size: 0.8rem;
  color: rgba(71, 85, 105, 0.9);
  margin: 0.2rem 0;
}

.dark .dropdown-message {
  color: rgba(226, 232, 240, 0.75);
}

.dropdown-time {
  font-size: 0.7rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: rgba(100, 116, 139, 0.75);
}

.dropdown-link {
  display: inline-flex;
  margin-top: 0.3rem;
  font-size: 0.78rem;
  font-weight: 600;
  color: #2563eb;
}

.dropdown-actions {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.dropdown-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 0.75rem;
  border: none;
  cursor: pointer;
}

.dropdown-btn--confirm {
  background: rgba(37, 99, 235, 0.14);
  color: #2563eb;
}

.dropdown-btn--delete {
  background: rgba(239, 68, 68, 0.14);
  color: #ef4444;
}

.dropdown-backdrop {
  position: fixed;
  inset: 0;
  background: transparent;
  backdrop-filter: none;
  z-index: 9000;
}

.dropdown-account__header {
  display: flex;
  align-items: center;
  padding: 0.9rem 1rem;
  background: rgba(226, 232, 240, 0.4);
  border-bottom: 1px solid rgba(148, 163, 184, 0.35);
}

.dark .dropdown-account__header {
  background: rgba(30, 41, 59, 0.65);
  border-bottom-color: rgba(71, 85, 105, 0.5);
}

.dropdown-account__heading {
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(71, 85, 105, 0.9);
}

.dark .dropdown-account__heading {
  color: rgba(226, 232, 240, 0.75);
}

.dropdown-account__body {
  display: flex;
  flex-direction: column;
  padding: 0.35rem 0;
}

.dropdown-account__link {
  display: block;
  padding: 0.65rem 1rem;
  font-size: 0.85rem;
  font-weight: 500;
  color: inherit;
  transition: background-color 0.18s ease, color 0.18s ease;
}

.dropdown-account__link:hover {
  background: rgba(59, 130, 246, 0.12);
  color: #2563eb;
}

.dark .dropdown-account__link:hover {
  background: rgba(59, 130, 246, 0.22);
  color: #bfdbfe;
}

.dropdown-account__footer {
  border-top: 1px solid rgba(226, 232, 240, 0.55);
  padding: 0.75rem 0.75rem 0.85rem;
}

.dark .dropdown-account__footer {
  border-top-color: rgba(71, 85, 105, 0.5);
}

.dropdown-account__logout {
  width: 100%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  border-radius: 0.85rem;
  padding: 0.6rem 0.9rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #dc2626;
  background: rgba(239, 68, 68, 0.12);
  border: none;
  transition: background-color 0.2s ease, transform 0.2s ease;
  cursor: pointer;
}

.dropdown-account__logout:hover {
  background: rgba(239, 68, 68, 0.18);
  transform: translateY(-1px);
}

.dark .dropdown-account__logout {
  color: #fca5a5;
  background: rgba(248, 113, 113, 0.14);
}

.dark .dropdown-account__logout:hover {
  background: rgba(248, 113, 113, 0.22);
}

.topbar__mobile-menu-btn {
  display: inline-flex;
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 10px;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.1);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>

