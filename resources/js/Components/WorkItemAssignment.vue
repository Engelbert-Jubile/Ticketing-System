<template>
  <div ref="assignment" :class="compact ? 'grid gap-4 sm:grid-cols-2' : 'space-y-4'" @keydown.esc="closePicker(true)">
    <div>
      <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300" :for="`${id}-requester`">{{ requesterTitle || $t('Requester') }}</label>
      <div v-if="canSelectRequester" class="relative mt-1">
        <button :id="`${id}-requester`" ref="requesterTrigger" type="button" :class="triggerClass"
          :aria-expanded="openPicker === 'requester'" @click="togglePicker('requester')">
          <span class="truncate">{{ requesterDisplay || requesterPrompt || $t('Pilih requester') }}</span>
          <span class="material-icons !text-base text-slate-400" aria-hidden="true">{{ openPicker === 'requester' ? 'expand_less' : 'expand_more' }}</span>
        </button>
        <AssignmentUnitFilter v-if="openPicker === 'requester'" v-slot="{ users: visibleUsers }"
          :class="[dropdownClass, dropdownPlacement]" :unit-options="unitOptions" :plant-options="plantOptions" :users="users" autofocus>
          <button v-for="user in visibleUsers" :key="user.id" type="button" :class="optionClass"
            :aria-pressed="user.id === requesterId" @click="selectRequester(user.id)">
            <span><strong class="block">{{ user.label }}</strong><small class="text-slate-500 dark:text-slate-400">{{ user.email }}</small></span>
            <span v-if="user.id === requesterId" class="material-icons !text-base text-blue-600" aria-hidden="true">check</span>
          </button>
        </AssignmentUnitFilter>
      </div>
      <p v-else :id="`${id}-requester`" class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200"
        :class="compact ? 'flex min-h-11 items-center' : 'py-2'">
        {{ requesterLabel || $t('Menggunakan akun Anda') }}
      </p>
      <p v-if="requesterError" role="alert" class="mt-1 text-xs text-red-500">{{ requesterError }}</p>
    </div>

    <div class="relative" :class="{ 'rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900': !compact }">
      <div class="flex justify-between gap-3">
        <div>
          <label :for="`${id}-assigned`" class="block text-sm font-semibold text-slate-700 dark:text-slate-100">{{ assignedTitle || $t('Assigned Users') }} <span v-if="required" class="text-rose-600">*</span></label>
          <p v-if="!compact" class="text-xs text-slate-500 dark:text-slate-400">{{ $t('Pilih satu atau lebih pengguna dari Unit/Plant mana pun.') }}</p>
        </div>
        <span v-if="!compact" class="text-xs text-slate-500 dark:text-slate-400">{{ assignedIds.length ? $t(':count PIC dipilih', { count: assignedIds.length }) : $t('Belum ada pilihan') }}</span>
      </div>
      <div class="relative" :class="compact ? 'mt-1' : 'mt-3'">
        <button :id="`${id}-assigned`" ref="assignedTrigger" type="button" :class="triggerClass"
          :aria-expanded="openPicker === 'assigned'" @click="togglePicker('assigned')">
          <span class="truncate">{{ selectedUsers.map(user => user.label).join(', ') || $t('Belum ada PIC dipilih') }}</span>
          <span class="material-icons !text-base text-slate-400" aria-hidden="true">{{ openPicker === 'assigned' ? 'expand_less' : 'expand_more' }}</span>
        </button>
        <AssignmentUnitFilter v-if="openPicker === 'assigned'" v-slot="{ users: visibleUsers }"
          :class="[dropdownClass, dropdownPlacement]" :unit-options="unitOptions" :plant-options="plantOptions" :users="users" emerald autofocus>
          <div v-for="user in visibleUsers" :key="user.id" :class="optionClass">
            <label class="flex min-w-0 flex-1 items-start gap-3">
              <input type="checkbox" class="mt-1 rounded border-slate-300 text-emerald-600"
                :checked="assignedIds.includes(user.id)" @change="toggleAssignedUser(user.id)" />
              <span class="min-w-0 break-words"><strong class="block">{{ user.label }}</strong><small class="text-slate-500 dark:text-slate-400">{{ [user.email, user.unit].filter(Boolean).join(' | ') }}</small></span>
            </label>
            <button type="button" class="shrink-0 rounded-full px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
              :aria-pressed="primaryId === user.id" @click="setPrimaryUser(user.id)">
              {{ primaryId === user.id ? $t('Utama') : $t('Jadikan Utama') }}
            </button>
          </div>
        </AssignmentUnitFilter>
      </div>
      <p v-if="assignedError" role="alert" class="mt-2 text-xs text-red-500">{{ assignedError }}</p>
    </div>

    <div v-if="!compact || selectedUsers.length" :class="compact ? 'sm:col-span-2' : 'rounded-2xl border border-slate-200 bg-slate-50/80 p-4 dark:border-slate-700 dark:bg-slate-900/60'">
      <h3 v-if="!compact" class="text-sm font-semibold text-slate-700 dark:text-slate-100">{{ $t('Ringkasan Pilihan') }}</h3>
      <div :class="{ 'mt-3 rounded-xl border border-emerald-200/60 bg-white p-3 dark:border-emerald-500/30 dark:bg-slate-900': !compact }">
        <p v-if="!compact" class="mb-2 flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-200">
          <span class="material-icons !text-base" aria-hidden="true">verified_user</span>
          {{ $t('Assigned Users') }} ({{ assignedIds.length }})
        </p>
        <div class="flex flex-wrap gap-1.5">
          <span v-for="user in selectedUsers" :key="user.id" class="inline-flex items-center gap-1 rounded-md border border-emerald-200 px-2 py-1 text-xs text-emerald-800 dark:border-emerald-600 dark:text-emerald-200">
            {{ user.label }} <strong v-if="user.id === primaryId">· {{ $t('Utama') }}</strong>
            <button type="button" class="material-icons !text-sm hover:text-rose-600" :aria-label="$t('Hapus') + ' ' + user.label" @click="toggleAssignedUser(user.id)">close</button>
          </span>
          <span v-if="!selectedUsers.length" class="text-xs text-slate-500 dark:text-slate-400">{{ $t('Choose an assignee from your unit or plant.') }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AssignmentUnitFilter from './AssignmentUnitFilter.vue'

const props = defineProps({
  id: { type: String, required: true },
  users: { type: Array, default: () => [] },
  unitOptions: { type: Array, default: () => [] },
  plantOptions: { type: Array, default: () => [] },
  canSelectRequester: Boolean,
  requesterLabel: String,
  requesterTitle: String,
  requesterPrompt: String,
  assignedTitle: String,
  requesterError: String,
  assignedError: String,
  required: Boolean,
  compact: Boolean,
})
const requesterId = defineModel('requesterId', { default: null })
const assignedIds = defineModel('assignedIds', { default: () => [] })
const primaryId = defineModel('primaryId', { default: null })

const assignment = ref(null)
const requesterTrigger = ref(null)
const assignedTrigger = ref(null)
const openPicker = ref(null)
const dropdownPlacement = ref('')
const usersById = computed(() => new Map(props.users.map(user => [user.id, user])))
const selectedUsers = computed(() => assignedIds.value.map(id => usersById.value.get(id)).filter(Boolean))
const requesterDisplay = computed(() => {
  const user = usersById.value.get(requesterId.value)
  return user ? [user.unit && `[${user.unit}]`, user.label, user.email].filter(Boolean).join(' ') : props.requesterLabel
})

const triggerClass = computed(() => [
  'flex w-full items-center justify-between gap-2 border border-slate-200 bg-white px-4 text-left text-sm font-semibold text-slate-700 shadow-sm transition hover:border-teal-500 focus-visible:ring-2 focus-visible:ring-teal-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100',
  props.compact ? 'h-11 rounded-lg' : 'rounded-2xl py-3',
])
const dropdownClass = 'absolute inset-x-0 z-50 max-h-[min(24rem,55vh)] overflow-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xl dark:border-slate-700 dark:bg-slate-900'
const optionClass = 'flex w-full items-start justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-left text-sm hover:border-teal-500 dark:border-slate-700'

function togglePicker(picker) {
  if (openPicker.value === picker) return closePicker()
  const trigger = picker === 'requester' ? requesterTrigger.value : assignedTrigger.value
  const rect = trigger.getBoundingClientRect()
  const below = window.innerHeight - rect.bottom
  dropdownPlacement.value = below < 300 && rect.top > below ? 'bottom-full mb-2' : 'top-full mt-2'
  openPicker.value = picker
}

function closePicker(restoreFocus = false) {
  if (restoreFocus && openPicker.value) {
    const trigger = openPicker.value === 'requester' ? requesterTrigger : assignedTrigger
    trigger.value?.focus()
  }
  openPicker.value = null
}

function selectRequester(id) {
  requesterId.value = id
  closePicker(true)
}

function toggleAssignedUser(id) {
  const next = assignedIds.value.includes(id) ? assignedIds.value.filter(value => value !== id) : [...assignedIds.value, id]
  assignedIds.value = next
  if (!next.includes(primaryId.value)) primaryId.value = next[0] ?? null
}

function setPrimaryUser(id) {
  if (!assignedIds.value.includes(id)) assignedIds.value = [...assignedIds.value, id]
  primaryId.value = id
}

function clickOutside(event) {
  if (!assignment.value?.contains(event.target)) closePicker()
}

onMounted(() => document.addEventListener('pointerdown', clickOutside))
onBeforeUnmount(() => document.removeEventListener('pointerdown', clickOutside))
</script>
