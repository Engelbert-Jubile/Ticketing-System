<template>
  <div :class="{ 'max-h-[min(28rem,70vh)] overflow-y-auto overscroll-contain': hasTabs }">
    <div v-if="hasTabs" role="tablist" :aria-label="$t('Unit/Plant')" class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800">
      <button
        v-for="tab in tabs"
        :id="tabId(tab.key)"
        :key="tab.key"
        type="button"
        role="tab"
        :aria-controls="panelId"
        :aria-selected="activeTab === tab.key"
        :tabindex="activeTab === tab.key ? 0 : -1"
        class="rounded-md px-3 py-1.5 text-sm font-medium text-slate-600 aria-selected:bg-white aria-selected:text-slate-900 aria-selected:shadow-sm dark:text-slate-300 dark:aria-selected:bg-slate-700 dark:aria-selected:text-white"
        @click="selectTab(tab.key)"
        @keydown="onTabKeydown"
      >
        {{ $t(tab.label) }}
      </button>
    </div>

    <div :id="hasTabs ? panelId : undefined" :role="hasTabs ? 'tabpanel' : undefined" :aria-labelledby="hasTabs ? tabId(activeTab) : undefined">
      <input
        v-if="hasTabs"
        ref="searchInput"
        v-model="search"
        type="search"
        autocomplete="off"
        :aria-label="searchLabel"
        :placeholder="searchLabel"
        class="my-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        @keydown.enter.prevent
      />

      <div class="border-b border-slate-100 pb-3 dark:border-slate-800">
        <div class="flex flex-wrap content-start gap-2" :class="{ 'max-h-24 overflow-y-auto p-0.5': hasTabs }">
          <button
            v-for="unit in visibleUnits"
            :key="unit"
            type="button"
            :aria-pressed="!keyword && activeUnit === unit"
            class="rounded-full border px-3 py-1 text-xs font-semibold transition"
            :class="unitClass(unit)"
            @click="selectUnit(unit)"
          >
            {{ unit }}
          </button>
          <p v-if="!visibleUnits.length" class="text-xs text-slate-400">
            {{ $t(activeTab === 'plant' ? 'No plants found' : 'No units found') }}
          </p>
        </div>
      </div>

      <div class="mt-3 max-h-64 space-y-2 overflow-y-auto pr-1">
        <slot :users="visibleUsers" />
        <p v-if="!visibleUsers.length && (visibleUnits.length || !hasTabs)" role="status" class="text-sm text-slate-400">
          {{ $t(emptyResultText) }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, useId } from 'vue';
import { translateUi } from '../i18n';

const props = defineProps({
  unitOptions: { type: Array, default: () => [] },
  plantOptions: { type: Array, default: null },
  users: { type: Array, required: true },
  emptyText: { type: String, default: 'No matching users.' },
  missingUnitLabel: { type: String, default: () => translateUi('Unit Tidak Tercatat') },
  emerald: Boolean,
  autofocus: Boolean,
});
const selectedUnit = defineModel({ type: String, default: '' });
const tabs = [{ key: 'unit', label: 'Unit' }, { key: 'plant', label: 'Plant' }];
const panelId = useId();
const tabId = key => `${panelId}-${key}`;
const searchInput = ref(null);
const search = ref('');
const keyword = computed(() => search.value.trim().toLocaleLowerCase());
const hasTabs = computed(() => props.plantOptions !== null);
const normalize = label => label.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]/g, '');
const unitKey = label => hasTabs.value ? normalize(label) || label : label;
const plants = computed(() => new Map((props.plantOptions ?? []).map(plant => [unitKey(plant), plant])));
const activeTab = ref(plants.value.has(unitKey(selectedUnit.value)) ? 'plant' : 'unit');
const searchLabel = computed(() => translateUi(activeTab.value === 'plant' ? 'Cari nama user atau plant' : 'Cari nama user atau unit'));
const userUnit = user => user.unit?.trim() || props.missingUnitLabel;

const usersByUnit = computed(() => {
  const groups = new Map();
  for (const user of props.users) {
    const key = unitKey(userUnit(user));
    if (!groups.has(key)) groups.set(key, []);
    groups.get(key).push(user);
  }
  return groups;
});

const units = computed(() => {
  const labels = new Map();
  for (const label of [...props.unitOptions, ...props.users.map(userUnit)]) {
    const key = unitKey(label);
    if (!plants.value.has(key) && !labels.has(key)) labels.set(key, label);
  }
  return labels;
});

const activeUnits = computed(() => activeTab.value === 'plant' ? plants.value : units.value);
const activeUnit = computed(() => activeUnits.value.get(unitKey(selectedUnit.value)));
const emptyResultText = computed(() => {
  if (!hasTabs.value) return props.emptyText;
  if (activeUnit.value || keyword.value) return 'No matching users.';
  return 'Select a Unit/Plant to see its members.';
});

const searchResults = computed(() => {
  const query = keyword.value;
  const results = new Map();
  if (!query) return results;

  for (const [key, label] of activeUnits.value) {
    const users = usersByUnit.value.get(key) ?? [];
    const labelMatches = label.toLocaleLowerCase().includes(query);
    const matches = labelMatches
      ? users
      : users.filter(user => user.label?.toLocaleLowerCase().includes(query));
    if (matches.length || labelMatches) results.set(label, matches);
  }
  return results;
});

const visibleUnits = computed(() => Array.from(keyword.value ? searchResults.value.keys() : activeUnits.value.values()));
const visibleUsers = computed(() => {
  if (keyword.value) return Array.from(searchResults.value.values()).flat();
  return activeUnit.value ? usersByUnit.value.get(unitKey(activeUnit.value)) ?? [] : [];
});

function unitClass(unit) {
  if (keyword.value || activeUnit.value !== unit) {
    return 'border-slate-200 text-slate-500 hover:border-blue-300 hover:text-blue-600 dark:border-slate-700 dark:text-slate-300';
  }
  return props.emerald
    ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:border-emerald-400 dark:bg-emerald-500/10 dark:text-emerald-200'
    : 'border-blue-500 bg-blue-50 text-blue-700 dark:border-blue-400 dark:bg-blue-500/10 dark:text-blue-200';
}

function selectUnit(unit) {
  selectedUnit.value = unit;
  search.value = '';
}

function selectTab(tab) {
  if (tab === activeTab.value) return;
  activeTab.value = tab;
  selectUnit('');
}

function onTabKeydown(event) {
  const otherTab = activeTab.value === 'unit' ? 'plant' : 'unit';
  const next = { ArrowLeft: otherTab, ArrowRight: otherTab, Home: 'unit', End: 'plant' }[event.key];
  if (!next) return;
  event.preventDefault();
  selectTab(next);
  document.getElementById(tabId(next))?.focus();
}

onMounted(() => {
  if (props.autofocus) searchInput.value?.focus({ preventScroll: true });
});
</script>
