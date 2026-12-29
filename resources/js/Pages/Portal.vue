<template>
  <div class="portal">
    <section class="portal-hero" :class="{ 'portal-hero--with-shortcuts': shortcuts.length }" aria-labelledby="portal-heading">
      <div class="portal-hero__content">
        <p class="portal-hero__label">{{ t('portal.title') }}</p>
        <h1 id="portal-heading">{{ greeting }}</h1>
        <p class="portal-hero__prompt">{{ t('portal.prompt') }}</p>
      </div>
      <div class="portal-hero__art" aria-hidden="true">
        <span class="portal-hero__orbit"></span>
        <span class="portal-hero__orbit portal-hero__orbit--outer"></span>
        <span class="portal-hero__spark"></span>
        <span class="portal-hero__spark portal-hero__spark--small"></span>
      </div>
      <nav v-if="shortcuts.length" class="portal-shortcuts" aria-labelledby="portal-shortcuts-heading">
        <h2 id="portal-shortcuts-heading">
          <span class="material-icons" aria-hidden="true">bolt</span>
          {{ t('portal.shortcuts') }}
        </h2>
        <ul class="portal-shortcuts__list" role="list">
          <li v-for="(shortcut, index) in shortcuts" :key="shortcut.key" :style="{ '--shortcut-delay': `${index * 38}ms` }">
            <Link :href="shortcut.href" :view-transition="animateWorkspaceNavigation" class="portal-shortcut">
              <span class="portal-shortcut__icon material-icons" aria-hidden="true">{{ shortcut.icon }}</span>
              <span class="portal-shortcut__label">{{ shortcut.label }}</span>
              <span class="portal-shortcut__arrow material-icons" aria-hidden="true">arrow_forward</span>
            </Link>
          </li>
        </ul>
      </nav>
    </section>

    <nav class="portal-grid" :aria-label="t('portal.title')">
      <component
        :is="workspace.blocked ? 'div' : Link"
        v-for="workspace in cards"
        :key="workspace.key"
        v-bind="workspace.blocked ? { role: 'link', 'aria-disabled': 'true', tabindex: 0 } : { href: workspace.href, viewTransition: animateWorkspaceNavigation }"
        class="portal-card"
        :class="[`portal-card--${workspace.key}`, { 'portal-card--blocked': workspace.blocked }]"
      >
        <div class="portal-card__art" aria-hidden="true">
          <span class="portal-card__ring"></span>
          <span class="portal-card__tile portal-card__tile--back"></span>
          <span class="portal-card__tile portal-card__tile--front">
            <span class="material-icons">{{ workspace.icon }}</span>
          </span>
        </div>
        <div class="portal-card__body">
          <h2>{{ workspace.title }}</h2>
          <p>{{ workspace.description }}</p>
          <span class="portal-card__action">
            {{ workspace.blocked ? $t('Workspace locked') : workspace.open }}
            <span v-if="!workspace.blocked" class="material-icons" aria-hidden="true">arrow_forward</span>
          </span>
          <span v-if="workspace.locked && !workspace.blocked" class="portal-card__lock-status">
            <WorkspaceLockIcon />
            {{ $t('Superadmin only') }}
          </span>
        </div>
        <div v-if="workspace.blocked" class="portal-card__gate" aria-hidden="true">
          <span class="portal-card__gate-badge"><WorkspaceLockIcon /></span>
        </div>
      </component>
    </nav>
  </div>
</template>

<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import { computed, inject } from 'vue'
import { useI18n } from '../i18n'
import resolveRoute from '../utils/resolveRoute'
import { prefersReducedMotion } from '../utils/appearance'
import WorkspaceLockIcon from '../Components/WorkspaceLockIcon.vue'

const page = usePage()
const { t } = useI18n()
const navigationItems = inject('navigationItems', null)

const shortcutOrder = [
  { key: 'work' },
  { key: 'users.report' },
  { key: 'account.profile', icon: 'person' },
  { key: 'knowledge' },
  { key: 'users.create', icon: 'person_add' },
  { key: 'unit-reports' },
  { key: 'reports' },
  { key: 'settings' },
]

