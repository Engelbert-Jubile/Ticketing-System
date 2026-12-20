<template>
  <Head :title="documentTitle" />
  <FlashNotifications
    :flash="flashNotice"
    :notifications="notifications.items"
    :notification-user-id="authUser?.id"
    @open-deadline="openNotification"
  />
  <div class="app-shell" :class="{ 'app-shell--dark': theme === 'dark' }" :style="shellStyle">
    <LegacyTopbar
      :user="authUser"
      :notifications="notifications"
      :notification-busy="notificationBusy"
      :notification-error="notificationError"
      :initial-search="searchQuery"
      :search-scope="searchScope"
      :search-url="resolveRoute('search', { locale: activeLocale }, false)"
      :sidebar-open="sidebarOpen"
      :brand-url="portalUrl || resolveRouteName('dashboard')"
      :brand-label="t(portalUrl ? 'portal.title' : 'nav.dashboard')"
      :portal-mode="isPortal"
      :account-profile-url="resolveRouteName('account.profile')"
      :account-password-url="resolveRouteName('account.change-password')"
      :is-desktop="isDesktop"
      :theme="theme"
      :appearance="appearance"
      :theme-busy="themeBusy"
      :header-color="headerColor"
      :locale-busy="localeBusy"
      @update-locale="updateLocale"
      @toggle-sidebar="toggleSidebar"
      @toggle-theme="toggleTheme"
      @update-appearance="setAppearance"
      @update-header-color="updateHeaderColor"
      @mark-all-notifications="markAllNotifications"
      @mark-notification="markNotification"
      @delete-notification="deleteNotification"
      @open-notification="openNotification"
      @refresh-notifications="refreshNotifications"
      @logout="logout"
    />

    <LegacySidebar
      v-if="!isPortal"
      :nav-items="navItems"
      :current-url="currentPath"
      :sidebar-open="sidebarOpen"
      :sidebar-locked="sidebarLocked"
      :is-desktop="isDesktop"
      @update:sidebarLocked="setSidebarLocked"
      @update:sidebarOpen="setSidebarOpen"
      @logout="logout"
      @navigate="navigate"
    />

    <div
      class="app-content"
      :class="{ 'with-sidebar': isDesktop && !isPortal }"
      :style="contentStyle"
    >
      <div v-if="!isPortal && !isDesktop && sidebarOpen" class="overlay" @click="setSidebarOpen(false)"></div>
      <main class="app-main">
        <p v-if="themeError" role="alert" class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ themeError }}</p>
        <p v-if="localeError" role="alert" class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-800">{{ localeError }}</p>
        <div
          v-if="impersonationActive"
          class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/40 dark:bg-amber-900/30 dark:text-amber-100"
        >
          <span>{{ t('layout.impersonating') }} <strong>{{ page.props.auth?.user?.name }}</strong><span v-if="impersonationExpiry"> · {{ $t('Ends at') }} {{ impersonationExpiry }}</span></span>
          <button type="button" class="rounded-full border border-amber-300 px-3 py-1 text-xs font-semibold" @click="stopImpersonation">
            {{ t('layout.stopImpersonation') }}
          </button>
        </div>
        <aside
          v-if="announcement && showAnnouncement"
          class="portal-announcement"
          :data-level="announcement.level || 'info'"
          :role="announcement.level === 'critical' ? 'alert' : 'status'"
        >
          <span class="material-icons announcement-icon" aria-hidden="true">{{ announcementIcons[announcement.level] || 'campaign' }}</span>
          <div class="min-w-0 flex-1">
            <p class="font-bold">{{ announcement.title || $t('Announcement') }}</p>
            <p v-if="announcement.body" class="whitespace-pre-wrap break-words text-sm leading-relaxed">{{ announcement.body }}</p>
            <p v-if="displayWindow" class="mt-1 text-xs font-semibold opacity-80">{{ displayWindow }}</p>
          </div>
          <button v-if="announcement.dismissible !== false" type="button" class="announcement-close" :aria-label="$t('Tutup')" @click="dismissAnnouncement">
            <span class="material-icons text-lg" aria-hidden="true">close</span>
          </button>
        </aside>
        <nav
          v-if="workspaceTabs.length"
          ref="workspaceNav"
          class="workspace-tabs relative mx-auto mb-4 flex w-fit max-w-full flex-wrap justify-center gap-1 rounded-xl border border-slate-200 bg-white/80 p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900/60"
          :class="{ 'has-workspace-indicator': workspaceIndicator }"
          :aria-label="t(workspaces[workspaceOnPage].portal)"
        >
          <span class="workspace-tab-indicator" :style="workspaceIndicator" aria-hidden="true"></span>
          <Link
            v-for="tab in workspaceTabs"
            :key="tab.key"
            :href="resolveRouteName(tab.route)"
            :aria-current="activeWorkspaceTab === tab.key ? 'page' : undefined"
            :data-workspace-selected="highlightedWorkspaceTab === tab.key ? '' : undefined"
            class="ticket-workspace-link inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2.5 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 sm:px-3 dark:focus-visible:outline-teal-300"
            :class="{ 'text-slate-700 dark:text-slate-300': highlightedWorkspaceTab !== tab.key }"
            @start="visit => startWorkspaceTabVisit(tab.key, visit)"
            @finish="finishWorkspaceTabVisit"
          >
            <span class="material-icons !text-[17px]" aria-hidden="true">{{ tab.icon }}</span>
            <span>{{ t(tab.label) }}</span>
            <span
              v-if="tab.key === 'in-progress' && workspaceBadge"
              class="ticket-workspace-badge rounded-full px-1.5 text-xs leading-5"
              :class="highlightedWorkspaceTab === tab.key
                ? 'bg-black/40'
                : 'bg-teal-100 text-teal-900 dark:bg-teal-400/15 dark:text-teal-200'"
            >{{ workspaceBadge }}</span>
          </Link>
        </nav>
        <div v-if="workspaceTabs.length" ref="workspaceContent">
          <slot />
        </div>
        <slot v-else />
      </main>
    </div>
  </div>
  <RequiredTicketReview v-if="requiredReviews.length" :key="requiredReviews[0].id"
    :ticket="requiredReviews[0]" @saved="onTicketReviewSaved" />
