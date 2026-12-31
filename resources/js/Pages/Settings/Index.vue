
<template>
  <div class="settings-shell flex flex-col gap-6">
    <MenuPageHeader workspace="ticket" icon="settings_suggest" :title="t('settings.title')" :description="t('settings.subtitle')" />

    <div class="grid gap-6 lg:grid-cols-[215px_minmax(0,1fr)]">
      <aside class="settings-nav rounded-2xl border border-slate-200 bg-white/90 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900/60">
        <p class="mb-3 text-xs font-bold uppercase tracking-wider text-black dark:text-white">{{ t('settings.sections') }}</p>
        <div class="flex flex-row gap-2 overflow-auto lg:flex-col lg:gap-1">
          <button
            v-for="tab in tabs"
            :key="tab.id"
            type="button"
            :class="navClass(tab.id)"
            @click="selectTab(tab.id)"
            :aria-current="activeTab === tab.id ? 'page' : undefined"
          >
            <span class="flex items-center gap-2 text-sm font-semibold"><span class="material-icons text-base" aria-hidden="true">{{ tabIcons[tab.id] }}</span>{{ tab.label }}</span>
            <span v-if="tab.badge" class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-700">
              {{ tab.badge }}
            </span>
          </button>
        </div>
      </aside>

      <section class="min-w-0 space-y-6">
        <div v-show="activeTab === 'general'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('settings.general.appIdentityTitle') }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ t('settings.general.appIdentitySubtitle') }}</p>
              </div>
              <span v-if="generalDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ t('common.unsavedChanges') }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.appName') }}</label>
                <input v-model="generalForm.app_name" type="text" class="form-input mt-2" />
                <p v-if="generalForm.errors.app_name" class="form-error">{{ generalForm.errors.app_name }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.defaultPageSize') }}</label>
                <input v-model.number="generalForm.default_page_size" type="number" min="5" max="200" class="form-input mt-2" />
                <p v-if="generalForm.errors.default_page_size" class="form-error">{{ generalForm.errors.default_page_size }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.timezone') }}</label>
                <SearchableSelect
                  v-model="generalForm.timezone"
                  :options="timezoneGroups"
                  :search-placeholder="t('settings.general.timezoneSearch')"
                  accent="subtle"
                  class="mt-2"
                />
                <p v-if="generalForm.errors.timezone" class="form-error">{{ generalForm.errors.timezone }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.dateFormat') }}</label>
                <FancySelect v-model="generalForm.date_format" :options="dateFormatOptions" accent="subtle" class="mt-2" />
                <p v-if="generalForm.errors.date_format" class="form-error">{{ generalForm.errors.date_format }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.locale') }}</label>
                <FancySelect v-model="generalForm.locale" :options="localeOptions" accent="subtle" class="mt-2" />
                <p v-if="generalForm.errors.locale" class="form-error">{{ generalForm.errors.locale }}</p>
              </div>
              <div class="logo-field">
                <label for="settings-logo" class="text-sm font-semibold">{{ t('settings.general.logo') }}</label>
                <div class="logo-edit">
                  <div class="logo-preview">
                    <img :src="logoDisplay" :alt="$t('App logo')" @error="logoFailed = true" />
                  </div>
                  <div class="space-y-2">
                    <input id="settings-logo" ref="logoInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" @change="handleLogoChange" />
                    <div class="flex flex-wrap items-center gap-2">
                      <label for="settings-logo" class="btn-secondary cursor-pointer">{{ $t('Choose logo') }}</label>
                      <button v-if="logoPreview" type="button" class="btn-ghost text-rose-600" @click="clearLogo">{{ t('settings.general.removeLogo') }}</button>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-300">{{ generalForm.app_logo?.name || $t('PNG, JPG, WebP or GIF · up to 2 MB') }}</p>
                    <p v-if="logoFailed && logoPreview" class="form-error">{{ $t('The selected logo could not be displayed.') }}</p>
                  </div>
                </div>
                <p v-if="generalForm.errors.app_logo" class="form-error">{{ generalForm.errors.app_logo }}</p>
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveGeneral" :processing="generalForm.processing">
                {{ t('common.saveChanges') }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="generalForm.processing" @click="resetGeneral">
                {{ t('common.cancel') }}
              </button>
            </div>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <h2 id="portal-access-heading" class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t('Portal access') }}</h2>
            <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Locked workspaces are available only to superadmins.') }}</p>

            <form class="mt-5" aria-labelledby="portal-access-heading" @submit.prevent="savePortalAccess">
              <div class="grid gap-3 md:grid-cols-3">
                <label v-for="workspace in ['ticket', 'task', 'project']" :key="workspace" class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-slate-700 transition-colors hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200">
                  <span class="flex items-center gap-3">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-indigo-100 text-lg text-indigo-700 dark:bg-indigo-400/20 dark:text-indigo-200"><WorkspaceLockIcon /></span>
                    <span>
                      <span class="block text-sm font-semibold">{{ t(`portal.${workspace}`) }}</span>
                      <span class="text-xs text-slate-500 dark:text-slate-300">{{ portalAccessForm.locked_workspaces.includes(workspace) ? $t('Superadmin only') : $t('Open to users and admins') }}</span>
                    </span>
                  </span>
                  <span class="relative inline-flex shrink-0 items-center">
                    <input v-model="portalAccessForm.locked_workspaces" type="checkbox" role="switch" class="peer sr-only" :value="workspace"
                      :aria-label="$t('Lock :workspace', { workspace: t(`portal.${workspace}`) })" :disabled="portalAccessForm.processing" />
                    <span class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-indigo-600 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-indigo-500 dark:bg-slate-600"></span>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-5 motion-reduce:transition-none"></span>
                  </span>
                </label>
              </div>
              <p v-for="(error, field) in portalAccessForm.errors" :key="field" role="alert" class="form-error mt-2">{{ error }}</p>
              <div class="mt-5">
                <SaveButton :processing="portalAccessForm.processing" :disabled="!portalAccessForm.isDirty">{{ t('common.saveChanges') }}</SaveButton>
              </div>
            </form>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('settings.general.maintenanceTitle') }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ t('settings.general.maintenanceSubtitle') }}</p>
              </div>
              <span v-if="generalDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ t('common.unsavedChanges') }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.maintenanceMode') }}</p>
                    <p class="text-xs text-slate-500">{{ t('settings.general.maintenanceHelp') }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="generalForm.maintenance_enabled" type="checkbox" class="sr-only peer" :disabled="!features.maintenance_controls" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <textarea
                  v-model="generalForm.maintenance_message"
                  rows="2"
                  class="form-input mt-3"
                  :placeholder="t('settings.general.maintenanceMessage')"
                  :disabled="!features.maintenance_controls"
                ></textarea>
                <p v-if="generalForm.errors.maintenance_message" class="form-error">{{ generalForm.errors.maintenance_message }}</p>
                <label class="mt-3 block text-sm font-semibold">{{ $t('Estimated return') }} <span class="text-xs font-normal">({{ generalForm.timezone }})</span>
                  <input v-model="generalForm.maintenance_expected_at" type="datetime-local" class="form-input mt-1" :disabled="!features.maintenance_controls" />
                </label>
                <p v-if="generalForm.errors.maintenance_expected_at" class="form-error">{{ generalForm.errors.maintenance_expected_at }}</p>
                <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="generalForm.maintenance_games_enabled" type="checkbox" :disabled="!features.maintenance_controls" /> {{ $t('Enable the Snake mini-game') }}</label>
                <div class="notice-preview mt-3" data-level="warning">
                  <span class="material-icons text-xl" aria-hidden="true">build</span>
                  <div>
                    <strong>{{ $t('Maintenance page preview') }}</strong>
                    <p class="whitespace-pre-wrap text-xs">{{ generalForm.maintenance_message || $t('The portal is temporarily unavailable for maintenance.') }}</p>
                    <p v-if="generalForm.maintenance_expected_at" class="mt-1 text-xs">{{ $t('Estimated return') }} · {{ formatDate(generalForm.maintenance_expected_at) }}</p>
                  </div>
                </div>
                <a v-if="props.settings.general?.maintenance_enabled" class="mt-3 inline-block text-sm font-semibold underline" :href="'/' + page.props.locale + '/maintenance'" target="_blank" rel="noopener">{{ $t('View maintenance page') }}</a>
                <p v-if="!features.maintenance_controls" class="mt-2 text-xs text-amber-600">
                  {{ t('settings.general.maintenanceDisabled') }}
                </p>
              </div>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.general.announcementBanner') }}</p>
                    <p class="text-xs text-slate-500">{{ t('settings.general.announcementHelp') }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="generalForm.announcement_enabled" type="checkbox" class="sr-only peer" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <input v-model="generalForm.announcement_title" type="text" class="form-input mt-3" :placeholder="t('settings.general.announcementTitle')" />
                <textarea v-model="generalForm.announcement_body" rows="2" class="form-input mt-2" :placeholder="t('settings.general.announcementMessage')"></textarea>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                  <input v-model="generalForm.announcement_starts_at" type="date" class="form-input" :placeholder="t('settings.general.announcementStart')" />
                  <input v-model="generalForm.announcement_ends_at" type="date" class="form-input" :placeholder="t('settings.general.announcementEnd')" />
                </div>
                <p v-if="generalForm.errors.announcement_ends_at" class="form-error">{{ generalForm.errors.announcement_ends_at }}</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                  <div class="text-xs font-semibold">{{ $t('Severity') }}<FancySelect v-model="generalForm.announcement_level" :options="announcementLevels" :aria-label="$t('Severity')" class="mt-1" /></div>
                  <div class="text-xs font-semibold">{{ $t('Audience') }}<FancySelect v-model="generalForm.announcement_audience" :options="announcementAudiences" :aria-label="$t('Audience')" class="mt-1" /></div>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="generalForm.announcement_dismissible" type="checkbox" />{{ $t('Allow dismissing the portal banner') }}</label>
                <div class="notice-preview mt-3" :data-level="generalForm.announcement_level"><span class="material-icons text-xl" aria-hidden="true">campaign</span><div><strong>{{ generalForm.announcement_title || $t('Announcement preview') }}</strong><p class="whitespace-pre-wrap text-xs">{{ generalForm.announcement_body || $t('Enter a message to preview the announcement.') }}</p></div></div>
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveGeneral" :processing="generalForm.processing">
                {{ t('common.saveChanges') }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="generalForm.processing" @click="resetGeneral">
                {{ t('common.cancel') }}
              </button>
            </div>
          </section>
        </div>
        <div v-show="activeTab === 'security'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('settings.security.sessionTitle') }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ t('settings.security.sessionSubtitle') }}</p>
              </div>
              <span v-if="securityDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ t('common.unsavedChanges') }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-3">
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.sessionTimeout') }}</label>
                <input v-model.number="securityForm.session_timeout_minutes" type="number" min="1" max="1440" class="form-input mt-2" />
                <p v-if="securityForm.errors.session_timeout_minutes" class="form-error">{{ securityForm.errors.session_timeout_minutes }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.maxLoginAttempts') }}</label>
                <input v-model.number="securityForm.max_login_attempts" type="number" min="1" max="20" class="form-input mt-2" />
                <p v-if="securityForm.errors.max_login_attempts" class="form-error">{{ securityForm.errors.max_login_attempts }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.lockout') }}</label>
                <input v-model.number="securityForm.lockout_minutes" type="number" min="1" max="240" class="form-input mt-2" />
                <p v-if="securityForm.errors.lockout_minutes" class="form-error">{{ securityForm.errors.lockout_minutes }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.minPassword') }}</label>
                <input v-model.number="securityForm.password_min_length" type="number" min="6" max="64" class="form-input mt-2" />
              </div>
              <div class="flex flex-col gap-2">
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.complexity') }}</label>
                <label class="flex items-center gap-2 text-sm text-slate-600">
                  <input v-model="securityForm.password_require_uppercase" type="checkbox" />
                  {{ t('settings.security.requireCase') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-600">
                  <input v-model="securityForm.password_require_number" type="checkbox" />
                  {{ t('settings.security.requireNumber') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-600">
                  <input v-model="securityForm.password_require_symbol" type="checkbox" />
                  {{ t('settings.security.requireSymbol') }}
                </label>
              </div>
              <label class="text-sm font-semibold">{{ $t('Maximum session length (minutes)') }}
                <input v-model.number="securityForm.session_max_minutes" type="number" min="0" max="10080" class="form-input mt-2" />
                <span class="mt-1 block text-xs font-normal text-slate-500">{{ $t('Use 0 to enforce only the idle timeout.') }}</span>
                <span v-if="securityForm.errors.session_max_minutes" class="form-error">{{ securityForm.errors.session_max_minutes }}</span>
              </label>
            </div>

            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
              <label class="flex items-center justify-between gap-4" :class="features.email_verification ? 'cursor-pointer' : 'cursor-not-allowed'">
                <span>
                  <span class="block text-sm font-semibold">{{ t('settings.security.emailOtp') }}</span>
                  <span class="block text-xs text-slate-500 dark:text-slate-300">{{ t('settings.security.emailOtpHelp') }}</span>
                </span>
                <span class="relative inline-flex shrink-0">
                  <input v-model="securityForm.email_otp_enabled" type="checkbox" role="switch" class="peer sr-only" :disabled="!features.email_verification" />
                  <span class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-400"></span>
                  <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                </span>
              </label>
              <p v-if="!features.email_verification" class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ t('settings.security.emailOtpDisabled') }}</p>
              <p v-else-if="!securityForm.email_otp_enabled" class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ t('settings.security.emailOtpOff') }}</p>
              <p v-if="securityForm.errors.email_otp_enabled" class="form-error">{{ securityForm.errors.email_otp_enabled }}</p>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveSecurity" :processing="securityForm.processing">
                {{ t('common.saveChanges') }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="securityForm.processing" @click="resetSecurity">
                {{ t('common.cancel') }}
              </button>
            </div>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('settings.security.accessTitle') }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ t('settings.security.accessSubtitle') }}</p>
              </div>
              <span v-if="securityDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ t('common.unsavedChanges') }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
              <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.enforceIp') }}</p>
                    <p class="text-xs text-slate-500">{{ t('settings.security.enforceIpHelp') }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="securityForm.enforce_ip_restrictions" type="checkbox" class="sr-only peer" :disabled="!features.ip_restrictions" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.allowBypass') }}</p>
                    <p class="text-xs text-slate-500">{{ t('settings.security.allowBypassHelp') }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="securityForm.allow_superadmin_ip_bypass" type="checkbox" class="sr-only peer" :disabled="!features.ip_restrictions" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <p v-if="!features.ip_restrictions" class="mt-3 text-xs text-amber-600">
                  {{ t('settings.security.ipDisabled') }}
                </p>
                <p class="mt-3 text-sm font-semibold">{{ $t('Current IP') }} <code>{{ features.current_ip }}</code></p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-300">{{ accessPolicySummary }} {{ $t('IPv4, IPv6 and CIDR ranges are supported. The blocklist takes precedence.') }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.ipAllowlist') }}</label>
                <textarea v-model="ipAllowlistText" rows="4" class="form-input mt-2" :placeholder="t('settings.security.ipPlaceholder')"></textarea>
                <p v-for="[key, error] in fieldErrors(securityForm, 'ip_allowlist')" :key="key" class="form-error">{{ error }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.ipBlocklist') }}</label>
                <textarea v-model="ipBlocklistText" rows="4" class="form-input mt-2" :placeholder="t('settings.security.ipPlaceholder')"></textarea>
                <p v-for="[key, error] in fieldErrors(securityForm, 'ip_blocklist')" :key="key" class="form-error">{{ error }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ t('settings.security.emailDomains') }}</label>
                <textarea v-model="emailDomainsText" rows="3" class="form-input mt-2" :placeholder="t('settings.security.domainPlaceholder')"></textarea>
                <p v-for="[key, error] in fieldErrors(securityForm, 'allowed_email_domains')" :key="key" class="form-error">{{ error }}</p>
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveSecurity" :processing="securityForm.processing">
                {{ $t("Save changes") }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="securityForm.processing" @click="resetSecurity">
                {{ $t("Cancel") }}
              </button>
            </div>
          </section>
        </div>

        <div v-show="activeTab === 'notifications'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("SMTP Configuration") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Configure outbound email delivery.") }}</p>
              </div>
              <span v-if="notificationsDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ $t("Unsaved changes") }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-2">
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("SMTP host") }}</label>
                <input v-model="notificationsForm.smtp_host" type="text" class="form-input mt-2" />
                <p v-if="notificationsForm.errors.smtp_host" class="form-error">{{ notificationsForm.errors.smtp_host }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("SMTP port") }}</label>
                <input v-model.number="notificationsForm.smtp_port" type="number" min="1" max="65535" class="form-input mt-2" />
                <p v-if="notificationsForm.errors.smtp_port" class="form-error">{{ notificationsForm.errors.smtp_port }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("SMTP username") }}</label>
                <input v-model="notificationsForm.smtp_username" type="text" class="form-input mt-2" />
                <p v-if="notificationsForm.errors.smtp_username" class="form-error">{{ notificationsForm.errors.smtp_username }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("SMTP password") }}</label>
                <input v-model="notificationsForm.smtp_password" @input="notificationsForm.smtp_password_clear = false" type="password" autocomplete="new-password" class="form-input mt-2" :placeholder="$t(&quot;Leave blank to keep existing&quot;)" />
                <p v-if="notificationsForm.smtp_password_clear" class="mt-1 text-xs text-rose-600">{{ $t('Password marked for removal') }}</p>
                <p v-else-if="smtpPasswordSet" class="mt-1 text-xs text-slate-500">{{ $t('Password saved') }}</p>
                <button
                  v-if="smtpPasswordSet && !notificationsForm.smtp_password_clear"
                  type="button"
                  class="mt-1 text-xs font-semibold text-rose-500"
                  @click="clearSmtpPassword"
                >
                  {{ $t("Clear saved password") }}
                </button>
                <p v-if="notificationsForm.errors.smtp_password" class="form-error">{{ notificationsForm.errors.smtp_password }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Encryption") }}</label>
                <FancySelect
                  v-model="notificationsForm.smtp_encryption"
                  :options="encryptionOptions"
                  accent="subtle"
                  class="mt-2"
                />
                <p v-if="notificationsForm.errors.smtp_encryption" class="form-error">{{ notificationsForm.errors.smtp_encryption }}</p>
              </div>
              <label class="text-sm font-semibold">{{ $t('Sender email') }}
                <input v-model="notificationsForm.smtp_from_address" type="email" class="form-input mt-2" />
                <span v-if="notificationsForm.errors.smtp_from_address" class="form-error">{{ notificationsForm.errors.smtp_from_address }}</span>
              </label>
              <label class="text-sm font-semibold">{{ $t('Sender name') }}
                <input v-model="notificationsForm.smtp_from_name" type="text" maxlength="120" class="form-input mt-2" />
              </label>
              <div class="group-card">
                <p class="text-sm font-semibold">{{ $t('Test saved SMTP settings') }}</p>
                <p class="text-xs text-slate-500">{{ $t("Send a test message to confirm SMTP.") }}</p>
                <input v-model="testEmailRecipient" type="email" class="form-input mt-3" :placeholder="$t(&quot;Recipient email&quot;)" />
                <button type="button" class="btn-secondary mt-3" :disabled="smtpTesting || !props.settings.notifications?.smtp_host" @click="sendTestEmail">
                  {{ $t(smtpTesting ? 'Sending…' : 'Send test email') }}
                </button>
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveNotifications" :processing="notificationsForm.processing">
                {{ $t("Save changes") }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="notificationsForm.processing" @click="resetNotifications">
                {{ $t("Cancel") }}
              </button>
            </div>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Default Notification Rules") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Configure what events send alerts.") }}</p>
              </div>
              <span v-if="notificationsDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ $t("Unsaved changes") }}
              </span>
            </div>
            <div class="mt-6 grid gap-4 xl:grid-cols-3">
              <fieldset v-for="(events, type) in notificationGroups" :key="type" class="group-card">
                <legend class="px-1 text-sm font-bold">{{ $t(type === 'ticket' ? 'Tickets' : type === 'task' ? 'Tasks' : 'Projects') }}</legend>
                <label v-for="(label, event) in events" :key="event" class="flex items-center gap-3 py-2 text-sm">
                  <input v-model="notificationsForm['notify_' + type + '_' + event]" type="checkbox" />{{ $t(label) }}
                </label>
              </fieldset>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveNotifications" :processing="notificationsForm.processing">
                {{ $t("Save changes") }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="notificationsForm.processing" @click="resetNotifications">
                {{ $t("Cancel") }}
              </button>
            </div>
          </section>
        </div>
        <div v-show="activeTab === 'defaults'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Work Item Defaults") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Set defaults for tickets, tasks, and projects.") }}</p>
              </div>
              <span v-if="defaultsDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ $t("Unsaved changes") }}
              </span>
            </div>

            <div class="mt-6 grid gap-5 lg:grid-cols-3">
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Ticket default status") }}</label>
                <FancySelect v-model="defaultsForm.ticket_default_status" :options="statusOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Task default status") }}</label>
                <FancySelect v-model="defaultsForm.task_default_status" :options="statusOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Project default status") }}</label>
                <FancySelect v-model="defaultsForm.project_default_status" :options="statusOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Default priority") }}</label>
                <FancySelect v-model="defaultsForm.default_priority" :options="priorityOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t('Ticket deadline offset (hours)') }}</label>
                <input v-model.number="defaultsForm.default_sla_hours" type="number" min="1" max="720" class="form-input mt-2" />
              </div>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Auto-assign") }}</p>
                    <p class="text-xs text-slate-500">{{ $t("Choose a user from the requester’s Unit / Plant when a PIC is missing.") }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="defaultsForm.auto_assign_enabled" type="checkbox" class="sr-only peer" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <select v-model="defaultsForm.auto_assign_role" class="form-input mt-3" :disabled="!defaultsForm.auto_assign_enabled">
                  <option value="">{{ $t("Select role") }}</option>
                  <option v-for="role in options.autoAssignRoles" :key="role.id" :value="role.name">
                    {{ role.label }}
                  </option>
                </select>
                <select v-model="defaultsForm.auto_assign_strategy" class="form-input mt-2" :disabled="!defaultsForm.auto_assign_enabled">
                  <option value="round_robin">{{ $t("Round robin") }}</option>
                  <option value="least_load">{{ $t("Least load") }}</option>
                </select>
                <p v-if="defaultsForm.errors.auto_assign_role" class="form-error">{{ defaultsForm.errors.auto_assign_role }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Ticket numbering format") }}</label>
                <input v-model="defaultsForm.ticket_numbering_format" type="text" class="form-input mt-2" />
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-300">{{ numberPreview(defaultsForm.ticket_numbering_format) }}</p>
                <p v-if="defaultsForm.errors.ticket_numbering_format" class="form-error">{{ defaultsForm.errors.ticket_numbering_format }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Task numbering format") }}</label>
                <input v-model="defaultsForm.task_numbering_format" type="text" class="form-input mt-2" />
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-300">{{ numberPreview(defaultsForm.task_numbering_format) }}</p>
                <p v-if="defaultsForm.errors.task_numbering_format" class="form-error">{{ defaultsForm.errors.task_numbering_format }}</p>
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Project numbering format") }}</label>
                <input v-model="defaultsForm.project_numbering_format" type="text" class="form-input mt-2" />
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-300">{{ numberPreview(defaultsForm.project_numbering_format) }}</p>
                <p v-if="defaultsForm.errors.project_numbering_format" class="form-error">{{ defaultsForm.errors.project_numbering_format }}</p>
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveDefaults" :processing="defaultsForm.processing">
                {{ $t("Save changes") }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="defaultsForm.processing" @click="resetDefaults">
                {{ $t("Cancel") }}
              </button>
            </div>
          </section>
        </div>

        <div v-show="activeTab === 'roles'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Roles and Permissions") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t('Review and configure permissions for each portal role.') }}</p>
              </div>
              <span v-if="rolesDirty" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700">
                {{ $t("Unsaved changes") }}
              </span>
            </div>

            <p class="mt-4 rounded-xl bg-indigo-50 px-4 py-3 text-sm text-indigo-900 dark:bg-indigo-950 dark:text-indigo-100">{{ $t('Workspace reports show work a user owns, requested or was assigned to. Unit Reports shows work in their own unit or plant.') }}</p>
            <div class="mt-5 grid gap-4 lg:grid-cols-[190px_minmax(0,1fr)]">
              <div class="space-y-2">
                <button v-for="role in roleRows" :key="role.id" type="button" class="role-button" :aria-pressed="selectedRoleId === role.id" @click="selectedRoleId = role.id">
                  <strong class="flex items-center gap-2"><span class="material-icons text-base" aria-hidden="true">{{ role.protected ? 'lock' : 'badge' }}</span>{{ role.label }}</strong><small>{{ role.users_count ?? 0 }} {{ $t('users') }}</small>
                </button>
                <p v-if="!roleRows.length" class="text-sm text-slate-500">{{ $t('No roles available. Refresh Settings after roles are configured.') }}</p>
              </div>
              <div v-if="selectedRole" :key="selectedRole.id" class="settings-enter">
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/50">
                  <div><h3 class="text-sm font-bold">{{ selectedRole.label }}</h3><p class="text-xs text-slate-500 dark:text-slate-300">{{ selectedRole.protected ? $t('Protected system role') : selectedRole.permissions.length + ' / ' + roleMatrix.permissions.length + ' ' + $t('permissions enabled') }}</p></div>
                  <input v-model.trim="permissionQuery" type="search" class="form-input permission-search" :placeholder="$t('Search permissions')" :aria-label="$t('Search permissions')" />
                </div>
                <div class="grid gap-4 xl:grid-cols-2">
                  <fieldset v-for="(permissions, module) in permissionGroups" :key="module" class="group-card">
                    <legend class="px-1 text-sm font-bold">{{ $t(module) }}</legend>
                    <label v-for="permission in permissions" :key="permission.id" class="permission-row flex items-center gap-3 rounded-lg px-2 py-2 text-sm">
                      <input type="checkbox" class="rounded" :disabled="rolesSaving || selectedRole.protected" :checked="selectedRole.protected || selectedRole.permissions.includes(permission.name)" @change="togglePermission(selectedRole, permission.name)" />
                      {{ $t(permission.label) }}
                    </label>
                  </fieldset>
                </div>
                <p v-if="!Object.keys(permissionGroups).length" class="text-sm text-slate-500">{{ $t('No matching permissions. Try a shorter search or clear it.') }}</p>
              </div>
            </div>
            <div class="mt-6 flex flex-wrap items-center gap-3">
              <SaveButton type="button" @click="saveRoles" :processing="rolesSaving" :disabled="!rolesDirty">
                {{ $t("Save changes") }}
              </SaveButton>
              <button type="button" class="btn-ghost" :disabled="rolesSaving" @click="resetRoles">
                {{ $t("Cancel") }}
              </button>
            </div>
          </section>

        </div>

        <div v-if="activeTab === 'impersonation'" class="space-y-6">
          <section class="settings-enter rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Impersonation") }}</h2>
                  <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Temporarily log in as another user (audited).") }}</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ $t(features.impersonation && props.settings.security?.allow_impersonation ? 'Available' : 'Disabled') }}</span>
              </div>
              <div class="mt-4">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                  <div>
                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Allow impersonation") }}</p>
                    <p class="text-xs text-slate-500">{{ $t("Requires `FEATURE_IMPERSONATION=true`.") }}</p>
                  </div>
                  <label class="relative inline-flex cursor-pointer items-center">
                    <input v-model="securityForm.allow_impersonation" type="checkbox" class="sr-only peer" :disabled="!features.impersonation" />
                    <div class="h-6 w-11 rounded-full bg-slate-300 peer-checked:bg-blue-600"></div>
                    <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-5"></span>
                  </label>
                </div>
                <p v-if="!features.impersonation" class="mt-3 text-sm text-amber-600">
                  {{ $t("Impersonation is disabled in `config/features.php`.") }}
                </p>
                <label v-if="features.impersonation" class="mt-4 block text-sm font-semibold">{{ $t('Maximum impersonation length (minutes)') }}
                  <input v-model.number="securityForm.impersonation_minutes" type="number" min="5" max="120" class="form-input mt-2" />
                </label>
                <p v-if="features.impersonation && !props.settings.security?.allow_impersonation" class="mt-3 text-sm text-amber-600">{{ $t('Save the enabled impersonation policy before starting a session.') }}</p>
                <div v-if="features.impersonation && props.settings.security?.allow_impersonation" class="group-card mt-4 space-y-4">
                  <form class="flex flex-wrap gap-2" @submit.prevent="findImpersonationUsers">
                    <input v-model.trim="impersonationSearch" type="search" class="form-input flex-1" :placeholder="$t('Search by name, username or email')" aria-label="Search users" />
                    <button type="submit" class="btn-secondary" :disabled="impersonationBusy">{{ $t('Find users') }}</button>
                  </form>
                  <div v-if="impersonationUsers.length" class="grid max-h-56 gap-2 overflow-auto sm:grid-cols-2" :aria-label="$t('Select a user')">
                    <button v-for="user in impersonationUsers" :key="user.id" type="button" class="role-button"
                      :aria-pressed="impersonateUserId === user.id" :disabled="impersonationBusy" @click="impersonateUserId = user.id">
                      <strong>{{ user.name }}</strong><small class="break-all">{{ user.email }}</small>
                      <small v-if="user.unit">{{ user.unit }}</small>
                    </button>
                  </div>
                  <p v-else class="text-sm text-slate-600 dark:text-slate-300">{{ $t(impersonationSearched ? 'No matching users. Search by email or try another name.' : 'Find a user, choose their account, then enter a reason for access.') }}</p>
                  <label class="block text-sm font-semibold">{{ $t('Reason for access') }}
                    <textarea v-model.trim="impersonationReason" rows="2" maxlength="300" class="form-input mt-1"></textarea>
                  </label>
                  <button type="button" class="btn-secondary" :disabled="impersonationBusy || !impersonateUserId || !impersonationReason" @click="startImpersonate">{{ $t('Start impersonation') }}</button>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                  <SaveButton type="button" @click="saveSecurity" :processing="securityForm.processing">
                    {{ $t("Save security settings") }}
                  </SaveButton>
                  <button type="button" class="btn-ghost" :disabled="securityForm.processing" @click="resetSecurity">
                    {{ $t("Cancel") }}
                  </button>
                </div>
              </div>
            </section>
        </div>

        <div v-show="activeTab === 'data'" class="space-y-6">
          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Export Data") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Download portal records as Excel, CSV or PDF.") }}</p>
              </div>
            </div>

            <div class="mt-6 grid gap-4 lg:grid-cols-3">
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Dataset") }}</label>
                <FancySelect v-model="exportForm.type" :options="exportDatasetOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">Format</label>
                <FancySelect v-model="exportForm.format" :options="exportFormatOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Limit rows") }}</label>
                <input v-model.number="exportForm.limit" type="number" min="1" max="5000" class="form-input mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Search") }}</label>
                <input v-model="exportForm.q" type="text" class="form-input mt-2" :placeholder="$t(&quot;Keyword&quot;)" />
              </div>
              <div v-if="['tickets', 'tasks', 'projects'].includes(exportForm.type)">
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">Status</label>
                <FancySelect v-model="exportForm.status" :options="exportStatusOptions" accent="subtle" class="mt-2" />
              </div>
              <div v-else-if="exportForm.type === 'users'">
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("Role") }}</label>
                <FancySelect v-model="exportForm.role" :options="exportRoleOptions" accent="subtle" class="mt-2" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("From") }}</label>
                <input v-model="exportForm.from" type="date" class="form-input mt-2" :max="exportForm.to || undefined" />
              </div>
              <div>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $t("To") }}</label>
                <input v-model="exportForm.to" type="date" class="form-input mt-2" :min="exportForm.from || undefined" />
              </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
              <button type="button" class="btn-download" @click="runExport">
                {{ $t("Export data") }}
              </button>
            </div>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("System Health") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Live environment diagnostics.") }}</p>
              </div>
              <button type="button" class="btn-ghost" :disabled="healthLoading" @click="loadHealth">
                {{ $t("Refresh") }}
              </button>
            </div>

            <div v-if="healthLoading" class="mt-6 grid gap-3 sm:grid-cols-2">
              <div v-for="i in 4" :key="i" class="h-16 rounded-xl bg-slate-100 animate-pulse dark:bg-slate-800/60"></div>
            </div>
            <div v-else-if="healthError" class="mt-4 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ healthError }}</div>
            <div v-else class="mt-6 grid gap-4 sm:grid-cols-2">
              <div v-for="item in healthItems" :key="item.label" class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                <p class="text-xs font-semibold uppercase text-slate-500 dark:text-slate-300">{{ $t(item.label) }}</p>
                <p class="mt-1 text-sm font-semibold" :class="item.status === 'error' ? 'text-rose-700 dark:text-rose-300' : item.status === 'ok' ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-200'">{{ item.value }}</p>
                <dl v-if="item.details" class="mt-3 space-y-1 border-t border-slate-200 pt-2 text-sm dark:border-slate-700">
                  <div v-for="(value, key) in item.details" :key="key" class="flex justify-between gap-3">
                    <dt>{{ $t(key) }}</dt><dd class="break-all text-right font-semibold">{{ typeof value === 'boolean' ? $t(value ? 'Yes' : 'No') : value == null ? '—' : $t(String(value)) }}</dd>
                  </div>
                </dl>
                <p v-if="item.status === 'error'" class="mt-2 text-xs text-slate-600 dark:text-slate-300">{{ $t('The check could not complete. Refresh and inspect the application logs if it persists.') }}</p>
              </div>
            </div>
          </section>

          <section class="rounded-2xl border border-slate-200 bg-white/95 p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("System Actions") }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-300">{{ $t("Clear application caches or rebuild compiled configuration, routes and views.") }}</p>
              </div>
            </div>
              <div class="mt-6 flex flex-wrap items-center gap-3">
                <button
                  type="button"
                  class="btn-secondary"
                  :disabled="systemActionLoading || !features.cache_actions || systemActionsDisabled"
                  @click="confirmSystemAction('clear')"
                >
                  {{ $t("Clear caches") }}
                </button>
                <button
                  type="button"
                  class="btn-ghost"
                  :disabled="systemActionLoading || !features.rebuild_indexes || systemActionsDisabled"
                  @click="confirmSystemAction('rebuild')"
                >
                  {{ $t("Rebuild application caches") }}
                </button>
                <p v-if="systemActionsDisabled" class="text-xs text-amber-600">
                  {{ $t("System actions are disabled in production. Set `FEATURE_SYSTEM_ACTIONS_PROD=true` to allow them.") }}
                </p>
                <p v-else-if="!features.cache_actions" class="text-xs text-slate-400">
                  {{ $t("Cache actions are disabled in `config/features.php`.") }}
                </p>
                <p v-else-if="!features.rebuild_indexes" class="text-xs text-slate-400">
                  {{ $t("Application cache rebuild is disabled in `config/features.php`.") }}
                </p>
              </div>
            </section>
        </div>

        <AuditLog v-if="activeTab === 'audit'" />
      </section>
    </div>

    <div class="pointer-events-none fixed bottom-6 right-6 z-50 flex flex-col gap-3">
      <transition-group name="toast">
        <div v-for="toast in toasts" :key="toast.id" class="toast" :class="toast.type">
          {{ toast.message }}
        </div>
      </transition-group>
    </div>

    <div v-if="confirmDialog.open" class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/60 p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-lg dark:border-slate-700 dark:bg-slate-900">
        <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ confirmDialog.title }}</h3>
        <p class="mt-2 text-sm text-slate-500">{{ confirmDialog.message }}</p>
        <div class="mt-6 flex items-center justify-end gap-3">
          <button type="button" class="btn-ghost" :disabled="systemActionLoading" @click="closeConfirm">{{ $t("Cancel") }}</button>
          <button type="button" class="btn-primary" data-action-feedback :aria-busy="systemActionLoading" :disabled="systemActionLoading" @click="runConfirmDialog">{{ $t("Confirm") }}</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import MenuPageHeader from '@/Components/MenuPageHeader.vue';
