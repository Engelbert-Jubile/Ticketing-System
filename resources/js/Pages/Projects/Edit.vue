<template>
  <div class="project-edit" :class="{ 'project-create': isCreate }">
    <div class="edit-shell">
      <header class="edit-header">
        <div class="edit-header__left">
          <div>
            <h1>{{ titleLabel }}</h1>
            <p class="edit-subtitle">{{ subtitleLabel }}</p>
          </div>
        </div>
        <aside v-if="!isCreate" class="edit-header__right">
          <StatusPill :status="form.status || 'new'" :label="statusDisplay" size="lg" />
          <StatusPill :status="project.status_id || 'status-id'" :label="`Status ID: ${project.status_id || '-'}`" size="sm" />
        </aside>
      </header>
    <DraftNotice v-if="isCreate" :draft="draft" />

      <form class="edit-form" novalidate @submit.prevent="handleSubmit">
        <WorkItemStepper :steps="steps" :current="currentStep" :disabled="form.processing || descriptionImageProcessing" @select="goToStep" />
        <section v-if="mountedSteps.overview" v-show="showStep('overview')" class="panel" :class="{ 'panel--inactive': !showStep('overview') }">
          <div class="panel-title">
            <div class="panel-icon primary">
              <span class="material-icons">fact_check</span>
            </div>
            <div>
              <h2>{{ $t("Informasi Utama") }}</h2>
              <p>{{ $t("Identitas project.") }}</p>
            </div>
          </div>
          <div class="panel-grid" :class="{ 'panel-grid--create': isCreate }">
            <div class="panel-field" :class="{ 'col-span-2': !isCreate }">
              <label for="project-title">{{ $t("Judul Project") }} <span class="text-rose-600" aria-hidden="true">*</span></label>
              <input id="project-title" v-model="form.title" type="text" maxlength="150" aria-required="true"
                :aria-invalid="Boolean(form.errors.title)" :aria-describedby="form.errors.title ? 'project-title-error' : undefined"
                :placeholder="$t(&quot;Contoh: Implementasi Dashboard Analytics&quot;)" />
              <p v-if="form.errors.title" id="project-title-error" role="alert" class="field-error">{{ form.errors.title }}</p>
            </div>
            <div class="panel-field">
              <label for="project-number">{{ $t("Nomor Project") }}</label>
              <input id="project-number" v-model="form.project_no" type="text" maxlength="20"
                :aria-describedby="isCreate ? 'project-number-hint' : undefined" />
              <p v-if="isCreate" id="project-number-hint" class="field-hint">{{ $t('Nomor dibuat otomatis jika dikosongkan.') }}</p>
              <p v-if="form.errors.project_no" class="field-error">{{ form.errors.project_no }}</p>
            </div>
            <div v-if="!isCreate" class="panel-field">
              <label>{{ $t("Status Workflow") }}</label>
              <FancySelect v-model="form.status" :options="workflowStatusSelectOptions" :disabled="statusLocked" />
              <p v-if="form.errors.status" class="field-error">{{ form.errors.status }}</p>
              <p v-if="statusLocked" class="field-hint">{{ $t("Status awal diset ke") }} {{ statusDefaultLabel }}.</p>
              <ul v-else-if="statusGuide" class="mt-1 list-disc space-y-0.5 pl-5 text-xs text-slate-500 dark:text-slate-400">
                <li>{{ statusGuide.agent }}</li>
                <li>{{ statusGuide.requester }}</li>
                <li>{{ statusGuide.admin }}</li>
              </ul>
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.timeline" v-show="showStep('timeline')" class="panel" :class="{ 'panel--inactive': !showStep('timeline') }">
          <div class="panel-title">
            <div class="panel-icon indigo">
              <span class="material-icons">schedule</span>
            </div>
            <div>
              <h2>{{ $t("Deskripsi & Timeline") }}</h2>
              <p>{{ $t("Isi narasi project serta tentukan rentang waktunya.") }}</p>
            </div>
          </div>
          <div class="panel-grid panel-grid--timeline">
            <div class="panel-field--full">
              <WorkItemDescriptionField v-model="form.description" :label="$t('Deskripsi Project')"
                :max-length="meta.descriptionMaxLength" :error="form.errors.description"
                @image-processing="descriptionImageProcessing = $event" @limit-change="descriptionOverLimit = $event" />
            </div>
            <div class="panel-field">
              <label>{{ $t("Mulai Project") }}</label>
              <DatePickerFlatpickr v-model="form.start_date" :config="isCreate ? dateConfig : dateTimeConfig" :placeholder="isCreate ? 'dd/mm/yyyy' : 'dd/mm/yyyy hh:mm'" />
              <p v-if="form.errors.start_date" class="field-error">{{ form.errors.start_date }}</p>
            </div>
            <div class="panel-field">
              <label>{{ $t('Tenggat Proyek') }}</label>
              <DatePickerFlatpickr v-model="form.end_date" :aria-label="$t('Tenggat Proyek')" :config="isCreate ? dateConfig : dateTimeConfig" :placeholder="isCreate ? 'dd/mm/yyyy' : 'dd/mm/yyyy hh:mm'" />
              <p v-if="form.errors.end_date" role="alert" class="field-error">{{ form.errors.end_date }}</p>
            </div>
            <div class="panel-field panel-field--full timeline-hint text-xs text-slate-400">
              {{ $t('Isi tenggat pada atau setelah tanggal mulai. Kosongkan jika jadwal belum ditentukan.') }}
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.team" v-show="showStep('team')" class="panel !overflow-visible relative z-30" :class="{ 'panel--inactive': !showStep('team') }">
          <div class="panel-title">
            <div class="panel-icon emerald">
              <span class="material-icons">groups</span>
            </div>
            <div>
              <h2>{{ $t("Tim Project") }}</h2>
              <p>{{ $t('Manage project assignees.') }}</p>
            </div>
          </div>
          <WorkItemAssignment v-if="isCreate" id="project" v-model:requester-id="form.requester_id"
            v-model:assigned-ids="projectAssignees" v-model:primary-id="projectPrimary"
            :users="userOptions" :unit-options="meta.unitOptions" :plant-options="meta.plantOptions"
            :can-select-requester="meta.canSelectRequester" :requester-label="meta.requesterLabel"
            :requester-title="$t('PIC / Penanggung Jawab')" :requester-prompt="$t('Pilih penanggung jawab')"
            :requester-error="form.errors.requester_id" :assigned-error="teamError" required />
          <template v-else>
            <p v-if="teamError" role="alert" class="field-error mb-4">{{ teamError }}</p>
            <div class="grid gap-6">
            <div ref="picCardRef" class="relative z-20 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t("Penanggung Jawab Utama") }}</p>
                  <p class="text-xs text-slate-400">{{ $t('Select the primary assignee from any Unit/Plant.') }}</p>
                </div>
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                  {{ picMembers.length ? $t(':count PIC dipilih', { count: picMembers.length }) : $t("Belum ada pilihan") }}
                </span>
              </div>
              <p class="mt-2 text-xs text-slate-400">{{ $t('Select a Unit/Plant to see its members.') }}</p>
              <div class="relative mt-3 w-full">
                <button
                  type="button"
                  class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-emerald-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                  :class="picDropdownOpen ? 'rounded-b-none border-emerald-400' : ''"
                  @click="togglePicDropdown"
                >
                  <div class="flex flex-1 flex-wrap gap-1.5">
                    <span
                      v-for="person in selectedPicDetails"
                      :key="`chip-pic-${person.id}`"
                      class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-white px-2 py-1 text-xs font-medium text-emerald-700 dark:border-emerald-500/40 dark:bg-slate-900/70 dark:text-emerald-200"
                    >
                      {{ person.label }}
                      <button type="button" class="text-slate-400 transition hover:text-rose-500" @click.stop="removeMemberEntry(person.member)">
                        <span class="material-icons text-[13px]">close</span>
                      </button>
                    </span>
                    <span v-if="!selectedPicDetails.length" class="text-xs font-normal text-slate-400">{{ $t("Belum ada PIC dipilih") }}</span>
                  </div>
                  <span class="material-icons text-base text-slate-400 transition duration-200" :class="picDropdownOpen ? 'rotate-180 text-emerald-500' : ''">expand_more</span>
                </button>
                <transition name="fade-scale">
                  <div
                    v-if="picDropdownOpen"
                    class="absolute left-0 right-0 top-full z-[9999] mt-2 w-full rounded-xl rounded-t-none border border-slate-200 bg-white p-3 shadow-2xl md:p-4 dark:border-slate-700 dark:bg-slate-900"
                    :class="picDropdownOpen ? 'border-emerald-400' : ''"
                  >
                    <AssignmentUnitFilter
                      v-slot="{ users: visibleUsers }"
                      :unit-options="meta.unitOptions"
                      :plant-options="meta.plantOptions"
                      :users="userOptions"
                      :missing-unit-label="unitPlaceholderLabel"
                      v-model="activePicUnit"
                      empty-text="Belum ada PIC pada unit ini."
                      emerald
                    >
                      <label
                        v-for="option in visibleUsers"
                        :key="`pic-option-${option.id}`"
                        class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm shadow-sm transition hover:border-emerald-400 dark:border-slate-700"
                      >
                        <div class="flex items-start gap-3">
                          <input
                            type="checkbox"
                            class="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            :checked="isPicSelected(option.id)"
                            @change="togglePicSelection(option.id)"
                          />
                          <div>
                            <p class="font-semibold text-slate-700 dark:text-slate-100">{{ option.label }}</p>
                            <p class="text-xs text-slate-400">{{ option.email || '—' }} · {{ option.unit || unitPlaceholderLabel }}</p>
                          </div>
                        </div>
                        <button
                          type="button"
                          class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase tracking-wide transition"
                          :class="picPrimary === normalizeSelectionId(option.id) ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-100' : 'text-slate-400 hover:text-emerald-500'"
                          @click.stop="setPicPrimary(option.id)"
                        >
                          {{ picPrimary === normalizeSelectionId(option.id) ? $t("Utama") : $t("Jadikan Utama") }}
                        </button>
                      </label>
                    </AssignmentUnitFilter>
                  </div>
                </transition>
              </div>
              <p class="mt-2 text-xs text-slate-400">
                {{ picMembers.length ? $t(':count PIC terhubung', { count: picMembers.length }) : $t("Belum ada PIC") }}
              </p>
              <div class="mt-4 space-y-3">
                <div
                  v-for="member in picMembers"
                  :key="`pic-member-${member.user_id || form.project_pics.indexOf(member)}`"
                  class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-3 dark:border-emerald-500/30 dark:bg-emerald-500/5"
                >
                  <div class="flex items-start justify-between gap-3">
                    <div>
                      <p class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ userInfo(member)?.label || $t("Anggota tidak dikenal") }}</p>
                      <p class="text-xs text-slate-400">
                        {{ userInfo(member)?.email || '—' }} · {{ userInfo(member)?.unit || unitPlaceholderLabel }}
                      </p>
                    </div>
                    <button type="button" class="text-rose-500 hover:text-rose-600" @click="removeMemberEntry(member)">
                      <span class="material-icons text-base">delete</span>
                    </button>
                  </div>
                  <label class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $t("Peran") }}</label>
                  <input
                    v-model="member.position"
                    type="text"
                    maxlength="30"
                    :aria-required="isCreate || undefined"
                    :aria-invalid="Boolean(projectPicError(member, 'position'))"
                    class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-200 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"
                    :placeholder="$t(&quot;Contoh: Project Manager&quot;)"
                  />
                  <p v-if="projectPicError(member, 'position')" class="mt-1 text-xs text-red-500">{{ projectPicError(member, 'position') }}</p>
                  <div class="mt-2 flex items-center justify-between text-xs text-slate-500">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-wide transition"
                      :class="member.is_primary ? 'border-emerald-500 bg-emerald-50 text-emerald-600 dark:border-emerald-300 dark:bg-emerald-500/10 dark:text-emerald-100' : 'border-slate-200 text-slate-500 hover:border-emerald-300 hover:text-emerald-600'"
                      @click="setPicPrimary(member.user_id)"
                    >
                      <span class="material-icons text-xs">verified_user</span>
                      {{ member.is_primary ? $t('PIC Utama') : $t("Jadikan Utama") }}
                    </button>
                  </div>
                </div>
                <p v-if="!picMembers.length" class="text-xs text-slate-400">{{ $t("Belum ada data.") }}</p>
              </div>
            </div>
          </div>
          <div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-700 dark:bg-slate-900/60">
            <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t("Ringkasan Pilihan") }}</h3>
            <div class="mt-3 grid gap-3">
              <div class="rounded-xl border border-emerald-200/60 bg-white p-3 dark:border-emerald-500/30 dark:bg-slate-900">
                <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-200">
                  <span class="material-icons text-base">verified_user</span>
                  <span>PIC ({{ selectedPicDetails.length }})</span>
                </div>
                <div class="flex flex-wrap gap-1">
                  <span
                    v-for="person in selectedPicDetails"
                    :key="`summary-pic-${person.id}`"
                    class="text-xs rounded-md border border-emerald-200 bg-white px-2 py-0.5 text-emerald-600 dark:border-emerald-400/40 dark:bg-slate-900 dark:text-emerald-100"
                  >
                    {{ person.label }}
                    <span v-if="person.member.position" class="text-slate-400"> · {{ person.member.position }}</span>
                  </span>
                  <span v-if="!selectedPicDetails.length" class="text-xs text-slate-400">{{ $t("Belum ada data") }}</span>
                </div>
              </div>
            </div>
          </div>
          <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
            {{ $t('Minimal satu PIC wajib dipilih untuk project.') }}
          </p>
          </template>
        </section>

        <section v-if="mountedSteps.team" v-show="showStep('team')" class="panel relative z-10 overflow-visible" :class="{ 'panel--inactive': !showStep('team') }">
          <div class="panel-title">
            <div class="panel-icon indigo">
              <span class="material-icons">playlist_add_check</span>
            </div>
            <div>
              <h2>{{ $t("Action Plan") }}</h2>
              <p>{{ $t("Daftar aktivitas utama project.") }}</p>
            </div>
            <button type="button" class="chip-action" @click="addAction">
              <span class="material-icons">add_circle</span>
              {{ $t("Tambah Action") }}
            </button>
          </div>

          <div v-if="!form.project_actions.length" class="empty-hint">
            {{ $t("Belum ada action. Tambahkan agar progress project tetap terpantau.") }}
          </div>
          <dl v-else class="mb-4 grid grid-cols-3 gap-2 rounded-xl bg-indigo-50 p-4 text-sm dark:bg-indigo-950/30">
            <div><dt>{{ $t('Aksi utama') }}</dt><dd class="font-semibold">{{ form.project_actions.length }}</dd></div>
            <div><dt>{{ $t('Sub Aksi') }}</dt><dd class="font-semibold">{{ actionPlan.subactions }}</dd></div>
            <div><dt>{{ $t('Aksi selesai') }}</dt><dd class="font-semibold">{{ actionPlan.completed }} / {{ form.project_actions.length }}</dd></div>
          </dl>

          <div class="stacked-list">
            <div v-for="(action, index) in form.project_actions" :key="index" class="space-y-4 rounded-2xl border border-slate-200 p-4 dark:border-slate-700 sm:p-5">
              <div class="flex flex-wrap justify-between gap-2">
                <h3 class="break-words font-semibold">{{ action.title?.trim() || `${$t('Aksi utama')} ${index + 1}` }}</h3>
                <button type="button" class="text-sm font-semibold text-rose-700 hover:underline dark:text-rose-300" @click="removeAction(index)">{{ $t('Hapus action') }}</button>
              </div>
              <ProjectActionFields v-model="form.project_actions[index]" :prefix="`project_actions.${index}`" :errors="form.errors"
                :statuses="statusSelectOptions" :pic-options="projectPicOptions" :date-config="dateTimeConfig" />
              <p v-if="outsideSchedule(action, form)" class="rounded-lg bg-amber-50 p-2 text-xs font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                {{ $t('Jadwal aksi berada di luar rentang proyek.') }}
              </p>
              <div class="space-y-3 border-t border-slate-200 pt-3 dark:border-slate-700">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <button type="button" class="chip-action" @click="addSubaction(action)">
                    <span class="material-icons" aria-hidden="true">add</span>{{ $t('Tambah sub-action') }}
                  </button>
                  <button v-if="action.subactions?.length" type="button"
                    class="text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    @click="action.progress = averageSubactionProgress(action)">
                    {{ $t('Pakai rerata progres subaksi (:count%)', { count: averageSubactionProgress(action) }) }}
                  </button>
                </div>
                <div v-for="(_, subIndex) in action.subactions" :key="subIndex" class="space-y-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/70 sm:p-4">
                  <div class="flex justify-between gap-2">
                    <h4 class="text-sm font-semibold">{{ $t('Sub-action') }} {{ subIndex + 1 }}</h4>
                    <button type="button" class="text-sm text-rose-700 hover:underline dark:text-rose-300" @click="action.subactions.splice(subIndex, 1)">{{ $t('Hapus') }}</button>
                  </div>
                  <ProjectActionFields v-model="action.subactions[subIndex]" :prefix="`project_actions.${index}.subactions.${subIndex}`"
                    :errors="form.errors" :statuses="statusSelectOptions" :pic-options="projectPicOptions" :date-config="dateTimeConfig" />
                  <p v-if="outsideSchedule(action.subactions[subIndex], action, true)" class="text-xs font-medium text-amber-800 dark:text-amber-200">
                    {{ $t('Jadwal subaksi berada di luar jadwal aksi utama.') }}
                  </p>
                </div>
              </div>
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.budget" v-show="showStep('budget')" class="panel" :class="{ 'panel--inactive': !showStep('budget') }">
          <div class="panel-title">
            <div class="panel-icon amber">
              <span class="material-icons">attach_money</span>
            </div>
            <div>
              <h2>{{ $t("Rincian Budget") }}</h2>
              <p>{{ $t("Catat estimasi dan realisasi biaya.") }}</p>
            </div>
            <button type="button" class="chip-action" @click="addCost">
              <span class="material-icons">add</span>
              {{ $t("Tambah Biaya") }}
            </button>
          </div>

          <div v-if="!form.project_costs.length" class="empty-hint">
            {{ $t("Tambahkan biaya untuk memonitor alokasi budget.") }}
          </div>
          <dl v-else class="mb-4 grid gap-3 rounded-xl bg-amber-50 p-4 text-sm dark:bg-amber-950/30 sm:grid-cols-3">
            <div>
              <dt>{{ $t('Total estimasi') }}</dt>
              <dd class="font-semibold">{{ formatBudget(budget.estimated) }}</dd>
            </div>
            <div>
              <dt>{{ $t('Total aktual') }}</dt>
              <dd class="font-semibold">{{ budget.reported ? formatBudget(budget.actual) : '—' }}</dd>
            </div>
            <div>
              <dt>{{ $t('Selisih item terealisasi') }}</dt>
              <dd class="font-semibold" :class="{ 'text-rose-700 dark:text-rose-300': budget.variance < 0 }">
                {{ budget.compared ? formatBudget(budget.variance) : '—' }}
              </dd>
            </div>
          </dl>
          <div v-if="budget.categories.length" class="mb-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
            <table class="w-full text-sm">
              <caption class="px-3 py-2 text-left font-semibold">{{ $t('Anggaran per kategori') }}</caption>
              <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                  <th scope="col" class="px-3 py-2 text-left">{{ $t('Kategori') }}</th>
                  <th scope="col" class="px-3 py-2 text-right">{{ $t('Estimasi') }}</th>
                  <th scope="col" class="px-3 py-2 text-right">{{ $t('Aktual') }}</th>
                  <th scope="col" class="px-3 py-2 text-right">{{ $t('Selisih item terealisasi') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                <tr v-for="category in budget.categories" :key="category.label">
                  <th scope="row" class="px-3 py-2 text-left font-medium">{{ category.label }}</th>
                  <td class="whitespace-nowrap px-3 py-2 text-right">{{ formatBudget(category.estimated) }}</td>
                  <td class="whitespace-nowrap px-3 py-2 text-right">{{ category.reported ? formatBudget(category.actual) : '—' }}</td>
                  <td class="whitespace-nowrap px-3 py-2 text-right" :class="{ 'font-semibold text-rose-700 dark:text-rose-300': category.variance < 0 }">
                    {{ category.compared ? formatBudget(category.variance) : '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="stacked-list">
            <div v-for="(cost, index) in form.project_costs" :key="`cost-${index}`" class="card-row overflow-visible">
              <div class="card-row__grid card-row__grid--two">
                <div class="panel-field">
                  <label>{{ $t("Item Biaya") }}</label>
                  <input v-model="cost.cost_item" type="text" maxlength="60" :placeholder="$t(&quot;Contoh: Hardware&quot;)" />
                  <p v-if="form.errors[`project_costs.${index}.cost_item`]" class="field-error">{{ form.errors[`project_costs.${index}.cost_item`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Kategori") }}</label>
                  <input v-model="cost.category" type="text" maxlength="60" :placeholder="$t(&quot;Contoh: Infrastruktur&quot;)" />
                  <p v-if="form.errors[`project_costs.${index}.category`]" class="field-error">{{ form.errors[`project_costs.${index}.category`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Estimasi") }} (IDR)</label>
                  <input v-model.number="cost.estimated_cost" type="number" min="0" :max="MAX_COST_VALUE" step="0.01" placeholder="0" />
                  <p v-if="form.errors[`project_costs.${index}.estimated_cost`]" class="field-error">{{ form.errors[`project_costs.${index}.estimated_cost`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Aktual") }} (IDR)</label>
                  <input v-model.number="cost.actual_cost" type="number" min="0" :max="MAX_COST_VALUE" step="0.01" :placeholder="$t('Belum ditentukan')" />
                  <p v-if="form.errors[`project_costs.${index}.actual_cost`]" class="field-error">{{ form.errors[`project_costs.${index}.actual_cost`] }}</p>
                  <p v-if="costDelta(cost) < 0" class="field-error">{{ $t('Melebihi estimasi sebesar :amount', { amount: formatBudget(-costDelta(cost)) }) }}</p>
                </div>
                <div class="panel-field col-span-2">
                  <label>{{ $t("Catatan") }}</label>
                  <textarea v-model="cost.notes" rows="2" :placeholder="$t(&quot;Catatan tambahan&quot;)"></textarea>
                  <p v-if="form.errors[`project_costs.${index}.notes`]" class="field-error">{{ form.errors[`project_costs.${index}.notes`] }}</p>
                </div>
              </div>
              <button type="button" class="card-remove" @click="removeCost(index)">
                <span class="material-icons">delete</span>
              </button>
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.budget" v-show="showStep('budget')" class="panel" :class="{ 'panel--inactive': !showStep('budget') }">
          <div class="panel-title">
            <div class="panel-icon rose">
              <span class="material-icons">warning_amber</span>
            </div>
            <div>
              <h2>{{ $t("Mitigasi Risiko") }}</h2>
              <p>{{ $t("Kelola risiko dan rencana mitigasinya.") }}</p>
            </div>
            <button type="button" class="chip-action" @click="addRisk">
              <span class="material-icons">add_alert</span>
              {{ $t("Tambah Risiko") }}
            </button>
          </div>

          <div v-if="!form.project_risks.length" class="empty-hint">
            {{ $t("Identifikasi risiko untuk mengurangi potensi kendala.") }}
          </div>
          <div v-else class="mb-4 flex flex-wrap gap-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-slate-800/70">
            <span>{{ $t('Risiko tinggi') }} <strong>{{ highRisks.length }}</strong></span>
            <span v-if="highRisksMissingMitigation" class="font-semibold text-amber-800 dark:text-amber-200">
              {{ $t(':count risiko tinggi perlu dilengkapi mitigasinya', { count: highRisksMissingMitigation }) }}
            </span>
          </div>

          <div class="stacked-list">
            <div v-for="(risk, index) in form.project_risks" :key="`risk-${index}`" class="card-row overflow-visible">
              <div class="card-row__grid card-row__grid--two">
                <div class="panel-field">
                  <label>{{ $t("Nama Risiko") }}</label>
                  <input v-model="risk.name" type="text" maxlength="60" :placeholder="$t(&quot;Contoh: Delay supplier&quot;)" />
                  <p v-if="form.errors[`project_risks.${index}.name`]" class="field-error">{{ form.errors[`project_risks.${index}.name`] }}</p>
                </div>
                <div class="panel-field">
                  <label>Status</label>
                  <FancySelect v-model="risk.status_id" :options="statusSelectOptions" />
                  <p class="mt-1 text-xs text-slate-400">{{ $t("Pilih status risiko.") }}</p>
                  <p v-if="form.errors[`project_risks.${index}.status_id`]" class="field-error">{{ form.errors[`project_risks.${index}.status_id`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Dampak") }}</label>
                  <FancySelect v-model="risk.impact" :options="riskImpactOptions" />
                  <p class="mt-1 text-xs text-slate-400">{{ $t("Pilih tingkat dampak risiko.") }}</p>
                  <p v-if="form.errors[`project_risks.${index}.impact`]" class="field-error">{{ form.errors[`project_risks.${index}.impact`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Kemungkinan") }}</label>
                  <FancySelect v-model="risk.likelihood" :options="riskLikelihoodOptions" />
                  <p class="mt-1 text-xs text-slate-400">{{ $t("Pilih kemungkinan terjadinya risiko.") }}</p>
                  <p v-if="form.errors[`project_risks.${index}.likelihood`]" class="field-error">{{ form.errors[`project_risks.${index}.likelihood`] }}</p>
                </div>
                <div class="panel-field col-span-2">
                  <p v-if="riskScore(risk)" class="w-fit rounded-lg px-2 py-1 text-xs font-semibold"
                    :class="riskScore(risk) >= 8 ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'">
                    {{ $t('Skor risiko') }} {{ riskScore(risk) }}/12 · {{ $t(riskLevel(riskScore(risk))) }}
                  </p>
                  <label>{{ $t("Deskripsi") }}</label>
                  <textarea v-model="risk.description" rows="2" :placeholder="$t(&quot;Jelaskan risiko&quot;)"></textarea>
                  <p v-if="form.errors[`project_risks.${index}.description`]" class="field-error">{{ form.errors[`project_risks.${index}.description`] }}</p>
                </div>
                <div class="panel-field col-span-2">
                  <label>{{ $t("Rencana Mitigasi") }}</label>
                  <textarea v-model="risk.mitigation_plan" rows="3" :placeholder="$t('Tulis pemicu, tindakan pencegahan, dan respons jika risiko terjadi.')"></textarea>
                  <p v-if="form.errors[`project_risks.${index}.mitigation_plan`]" class="field-error">{{ form.errors[`project_risks.${index}.mitigation_plan`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t('PIC mitigasi') }}</label>
                  <FancySelect v-model="risk.mitigation_owner_id" :options="projectPicOptions" :aria-label="$t('PIC mitigasi')" clear-on-reselect />
                  <p v-if="form.errors[`project_risks.${index}.mitigation_owner_id`]" class="field-error">{{ form.errors[`project_risks.${index}.mitigation_owner_id`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t('Target mitigasi') }}</label>
                  <DatePickerFlatpickr v-model="risk.mitigation_due_date" :config="projectDateConfig" :aria-label="$t('Target mitigasi')" />
                  <p v-if="form.errors[`project_risks.${index}.mitigation_due_date`]" class="field-error">{{ form.errors[`project_risks.${index}.mitigation_due_date`] }}</p>
                </div>
                <p v-if="riskScore(risk) >= 8 && !hasMitigation(risk)" class="col-span-2 text-xs font-medium text-amber-800 dark:text-amber-200">
                  {{ $t('Lengkapi rencana, PIC, dan target untuk risiko tinggi.') }}
                </p>
              </div>
              <button type="button" class="card-remove" @click="removeRisk(index)">
                <span class="material-icons">delete</span>
              </button>
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.deliverables" v-show="showStep('deliverables')" class="panel" :class="{ 'panel--inactive': !showStep('deliverables') }">
          <div class="panel-title">
            <div class="panel-icon teal">
              <span class="material-icons">task_alt</span>
            </div>
            <div>
              <h2>{{ $t("Deliverables") }}</h2>
              <p>{{ $t("Keluaran utama project dan status verifikasi.") }}</p>
            </div>
            <button type="button" class="chip-action" @click="addDeliverable">
              <span class="material-icons">playlist_add</span>
              {{ $t("Tambah Deliverable") }}
            </button>
          </div>

          <div v-if="!form.project_deliverables.length" class="empty-hint">
            {{ $t("Tambahkan deliverable untuk menandai output project.") }}
          </div>
          <dl v-else class="mb-4 grid gap-3 rounded-xl bg-teal-50 p-4 text-sm dark:bg-teal-950/30 sm:grid-cols-3">
            <div><dt>{{ $t('Menunggu verifikasi') }}</dt><dd class="font-semibold">{{ deliveryReview.waiting }}</dd></div>
            <div><dt>{{ $t('Terverifikasi') }}</dt><dd class="font-semibold">{{ deliveryReview.verified }}</dd></div>
            <div><dt>{{ $t('Melewati tenggat') }}</dt><dd class="font-semibold" :class="{ 'text-rose-700 dark:text-rose-300': deliveryReview.overdue }">{{ deliveryReview.overdue }}</dd></div>
          </dl>

          <div class="stacked-list">
            <div v-for="(deliverable, index) in form.project_deliverables" :key="`deliverable-${index}`" class="card-row overflow-visible">
              <div class="card-row__grid card-row__grid--two">
                <div class="panel-field col-span-2">
                  <p class="w-fit rounded-lg px-2 py-1 text-xs font-semibold"
                    :class="deliverablePhase(deliverable) === 'Melewati tenggat'
                      ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'
                      : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'">
                    {{ $t(deliverablePhase(deliverable)) }}
                  </p>
                  <label>{{ $t("Nama Deliverable") }}</label>
                  <input v-model="deliverable.name" type="text" maxlength="60" :placeholder="$t(&quot;Contoh: Dashboard Analytics&quot;)" />
                  <p v-if="form.errors[`project_deliverables.${index}.name`]" class="field-error">{{ form.errors[`project_deliverables.${index}.name`] }}</p>
                </div>
                <div class="panel-field">
                  <label>Status</label>
                  <FancySelect v-model="deliverable.status_id" :options="statusSelectOptions" />
                  <p class="mt-1 text-xs text-slate-400">{{ $t("Pilih status deliverable.") }}</p>
                  <p v-if="form.errors[`project_deliverables.${index}.status_id`]" class="field-error">{{ form.errors[`project_deliverables.${index}.status_id`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Verified By") }}</label>
                  <FancySelect v-model="deliverable.verifier_user_id" :options="verifierOptions" :aria-label="$t('Verified By')" clear-on-reselect />
                  <p class="mt-1 text-xs text-slate-400">{{ $t("Pilih pihak yang memverifikasi deliverable.") }}</p>
                  <p v-if="form.errors[`project_deliverables.${index}.verifier_user_id`]" class="field-error">{{ form.errors[`project_deliverables.${index}.verifier_user_id`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t('Target deliverable') }}</label>
                  <DatePickerFlatpickr v-model="deliverable.due_date" :config="projectDateConfig" :aria-label="$t('Target deliverable')" />
                  <p v-if="form.errors[`project_deliverables.${index}.due_date`]" class="field-error">{{ form.errors[`project_deliverables.${index}.due_date`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Selesai Pada") }}</label>
                  <DatePickerFlatpickr v-model="deliverable.completed_at" :config="dateTimeConfig" placeholder="dd/mm/yyyy HH:mm" />
                  <p v-if="form.errors[`project_deliverables.${index}.completed_at`]" class="field-error">{{ form.errors[`project_deliverables.${index}.completed_at`] }}</p>
                </div>
                <div class="panel-field">
                  <label>{{ $t("Terverifikasi Pada") }}</label>
                  <DatePickerFlatpickr v-model="deliverable.verified_at" :config="dateTimeConfig" placeholder="dd/mm/yyyy HH:mm" />
                  <p v-if="form.errors[`project_deliverables.${index}.verified_at`]" class="field-error">{{ form.errors[`project_deliverables.${index}.verified_at`] }}</p>
                </div>
                <div class="panel-field col-span-2">
                  <label>{{ $t("Deskripsi") }}</label>
                  <textarea v-model="deliverable.description" rows="2" :placeholder="$t(&quot;Detail deliverable&quot;)"></textarea>
                  <p v-if="form.errors[`project_deliverables.${index}.description`]" class="field-error">{{ form.errors[`project_deliverables.${index}.description`] }}</p>
                </div>
                <div class="panel-field col-span-2">
                  <label>{{ $t('Kriteria penerimaan') }}</label>
                  <textarea v-model="deliverable.acceptance_criteria" rows="3" maxlength="2000" :placeholder="$t('Tulis kriteria yang akan diperiksa sebelum deliverable diterima.')"></textarea>
                  <p v-if="form.errors[`project_deliverables.${index}.acceptance_criteria`]" class="field-error">{{ form.errors[`project_deliverables.${index}.acceptance_criteria`] }}</p>
                </div>
              </div>
              <button type="button" class="card-remove" @click="removeDeliverable(index)">
                <span class="material-icons">delete</span>
              </button>
            </div>
          </div>
        </section>

        <section v-if="mountedSteps.deliverables" v-show="showStep('deliverables')" class="panel" :class="{ 'panel--inactive': !showStep('deliverables') }">
          <div class="panel-title">
            <div class="panel-icon slate">
              <span class="material-icons">attach_file</span>
            </div>
            <div>
              <h2>{{ $t("Lampiran") }}</h2>
              <p>{{ $t("Unggah dokumen pendukung project.") }}</p>
            </div>
            <label class="toggle">
              <input v-model="showUploader" type="checkbox" />
              <span>{{ $t("Tambahkan lampiran baru") }}</span>
            </label>
          </div>


          <transition name="fade">
            <div v-show="showUploader" class="attachment-uploader space-y-3">
              <div class="space-y-2">
                <div>
                  <label class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $t("Jenis File") }}</label>
                  <FancySelect v-model="selectedAttachmentFilter" :options="attachmentFilterSelectOptions" class="mt-1" />
                  <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ attachmentFilterHint }}</p>
                </div>
                <div>
                  <FileUploaderPond
                    ref="uploaderRef"
                    multiple
                    :accepted-file-types="attachmentMimeTypes"
                    :allowed-extensions="attachmentAllowedExtensions"
                    :disabled="uploaderDisabled"
                    @uploaded="handleUploaded"
                    @removed="handleRemoved"
                    @error="handleUploadError"
                  />
                  <div class="mt-2 flex flex-wrap items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                    <span>{{ attachmentIds.length ? attachmentIds.length + ' file siap dikirim' : $t("Belum ada file siap dikirim") }}</span>
                    <button
                      v-if="attachmentIds.length"
                      type="button"
                      class="text-indigo-600 hover:underline dark:text-indigo-400"
                      @click="clearNewAttachments"
                    >
                      {{ $t("Bersihkan Lampiran") }}
                    </button>
                  </div>
                </div>
              </div>
              <p v-if="uploaderDisabled" class="field-hint text-amber-600">{{ $t("Pilih jenis file untuk mengaktifkan unggahan.") }}</p>
              <p v-if="uploadError" class="field-error">{{ uploadError }}</p>
              <p v-if="form.errors.attachments" class="field-error">{{ form.errors.attachments }}</p>
            </div>
          </transition>

          <div v-if="existingAttachments.length" class="attachment-list">
            <header>{{ $t("Lampiran Saat Ini") }}</header>
            <ul>
              <li v-for="item in existingAttachments" :key="item.id">
                <div>
                  <strong>{{ item.name }}</strong>
                  <span v-if="item.size" class="size">({{ formatSize(item.size) }})</span>
                </div>
                <div class="attachment-actions">
                  <a :href="item.view_url" target="_blank">{{ $t("Lihat") }}</a>
                  <a :href="item.download_url">{{ $t("Unduh") }}</a>
                  <button type="button" @click="removeExistingAttachment(item)">{{ $t("Hapus") }}</button>
                </div>
              </li>
            </ul>
          </div>
        </section>

        <section v-if="isCreate && isLastStep" class="panel" aria-labelledby="project-summary">
          <h2 id="project-summary" class="text-base font-semibold">{{ $t('Ringkasan Project') }}</h2>
          <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt class="font-semibold">{{ $t('Judul Project') }}</dt>
              <dd class="break-words">{{ form.title.trim() || '—' }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Nomor Project') }}</dt>
              <dd>{{ form.project_no?.trim() || $t('Dibuat otomatis') }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Jadwal Proyek') }}</dt>
              <dd>{{ form.start_date || '—' }} → {{ form.end_date || '—' }}</dd>
            </div>
            <div>
              <dt class="font-semibold">PIC</dt>
              <dd class="break-words">{{ selectedPicDetails.map(person => person.label).join(', ') || '—' }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Aksi utama') }}</dt>
              <dd>{{ form.project_actions.length }} · {{ $t('Sub Aksi') }} {{ actionPlan.subactions }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Total estimasi') }}</dt>
              <dd>{{ form.project_costs.length ? formatBudget(budget.estimated) : '—' }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Risiko tinggi') }}</dt>
              <dd>{{ highRisks.length }} / {{ form.project_risks.length }}</dd>
            </div>
            <div>
              <dt class="font-semibold">{{ $t('Deliverables') }}</dt>
              <dd>{{ form.project_deliverables.length }} · {{ $t('Terverifikasi') }} {{ deliveryReview.verified }}</dd>
            </div>
          </dl>
        </section>

        <footer class="edit-actions">
          <button v-if="currentStep > 0" type="button" class="btn-secondary mr-auto" :disabled="form.processing" @click="goToStep(currentStep - 1)">
            <span class="material-icons" aria-hidden="true">arrow_back</span>
            {{ $t('Sebelumnya') }}
          </button>
          <Link :href="meta.backUrl || route('projects.report')" class="btn-secondary">
            <span class="material-icons">close</span>
            {{ $t("Batal") }}
          </Link>
          <SaveButton v-if="isLastStep" type="submit" :processing="form.processing" :disabled="descriptionImageProcessing">
            {{ primaryButtonLabel }}
          </SaveButton>
          <button v-else type="submit" class="btn-filter-apply inline-flex items-center gap-2" :disabled="form.processing || descriptionImageProcessing">
            <span class="material-icons" v-if="form.processing">hourglass_top</span>
            <span class="material-icons" v-else>{{ primaryButtonIcon }}</span>
            {{ primaryButtonLabel }}
          </button>
        </footer>
      </form>
    </div>
  </div>
</template>

<script setup>
import { translateUi as uiText, uiLocale } from '../../i18n'

import { useFormDraft } from '@/composables/useFormDraft';
import DraftNotice from '@/Components/DraftNotice.vue';
import StatusPill from '@/Components/StatusPill.vue';
import WorkItemStepper from '@/Components/WorkItemStepper.vue';
import WorkItemAssignment from '@/Components/WorkItemAssignment.vue';
import WorkItemDescriptionField from '@/Components/WorkItemDescriptionField.vue';
import ProjectActionFields from '@/Components/ProjectActionFields.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import DatePickerFlatpickr from '@/Components/DatePickerFlatpickr.vue';
import FileUploaderPond from '@/Components/FileUploaderPond.vue';
import FancySelect from '@/Components/FancySelect.vue';
import AssignmentUnitFilter from '@/Components/AssignmentUnitFilter.vue';
import { localizedAttachmentFilterOptions } from '@/utils/attachmentFilters';

const props = defineProps({
  project: { type: Object, required: true },
  options: { type: Object, required: true },
  meta: { type: Object, required: true },
});

const steps = [
  { key: 'overview', label: 'Informasi Utama' },
  { key: 'timeline', label: 'Deskripsi & Timeline' },
  { key: 'team', label: 'Tim & Rencana Aksi' },
  { key: 'budget', label: 'Anggaran & Risiko' },
  { key: 'deliverables', label: 'Deliverables & Lampiran' },
];

const stepFieldPrefixes = {
  overview: ['title', 'project_no', 'status'],
  timeline: ['description', 'start_date', 'end_date'],
  team: ['requester_id', 'project_pics', 'project_actions'],
  budget: ['project_costs', 'project_risks'],
  deliverables: ['project_deliverables', 'attachments'],
};

const isoDatePattern = /^\d{4}-\d{2}-\d{2}$/;
const isoDateTimePattern = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/;
const localeDatePattern = /^\d{2}\/\d{2}\/\d{4}$/;
const localeDateTimePattern = /^\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}$/;
const MAX_COST_VALUE = 999999999999.99;

function toIsoDate(value) {
  if (!value) return null;
  if (value instanceof Date && !Number.isNaN(value.getTime())) {
    return value.toISOString().slice(0, 10);
  }
  const raw = String(value).trim();
  if (!raw) return null;
  if (isoDatePattern.test(raw)) {
    return raw;
  }
  if (isoDateTimePattern.test(raw)) {
    return raw.slice(0, 10);
  }
  if (localeDatePattern.test(raw)) {
    const [day, month, year] = raw.split('/');
    return `${year}-${month}-${day}`;
  }
  const parsed = new Date(raw);
  if (!Number.isNaN(parsed.getTime())) {
    return parsed.toISOString().slice(0, 10);
  }
  return raw;
}

function toIsoDateTime(value) {
  if (!value) return null;
  if (value instanceof Date && !Number.isNaN(value.getTime())) {
    return value.toISOString().replace('T', ' ').slice(0, 16);
  }
  const raw = String(value).trim();
  if (!raw) return null;
  if (localeDateTimePattern.test(raw)) {
    const [datePart, timePart] = raw.split(/\s+/);
    const [day, month, year] = datePart.split('/');
    return `${year}-${month}-${day} ${timePart}`;
  }
  if (localeDatePattern.test(raw)) {
    const [day, month, year] = raw.split('/');
    return `${year}-${month}-${day} 00:00`;
  }
  if (isoDateTimePattern.test(raw)) {
    return raw.replace('T', ' ').slice(0, 16);
  }
  if (isoDatePattern.test(raw)) {
    return `${raw} 00:00`;
  }
  const parsed = new Date(raw);
  if (!Number.isNaN(parsed.getTime())) {
    return parsed.toISOString().replace('T', ' ').slice(0, 16);
  }
  return raw;
}

const statusCatalog = computed(() => props.options.statuses || []);
const workflowStatusOptions = computed(() => props.options.workflow_statuses || []);
const statusSelectOptions = computed(() => statusCatalog.value.map(status => ({
  value: status.id,
  label: status.name ?? status.label ?? String(status.id ?? 'Status'),
  disabled: status.disabled,
})));
const riskImpactOptions = computed(() => (props.options?.impact ?? []).map(option => ({
  value: option,
  label: capitalize(option),
})));
const riskLikelihoodOptions = computed(() => (props.options?.likelihood ?? []).map(option => ({
  value: option,
  label: formatLikelihood(option),
})));
const mode = computed(() => String(props.meta?.mode ?? 'edit'));
const isCreate = computed(() => mode.value === 'create');

const currentStep = ref(0);
const currentStepKey = computed(() => steps[currentStep.value].key);
const isLastStep = computed(() => currentStep.value === steps.length - 1);

const mountedSteps = ref({
  [steps[currentStep.value].key]: true,
});

function ensureStepMounted(key) {
  if (!mountedSteps.value[key]) {
    mountedSteps.value[key] = true;
  }
}

const titleLabel = computed(() => (isCreate.value ? uiText('nav.createProject') : uiText('Edit Project')));
const subtitleLabel = computed(() => (
  isCreate.value
    ? uiText("Lengkapi informasi project baru sebelum dipublikasikan.")
    : uiText('Perbarui informasi project tanpa meninggalkan tampilan Inertia.')
));
const submitButtonLabel = computed(() => (isCreate.value ? uiText("Simpan Project") : uiText("Simpan Perubahan")));
const primaryButtonLabel = computed(() => (isLastStep.value ? submitButtonLabel.value : uiText('Lanjut')));
const primaryButtonIcon = computed(() => (isLastStep.value ? 'save' : 'arrow_forward'));
const statusGuide = computed(() => props.meta?.statusGuide ?? null);
const statusLocked = computed(() => Boolean(props.meta?.lockStatus));
const statusDefaultLabel = computed(() => {
  const candidateId = props.project.status ?? workflowStatusOptions.value[0]?.id ?? 'new';
  const option = workflowStatusOptions.value.find(entry => entry.id === candidateId);
  return option?.name ?? props.project.status_label ?? 'Status default';
});

const submitUrl = computed(() => props.meta?.submitUrl ?? route('projects.update', props.project.id));
const submitMethod = computed(() => String(props.meta?.submitMethod ?? (isCreate.value ? 'post' : 'put')).toLowerCase());

const ROLE_AGENT = 'agent';
const ROLE_PIC = 'pic';

const normalizeRole = value => (value === ROLE_AGENT ? ROLE_AGENT : ROLE_PIC);
const normalizeSelectionId = value => {
  if (typeof value === 'number' && Number.isFinite(value)) {
    return value;
  }
  if (typeof value === 'string' && value.trim() !== '' && !Number.isNaN(Number(value))) {
    return Number(value);
  }
  return null;
};

function createMember(role = ROLE_PIC) {
  return {
    user_id: null,
    position: '',
    role_type: normalizeRole(role),
    is_primary: false,
  };
}

function normalizeMember(item) {
  if (!item) {
    return createMember();
  }

  return {
    user_id: item.user_id ?? null,
    position: item.position ?? '',
    role_type: normalizeRole(item.role_type),
    is_primary: Boolean(item.is_primary),
  };
}

function enforcePrimary(list, role) {
  const targetRole = normalizeRole(role);
  const members = list.filter(member => normalizeRole(member.role_type) === targetRole);
  if (!members.length) {
    return;
  }

  let primaryFound = false;
  members.forEach(member => {
    member.role_type = normalizeRole(member.role_type);
    if (member.is_primary) {
      if (primaryFound) {
        member.is_primary = false;
      } else {
        primaryFound = true;
      }
    }
  });

  if (!members.some(member => member.is_primary)) {
    members[0].is_primary = true;
  }
}

const initialTeamMembers = props.project.pics?.length
  ? props.project.pics.map(normalizeMember).filter(member => isCreate.value || member.role_type === ROLE_PIC)
  : [];

enforcePrimary(initialTeamMembers, ROLE_AGENT);
enforcePrimary(initialTeamMembers, ROLE_PIC);

const form = useForm({
  ...(isCreate.value ? { requester_id: props.meta.requesterId ?? null } : { update_pic_only: true }),
  title: props.project.title ?? '',
  project_no: props.project.project_no ?? '',
  status: props.project.status ?? workflowStatusOptions.value[0]?.id ?? 'new',
  description: props.project.description ?? '',
  start_date: props.project.start_date ?? null,
  end_date: props.project.end_date ?? null,
  project_pics: initialTeamMembers,
  project_actions: props.project.actions?.length
    ? props.project.actions.map(item => ({
        ...actionFields(item),
        subactions: (item.subactions ?? []).map(actionFields),
      }))
    : [],
  project_costs: props.project.costs?.length
    ? props.project.costs.map(item => ({
        cost_item: item.cost_item ?? '',
        category: item.category ?? '',
        estimated_cost: item.estimated_cost ?? null,
        actual_cost: item.actual_cost ?? null,
        notes: item.notes ?? '',
      }))
    : [],
  project_risks: props.project.risks?.length
    ? props.project.risks.map(item => ({
        name: item.name ?? '',
        status_id: item.status_id ?? null,
        impact: item.impact ?? null,
        likelihood: item.likelihood ?? null,
        description: item.description ?? '',
        mitigation_plan: item.mitigation_plan ?? '',
        mitigation_owner_id: item.mitigation_owner_id ?? null,
        mitigation_due_date: item.mitigation_due_date ?? null,
      }))
    : [],
  project_deliverables: props.project.deliverables?.length
    ? props.project.deliverables.map(item => ({
        name: item.name ?? '',
        status_id: item.status_id ?? null,
        verified_by: item.verified_by ?? null,
        verifier_user_id: item.verifier_user_id ?? null,
        due_date: item.due_date ?? null,
        acceptance_criteria: item.acceptance_criteria ?? '',
        completed_at: item.completed_at ?? null,
        verified_at: item.verified_at ?? null,
        description: item.description ?? '',
      }))
    : [],
  attachments: [],
  from: props.meta.backUrl ?? null,
});
const draft = useFormDraft(form, 'project', ['title', 'project_no', 'description', 'start_date', 'end_date', 'project_actions',
  'project_costs', 'project_risks', 'project_deliverables'], isCreate.value);

const actionPlan = computed(() => ({
  subactions: form.project_actions.reduce((count, action) => count + (action.subactions?.length ?? 0), 0),
  completed: form.project_actions.filter(action => Number(action.progress) === 100).length,
}));

function averageSubactionProgress(action) {
  const subactions = action.subactions ?? [];
  if (!subactions.length) return 0;
  const total = subactions.reduce((sum, subaction) => sum + Math.min(100, Math.max(0, Number(subaction.progress) || 0)), 0);
  return Math.round(total / subactions.length);
}

function outsideSchedule(item, schedule, includeTime = false) {
  const normalize = includeTime ? toIsoDateTime : toIsoDate;
  const start = normalize(schedule.start_date);
  const end = normalize(schedule.end_date);
  return [normalize(item.start_date), normalize(item.end_date)]
    .some(date => date && ((start && date < start) || (end && date > end)));
}

const toCents = value => Math.round((Number(value) || 0) * 100);
const costHasActual = cost => cost.actual_cost != null && cost.actual_cost !== '';
const costHasEstimate = cost => cost.estimated_cost != null && cost.estimated_cost !== '';
const costDelta = cost => costHasActual(cost) && costHasEstimate(cost)
  ? (toCents(cost.estimated_cost) - toCents(cost.actual_cost)) / 100
  : null;
const emptyBudget = () => ({ estimated: 0, actual: 0, variance: 0, reported: 0, compared: 0 });

const budget = computed(() => {
  const totals = emptyBudget();
  const categories = new Map();

  for (const cost of form.project_costs) {
    const label = cost.category?.trim() || uiText('Tanpa kategori');
    const key = label.toLocaleLowerCase(uiLocale.value);
    if (!categories.has(key)) categories.set(key, { label, ...emptyBudget() });
    const category = categories.get(key);
    const estimate = toCents(cost.estimated_cost);
    const delta = costDelta(cost);
    for (const summary of [category, totals]) {
      summary.estimated += estimate;
      if (costHasActual(cost)) {
        const actual = toCents(cost.actual_cost);
        summary.actual += actual;
        summary.reported++;
      }
      if (delta != null) {
        summary.variance += toCents(delta);
        summary.compared++;
      }
    }
  }
  const amounts = entry => ({ ...entry, estimated: entry.estimated / 100, actual: entry.actual / 100, variance: entry.variance / 100 });
  return { ...amounts(totals), categories: [...categories.values()].map(amounts) };
});
const budgetFormatter = computed(() => new Intl.NumberFormat(uiLocale.value, {
  style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2,
}));
const formatBudget = value => budgetFormatter.value.format(value);

const impactRank = { low: 1, medium: 2, high: 3 };
const likelihoodRank = { rare: 1, possible: 2, likely: 3, almost_certain: 4 };
const riskScore = risk => (impactRank[risk.impact] ?? 0) * (likelihoodRank[risk.likelihood] ?? 0);
const riskLevel = score => score <= 3 ? 'Low' : score <= 6 ? 'Medium' : 'High';
const hasMitigation = risk => Boolean(risk.mitigation_plan?.trim() && risk.mitigation_owner_id && risk.mitigation_due_date);
const highRisks = computed(() => form.project_risks.filter(risk => riskScore(risk) > 6));
const highRisksMissingMitigation = computed(() => highRisks.value.filter(risk => !hasMitigation(risk)).length);

function deliverablePhase(deliverable) {
  if (deliverable.verified_at) return 'Terverifikasi';
  if (deliverable.completed_at) return 'Menunggu verifikasi';
  const deadline = toIsoDate(deliverable.due_date);
  if (!deadline) return 'Tenggat belum diisi';
  return props.meta.today && deadline < props.meta.today ? 'Melewati tenggat' : 'Terjadwal';
}

const deliveryReview = computed(() => {
  const phases = form.project_deliverables.map(deliverablePhase);
  return {
    waiting: phases.filter(phase => phase === 'Menunggu verifikasi').length,
    verified: phases.filter(phase => phase === 'Terverifikasi').length,
    overdue: phases.filter(phase => phase === 'Melewati tenggat').length,
  };
});

const allowedStatusValues = computed(() => (Array.isArray(props.meta?.allowedStatuses) ? props.meta.allowedStatuses : []));
const filteredWorkflowStatuses = computed(() => {
  let baseOptions = workflowStatusOptions.value || [];
  // Hilangkan opsi New pada edit, kecuali status saat ini New (tampilkan sebagai terkunci)
  if (!isCreate.value && form.status !== 'new') {
    baseOptions = baseOptions.filter(option => option.id !== 'new');
  } else if (!isCreate.value && form.status === 'new' && !baseOptions.some(opt => opt.id === 'new')) {
    baseOptions = [{ id: 'new', name: 'New', disabled: true }, ...baseOptions];
  }
  if (!allowedStatusValues.value.length) {
    return baseOptions;
  }
  const allowedSet = new Set([
    ...allowedStatusValues.value,
    form.status ?? null,
  ].filter(Boolean));
  const filtered = baseOptions.filter(option => allowedSet.has(option.id));

  const finalOptions = filtered.length ? filtered : baseOptions;
  return finalOptions.map(option => {
    const isLockedNew = !isCreate.value && option.id === 'new';
    return {
      ...option,
      disabled: option.disabled || isLockedNew,
      name: isLockedNew ? uiText("New") : option.name,
    };
  });
});
const workflowStatusSelectOptions = computed(() => filteredWorkflowStatuses.value.map(option => ({
  value: option.id,
  label: option.name ?? option.label ?? String(option.id ?? 'Status'),
  disabled: option.disabled,
})));

const statusDisplay = computed(() => {
  if (props.project.status_label && form.status === (props.project.status ?? form.status)) {
    return props.project.status_label;
  }

  const option = workflowStatusOptions.value.find(entry => entry.id === form.status);
  if (option?.name) {
    return option.name;
  }

  return props.project.status_label || 'Status Project';
});

const teamError = computed(() => form.errors?.project_pics ?? '');
const userLookup = computed(() => {
  const registry = new Map();
  (props.options.users || []).forEach(user => {
    if (user?.id) {
      registry.set(user.id, user);
    }
  });

  return registry;
});

function userInfo(member) {
  if (!member?.user_id) {
    return null;
  }

  return userLookup.value.get(member.user_id) ?? null;
}

const unitPlaceholderLabel = uiText("Unit Tidak Tersedia");
const userOptions = computed(() => props.options.users || []);
const picCardRef = ref(null);
const picDropdownOpen = ref(false);
const activePicUnit = ref('');

const teamInitialized = ref(false);

function initTeamSideEffects() {
  if (teamInitialized.value) return;
  teamInitialized.value = true;

  document.addEventListener('mousedown', handleTeamClickOutside);
  document.addEventListener('keydown', handleTeamKeydown, true);
}

watch(
  () => mountedSteps.value.team,
  enabled => {
    if (enabled) {
      initTeamSideEffects();
    }
  },
  { immediate: true }
);

const picMembers = computed(() => form.project_pics.filter(member => normalizeRole(member.role_type) === ROLE_PIC));
const projectAssignees = computed({
  get: () => picMembers.value.map(member => member.user_id).filter(Boolean),
  set: ids => {
    const byId = new Map(picMembers.value.map(member => [member.user_id, member]));
    form.project_pics = ids.map(id => byId.get(id) ?? { user_id: id, position: 'PIC', role_type: ROLE_PIC, is_primary: false });
    ensurePrimary(ROLE_PIC);
    form.clearErrors('project_pics');
  },
});
const projectPrimary = computed({ get: () => picPrimary.value, set: id => setPicPrimary(id) });

const picPrimary = computed(() => {
  const entry = picMembers.value.find(member => member.is_primary);
  return normalizeSelectionId(entry?.user_id) ?? null;
});

const selectedPicDetails = computed(() => picMembers.value
  .map(member => {
    const info = userLookup.value.get(member.user_id);
    if (!info) {
      return null;
    }
    return { ...info, member };
  })
  .filter(Boolean));
const projectPicOptions = computed(() => [
  { value: '', label: uiText('Belum ditentukan') },
  ...selectedPicDetails.value.map(user => ({ value: user.id, label: user.label })),
]);
const verifierOptions = computed(() => [
  { value: '', label: uiText('Belum ditentukan') },
  ...userOptions.value.map(user => ({ value: user.id, label: user.unit ? `${user.label} · ${user.unit}` : user.label })),
]);

function togglePicDropdown() {
  picDropdownOpen.value = !picDropdownOpen.value;
  if (picDropdownOpen.value) {
    activePicUnit.value = '';
  }
}

function closeTeamDropdowns() {
  picDropdownOpen.value = false;
}

function handleTeamClickOutside(event) {
  if (
    (picDropdownOpen.value && picCardRef.value && picCardRef.value.contains(event.target))
  ) {
    return;
  }
  closeTeamDropdowns();
}

function handleTeamKeydown(event) {
  if (event.key !== 'Escape') return;
  closeTeamDropdowns();
}

onBeforeUnmount(() => {
  document.removeEventListener('mousedown', handleTeamClickOutside);
  document.removeEventListener('keydown', handleTeamKeydown, true);
});

function findMemberIndexByRole(role, userId) {
  const normalized = normalizeSelectionId(userId);
  if (!normalized) {
    return -1;
  }
  return form.project_pics.findIndex(member => (
    normalizeRole(member.role_type) === normalizeRole(role) &&
    normalizeSelectionId(member.user_id) === normalized
  ));
}

function addMemberEntry(role, userId) {
  const normalized = normalizeSelectionId(userId);
  if (!normalized || findMemberIndexByRole(role, normalized) >= 0) {
    return;
  }
  form.project_pics.push({
    user_id: normalized,
    position: '',
    role_type: normalizeRole(role),
    is_primary: false,
  });
  ensurePrimary(role);
}

function removeMemberEntry(member) {
  const index = form.project_pics.indexOf(member);
  if (index >= 0) {
    const role = normalizeRole(member.role_type);
    form.project_pics.splice(index, 1);
    ensurePrimary(role);
  }
}

function togglePicSelection(userId) {
  const idx = findMemberIndexByRole(ROLE_PIC, userId);
  if (idx >= 0) {
    form.project_pics.splice(idx, 1);
    ensurePrimary(ROLE_PIC);
    return;
  }
  addMemberEntry(ROLE_PIC, userId);
}

function isPicSelected(userId) {
  return findMemberIndexByRole(ROLE_PIC, userId) >= 0;
}

function setPrimaryForRole(role, userId) {
  const normalized = normalizeSelectionId(userId);
  let found = false;
  form.project_pics.forEach(member => {
    if (normalizeRole(member.role_type) !== normalizeRole(role)) {
      return;
    }
    const isTarget = normalizeSelectionId(member.user_id) === normalized && normalized !== null;
    member.is_primary = isTarget;
    if (isTarget) {
      found = true;
    }
  });
  if (!found) {
    ensurePrimary(role);
  }
}

function setPicPrimary(userId) {
  setPrimaryForRole(ROLE_PIC, userId);
}

function projectPicError(member, field) {
  if (!form.errors) {
    return '';
  }
  const index = form.project_pics.indexOf(member);
  if (index === -1) {
    return '';
  }
  return form.errors[`project_pics.${index}.${field}`] ?? '';
}

const dateConfig = {
  dateFormat: 'd/m/Y',
  allowInput: true,
};
const projectDateConfig = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd M Y' };

const dateTimeConfig = {
  dateFormat: 'd/m/Y H:i',
  allowInput: true,
  enableTime: true,
  time_24hr: true,
};

const attachmentIds = ref([]);
const uploadError = ref('');
const descriptionImageProcessing = ref(false);
const descriptionOverLimit = ref(false);
const showUploader = ref(true);
const existingAttachments = ref(props.project.attachments ? [...props.project.attachments] : []);
const attachmentFilterChoices = localizedAttachmentFilterOptions;
const attachmentFilterSelectOptions = computed(() => [
  { value: '', label: uiText("Pilih extensi file") },
  ...attachmentFilterChoices.value,
]);
const selectedAttachmentFilter = ref('');
const activeAttachmentFilter = computed(
  () => attachmentFilterChoices.value.find(option => option.value === selectedAttachmentFilter.value) ?? null
);
const attachmentMimeTypes = computed(() => activeAttachmentFilter.value?.mimeTypes ?? []);
const attachmentAllowedExtensions = computed(() => activeAttachmentFilter.value?.extensions ?? []);
const uploaderDisabled = computed(() => !showUploader.value || !activeAttachmentFilter.value);
const attachmentFilterHint = computed(() => (
  activeAttachmentFilter.value ? uiText("Hanya :type", { type: activeAttachmentFilter.value.label }) : uiText("Pilih jenis file untuk mengaktifkan unggahan.")
));
const uploaderRef = ref(null);

function ensurePrimary(role) {
  enforcePrimary(form.project_pics, role);
}

function actionFields(action = {}) {
  return {
    title: action.title ?? '',
    status_id: action.status_id ?? null,
    pic_user_id: action.pic_user_id ?? null,
    progress: action.progress ?? 0,
    start_date: action.start_date ?? null,
    end_date: action.end_date ?? null,
    description: action.description ?? '',
  };
}

function addAction() {
  form.project_actions.push({ ...actionFields(), subactions: [] });
}

function addSubaction(action) {
  (action.subactions ??= []).push(actionFields());
}

function removeAction(index) {
  form.project_actions.splice(index, 1);
}

function addCost() {
  form.project_costs.push({ cost_item: '', category: '', estimated_cost: null, actual_cost: null, notes: '' });
}

function removeCost(index) {
  form.project_costs.splice(index, 1);
}

function addRisk() {
  form.project_risks.push({
    name: '',
    status_id: null,
    impact: null,
    likelihood: null,
    description: '',
    mitigation_plan: '',
    mitigation_owner_id: null,
    mitigation_due_date: null,
  });
}

function removeRisk(index) {
  form.project_risks.splice(index, 1);
}

function addDeliverable() {
  form.project_deliverables.push({
    name: '',
    status_id: null,
    verified_by: null,
    verifier_user_id: null,
    due_date: null,
    acceptance_criteria: '',
    completed_at: null,
    verified_at: null,
    description: '',
  });
}

function removeDeliverable(index) {
  form.project_deliverables.splice(index, 1);
}

function handleUploaded(payload) {
  uploadError.value = '';
  const id = payload?.id ?? null;
  if (!id) return;
  if (!attachmentIds.value.includes(id)) {
    attachmentIds.value.push(id);
  }
  form.attachments = [...attachmentIds.value];
}

function handleRemoved(id) {
  attachmentIds.value = attachmentIds.value.filter(entry => entry !== id);
  form.attachments = [...attachmentIds.value];
}

function handleUploadError(error) {
  uploadError.value = typeof error === 'string' ? error : uiText("Upload gagal, coba lagi.");
}

function clearNewAttachments() {
  if (!attachmentIds.value.length) {
    return;
  }
  attachmentIds.value = [];
  form.attachments = [];
  uploaderRef.value?.reset();
  uploadError.value = '';
}

watch(selectedAttachmentFilter, () => {
  clearNewAttachments();
});

watch(showUploader, value => {
  if (!value) {
    clearNewAttachments();
  }
});

function formatSize(size) {
  if (!size) return '';
  const kb = size / 1024;
  if (kb < 1024) return `${kb.toFixed(0)} KB`;
  return `${(kb / 1024).toFixed(2)} MB`;
}

function capitalize(value) {
  if (!value) return '';
  return value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, ' ');
}

function formatLikelihood(value) {
  if (!value) return '';
  return value.replace(/_/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
}

function removeExistingAttachment(item) {
  if (!item?.id) return;
  if (!confirm(uiText("Hapus lampiran ini?"))) return;

  router.delete(route('attachments.destroy', { attachment: item.id }), {
    preserveScroll: true,
    onSuccess: () => {
      existingAttachments.value = existingAttachments.value.filter(entry => entry.id !== item.id);
    },
  });
}

function prepareSubmission(data) {
  const actionDates = action => ({
    ...action,
    start_date: toIsoDateTime(action.start_date),
    end_date: toIsoDateTime(action.end_date),
  });

  return {
    ...data,
    start_date: toIsoDateTime(data.start_date),
    end_date: toIsoDateTime(data.end_date),
    project_actions: data.project_actions.map(action => ({
      ...actionDates(action),
      subactions: (action.subactions ?? []).map(actionDates),
    })),
    project_deliverables: data.project_deliverables.map(deliverable => ({
      ...deliverable,
      completed_at: toIsoDateTime(deliverable.completed_at),
      verified_at: toIsoDateTime(deliverable.verified_at),
    })),
    attachments: [...attachmentIds.value],
  };
}

function showStep(key) {
  return currentStepKey.value === key;
}

function goToStep(index) {
  const nextIndex = Math.min(Math.max(index, 0), steps.length - 1);
  const key = steps[nextIndex]?.key;
  if (key) {
    ensureStepMounted(key);
  }
  currentStep.value = nextIndex;
}

function validateForm() {
  form.clearErrors('title', 'end_date', 'project_pics');
  if (!form.title.trim()) {
    form.setError('title', uiText('Judul wajib diisi.'));
    goToStep(0);
    return false;
  }
  const start = toIsoDate(form.start_date);
  const end = toIsoDate(form.end_date);
  if (start && end && end < start) {
    form.setError('end_date', uiText('Waktu selesai tidak boleh sebelum waktu mulai.'));
    goToStep(1);
    return false;
  }
  if (!picMembers.value.some(member => member.user_id)) {
    form.setError('project_pics', uiText('Minimal satu PIC wajib dipilih untuk project.'));
    goToStep(2);
    return false;
  }
  return true;
}

function focusFirstError(errors) {
  if (!errors) return;
  const keys = Object.keys(errors);
  if (!keys.length) return;
  for (let index = 0; index < steps.length; index += 1) {
    const stepKey = steps[index].key;
    const prefixes = stepFieldPrefixes[stepKey] ?? [];
    const matched = prefixes.some(prefix => keys.some(key => key === prefix || key.startsWith(`${prefix}.`)));
    if (matched) {
      goToStep(index);
      return;
    }
  }
  goToStep(0);
}

function handleSubmit() {
  if (form.processing || descriptionImageProcessing.value) return;
  if (!isLastStep.value) {
    goToStep(currentStep.value + 1);
    return;
  }
  if (descriptionOverLimit.value) {
    goToStep(steps.findIndex(step => step.key === 'timeline'));
    return;
  }
  if (!isCreate.value || validateForm()) submitForm();
}

function resetFormState() {
  draft.clear();
  form.reset();
  currentStep.value = 0;
  mountedSteps.value = { [steps[0].key]: true };
  attachmentIds.value = [];
  uploadError.value = '';
  selectedAttachmentFilter.value = '';
  showUploader.value = true;
  uploaderRef.value?.reset();
  picDropdownOpen.value = false;
  activePicUnit.value = '';
}

function submitForm() {
  form.transform(prepareSubmission);

  const options = {
    preserveScroll: true,
    onSuccess: () => {
      if (isCreate.value) {
        resetFormState();
      } else {
        attachmentIds.value = [];
        uploadError.value = '';
      }
    },
    onError: focusFirstError,
  };

  if (submitMethod.value === 'post') {
    form.post(submitUrl.value, options);
    return;
  }

  if (submitMethod.value === 'patch') {
    form.patch(submitUrl.value, options);
    return;
  }

  form.put(submitUrl.value, options);
}
</script>

<style scoped>
.project-edit {
  padding: 1.5rem 0;
}

.edit-shell {
  max-width: 1120px;
  margin: 0 auto;
  padding: 0 1.25rem 4rem;
}

.project-create {
  padding-top: 2rem;
}

.project-create .edit-shell {
  max-width: 64rem;
}

.project-create .edit-header {
  margin-bottom: 1.5rem;
}

.project-create .edit-header h1 {
  font-size: 1.5rem;
}

.edit-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 1.5rem;
  margin-bottom: 2.5rem;
}

.edit-header__left {
  display: flex;
  align-items: flex-start;
  gap: 1rem;
}

.edit-back {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 46px;
  height: 46px;
  border-radius: 50%;
  border: 1px solid rgba(148, 163, 184, 0.35);
  background: rgba(255, 255, 255, 0.85);
  color: #475569;
  transition: all 0.2s ease;
}

.edit-back:hover {
  color: #2563eb;
  border-color: #93c5fd;
}


.edit-header h1 {
  font-size: 2rem;
  font-weight: 700;
  color: #0f172a;
  margin-bottom: 0.25rem;
}

.edit-subtitle {
  font-size: 0.9rem;
  color: #475569;
}

.edit-header__right {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.5rem;
}

.edit-form {
  display: flex;
  flex-direction: column;
  gap: 1.75rem;
}

.panel {
  border: 1px solid rgba(148, 163, 184, 0.25);
  border-radius: 24px;
  padding: 1.75rem;
  background: rgba(255, 255, 255, 0.96);
}

.panel--inactive {
  backdrop-filter: none;
}

.panel-title {
  display: flex;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1.5rem;
  border-bottom: 1px solid rgba(148, 163, 184, 0.2);
  padding-bottom: 1rem;
}

.panel-icon {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: #1e293b;
}

.panel-icon.primary {
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.15), rgba(14, 165, 233, 0.15));
  color: #2563eb;
}

.panel-icon.violet {
  background: linear-gradient(135deg, rgba(139, 92, 246, 0.15), rgba(192, 132, 252, 0.15));
  color: #7c3aed;
}

.panel-icon.emerald {
  background: linear-gradient(135deg, rgba(16, 185, 129, 0.15), rgba(52, 211, 153, 0.15));
  color: #047857;
}

.panel-icon.indigo {
  background: linear-gradient(135deg, rgba(99, 102, 241, 0.15), rgba(129, 140, 248, 0.15));
  color: #4338ca;
}

.panel-icon.amber {
  background: linear-gradient(135deg, rgba(245, 158, 11, 0.15), rgba(251, 191, 36, 0.15));
  color: #c2410c;
}

.panel-icon.rose {
  background: linear-gradient(135deg, rgba(244, 114, 182, 0.18), rgba(251, 191, 36, 0.12));
  color: #be123c;
}

.panel-icon.teal {
  background: linear-gradient(135deg, rgba(20, 184, 166, 0.16), rgba(45, 212, 191, 0.12));
  color: #0f766e;
}

.panel-icon.slate {
  background: rgba(148, 163, 184, 0.18);
  color: #1f2937;
}

.panel-title h2 {
  font-size: 1.2rem;
  font-weight: 600;
  color: #0f172a;
}

.panel-title p {
  margin-top: 0.25rem;
  font-size: 0.85rem;
  color: #64748b;
}

.chip-action {
  margin-left: auto;
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.8rem;
  padding: 0.4rem 0.9rem;
  border-radius: 999px;
  border: none;
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.15), rgba(14, 165, 233, 0.15));
  color: #1d4ed8;
  cursor: pointer;
}

.chip-action:hover {
  background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), rgba(14, 165, 233, 0.2));
}

.team-actions {
  margin-left: auto;
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.team-actions .chip-action {
  margin-left: 0;
}

.primary-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.85rem;
  color: #475569;
}

.primary-toggle input {
  width: 16px;
  height: 16px;
  accent-color: #2563eb;
}

.word-counter {
  margin-left: auto;
  font-size: 0.75rem;
  color: #7c3aed;
  font-weight: 600;
}

.panel-grid {
  display: grid;
  gap: 1rem;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}

.panel-grid--create {
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
}

.panel-grid--timeline {
  grid-template-columns: repeat(2, minmax(240px, 1fr));
  align-items: flex-start;
}

.timeline-hint {
  grid-column: 1 / -1;
}

.panel-field--full {
  grid-column: 1 / -1;
}

.ticket-linker {
  width: 100%;
  padding: 0;
}

.ticket-card {
  width: 100%;
  padding: 1rem;
  border-radius: 1rem;
}

.ticket-card .unit-chips {
  border-radius: 1rem;
  padding: 0.65rem 0.5rem 0.35rem;
}

.ticket-linker .ticket-card {
  width: 100%;
}

.ticket-linker .unit-chips {
  flex-wrap: wrap;
}

.panel-field {
  display: flex;
  flex-direction: column;
}

.panel-field.col-span-2 {
  grid-column: span 2;
}

.panel-field label {
  font-size: 0.85rem;
  font-weight: 600;
  color: #1e293b;
  margin-bottom: 0.4rem;
}

.panel-field input,
.panel-field select,
.panel-field textarea {
  border: 1px solid rgba(148, 163, 184, 0.35);
  border-radius: 14px;
  padding: 0.65rem 0.9rem;
  font-size: 0.9rem;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.panel-field textarea {
  resize: vertical;
  min-height: 84px;
}

.panel-field input:focus,
.panel-field select:focus,
.panel-field textarea:focus {
  border-color: rgba(59, 130, 246, 0.6);
  box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12);
  outline: none;
}

.field-error {
  margin-top: 0.35rem;
  font-size: 0.75rem;
  color: #dc2626;
}

.field-hint {
  margin-top: 0.35rem;
  font-size: 0.75rem;
  color: #64748b;
}

.panel-stack {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}

.rich-editor {
  border-radius: 18px;
  overflow: hidden;
  border: 1px solid rgba(148, 163, 184, 0.3);
}

.rich-editor .ql-editor {
  min-height: 140px;
}

.empty-hint {
  margin-bottom: 1.25rem;
  padding: 1rem 1.2rem;
  border-radius: 16px;
  background: rgba(248, 250, 252, 0.8);
  color: #475569;
  font-size: 0.85rem;
}

.stacked-list {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.card-row {
  position: relative;
  border: 1px solid rgba(148, 163, 184, 0.3);
  border-radius: 20px;
  padding: 1.1rem 1.1rem 1.1rem 1.1rem;
  background: rgba(255, 255, 255, 0.75);
}

.card-row__grid {
  display: grid;
  gap: 1rem;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}

.card-row__grid--two {
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}

.card-remove {
  position: absolute;
  top: 0.75rem;
  right: 0.75rem;
  border: none;
  background: transparent;
  color: #ef4444;
  cursor: pointer;
}

.card-remove:hover {
  color: #b91c1c;
}

.toggle {
  margin-left: auto;
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.85rem;
  color: #475569;
}

.attachment-uploader {
  margin-top: 1rem;
}

.attachment-list {
  margin-top: 1.25rem;
  border: 1px solid rgba(148, 163, 184, 0.25);
  border-radius: 18px;
  overflow: hidden;
}

.attachment-list header {
  background: rgba(248, 250, 252, 0.9);
  padding: 0.8rem 1.1rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #0f172a;
}

.attachment-list ul {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 260px;
  overflow-y: auto;
}

.attachment-list li {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  padding: 0.85rem 1.1rem;
  border-top: 1px solid rgba(148, 163, 184, 0.15);
}

.attachment-list li:first-child {
  border-top: none;
}

.attachment-list strong {
  font-size: 0.9rem;
  color: #1e293b;
}

.attachment-list .size {
  margin-left: 0.4rem;
  font-size: 0.75rem;
  color: #64748b;
}

.attachment-actions {
  display: inline-flex;
  align-items: center;
  gap: 0.6rem;
}

.attachment-actions a,
.attachment-actions button {
  font-size: 0.75rem;
  font-weight: 600;
  color: #2563eb;
  background: transparent;
  border: none;
  cursor: pointer;
}

.attachment-actions button {
  color: #ef4444;
}

.attachment-actions button:hover {
  color: #b91c1c;
}

.edit-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 1rem;
  margin-top: 0.25rem;
}

.btn-secondary {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  border-radius: 999px;
  font-weight: 600;
  padding: 0.7rem 1.4rem;
  font-size: 0.9rem;
  cursor: pointer;
  border: none;
}

.btn-secondary {
  background: rgba(15, 23, 42, 0.05);
  color: #1e293b;
}

.btn-secondary:hover {
  background: rgba(15, 23, 42, 0.09);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

@media (max-width: 768px) {
  .panel {
    padding: 1.25rem;
  }

  .card-remove {
    position: static;
    margin-top: 0.5rem;
  }

  .card-row {
    padding-right: 1rem;
  }

  .panel-title {
    flex-wrap: wrap;
  }

  .chip-action,
  .word-counter,
  .toggle {
    margin-left: 0;
  }

  .panel-grid--create,
  .panel-grid--timeline {
    grid-template-columns: 1fr;
  }

  .panel-grid--timeline .panel-field--full,
  .panel-grid--timeline .timeline-hint {
    grid-column: span 1;
  }

  .edit-header {
    flex-direction: column;
    align-items: flex-start;
  }

  .edit-header__right {
    align-items: flex-start;
  }
}

.dark .project-edit {
  color: #e2e8f0;
}

.dark .panel {
  background: rgba(15, 23, 42, 0.8);
  border-color: rgba(148, 163, 184, 0.25);
}

.dark .panel-field input,
.dark .panel-field select,
.dark .panel-field textarea {
  background: rgba(15, 23, 42, 0.75);
  color: #e2e8f0;
  border-color: rgba(100, 116, 139, 0.4);
}

.dark .panel-field input:focus,
.dark .panel-field select:focus,
.dark .panel-field textarea:focus {
  border-color: rgba(96, 165, 250, 0.7);
  box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.18);
}

.dark .empty-hint {
  background: rgba(30, 41, 59, 0.7);
  color: #cbd5f5;
}

.dark .attachment-list header {
  background: rgba(30, 41, 59, 0.9);
  color: #e2e8f0;
}

.dark .attachment-list li {
  border-color: rgba(71, 85, 105, 0.4);
}

.dark .btn-secondary {
  background: rgba(30, 41, 59, 0.6);
  color: #e2e8f0;
}

.dark .btn-secondary:hover {
  background: rgba(51, 65, 85, 0.8);
}

.dark .edit-header h1 {
  color: #e2e8f0;
}

.dark .edit-subtitle {
  color: #94a3b8;
}

.dark .panel-title h2 {
  color: #e2e8f0;
}

.dark .panel-title p {
  color: #94a3b8;
}

.dark .panel-field label {
  color: #e2e8f0;
}

.dark .toggle {
  color: #94a3b8;
}

.dark .card-row {
  background: rgba(30, 41, 59, 0.4);
  border-color: rgba(148, 163, 184, 0.2);
}

.dark .field-hint {
  color: #94a3b8;
}

.ticket-linker {
  width: 100%;
}

.ticket-linker .ticket-card {
  width: 100%;
}

.ticket-linker .unit-chips {
  flex-wrap: wrap;
}
</style>