</template>

<script setup>
import { translateUi as uiText } from '../i18n'

import { Head, Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue'
import LegacySidebar from '../Components/LegacySidebar.vue'
import LegacyTopbar from '../Components/LegacyTopbar.vue'
import RequiredTicketReview from '../Components/RequiredTicketReview.vue'
import FlashNotifications from '../Components/FlashNotifications.vue'
import resolveRoute from '../utils/resolveRoute'
import { useI18n } from '../i18n'
import { applyThemePreferences, cacheThemePreferences, normalizeThemePreferences, startThemeWipe } from '../utils/appearance'

const page = usePage()
const { t, setLocale } = useI18n()
setLocale(page.props.locale || 'en')

const flashNotice = ref(page.props.flash)
watch(() => page.props.flash, flash => { flashNotice.value = flash })

const requiredReviews = ref([])
const savedTicketReview = ref(null)
const reviewedTicketIds = new Set()
watch(() => page.props.requiredTicketReviews, reviews => {
  for (const ticket of reviews ?? []) queueTicketReview(ticket)
}, { immediate: true })

function queueTicketReview(ticket) {
  if (!reviewedTicketIds.has(ticket.id) && !requiredReviews.value.some(review => review.id === ticket.id)) {
    requiredReviews.value.push(ticket)
  }
}

provide('requireTicketReview', ticket => {
  reviewedTicketIds.delete(ticket.id)
  queueTicketReview(ticket)
})
provide('savedTicketReview', savedTicketReview)

function onTicketReviewSaved(review) {
  const isReviewFromEdit = page.component === 'Tickets/Edit' && page.props.ticket?.id === review.ticketId
  reviewedTicketIds.add(review.ticketId)
  requiredReviews.value = requiredReviews.value.filter(ticket => ticket.id !== review.ticketId)
  savedTicketReview.value = review

  if (isReviewFromEdit) {
    router.visit(resolveRouteName('tickets.report'), {
      replace: true,
      onFinish: () => nextTick(showTicketCompletedNotice),
    })
    return
  }

  showTicketCompletedNotice()
  router.reload({ only: ['requiredTicketReviews', 'items'] })
}

function showTicketCompletedNotice() {
  if (!requiredReviews.value.length) {
    flashNotice.value = { success: 'Tiket berhasil diselesaikan.' }
  }
}

const supportedLocales = ['en', 'id']
const activeLocale = computed(() => {
  const url = page.url ?? '/'
  const match = url.match(/^\/(en|id)\b/)
  return page.props.locale || (match ? match[1] : 'en')
})

const inertiaUrl = computed(() => page.url ?? '/')

const authUser = computed(() => page.props.auth?.user ?? null)
const isSuperAdmin = computed(() => authUser.value?.is_super_admin === true)
const impersonation = computed(() => page.props.impersonation ?? { active: false })
const impersonationActive = computed(() => Boolean(impersonation.value?.active))
const cloneNotifications = source => ({
  unread_count: Number(source?.unread_count ?? 0),
  items: Array.isArray(source?.items) ? source.items.map(item => ({ ...item })) : [],
})
const notificationError = ref('')
const notificationBusy = ref(false)
let notificationTimer = null
let notificationRevision = 0

const notificationsState = ref(cloneNotifications(page.props.notifications))
const notifications = computed(() => notificationsState.value)
const sidebarMetrics = computed(() => page.props.sidebarMetrics ?? {
  tickets_in_progress_count: 0,
  tasks_in_progress_count: 0,
  projects_in_progress_count: 0,
  can_manage_users: false,
})
const badgeValue = value => {
  if (typeof value !== 'number' || value <= 0) return undefined
  return value > 99 ? '99+' : String(value)
}

const impersonationExpiry = computed(() => {
  const timestamp = page.props.impersonation?.expires_at;
  return timestamp ? new Date(timestamp * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
});

const announcement = computed(() => {
  const raw = page.props.announcement ?? null
  if (!raw || !raw.enabled) return null

  return {
    ...raw,
    body: raw.body ?? raw.message ?? null,
    start_at: raw.start_at ?? raw.starts_at ?? null,
    end_at: raw.end_at ?? raw.ends_at ?? null,
    starts_at: raw.start_at ?? raw.starts_at ?? null,
    ends_at: raw.end_at ?? raw.ends_at ?? null,
  }
})
const announcementIcons = { info: 'campaign', success: 'check_circle', warning: 'warning', critical: 'error' };
const announcementKey = computed(() => {
  const a = announcement.value
  if (!a) return ''
  return [a.title ?? '', a.body ?? '', a.start_at ?? a.starts_at ?? '', a.end_at ?? a.ends_at ?? '', a.level ?? '', a.dismissible ?? true].join('|')
})
const displayWindow = computed(() => {
  if (!announcement.value) return ''
  const start = announcement.value.start_at || announcement.value.starts_at
  const end = announcement.value.end_at || announcement.value.ends_at
  if (!start && !end) return ''
  return `${start || 'Now'} \u2014 ${end || uiText("Open")}`
})
const showAnnouncement = ref(Boolean(announcement.value))

const stripLocalePrefix = path => {
  if (typeof path !== 'string' || path.trim() === '') {
    return '/'
  }
  const clean = path.startsWith('/') ? path : `/${path}`
  const segments = clean.split('/').filter(Boolean)
  if (segments.length && supportedLocales.includes(segments[0])) {
    const remaining = segments.slice(1).join('/')
    return remaining ? `/${remaining}` : '/'
  }
  return clean
}

const currentPath = computed(() => {
  const url = inertiaUrl.value ?? '/'
  return stripLocalePrefix(url.split('?')[0] || '/')
})
const workspaces = {
  tickets: { label: 'nav.tickets', portal: 'nav.ticketPortal', create: 'Create Ticket', icon: 'confirmation_number' },
  tasks: { label: 'nav.tasks', portal: 'nav.taskPortal', create: 'nav.createTask', icon: 'task' },
  projects: { label: 'nav.projects', portal: 'nav.projectPortal', create: 'nav.createProject', icon: 'folder' },
}
const isWorkspaceDashboard = computed(() => page.component === 'Dashboard/Index')
const isUnitReport = computed(() => page.component === 'UnitReports/Index')
const isWorkflowEditor = computed(() => ['Workflows/Form', 'Workflows/Show'].includes(page.component))
const workspaceOnPage = computed(() => {
  if (page.component === 'ServerRoomTemperature') return null
  if (isUnitReport.value) return page.props.reportWorkspace + 's'
  if (isWorkspaceDashboard.value) return page.props.workspace + 's'
  if (isWorkflowEditor.value) {
    const module = (page.props.workflow?.entity_type ?? page.props.initialType) + 's'
    if (Object.hasOwn(workspaces, module)) return module
  }
  const [, area, module] = currentPath.value.split('/')
  if (Object.hasOwn(workspaces, area)) return area
  if (area === 'dashboard' && Object.hasOwn(workspaces, module)) return module
})
const workspaceTabs = computed(() => {
  const module = workspaceOnPage.value
  if (!module || isWorkspaceDashboard.value || isUnitReport.value) return []

  const { create, icon } = workspaces[module]
  return [
    { key: 'create', label: create, icon, route: module + '.create' },
    { key: 'in-progress', label: 'nav.ticketsInProgress', icon: 'pending_actions', route: module + '.on-progress' },
    { key: 'report', label: 'nav.ticketsReport', icon: 'bar_chart', route: module + '.report' },
    { key: 'workflows', label: 'nav.workflows', icon: 'account_tree', route: module === 'tickets' ? 'workflows.index' : module + '.workflows.index' },
    { key: 'sla-reports', label: 'nav.slaReports', icon: 'schedule', route: module === 'tickets' ? 'dashboard.sla' : module + '.sla.index' },
  ].filter(tab => tab.key !== 'workflows' || authUser.value?.can_view_workflows !== false)
})
const activeWorkspaceTab = computed(() => {
  const tabs = workspaceTabs.value
  if (!tabs.length) return ''
  if (isWorkflowEditor.value) return 'workflows'
  return tabs.find(tab => {
    const target = resolveRoute(tab.route, { locale: activeLocale.value }, false)
    if (!target.startsWith('/')) return false
    const path = stripLocalePrefix(target)
    return currentPath.value === path || currentPath.value.startsWith(path + '/')
  })?.key ?? 'report'
})
const workspaceBadge = computed(() => badgeValue(sidebarMetrics.value[workspaceOnPage.value + '_in_progress_count']))
const workspaceNav = ref(null)
const workspaceContent = ref(null)
const workspaceIndicator = ref(null)
const pendingWorkspaceTab = ref(null)
const highlightedWorkspaceTab = computed(() => pendingWorkspaceTab.value ?? activeWorkspaceTab.value)
let workspaceTabVisit

function startWorkspaceTabVisit(key, visit) {
  workspaceTabVisit = visit
  pendingWorkspaceTab.value = key
}

function finishWorkspaceTabVisit(visit) {
  if (workspaceTabVisit !== visit) return
  workspaceTabVisit = undefined
  pendingWorkspaceTab.value = null
}

function positionWorkspaceIndicator() {
  const active = workspaceNav.value?.querySelector('[data-workspace-selected]')
  workspaceIndicator.value = active ? {
    left: `${active.offsetLeft}px`,
    top: `${active.offsetTop}px`,
    width: `${active.offsetWidth}px`,
    height: `${active.offsetHeight}px`,
  } : null
}

watch(highlightedWorkspaceTab, positionWorkspaceIndicator, { flush: 'post' })
watch([workspaceNav, workspaceTabs], ([nav], _, onCleanup) => {
  positionWorkspaceIndicator()
  if (!nav || typeof ResizeObserver === 'undefined') return

  const observer = new ResizeObserver(positionWorkspaceIndicator)
  observer.observe(nav)
  nav.querySelectorAll('.ticket-workspace-link').forEach(link => observer.observe(link))
  onCleanup(() => observer.disconnect())
}, { flush: 'post' })

watch(activeWorkspaceTab, (tab, previous) => {
  const content = workspaceContent.value
  if (!tab || !previous || !content?.animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return

  content.getAnimations().forEach(animation => animation.cancel())
  content.animate([
    { opacity: 0.75, transform: 'translateY(.5rem)' },
    { opacity: 1, transform: 'none' },
  ], { duration: 280, easing: 'cubic-bezier(.22, 1, .36, 1)' })
}, { flush: 'post' })

const isPortal = computed(() => page.component === 'Portal')
const portalUrl = computed(() => page.props.portalUrl)
const sidebarWorkspace = ref(null)
provide('menuHeaderWorkspace', computed(() => (workspaceOnPage.value || sidebarWorkspace.value || 'tickets').slice(0, -1)))
const sidebarWorkspaceKey = userId => `sidebar:workspace:${userId}`

watch([() => authUser.value?.id, workspaceOnPage], ([userId, workspace], [previousUserId]) => {
  // Shared pages keep the workspace selected in this tab.
  if (workspace === undefined && userId === previousUserId) return

  sidebarWorkspace.value = userId ? workspace ?? null : null
  if (!userId) return

  try {
    const key = sidebarWorkspaceKey(userId)
    if (workspace === undefined) {
      const saved = sessionStorage.getItem(key)
      if (Object.hasOwn(workspaces, saved)) sidebarWorkspace.value = saved
    } else if (workspace) {
      sessionStorage.setItem(key, workspace)
    } else {
      sessionStorage.removeItem(key)
    }
  } catch (_) {}
}, { immediate: true })

const searchQuery = computed(() => currentPath.value === '/search' ? (page.props.filters?.query ?? '') : '')
const searchScope = computed(() => currentPath.value === '/search'
  ? (page.props.filters?.type ?? '')
  : (workspaceOnPage.value ?? sidebarWorkspace.value ?? '').slice(0, -1))

const sidebarOpen = ref(false)
const sidebarLocked = ref(false)
const initialTheme = normalizeThemePreferences(authUser.value?.theme_preferences)
const theme = ref(initialTheme.color_mode)
const appearance = ref(initialTheme.appearance)
const themeBusy = ref(false), themeError = ref('')
let savedTheme = initialTheme, themeSavePromise = null, themeMounted = true
const renderTheme = preferences => {
  const normalized = applyThemePreferences(preferences)
  theme.value = normalized.color_mode
  appearance.value = normalized.appearance
  if (window.tickoraTheme) window.tickoraTheme.preferences = normalized
}
renderTheme(initialTheme)
const syncAccountTheme = event => {
  if (themeBusy.value || String(event.detail?.user_id) !== String(authUser.value?.id)) return
  savedTheme = normalizeThemePreferences(event.detail.preferences)
  renderTheme(savedTheme)
}
const saveTheme = (preferences, trigger) => {
  if (themeBusy.value || !authUser.value?.id) return themeSavePromise
  const userId = authUser.value.id
  const next = normalizeThemePreferences(preferences)
  const previous = savedTheme
  const url = window.tickoraTheme?.save_url || resolveRouteName('account.theme.update')
  themeBusy.value = true
  themeError.value = ''
  const transition = startThemeWipe(trigger, () => {
    if (!themeMounted || authUser.value?.id !== userId) return
    renderTheme(next)
    return nextTick()
  })
  themeSavePromise = (async () => {
    try {
      if (transition) await transition.updateCallbackDone
      if (!themeMounted || authUser.value?.id !== userId) return
      const { data } = await axios.patch(url, { user_id: userId, ...next })
      if (!themeMounted || authUser.value?.id !== userId) return
      savedTheme = normalizeThemePreferences(data.theme_preferences)
      renderTheme(savedTheme)
      cacheThemePreferences(userId, savedTheme)
    } catch (_) {
      if (!themeMounted || authUser.value?.id !== userId) return
      transition?.skipTransition()
      renderTheme(previous)
      themeError.value = uiText('Unable to save your theme. Please try again.')
    } finally {
      if (authUser.value?.id === userId) themeBusy.value = false
    }
  })()
  return themeSavePromise
}
const setAppearance = value => saveTheme({ appearance: value, color_mode: theme.value })
const toggleTheme = trigger => saveTheme({ appearance: appearance.value, color_mode: theme.value === 'dark' ? 'light' : 'dark' }, trigger)
const headerColor = ref(authUser.value?.header_color ?? null)
const isDesktop = ref(false)
let headerColorSaveTimer = null
const shellStyle = computed(() => ({
  '--user-accent-color': headerColor.value || '#4338ca',
  '--app-header-background': headerColor.value
    ? 'linear-gradient(120deg, color-mix(in srgb, var(--user-accent-color) 88%, white) 0%, var(--user-accent-color) 48%, color-mix(in srgb, var(--user-accent-color) 82%, black) 100%)'
    : theme.value === 'dark'
      ? 'linear-gradient(120deg, rgba(15, 23, 42, 0.96) 0%, rgba(30, 41, 59, 0.92) 60%, rgba(30, 64, 175, 0.85) 100%)'
      : 'linear-gradient(120deg, #2563eb 0%, #4338ca 45%, #1d4ed8 100%)',
}))
provide('saveButtonBackground', computed(() => shellStyle.value['--app-header-background'].replaceAll('var(--user-accent-color)', shellStyle.value['--user-accent-color'])))

const SIDEBAR_LOGOUT_REASON_KEY = 'sidebar:logoutReason'
const mediaQuery = typeof window !== 'undefined' && window.matchMedia
  ? window.matchMedia('(min-width: 1024px)')
  : null

const resolveRouteName = (name, params = {}) => resolveRoute(name, { locale: activeLocale.value, ...params })

const pathStartsWith = (path, prefix) => path.startsWith(prefix)

const navItems = computed(() => {
  const metrics = sidebarMetrics.value ?? {}

  const items = [
    {
      type: 'link', key: 'work', label: uiText("Pekerjaan Saya"), icon: 'assignment_ind',
      href: resolveRouteName('work.index'), match: path => path === '/my-work',
    },
    ...Object.entries(workspaces).map(([module, workspace]) => {
      const matches = () => workspaceOnPage.value === module && !isWorkspaceDashboard.value && !isUnitReport.value
      return {
        type: 'group',
        key: module,
        label: t(workspace.label),
        icon: workspace.icon,
        indicator: metrics[module + '_in_progress_count'] > 0 ? { type: 'dot', variant: 'danger' } : null,
        children: [
          { key: module + '.portal', label: t(workspace.portal), href: resolveRouteName(module + '.create'), match: matches },
        ],
        match: matches,
      }
    }),
  ]

  if (portalUrl.value) {
    items.unshift({
      type: 'link',
      key: 'portal',
      label: t('portal.title'),
      icon: 'apps',
      href: portalUrl.value,
      match: () => isPortal.value,
    })
  }

  const unit = String(authUser.value?.unit ?? '').trim()
  const workspace = sidebarWorkspace.value || 'tickets'
  const unitReportUrl = resolveRouteName('dashboard.unit-reports', { workspace: workspace.slice(0, -1) })

  if (isSuperAdmin.value) {
    items.push({
      type: 'link',
      key: 'unit-reports',
      label: t('nav.unitReports'),
      icon: 'apartment',
      href: unitReportUrl,
      match: path => pathStartsWith(path, '/unit-reports'),
    })

    items.push({
      type: 'link',
      key: 'reports',
      label: t('nav.performanceReports'),
      icon: 'analytics',
      href: resolveRouteName('reports.index'),
      match: path => pathStartsWith(path, '/dashboard/reports'),
    })

    items.push({
      type: 'link',
      key: 'settings',
      label: t('nav.settings'),
      icon: 'settings_suggest',
      href: resolveRouteName('settings'),
      match: path => pathStartsWith(path, '/dashboard/settings'),
    })
  } else {
    if (unit !== '') {
      items.push({
        type: 'link',
        key: 'unit-reports',
        label: t('nav.unitReports'),
        icon: 'apartment',
        href: unitReportUrl,
        match: path => pathStartsWith(path, '/unit-reports'),
      })
    }
  }

  if (metrics.can_manage_users) {
    items.push({
      type: 'group',
      key: 'users',
      label: t('nav.users'),
      icon: 'people',
      children: [
        {
          key: 'users.create',
          label: t('nav.createUser'),
          href: resolveRouteName('users.create'),
          match: path => path === '/users/create',
        },
        {
          key: 'users.report',
          label: t('nav.userList'),
          href: resolveRouteName('users.report'),
          match: path => path === '/users/report' || pathStartsWith(path, '/dashboard/users'),
        },
      ],
      match: path => pathStartsWith(path, '/users/') || pathStartsWith(path, '/dashboard/users'),
    })
  }

  items.push({
    type: 'group',
    key: 'account',
    label: t('nav.account'),
    icon: 'manage_accounts',
    children: [
      {
        key: 'account.profile',
        label: t('nav.profile'),
        href: resolveRouteName('account.profile'),
        match: path => path === '/account/profile',
      },
    ],
    match: path => pathStartsWith(path, '/account/') || pathStartsWith(path, '/dashboard/account'),
  })

  items.push(
    {
      type: 'link', key: 'knowledge', label: uiText("Panduan & Template"), icon: 'menu_book',
      href: resolveRouteName('knowledge.index'), match: path => path === '/guides-templates',
    },
    { type: 'logout', key: 'logout', label: t('nav.logout'), icon: 'logout' }
  )

  if (sidebarWorkspace.value) {
    items.push({
      type: 'link',
      key: 'dashboard',
      label: t('nav.dashboard'),
      icon: 'dashboard',
      href: resolveRouteName(sidebarWorkspace.value + '.dashboard'),
      match: () => isWorkspaceDashboard.value,
    })
    const order = [
      'portal', 'dashboard', sidebarWorkspace.value, 'work', 'unit-reports',
      'reports', 'settings', 'users', 'account', 'knowledge', 'logout',
    ]
    return order.map(key => items.find(item => item.key === key)).filter(Boolean)
  }

  return items
})


const documentTitle = computed(() => {
  if (isPortal.value) return t('portal.title')

  const ticketTab = workspaceTabs.value.find(tab => tab.key === activeWorkspaceTab.value)
  if (ticketTab) return t(ticketTab.label)

  const path = currentPath.value

  const flatten = items => (items || []).flatMap(item => {
    if (item && Array.isArray(item.children)) return [item, ...flatten(item.children)]
    return [item]
  })

  const items = flatten(navItems.value)
  const matches = items.filter(item => typeof item?.match === 'function' && item.match(path))

  matches.sort((a, b) => String(b?.href || '').length - String(a?.href || '').length)

  const best = matches[0]
  return best?.label || t('nav.dashboard')
})


const setSidebarOpen = value => {
  sidebarOpen.value = value
  if (!isDesktop.value || sidebarLocked.value) {
    persistSidebarState()
  }
}

const setSidebarLocked = value => {
  sidebarLocked.value = value
  if (isDesktop.value) {
    sidebarOpen.value = value
  }
  persistSidebarState()
}

const toggleSidebar = () => {
  if (isDesktop.value) {
    setSidebarLocked(!sidebarLocked.value)
  } else {
    setSidebarOpen(!sidebarOpen.value)
  }
}

const persistSidebarState = () => {
  try {
    localStorage.setItem('sidebarLocked', String(sidebarLocked.value))
    localStorage.setItem('sidebarOpen', String(sidebarOpen.value))
  } catch (error) {}
}

const resetSidebarPersistence = () => {
  try {
    localStorage.setItem('sb:forceClosed', '1')
    localStorage.removeItem('sidebarLocked')
    localStorage.removeItem('sidebarOpen')
    localStorage.removeItem('sb:openKey')
    localStorage.removeItem('sb:selected')
  } catch (error) {}
}

const loadSidebarState = () => {
  try {
    const logoutReason = localStorage.getItem(SIDEBAR_LOGOUT_REASON_KEY)
    if (logoutReason === 'manual') {
      localStorage.removeItem(SIDEBAR_LOGOUT_REASON_KEY)
      resetSidebarPersistence()
      sidebarLocked.value = false
      sidebarOpen.value = false
      return
    }

    if (localStorage.getItem('sb:forceClosed') === '1') {
      localStorage.removeItem('sb:forceClosed')
      sidebarLocked.value = false
      sidebarOpen.value = false
      return
    }

    const locked = localStorage.getItem('sidebarLocked')
    const open = localStorage.getItem('sidebarOpen')
    sidebarLocked.value = locked === 'true'
    sidebarOpen.value = open === 'true'
  } catch (error) {
    sidebarLocked.value = false
    sidebarOpen.value = false
  }
}

const localeBusy = ref(false), localeError = ref('')
const updateLocale = async value => {
  if (localeBusy.value || value === authUser.value?.preferred_locale) return
  localeBusy.value = true; localeError.value = ''
  try {
    const { data } = await axios.patch(resolveRouteName('account.locale.update'), { locale: value })
    setLocale(data.locale)
    const url = new URL(window.location.href)
    url.pathname = url.pathname.replace(/^\/(en|id)(?=\/|$)/, '/' + data.locale)
    router.visit(url.pathname + url.search + url.hash, { preserveScroll: true, preserveState: false, onFinish: () => { localeBusy.value = false } })
  } catch (error) { localeBusy.value = false; localeError.value = t('Unable to save your language. Please try again.') }
}

const updateHeaderColor = value => {
  const normalized = typeof value === 'string' && /^#[0-9a-fA-F]{6}$/.test(value)
    ? value.toLowerCase()
    : null

  headerColor.value = normalized

  if (headerColorSaveTimer !== null) {
    window.clearTimeout(headerColorSaveTimer)
  }

  headerColorSaveTimer = window.setTimeout(async () => {
    try {
      await axios.patch(resolveRouteName('account.header-color.update'), {
        header_color: headerColor.value,
      })
    } catch (error) {}
  }, 400)
}

const handleBreakpoint = event => {
  isDesktop.value = event.matches
  if (isDesktop.value) {
    sidebarOpen.value = sidebarLocked.value
  } else {
    sidebarOpen.value = false
  }
  persistSidebarState()
}

const initBreakpoint = () => {
  if (!mediaQuery) return
  isDesktop.value = mediaQuery.matches
  sidebarOpen.value = isDesktop.value ? sidebarLocked.value : false
  mediaQuery.addEventListener ? mediaQuery.addEventListener('change', handleBreakpoint) : mediaQuery.addListener(handleBreakpoint)
}

const cleanupBreakpoint = () => {
  if (!mediaQuery) return
  mediaQuery.removeEventListener ? mediaQuery.removeEventListener('change', handleBreakpoint) : mediaQuery.removeListener(handleBreakpoint)
}

const notificationVisit = async (method, name, params = {}) => {
  if (notificationBusy.value) return
  const revision = ++notificationRevision
  notificationBusy.value = true
  notificationError.value = ''

  try {
    const { data } = await axios({ method, url: resolveRouteName(name, params) })
    if (revision !== notificationRevision) return
    if (data?.notifications) {
      notificationsState.value = cloneNotifications(data.notifications)
    } else {
      notificationError.value = uiText('Notifications could not be saved. Please try again.')
    }
  } catch {
    if (revision === notificationRevision) {
      notificationError.value = uiText('Notifications could not be saved. Please try again.')
    }
  } finally {
    notificationBusy.value = false
  }
}

const markAllNotifications = () => notificationVisit('post', 'notifications.read-all')
const markNotification = id => notificationVisit('post', 'notifications.mark', { id })
const deleteNotification = id => notificationVisit('delete', 'notifications.destroy', { id })

const openNotification = item => {
  if (item.read_at) {
    router.visit(item.url)
  } else {
    router.post(resolveRouteName('notifications.read', { id: item.id }))
  }
}

const refreshNotifications = async (background = false) => {
  if (document.hidden || notificationBusy.value) return
  const revision = ++notificationRevision
  try {
    const { data } = await axios.get(resolveRouteName('notifications.index'), {
      headers: background ? { 'X-Background-Poll': '1' } : {},
    })
    if (!notificationBusy.value && revision === notificationRevision) notificationsState.value = cloneNotifications(data.notifications)
  } catch (_) { /* Keep current notifications during a temporary connection failure. */ }
}
const pollNotifications = () => refreshNotifications(true)

const stopImpersonation = () => {
  router.post(resolveRouteName('settings.impersonate.stop'), {}, { preserveScroll: true })
}

const logout = async () => {
  await themeSavePromise
  try {
    localStorage.setItem(SIDEBAR_LOGOUT_REASON_KEY, 'manual')
    sessionStorage.removeItem(sidebarWorkspaceKey(authUser.value?.id))
  } catch (error) {}
  resetSidebarPersistence()
  router.post(resolveRouteName('logout'))
}

const navigate = href => {
  router.visit(href)
}

const syncAnnouncement = () => {
  try {
    if (!announcement.value) {
      showAnnouncement.value = false
      return
    }
    if (!announcementKey.value || announcement.value.dismissible === false) {
      showAnnouncement.value = true
      return
    }
    const dismissedKey = localStorage.getItem('announcement:dismissed') || ''
    showAnnouncement.value = dismissedKey !== announcementKey.value
  } catch (error) {
    showAnnouncement.value = Boolean(announcement.value)
  }
}

const dismissAnnouncement = () => {
  if (announcement.value?.dismissible === false) return
  try {
    if (announcementKey.value) {
      localStorage.setItem('announcement:dismissed', announcementKey.value)
    }
  } catch (error) {}
  showAnnouncement.value = false
}

const sidebarWidth = computed(() => {
  if (!isDesktop.value) {
    return '0px'
  }

  if (sidebarLocked.value) {
    return '18rem'
  }

  return '4.75rem'
})

const contentStyle = computed(() => {
  if (isPortal.value || !isDesktop.value) {
    return { marginLeft: '0px' }
  }
  return { marginLeft: sidebarWidth.value }
})

onMounted(() => {
  window.addEventListener('tickora:theme-updated', syncAccountTheme)
  notificationTimer = window.setInterval(pollNotifications, 30000)
  window.addEventListener('focus', pollNotifications)
  loadSidebarState()
  initBreakpoint()
  if (isDesktop.value) {
    sidebarOpen.value = sidebarLocked.value
  }
  syncAnnouncement()
})

onBeforeUnmount(() => {
  themeMounted = false
  window.removeEventListener('tickora:theme-updated', syncAccountTheme)
  window.clearInterval(notificationTimer)
  window.removeEventListener('focus', pollNotifications)
  cleanupBreakpoint()
  if (headerColorSaveTimer !== null) {
    window.clearTimeout(headerColorSaveTimer)
  }
})

watch([announcementKey, announcement], () => {
  syncAnnouncement()
})

watch(isPortal, portal => {
  if (portal && !isDesktop.value && sidebarOpen.value) setSidebarOpen(false)
})

watch(() => authUser.value?.id, () => {
  savedTheme = normalizeThemePreferences(authUser.value?.theme_preferences)
  themeBusy.value = false
  themeError.value = ''
  themeSavePromise = null
  if (window.tickoraTheme) {
    window.tickoraTheme.user_id = authUser.value?.id ?? null
    window.tickoraTheme.save_url = resolveRouteName('account.theme.update')
  }
  headerColor.value = authUser.value?.header_color ?? null
  renderTheme(savedTheme)
})


watch(
  () => page.props.notifications,
  value => {
    notificationRevision++
    notificationsState.value = cloneNotifications(value)
  },
  { deep: true }
)

watch(
  () => page.props.locale,
  value => {
    if (value) setLocale(value)
  }
)
</script>

<style scoped>
.app-shell {
  min-height: 100vh;
  min-height: 100dvh;
  background: #f1f5f9;
  color: #0f172a;
  overflow-x: clip;
}

.app-shell--dark {
  background: #0f172a;
  color: #e2e8f0;
}

.app-content {
  padding-top: var(--topbar-h, 72px);
  transition: margin-left 0.25s ease;
  min-width: 0;
  overflow-x: clip;
}

.app-main {
  min-height: calc(100vh - var(--topbar-h, 72px));
  min-height: calc(100dvh - var(--topbar-h, 72px));
  padding: 1.5rem;
  max-width: 100%;
  overflow-x: clip;
}

.workspace-tab-indicator {
  position: absolute;
  pointer-events: none;
  border-radius: .5rem;
  background-color: var(--user-accent-color);
}

.ticket-workspace-link { position: relative; }

.workspace-tabs:not(.has-workspace-indicator) .ticket-workspace-link[data-workspace-selected] {
  background-color: var(--user-accent-color);
}

.ticket-workspace-link[data-workspace-selected],
.ticket-workspace-link[data-workspace-selected] > span {
  color: #fff;
}

.ticket-workspace-link:not([data-workspace-selected]):is(:hover, :focus-visible) {
  background-color: color-mix(in srgb, var(--user-accent-color) 14%, transparent);
}

@media (prefers-reduced-motion: no-preference) {
  .workspace-tab-indicator { transition: left 320ms var(--ease-smooth), top 320ms var(--ease-smooth), width 320ms var(--ease-smooth), height 320ms var(--ease-smooth); }
}

.overlay {
  position: fixed;
  inset: var(--topbar-h, 72px) 0 0;
  background: rgba(15, 23, 42, 0.45);
  z-index: 30;
}

@media (max-width: 1023px) {
  .app-content {
    transition: none;
  }

  .app-main {
    padding: 1rem 0.875rem 1.25rem;
  }
}
</style>
<style scoped>
.portal-announcement { display:flex; align-items:flex-start; gap:.8rem; margin-bottom:1rem; padding:.85rem 1rem; border:1px solid #c1dced; border-left:.3rem solid #3174ad; border-radius:.9rem; background:#edf7ff; color:#214f73; box-shadow:0 8px 22px #17314d0c; }
.portal-announcement[data-level=success] { background:#eaf9ef; border-color:#b9e5cd; border-left-color:#318156; color:#235942; }
.portal-announcement[data-level=warning] { background:#fff6e1; border-color:#f1d9a1; border-left-color:#af7622; color:#774a13; }
.portal-announcement[data-level=critical] { background:#fff0f2; border-color:#efc5cc; border-left-color:#b94656; color:#882b3e; }
.announcement-icon,.announcement-close { display:grid; place-items:center; border-radius:.55rem; padding:.35rem; background:#ffffff94; }
.announcement-close:hover { background:#fff; box-shadow:0 0 0 1px currentColor; }
@media (prefers-reduced-motion: no-preference) {
  .portal-announcement { animation: notice-enter .26s ease-out both; }
  @keyframes notice-enter { from { opacity:0; transform:translateY(-5px); } }
}
:global(.dark) .portal-announcement { background:#1d3449; color:#d6ecff; border-color:#446e93; }
:global(.dark) .portal-announcement[data-level=success] { background:#1d3935; color:#d3f6e4; border-color:#477d66; }
:global(.dark) .portal-announcement[data-level=warning] { background:#3d3224; color:#ffe8bb; border-color:#907044; }
:global(.dark) .portal-announcement[data-level=critical] { background:#432c3b; color:#ffe0e7; border-color:#9f6172; }
:global(.dark) .announcement-icon,:global(.dark) .announcement-close { background:#0002; }
</style>