import WorkspaceLockIcon from '@/Components/WorkspaceLockIcon.vue';
import { translateUi as uiText } from '../../i18n'

import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AuditLog from './AuditLog.vue';
import axios from 'axios';
import { fetchWithActionFeedback } from '@/action-feedback';
import { router, useForm, usePage } from '@inertiajs/vue3';
import FancySelect from '@/Components/FancySelect.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { useI18n } from '@/i18n';
import resolveRoute from '@/utils/resolveRoute';

const props = defineProps({
  settings: { type: Object, default: () => ({}) },
  settingsMeta: { type: Object, default: () => ({}) },
  options: { type: Object, default: () => ({}) },
  roleMatrix: { type: Object, default: () => ({ roles: [], permissions: [] }) },
  features: { type: Object, default: () => ({}) },
});

const page = usePage();
const { t, setLocale } = useI18n();
const options = computed(() => ({
  timezones: [],
  dateFormats: [],
  locales: [],
  statusOptions: [],
  priorityOptions: [],
  autoAssignRoles: [],
  ...(props.options || {}),
}));
const timezoneList = computed(() => options.value.timezones ?? []);
const dateFormatOptions = computed(() =>
  (options.value.dateFormats ?? []).map(format => ({
    label: format?.label ?? format?.value ?? format,
    value: format?.value ?? format?.label ?? format,
  }))
);
const timezoneGroups = computed(() => {
  const groups = new Map();
  (timezoneList.value ?? []).forEach(zone => {
    const [region, city] = String(zone).split('/');
    if (!region) return;
    if (!groups.has(region)) {
      groups.set(region, []);
    }
    groups.get(region).push({
      label: city ? city.replace('_', ' ') : region,
      value: zone,
    });
  });
  return Array.from(groups.entries())
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([region, items]) => ({
      label: region,
      value: region,
      children: items.sort((a, b) => a.label.localeCompare(b.label)),
    }));
});
const localeOptions = computed(() =>
  (options.value.locales ?? []).map(locale => ({
    label: locale?.label ?? locale?.value ?? locale,
    value: locale?.value ?? locale?.label ?? locale,
  }))
);
const statusOptions = computed(() =>
  (options.value.statusOptions ?? []).map(option => ({
    label: option?.label ?? option?.value ?? option,
    value: option?.value ?? option?.label ?? option,
  }))
);
const exportStatusOptions = computed(() => [{ label: uiText("All"), value: '' }, ...statusOptions.value]);
const priorityOptions = computed(() =>
  (options.value.priorityOptions ?? []).map(option => ({
    label: option?.label ?? option?.value ?? option,
    value: option?.value ?? option?.label ?? option,
  }))
);
const resolvedTimezone = (() => {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
  } catch (error) {
    return null;
  }
})();
const commonTimezones = ['UTC', 'Asia/Jakarta', 'Asia/Singapore', 'Europe/London', 'America/New_York', 'America/Los_Angeles'];
const timezoneSuggestions = computed(() => {
  const list = [];
  const pushUnique = value => {
    if (!value) return;
    if (!timezoneList.value.includes(value)) return;
    if (!list.includes(value)) list.push(value);
  };
  pushUnique(resolvedTimezone);
  commonTimezones.forEach(pushUnique);
  return list;
});
const encryptionOptions = [
  { label: uiText("None"), value: 'none' },
  { label: 'TLS', value: 'tls' },
  { label: 'SSL', value: 'ssl' },
];
const exportDatasetOptions = [
  { label: uiText('Unit / Plant'), value: 'units' },
  { label: uiText('Workflows'), value: 'workflows' },
  { label: uiText('Guides & Templates'), value: 'knowledge' },
  { label: uiText("Tickets"), value: 'tickets' },
  { label: uiText("Tasks"), value: 'tasks' },
  { label: uiText("Projects"), value: 'projects' },
  { label: 'Users', value: 'users' },
];
const exportFormatOptions = [
  { label: 'Excel (.xlsx)', value: 'xlsx' },
  { label: 'CSV', value: 'csv' },
  { label: 'PDF', value: 'pdf' },
];
const roleMatrix = computed(() => ({
  roles: [],
  permissions: [],
  ...(props.roleMatrix || {}),
}));
const features = computed(() => ({
  impersonation: false,
  ip_restrictions: false,
  maintenance_controls: true,
  cache_actions: true,
  rebuild_indexes: false,
  system_actions_in_production: false,
  environment: 'local',
  ...(props.features || {}),
}));
const roles = computed(() => (page.props.auth?.user?.roles ?? []).map(role => String(role).toLowerCase()));
const isSuperAdmin = computed(() => roles.value.includes('superadmin'));