const shortcuts = computed(() => {
  if (!page.props.auth?.user || !navigationItems) return []

  const links = navigationItems.value.flatMap(item =>
    item.children?.map(child => ({ ...child, icon: item.icon })) ?? item
  )

  return shortcutOrder.flatMap(({ key, icon }) => {
    const link = links.find(item => item.key === key && item.href && item.href !== '#')
    return link ? [{ ...link, icon: icon ?? link.icon }] : []
  })
})

function animateWorkspaceNavigation(transition) {
  if (prefersReducedMotion()) {
    transition.skipTransition()
  }
}

const greeting = computed(() => {
  const user = page.props.auth?.user
  const name = user?.display_name || user?.name || user?.username
  return name ? t('portal.greeting', { name }) : t('portal.greetingWithoutName')
})

const workspaces = [
  { key: 'ticket', route: 'tickets.dashboard', icon: 'confirmation_number' },
  { key: 'task', route: 'tasks.dashboard', icon: 'task_alt' },
  { key: 'project', route: 'projects.dashboard', icon: 'folder' },
]

const cards = computed(() => workspaces.map(workspace => {
  const title = t(`portal.${workspace.key}`)
  const locked = (page.props.lockedWorkspaces ?? []).includes(workspace.key)
  return {
    ...workspace,
    locked,
    blocked: locked && page.props.auth?.user?.is_super_admin !== true,
    title,
    description: t(`portal.${workspace.key}Description`),
    open: t('portal.open', { module: title }),
    href: resolveRoute(workspace.route, { locale: page.props.locale }),
  }
}))
</script>

<style scoped>
.portal {
  max-width: 68rem;
  margin: 0 auto;
  padding: clamp(0.5rem, 3vw, 3rem) 0 3rem;
}

.portal-hero {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  padding: clamp(2rem, 5vw, 4rem) clamp(1.5rem, 5vw, 4rem);
  padding-bottom: clamp(3.75rem, 8vw, 6rem);
  border-radius: clamp(1.5rem, 3vw, 2.5rem);
  color: #fff;
  background: var(--workspace-header-background);
}

.portal-hero__content { position: relative; z-index: 1; }

.portal-hero--with-shortcuts {
  display: grid;
  align-items: center;
  gap: clamp(1.5rem, 4vw, 3rem);
}

@media (min-width: 900px) {
  .portal-hero--with-shortcuts { grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); }
}

.portal-hero__label {
  margin-bottom: 1rem;
  color: var(--hero-ring);
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
}

.portal-hero h1 {
  max-width: 20ch;
  overflow-wrap: anywhere;
  color: #fff;
  font-size: clamp(2.125rem, 5vw, 4.25rem);
  font-weight: 750;
  letter-spacing: -0.045em;
  line-height: 1.06;
}

.portal-hero__prompt {
  margin-top: 1.1rem;
  color: #fff;
  font-size: clamp(0.95rem, 1.6vw, 1.125rem);
}

.portal-hero__art {
  position: absolute;
  inset: 0 0 0 46%;
  pointer-events: none;
}

.portal-hero__orbit {
  position: absolute;
  top: 48%;
  left: 66%;
  width: 90%;
  aspect-ratio: 1.75;
  border: 1px solid #96ede473;
  border-radius: 50%;
  transform: translate(-50%, -50%) rotate(-28deg);
}