if (!isSuperAdmin.value) {
  router.visit('/403', { replace: true });
}

const tabs = computed(() => [
  { id: 'general', label: t('settings.tabs.general'), badge: generalDirty.value ? '!' : '' },
  { id: 'security', label: t('settings.tabs.security'), badge: securityDirty.value ? '!' : '' },
  { id: 'impersonation', label: t('Impersonation'), badge: '' },
  { id: 'notifications', label: t('settings.tabs.notifications'), badge: notificationsDirty.value ? '!' : '' },
  { id: 'defaults', label: t('settings.tabs.defaults'), badge: defaultsDirty.value ? '!' : '' },
  { id: 'roles', label: t('settings.tabs.roles'), badge: rolesDirty.value ? '!' : '' },
  { id: 'data', label: t('settings.tabs.data'), badge: '' },
  { id: 'audit', label: t('settings.tabs.audit'), badge: '' },
]);

const tabIcons = { general: 'tune', security: 'verified_user', impersonation: 'switch_account', notifications: 'notifications', defaults: 'view_kanban', roles: 'group', data: 'storage', audit: 'manage_search' };
const selectedTab = new URLSearchParams(window.location.search).get('section');
const activeTab = ref(Object.hasOwn(tabIcons, selectedTab) ? selectedTab : 'general');
const selectTab = tab => {
  activeTab.value = tab;
  const url = new URL(window.location.href);
  if (tab === 'general') url.searchParams.delete('section');
  else url.searchParams.set('section', tab);
  window.history.replaceState(window.history.state, '', url);
};
const navClass = id => [
  'flex items-center justify-between rounded-xl px-3 py-2 text-left transition',
  activeTab.value === id
    ? 'bg-emerald-800 text-white dark:bg-emerald-700'
    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800',
];

const formSnapshot = (form, omit = []) => {
  const data = { ...form.data() };
  omit.forEach(key => delete data[key]);
  return JSON.parse(JSON.stringify(data));
};

const portalAccessForm = useForm({
  locked_workspaces: [...(props.settings.portal_access?.locked_workspaces ?? [])],
});

function savePortalAccess() {
  if (!portalAccessForm.isDirty || portalAccessForm.processing) return;
  portalAccessForm.post(props.settingsMeta.portal_access_url, {
    preserveScroll: true,
    onSuccess: ({ props: next }) => {
      portalAccessForm.defaults('locked_workspaces', next.settings.portal_access.locked_workspaces);
      portalAccessForm.reset();
    },
  });
}

const generalForm = useForm({
  app_name: props.settings.general?.app_name ?? '',
  timezone: props.settings.general?.timezone ?? 'UTC',
  date_format: props.settings.general?.date_format ?? 'd/m/Y',
  locale: props.settings.general?.locale ?? 'en',
  default_page_size: props.settings.general?.default_page_size ?? 10,
  maintenance_enabled: props.settings.general?.maintenance_enabled ?? false,
  maintenance_message: props.settings.general?.maintenance_message ?? '',
  maintenance_expected_at: props.settings.general?.maintenance_expected_at ?? '',
  maintenance_games_enabled: props.settings.general?.maintenance_games_enabled ?? true,
  announcement_enabled: props.settings.general?.announcement_enabled ?? false,
  announcement_level: props.settings.general?.announcement_level ?? 'info',
  announcement_audience: props.settings.general?.announcement_audience ?? 'all',
  announcement_dismissible: props.settings.general?.announcement_dismissible ?? true,
  announcement_title: props.settings.general?.announcement_title ?? '',
  announcement_body: props.settings.general?.announcement_body ?? '',
  announcement_starts_at: props.settings.general?.announcement_starts_at ?? '',
  announcement_ends_at: props.settings.general?.announcement_ends_at ?? '',
  app_logo: null,
  app_logo_clear: false,
});