.portal-hero__orbit--outer { width: 125%; border-color: #96ede43d; }

.portal-hero__spark {
  position: absolute;
  top: 27%;
  right: 18%;
  width: 0.7rem;
  aspect-ratio: 1;
  border-radius: 50%;
  background: #a2fbf0;
  box-shadow: 0 0 1.75rem #82fff8;
}

.portal-hero__spark--small { top: 68%; right: 63%; width: 0.38rem; }

.portal-shortcuts {
  position: relative;
  z-index: 1;
  min-width: 0;
  padding: clamp(.8rem, 2vw, 1.15rem);
  border: 1px solid #bbfaf72e;
  border-radius: 1.25rem;
  background: linear-gradient(150deg, #ffffff14, #10243785 70%), #10304666;
  box-shadow: 0 14px 36px -18px #061525cc, inset 0 1px #ffffff12;
  backdrop-filter: blur(12px);
}

.portal-shortcuts h2 {
  display: flex;
  align-items: center;
  gap: .45rem;
  margin-bottom: .7rem;
  color: #e8fffc;
  font-size: .875rem;
  font-weight: 700;
}

.portal-shortcuts h2 .material-icons { color: var(--hero-ring); font-size: 1.15rem; }

.portal-shortcuts__list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: .5rem;
}

.portal-shortcut {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: .5rem;
  height: 100%;
  min-height: 3rem;
  padding: .4rem .55rem;
  border: 1px solid #d4fffc24;
  border-radius: .75rem;
  background: #d8f6ff12;
  color: #f4fcff;
  text-decoration: none;
}

.portal-shortcut:is(:hover, :focus-visible, [data-loading]) {
  border-color: #adf9ee88;
  background: #cefaff28;
  color: #fff;
  box-shadow: 0 9px 20px -15px #050f22;
}

.portal-shortcut:focus-visible { outline: 2px solid var(--hero-ring); outline-offset: 2px; }

.portal-shortcut__icon {
  display: grid;
  width: 1.85rem;
  aspect-ratio: 1;
  place-items: center;
  border-radius: .55rem;
  background: #9cf6e92b;
  color: #b6fff3;
  font-size: 1.1rem;
}

.portal-shortcut__label { overflow-wrap: anywhere; font-size: .83rem; font-weight: 650; line-height: 1.25; }
.portal-shortcut__arrow { color: #c2e9ee; font-size: .95rem; }

@media (max-width: 460px) {
  .portal-shortcut { grid-template-columns: auto minmax(0, 1fr); }
  .portal-shortcut__arrow { display: none; }
}

.portal-shortcuts__list > :last-child:nth-child(odd) { grid-column: 1 / -1; }

.portal-grid {
  position: relative;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: clamp(0.85rem, 2.5vw, 1.75rem);
  margin: -2rem clamp(0.75rem, 3vw, 2rem) 0;
}

.portal-card {
  --ink: #1d47a4;
  --accent: #4077f3;
  --wash: #e8f0ff;
  --delay: 125ms;
  --entry-offset: 0rem;
  display: flex;
  min-width: 0;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid #dce5f0;
  border-radius: 1.5rem;
  background: #fff;
  color: #14233d;
  box-shadow: 0 14px 38px -26px #243d64aa;
  text-decoration: none;
  transition: transform 230ms ease, border-color 230ms ease, box-shadow 230ms ease;
}

.portal-card--task {
  --ink: #087064;
  --accent: #148d7d;
  --wash: #dcf7ed;
  --delay: 235ms;
}

.portal-card--project {
  --ink: #a04419;
  --accent: #cd662a;
  --wash: #fff0e2;
  --delay: 345ms;
}

.portal-card:is(:hover, :focus-visible) {
  transform: translateY(-0.4rem);
  border-color: var(--accent);
  box-shadow: 0 20px 42px -25px var(--accent);
}

.portal-card:focus-visible { outline: 3px solid var(--accent); outline-offset: 4px; }
.portal-card:is(:active, [data-loading]) { transform: translateY(-0.1rem) scale(0.98); }

.portal-card__art {
  display: grid;
  place-items: center;
  position: relative;
  overflow: hidden;
  min-height: clamp(7rem, 14vw, 10rem);
  background: radial-gradient(ellipse at 50% 105%, color-mix(in srgb, var(--accent) 34%, var(--wash)), transparent 74%), var(--wash);
}

.portal-card__ring {
  position: absolute;
  width: 13rem;
  aspect-ratio: 1;
  border: 1px solid color-mix(in srgb, var(--accent) 23%, transparent);
  border-radius: 50%;
  box-shadow: 0 0 0 1.5rem color-mix(in srgb, var(--accent) 7%, transparent);
  transition: transform 350ms ease;
}

.portal-card__tile {
  display: grid;
  place-items: center;
  grid-area: 1 / 1;
  position: relative;
  width: clamp(3.5rem, 7vw, 4.75rem);
  aspect-ratio: 1;
  border-radius: 1.25rem;
  transition: transform 350ms cubic-bezier(0.22, 1, 0.36, 1);
}

.portal-card__tile--back {
  background: color-mix(in srgb, var(--accent) 24%, var(--wash));
  transform: translate(20%, -10%) rotate(16deg);
}

.portal-card__tile--front {
  color: #fff;
  background: linear-gradient(145deg, var(--accent), var(--ink));
  box-shadow: 0 9px 22px -8px var(--accent);
  transform: translateX(-10%) rotate(-8deg);
}

.portal-card__tile--front > .material-icons {
  color: #fff;
  -webkit-text-fill-color: currentColor;
  font-size: clamp(1.8rem, 4vw, 2.45rem);
}
.portal-card:is(:hover, :focus-visible) .portal-card__ring { transform: scale(1.18); }
.portal-card:is(:hover, :focus-visible) .portal-card__tile--back { transform: translate(36%, -16%) rotate(24deg); }
.portal-card:is(:hover, :focus-visible) .portal-card__tile--front { transform: translate(-14%, -4%) rotate(1deg) scale(1.08); }

.portal-card__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  padding: clamp(1rem, 3vw, 1.65rem);
}

.portal-card h2 { font-size: clamp(1.3rem, 2vw, 1.65rem); font-weight: 750; letter-spacing: -0.025em; }
.portal-card p { margin: 0.35rem 0 1.25rem; color: #4a5c73; font-size: 0.94rem; line-height: 1.55; }

.portal-card__action {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  margin-top: auto;
  color: var(--ink);
  font-size: 0.9rem;
  font-weight: 700;
}

.portal-card__action .material-icons { font-size: 1.05rem; transition: transform 230ms ease; }
.portal-card:is(:hover, :focus-visible) .portal-card__action .material-icons { transform: translateX(0.25rem); }

.portal-card--blocked { position: relative; cursor: not-allowed; }
.portal-card--blocked:is(:hover, :focus-visible) { transform: translateY(-.2rem); }
.portal-card__gate {
  --gate-bar: rgb(12 22 40 / .82);
  --gate-highlight: rgb(240 246 255 / .70);
  position: absolute;
  inset: 0;
  z-index: 2;
  background: linear-gradient(160deg, rgb(14 25 44 / .38), rgb(14 25 44 / .28));
  backdrop-filter: blur(1.5px);
  opacity: 0;
  pointer-events: none;
  transition: opacity 240ms ease;
}
.portal-card__gate::before,
.portal-card__gate::after {
  position: absolute;
  inset-block: 0;
  width: 50%;
  background:
    linear-gradient(90deg, transparent calc(50% - 3px), var(--gate-highlight) calc(50% - 3px) calc(50% - 2px), var(--gate-bar) calc(50% - 2px) calc(50% + 3px), transparent calc(50% + 3px)) 0 0 / 33.333% 100%,
    linear-gradient(var(--gate-highlight) 1px, var(--gate-bar) 1px) center / 100% 6px no-repeat;
  mask-image: linear-gradient(rgb(0 0 0 / .6), #000 22% 78%, rgb(0 0 0 / .65));
  content: '';
  transform: translateX(var(--gate-offset));
  transition: transform 420ms cubic-bezier(.25, .7, .25, 1);
}
.portal-card__gate::before { inset-inline-start: 0; border-inline-end: 2px solid var(--gate-bar); --gate-offset: -100%; }
.portal-card__gate::after { inset-inline-end: 0; border-inline-start: 2px solid var(--gate-bar); --gate-offset: 100%; }
.portal-card--blocked:is(:hover, :focus-visible) .portal-card__gate { opacity: 1; }
.portal-card--blocked:is(:hover, :focus-visible) .portal-card__gate::before,
.portal-card--blocked:is(:hover, :focus-visible) .portal-card__gate::after { transform: translateX(0); }

.portal-card__gate-badge {
  --workspace-lock-color: #fff;
  --shackle-lift: -.16em;
  --shackle-turn: -22deg;
  position: absolute;
  inset: 50% auto auto 50%;
  z-index: 1;
  display: grid;
  width: clamp(3.35rem, 6vw, 4.25rem);
  aspect-ratio: 1;
  place-items: center;
  border: 1px solid color-mix(in srgb, var(--wash) 65%, transparent);
  border-radius: 1.15rem;
  background: linear-gradient(145deg, var(--ink), #111d32);
  color: #fff;
  box-shadow: 0 8px 24px rgb(9 18 35 / .45);
  font-size: clamp(1.7rem, 3.2vw, 2.1rem);
  opacity: 0;
  translate: -50% -50%;
  transform: scale(.76);
  transition: transform 230ms var(--ease-smooth, ease-out), opacity 170ms ease;
}
.portal-card--blocked:is(:hover, :focus-visible) .portal-card__gate-badge {
  --shackle-lift: 0px;
  --shackle-turn: 0deg;
  opacity: 1;
  transform: none;
  transition-delay: 235ms;
}
.portal-card--blocked:is(:hover, :focus-visible) .portal-card__gate-badge :deep(.workspace-lock__shackle) {
  transition-delay: 390ms;
}
.portal-card__lock-status {
  display: flex;
  align-items: center;
  gap: .35rem;
  margin-top: .6rem;
  color: var(--ink);
  font-size: .75rem;
  font-weight: 600;
}

.dark .portal-card { background: #18263b; color: #f2f7ff; border-color: #3c4d67; }
.dark .portal-card p { color: #c2cfe0; }
.dark .portal-card__action, .dark .portal-card__lock-status { color: var(--wash); }
.dark .portal-card__art {
  background: radial-gradient(ellipse at 50% 105%, color-mix(in srgb, var(--accent) 50%, #172438), transparent 74%), #1b2b43;
}

@media (prefers-reduced-motion: no-preference) {
  .portal-hero__content {
    animation: portal-content-enter 430ms var(--ease-smooth) backwards;
  }

  :global(html:not([data-reduced-motion])) .portal-shortcuts {
    animation: portal-content-enter 450ms var(--ease-smooth) 80ms backwards;
  }

  :global(html:not([data-reduced-motion])) .portal-shortcuts__list li {
    animation: portal-content-enter 380ms var(--ease-smooth) calc(165ms + var(--shortcut-delay)) backwards;
  }

  :global(html:not([data-reduced-motion])) .portal-shortcut {
    transition: transform 200ms var(--ease-smooth), background-color 200ms ease, border-color 200ms ease, box-shadow 200ms ease;
  }

  :global(html:not([data-reduced-motion])) .portal-shortcut__arrow {
    transition: transform 200ms var(--ease-smooth);
  }

  :global(html:not([data-reduced-motion])) .portal-shortcut:is(:hover, :focus-visible) {
    transform: translateY(-2px);
  }

  :global(html:not([data-reduced-motion])) .portal-shortcut:is(:hover, :focus-visible) .portal-shortcut__arrow {
    transform: translateX(3px);
  }

  :global(html:not([data-reduced-motion])) .portal-shortcut:is(:active, [data-loading]) {
    transform: scale(.98);
  }

  .portal-card {
    animation: portal-card-enter 500ms var(--ease-smooth) var(--delay) backwards;
  }

  .portal-card__tile--front {
    animation: portal-content-enter 440ms var(--ease-smooth) calc(var(--delay) + 60ms) backwards;
  }
}

@media (min-width: 768px) {
  .portal-card--ticket { --entry-offset: -.55rem; }
  .portal-card--project { --entry-offset: .55rem; }
}

@keyframes portal-card-enter {
  from { opacity: 0; translate: var(--entry-offset) 1.35rem; }
  to { opacity: 1; translate: 0 0; }
}

@keyframes portal-content-enter {
  from { opacity: 0; translate: 0 .55rem; }
  to { opacity: 1; translate: 0 0; }
}

@media (max-width: 767px) {
  .portal-grid { grid-template-columns: 1fr; }
  .portal-hero__art { left: 18%; opacity: 0.65; }
  .portal-card { flex-direction: row; }
  .portal-card__art { flex: 0 0 28%; }
  .portal-card__ring { width: 7rem; }
}

@media (prefers-reduced-motion: reduce) {
  .portal-card,
  .portal-card *,
  .portal-card__gate::before,
  .portal-card__gate::after { animation: none; transition: none; }
  .portal-card:is(:hover, :focus-visible, :active, [data-loading]) { transform: none; }
  .portal-card:is(:hover, :focus-visible) .portal-card__ring,
  .portal-card:is(:hover, :focus-visible) .portal-card__action .material-icons { transform: none; }
  .portal-card:is(:hover, :focus-visible) .portal-card__tile--back { transform: translate(20%, -10%) rotate(16deg); }
  .portal-card:is(:hover, :focus-visible) .portal-card__tile--front { transform: translateX(-10%) rotate(-8deg); }
}
</style>