const generalInitial = ref(formSnapshot(generalForm, ['app_logo', 'app_logo_clear']));
const generalDirty = computed(() => Boolean(generalForm.app_logo || generalForm.app_logo_clear) || JSON.stringify(formSnapshot(generalForm, ['app_logo', 'app_logo_clear'])) !== JSON.stringify(generalInitial.value));
const announcementLevels = computed(() => Object.entries({ info: 'Information', success: 'Success', warning: 'Warning', critical: 'Critical' }).map(([value, label]) => ({ value, label: t(label) })));
const announcementAudiences = computed(() => Object.entries({ all: 'Everyone', portal: 'Signed-in portal', public: 'Public welcome page' }).map(([value, label]) => ({ value, label: t(label) })));
const logoInput = ref(null);
const logoObjectUrl = ref(null);
const logoFailed = ref(false);
const logoPreview = computed(() => generalForm.app_logo_clear ? null : logoObjectUrl.value || props.settingsMeta?.logo_url);
const logoDisplay = computed(() => (logoFailed.value ? null : logoPreview.value) || props.settingsMeta?.default_logo_url);

const resetLogoInput = () => {
  if (logoObjectUrl.value) URL.revokeObjectURL(logoObjectUrl.value);
  logoObjectUrl.value = null;
  logoFailed.value = false;
  if (logoInput.value) logoInput.value.value = '';
};

const handleLogoChange = event => {
  const file = event.target.files?.[0];
  if (!file) return;
  resetLogoInput();
  generalForm.clearErrors('app_logo');
  generalForm.app_logo = file;
  generalForm.app_logo_clear = false;
  logoObjectUrl.value = URL.createObjectURL(file);
};

const clearLogo = () => {
  generalForm.app_logo = null;
  generalForm.app_logo_clear = true;
  resetLogoInput();
};

const saveGeneral = () => {
  const shouldConfirm = generalForm.maintenance_enabled && !generalInitial.value.maintenance_enabled;
  const submit = () => {
    generalForm.post(resolveRoute('settings.general.update'), {
      forceFormData: true,
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => {
        generalInitial.value = formSnapshot(generalForm, ['app_logo', 'app_logo_clear']);
        generalForm.app_logo = null;
        generalForm.app_logo_clear = false;
        generalForm.defaults();
        resetLogoInput();
        pushToast('success', t('toasts.generalSaved'));
        setLocale(page.props.locale || generalForm.locale);
      },
      onError: () => {
        pushToast('error', t('toasts.generalFailed'));
      },
    });
  };

  if (shouldConfirm) {
    openConfirm('Enable maintenance mode?', 'This will put the system into maintenance mode.', submit);
  } else {
    submit();
  }
};

const resetGeneral = () => {
  generalForm.reset();
  generalForm.clearErrors();
  generalForm.app_logo = null;
  generalForm.app_logo_clear = false;
  generalInitial.value = formSnapshot(generalForm, ['app_logo', 'app_logo_clear']);
  resetLogoInput();
};

const securityForm = useForm({
  email_otp_enabled: features.value.email_verification && (props.settings.security?.email_otp_enabled ?? true),
  enforce_ip_restrictions: props.settings.security?.enforce_ip_restrictions ?? false,
  allow_superadmin_ip_bypass: props.settings.security?.allow_superadmin_ip_bypass ?? true,
  session_timeout_minutes: props.settings.security?.session_timeout_minutes ?? 30,
  max_login_attempts: props.settings.security?.max_login_attempts ?? 5,
  lockout_minutes: props.settings.security?.lockout_minutes ?? 15,
  password_min_length: props.settings.security?.password_min_length ?? 8,
  password_require_uppercase: props.settings.security?.password_require_uppercase ?? false,
  password_require_number: props.settings.security?.password_require_number ?? true,
  password_require_symbol: props.settings.security?.password_require_symbol ?? false,
  session_max_minutes: props.settings.security?.session_max_minutes ?? 0,
  impersonation_minutes: props.settings.security?.impersonation_minutes ?? 30,
  allow_impersonation: props.settings.security?.allow_impersonation ?? false,
  ip_allowlist: props.settings.security?.ip_allowlist ?? [],
  ip_blocklist: props.settings.security?.ip_blocklist ?? [],
  allowed_email_domains: props.settings.security?.allowed_email_domains ?? [],
});

const ipAllowlistText = ref(securityForm.ip_allowlist.join('\n'));
const ipBlocklistText = ref(securityForm.ip_blocklist.join('\n'));
const emailDomainsText = ref(securityForm.allowed_email_domains.join('\n'));

const securityInitial = ref(formSnapshot(securityForm));
const securityDirty = computed(() => JSON.stringify(formSnapshot(securityForm)) !== JSON.stringify(securityInitial.value));

const parseList = text => text.split(/\r?\n/).map(item => item.trim()).filter(Boolean);

const accessPolicySummary = computed(() => {
  const allowCount = parseList(ipAllowlistText.value).length;
  const blockCount = parseList(ipBlocklistText.value).length;
  const enforced = securityForm.enforce_ip_restrictions;
  const bypass = securityForm.allow_superadmin_ip_bypass;

  if (!features.value.ip_restrictions) {
    return t('settings.security.ipStoredOnly');
  }

  if (!enforced) {
    return `${t('settings.security.ipEnforcementOff')} ${t('settings.security.ipAllowlist')}: ${allowCount || t('common.none')}, ${t('settings.security.ipBlocklist')}: ${blockCount || t('common.none')}.`;
  }

  return `${t('settings.security.ipEnforcementOn')} ${t('settings.security.ipAllowlist')}: ${allowCount || t('common.none')}, ${t('settings.security.ipBlocklist')}: ${blockCount || t('common.none')}, ${t('settings.security.superadminBypass')}: ${bypass ? t('common.on') : t('common.off')}.`;
});

watch(ipAllowlistText, value => {
  securityForm.ip_allowlist = parseList(value);
});

watch(ipBlocklistText, value => {
  securityForm.ip_blocklist = parseList(value);
});

watch(emailDomainsText, value => {
  securityForm.allowed_email_domains = parseList(value);
});

const saveSecurity = () => {
  securityForm.transform(data => {
    const { email_otp_enabled, ...rest } = data;
    return email_otp_enabled === securityInitial.value.email_otp_enabled ? rest : data;
  }).post(resolveRoute('settings.security.update'), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      securityInitial.value = formSnapshot(securityForm);
      securityForm.defaults();
      pushToast('success', t('toasts.securitySaved'));
    },
    onError: () => {
      pushToast('error', t('toasts.securityFailed'));
    },
  });
};

const resetSecurity = () => {
  securityForm.reset();
  securityForm.clearErrors();
  ipAllowlistText.value = securityForm.ip_allowlist.join('\n');
  ipBlocklistText.value = securityForm.ip_blocklist.join('\n');
  emailDomainsText.value = securityForm.allowed_email_domains.join('\n');
  securityInitial.value = formSnapshot(securityForm);
};

const fieldErrors = (form, field) => Object.entries(form.errors).filter(([key]) => key === field || key.startsWith(field + '.'));
const notificationGroups = {
  ticket: { created: 'Created', assigned: 'Assigned', status_changed: 'Status changed', reminder: 'Deadline reminder', deadline_changed: 'Deadline changed' },
  task: { created: 'Created', assigned: 'Assigned', status_changed: 'Status changed', reminder: 'Deadline reminder' },
  project: { created: 'Created', status_changed: 'Status changed', reminder: 'Deadline reminder' },
};
const notificationKeys = Object.entries(notificationGroups).flatMap(([type, events]) => Object.keys(events).map(event => 'notify_' + type + '_' + event));
const notificationsForm = useForm({
  smtp_host: props.settings.notifications?.smtp_host ?? '',
  smtp_port: props.settings.notifications?.smtp_port ?? 587,
  smtp_username: props.settings.notifications?.smtp_username ?? '',
  smtp_password: '',
  smtp_password_clear: false,
  smtp_encryption: props.settings.notifications?.smtp_encryption ?? 'tls',
  smtp_from_address: props.settings.notifications?.smtp_from_address ?? '',
  smtp_from_name: props.settings.notifications?.smtp_from_name ?? '',
  ...Object.fromEntries(notificationKeys.map(key => [key, props.settings.notifications?.[key] ?? true])),
});

const notificationsInitial = ref(formSnapshot(notificationsForm));
const notificationsDirty = computed(
  () => JSON.stringify(formSnapshot(notificationsForm)) !== JSON.stringify(notificationsInitial.value)
);

const smtpPasswordSet = ref(Boolean(props.settingsMeta?.notifications?.secrets?.smtp_password));
const testEmailRecipient = ref('');
const smtpTesting = ref(false);

const clearSmtpPassword = () => {
  notificationsForm.smtp_password_clear = true;
  notificationsForm.smtp_password = '';
};

const saveNotifications = () => {
  notificationsForm.post(resolveRoute('settings.notifications.update'), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      const hasPassword = notificationsForm.smtp_password_clear
        ? false
        : (notificationsForm.smtp_password !== '' || smtpPasswordSet.value);
      smtpPasswordSet.value = hasPassword;
      notificationsForm.smtp_password = '';
      notificationsForm.smtp_password_clear = false;
      notificationsInitial.value = formSnapshot(notificationsForm);
      notificationsForm.defaults();
      pushToast('success', 'Notification settings saved.');
    },
    onError: () => {
      pushToast('error', 'Failed to save notification settings.');
    },
  });
};

const resetNotifications = () => {
  notificationsForm.reset();
  notificationsForm.clearErrors();
  notificationsForm.smtp_password = '';
  notificationsForm.smtp_password_clear = false;
  smtpPasswordSet.value = Boolean(props.settingsMeta?.notifications?.secrets?.smtp_password);
  notificationsInitial.value = formSnapshot(notificationsForm);
};

const sendTestEmail = async () => {
  smtpTesting.value = true;
  try {
    const response = await fetchWithActionFeedback(resolveRoute('settings.notifications.test'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: JSON.stringify({ recipient: testEmailRecipient.value || null }),
    });
    const payload = await response.json();
    if (!response.ok) {
      throw new Error(payload.message || 'SMTP test failed.');
    }
    pushToast('success', payload.message || 'Test email sent.');
  } catch (error) {
    pushToast('error', error.message || 'SMTP test failed.');
  } finally {
    smtpTesting.value = false;
  }
};

const defaultsForm = useForm({
  ticket_default_status: props.settings.defaults?.ticket_default_status ?? 'new',
  task_default_status: props.settings.defaults?.task_default_status ?? 'new',
  project_default_status: props.settings.defaults?.project_default_status ?? 'new',
  default_priority: props.settings.defaults?.default_priority ?? 'medium',
  default_sla_hours: props.settings.defaults?.default_sla_hours ?? 24,
  ticket_numbering_format: props.settings.defaults?.ticket_numbering_format ?? '',
  task_numbering_format: props.settings.defaults?.task_numbering_format ?? '',
  project_numbering_format: props.settings.defaults?.project_numbering_format ?? '',
  auto_assign_enabled: props.settings.defaults?.auto_assign_enabled ?? false,
  auto_assign_role: props.settings.defaults?.auto_assign_role ?? '',
  auto_assign_strategy: props.settings.defaults?.auto_assign_strategy ?? 'round_robin',
});

const numberPreview = value => {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: resolvedTimezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts();
  const date = Object.fromEntries(parts.map(part => [part.type, part.value]));
  return String(value || '').replace('{YYYY}', date.year).replace('{MM}', date.month).replace('{DD}', date.day).replace(/\{(#+)\}/, (_, digits) => '1'.padStart(digits.length, '0'));
};
const defaultsInitial = ref(formSnapshot(defaultsForm));
const defaultsDirty = computed(() => JSON.stringify(formSnapshot(defaultsForm)) !== JSON.stringify(defaultsInitial.value));

const saveDefaults = () => {
  defaultsForm.post(resolveRoute('settings.defaults.update'), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      defaultsInitial.value = formSnapshot(defaultsForm);
      defaultsForm.defaults();
      pushToast('success', 'Defaults saved.');
    },
    onError: () => {
      pushToast('error', 'Failed to save defaults.');
    },
  });
};

const resetDefaults = () => {
  defaultsForm.reset();
  defaultsForm.clearErrors();
  defaultsInitial.value = formSnapshot(defaultsForm);
};

const roleRows = ref((roleMatrix.value.roles ?? []).map(role => ({
  ...role,
  permissions: [...(role.permissions || [])],
})));
const exportRoleOptions = computed(() => [
  { label: uiText("All"), value: '' },
  ...(roleRows.value ?? []).map(role => ({
    label: role?.label ?? role?.name ?? 'Role',
    value: role?.name ?? role?.id ?? '',
  })),
]);

const selectedRoleId = ref(roleRows.value[0]?.id);
const selectedRole = computed(() => roleRows.value.find(role => role.id === selectedRoleId.value));
const permissionQuery = ref('');
const permissionGroups = computed(() => {
  const term = permissionQuery.value.toLowerCase();
  return roleMatrix.value.permissions.filter(item => (item.name + ' ' + item.label + ' ' + item.module).toLowerCase().includes(term)).reduce((groups, item) => {
    const key = item.module || 'Portal';
    (groups[key] ||= []).push(item);
    return groups;
  }, {});
});
const roleInitial = ref(JSON.stringify(roleRows.value.map(role => ({ id: role.id, permissions: role.permissions }))));
const rolesSaving = ref(false);
const rolesDirty = computed(() => JSON.stringify(roleRows.value.map(role => ({ id: role.id, permissions: role.permissions }))) !== roleInitial.value);

const togglePermission = (role, permission) => {
  if (role.permissions.includes(permission)) {
    role.permissions = role.permissions.filter(item => item !== permission);
  } else {
    role.permissions = [...role.permissions, permission];
  }
};

const saveRoles = () => {
  rolesSaving.value = true;
  router.post(resolveRoute('settings.roles.update'), { roles: roleRows.value.filter(role => !role.protected).map(role => ({ id: role.id, permissions: role.permissions })) }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      roleInitial.value = JSON.stringify(roleRows.value.map(role => ({ id: role.id, permissions: role.permissions })));
      pushToast('success', 'Role permissions saved.');
    },
    onError: () => {
      pushToast('error', 'Failed to save role permissions.');
    },
    onFinish: () => {
      rolesSaving.value = false;
    },
  });
};

const resetRoles = () => {
  roleRows.value = (roleMatrix.value.roles ?? []).map(role => ({
    ...role,
    permissions: [...(role.permissions || [])],
  }));
  roleInitial.value = JSON.stringify(roleRows.value.map(role => ({ id: role.id, permissions: role.permissions })));
};

const impersonateUserId = ref('');
const impersonationSearch = ref('');
const impersonationReason = ref('');
const impersonationUsers = ref([]);
const impersonationSearched = ref(false);
const impersonationBusy = ref(false);
async function findImpersonationUsers() {
  impersonationBusy.value = true;
  try {
    const endpoint = '/' + page.props.locale + '/dashboard/settings/impersonate/users';
    const { data } = await axios.get(endpoint, { params: { q: impersonationSearch.value } });
    impersonationUsers.value = data.data;
    impersonationSearched.value = true;
    impersonateUserId.value = '';
  } catch (error) {
    pushToast('error', error.response?.data?.message || uiText('Unable to find users.'));
  } finally {
    impersonationBusy.value = false;
  }
}
const startImpersonate = () => {
  const target = impersonationUsers.value.find(user => user.id === impersonateUserId.value);
  if (!target || !impersonationReason.value) return;
  openConfirm(uiText('Start impersonation'), target.name + ' · ' + target.email, async () => {
    impersonationBusy.value = true;
    try {
      const { data } = await axios.post(resolveRoute('settings.impersonate'), { user_id: target.id, reason: impersonationReason.value }, { headers: { Accept: 'application/json' } });
      window.location.assign(data.redirect);
    } catch (error) {
      pushToast('error', error.response?.data?.errors?.user_id?.[0] || error.response?.data?.message || uiText('Unable to start impersonation.'));
    } finally {
      impersonationBusy.value = false;
    }
  });
};

const exportForm = ref({
  type: 'tickets',
  format: 'xlsx',
  q: '',
  status: '',
  role: '',
  from: '',
  to: '',
  limit: 1000,
});
const runExport = () => {
  const { type, from, to, limit } = exportForm.value;
  if ((from && to && from > to) || !Number.isInteger(limit) || limit < 1 || limit > 5000) {
    pushToast('error', uiText('Check the date range and row limit.'));
    return;
  }
  const params = new URLSearchParams();
  Object.entries(exportForm.value).forEach(([key, value]) => {
    if ((key === 'role' && type !== 'users') || (key === 'status' && !['tickets', 'tasks', 'projects'].includes(type))) return;
    if (value !== '' && value !== null && value !== undefined) {
      params.set(key, value);
    }
  });
  const exportUrl = new URL(resolveRoute('settings.export'), window.location.origin);
  params.forEach((value, key) => exportUrl.searchParams.set(key, value));
  window.location.href = exportUrl.toString();
};

const healthLoading = ref(true);
const healthError = ref('');
const healthItems = ref([]);

const loadHealth = async () => {
  healthLoading.value = true;
  healthError.value = '';
  try {
    const response = await fetch(resolveRoute('settings.health'), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!response.ok) {
      throw new Error(uiText('Unable to load system diagnostics. Refresh or sign in again if your session has expired.'));
    }
    const data = await response.json();
    healthItems.value = [
      { label: uiText('App'), value: data.app_name },
      { label: 'Environment', value: data.environment },
      { label: 'Timezone', value: data.timezone },
      { label: 'Framework', value: data.framework_version },
      { label: 'PHP', value: data.php_version },
      { label: 'Queue connection', value: data.queue_connection },
      { label: 'Cache driver', value: data.cache_driver },
      { label: 'Storage driver', value: data.storage_driver },
      { label: 'Last deadline notifier run', value: formatDate(data.deadline_notifier_last_success) },
      { label: 'Checked at', value: formatDate(data.timestamp) },
      ...Object.entries(data.checks || {}).map(([key, check]) => ({
        label: key, status: check.status, details: check.details,
        value: uiText(({ ok: 'Operational', configured: 'Configured', error: 'Unavailable' })[check.status]) + ' · ' + check.duration_ms + ' ms',
      })),
    ];
  } catch (error) {
    healthError.value = error.message || 'Unable to load health info.';
  } finally {
    healthLoading.value = false;
  }
};

const systemActionLoading = ref(false);
const systemPolicy = computed(() => ({
  isProduction: features.value.environment === 'production',
  allowProduction: features.value.system_actions_in_production,
}));
const systemActionsDisabled = computed(() => systemPolicy.value.isProduction && !systemPolicy.value.allowProduction);

const confirmDialog = ref({
  open: false,
  title: '',
  message: '',
  confirm: null,
});

const openConfirm = (title, message, confirm) => {
  confirmDialog.value = { open: true, title, message, confirm };
};

const closeConfirm = () => {
  confirmDialog.value = { open: false, title: '', message: '', confirm: null };
};

const runConfirmDialog = async () => {
  const dialog = confirmDialog.value;
  await dialog.confirm?.();
  if (confirmDialog.value === dialog) closeConfirm();
};

const confirmSystemAction = action => {
  const firstTitle = action === 'clear' ? 'Clear caches?' : 'Rebuild application caches?';
  const firstMessage = action === 'clear'
    ? 'This will clear application caches.'
    : 'This will rebuild compiled application caches and may take time.';

  const secondTitle = action === 'clear' ? 'Confirm cache clear' : 'Confirm application cache rebuild';
  const secondMessage = 'Step 2 of 2: confirm this action for production.';

  const runConfirmed = () => runSystemAction(action, systemPolicy.value.isProduction);

  if (systemPolicy.value.isProduction) {
    openConfirm(firstTitle, firstMessage, () => {
      openConfirm(secondTitle, secondMessage, runConfirmed);
    });
    return;
  }

  openConfirm(firstTitle, firstMessage, runConfirmed);
};

const runSystemAction = async (action, confirmed = false) => {
  systemActionLoading.value = true;
  try {
    const endpoint = action === 'clear'
      ? resolveRoute('settings.system.clear-cache')
      : resolveRoute('settings.system.rebuild-index');
    const response = await fetchWithActionFeedback(endpoint, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ confirmed }),
    });
    const payload = await response.json();
    if (!response.ok) {
      throw new Error(payload.message || 'System action failed.');
    }
    pushToast('success', payload.message || 'System action completed.');
  } catch (error) {
    pushToast('error', error.message || 'System action failed.');
  } finally {
    systemActionLoading.value = false;
  }
};

const formatDate = value => {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString();
};

const toasts = ref([]);
const pushToast = (type, message) => {
  const id = `${Date.now()}-${Math.random()}`;
  toasts.value.push({ id, type, message });
  setTimeout(() => {
    toasts.value = toasts.value.filter(toast => toast.id !== id);
  }, 4000);
};

watch(
  () => page.props.flash,
  value => {
    if (!value) return;
    if (value.success) pushToast('success', value.success);
    if (value.error) pushToast('error', value.error);
  }
);

watch(activeTab, tab => {
  if (tab === 'data' && !healthItems.value.length) loadHealth();
}, { immediate: true });
onBeforeUnmount(() => {
  if (logoObjectUrl.value) URL.revokeObjectURL(logoObjectUrl.value);
});
</script>

<style scoped>
.role-button { display:grid; width:100%; text-align:left; gap:.15rem; padding:.7rem .8rem; border:1px solid #dce6ed; border-radius:.7rem; transition: background-color .18s, border-color .18s; }
.role-button:hover { border-color:#398d78; }
.permission-row:hover { background:#398d781c; }
@media (prefers-reduced-motion: no-preference) {
  .settings-enter { animation: settings-enter .25s ease-out both; }
  @keyframes settings-enter { from { opacity:0; transform:translateY(6px); } }
}
.role-button[aria-pressed=true] { border-color:#398d78; background:#e6f6ef; color:#174f44; }
.dark .role-button { border-color:#35465b; }
.dark .role-button[aria-pressed=true] { background:#204a44; color:#e3fff6; }
.role-button small { opacity:.8; }
.permission-search { max-width:17rem; }
.group-card { padding:1rem; border:1px solid #dce6ed; border-radius:.9rem; background:#f6f9fb; }
.dark .group-card { background:#1d293b; border-color:#35465b; }
button:disabled { opacity:.55; cursor:default; }
.settings-nav { align-self:start; }
.settings-shell section.rounded-2xl { border-radius:1.25rem; box-shadow:0 7px 25px #182c4109; }
@media(min-width:1024px) { .settings-nav { position:sticky; top:6rem; } }
.logo-edit { margin-top:.5rem; display:flex; align-items:center; gap:1rem; flex-wrap:wrap; }
.logo-preview { display:grid; width:10rem; height:4.75rem; place-items:center; padding:.55rem; background:#fff; border:1px dashed #a9b9c9; border-radius:.8rem; }
.logo-preview img { max-width:100%; max-height:3.6rem; object-fit:contain; }
.logo-edit input:focus-visible + div label { outline:2px solid #128067; outline-offset:3px; }
.notice-preview { display:flex; align-items:start; gap:.55rem; padding:.65rem; border-radius:.65rem; background:#dceffc; color:#194b72; }
.notice-preview[data-level=success] { background:#e0f8e9; color:#185b3c; }
.notice-preview[data-level=warning] { background:#fff2d6; color:#7b4a10; }
.notice-preview[data-level=critical] { background:#ffe5e8; color:#8d2336; }
.btn-ghost:hover,.btn-secondary:hover { border-color:#438e80; }
.dark .btn-ghost { color:#d7e4ef; }
.btn-download { padding:.55rem 1rem; border-radius:.75rem; background:#176651; color:#fff; font-size:.85rem; font-weight:700; }

.form-input {
  width: 100%;
  border-radius: 0.75rem;
  border: 1px solid rgba(148, 163, 184, 0.4);
  background: #fff;
  padding: 0.6rem 0.75rem;
  font-size: 0.875rem;
  color: #0f172a;
}

.dark .form-input {
  border-color: rgba(71, 85, 105, 0.7);
  background: rgba(15, 23, 42, 0.6);
  color: #e2e8f0;
}

.form-error {
  margin-top: 0.35rem;
  font-size: 0.75rem;
  color: #ef4444;
}

.btn-primary {
  border-radius: 999px;
  background: #2563eb;
  padding: 0.55rem 1.25rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #fff;
  transition: all 0.2s ease;
}

.btn-primary:hover {
  background: #1d4ed8;
}

.btn-primary:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.btn-secondary {
  border-radius: 999px;
  border: 1px solid #cbd5f5;
  padding: 0.55rem 1.25rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #1e40af;
  background: #eff6ff;
}

.btn-ghost {
  border-radius: 999px;
  border: 1px solid rgba(148, 163, 184, 0.3);
  padding: 0.5rem 1.1rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #475569;
}

.toast {
  pointer-events: auto;
  min-width: 220px;
  border-radius: 0.9rem;
  padding: 0.75rem 1rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #0f172a;
  background: #f1f5f9;
  box-shadow: 0 12px 24px -16px rgba(15, 23, 42, 0.4);
}

.toast.success {
  background: #dcfce7;
  color: #166534;
}

.toast.error {
  background: #fee2e2;
  color: #b91c1c;
}

.toast-enter-active,
.toast-leave-active {
  transition: all 0.25s ease;
}

.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(8px);
}
</style>
