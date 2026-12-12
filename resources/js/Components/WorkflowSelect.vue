<template>
  <div ref="anchor" class="relative w-full">
    <button :id="id" ref="trigger" type="button" :role="hasGroups ? undefined : 'combobox'" :aria-haspopup="hasGroups ? undefined : 'listbox'"
      :aria-expanded="open" :aria-controls="hasGroups ? menuId : listId" :aria-activedescendant="!hasGroups && open && active >= 0 ? optionId(active) : undefined"
      :aria-label="hasGroups && hasSelection ? `${ariaLabel}: ${displayLabel}` : ariaLabel"
      :aria-required="!hasGroups && required ? true : undefined" :aria-owns="!hasGroups && open ? listId : undefined"
      :disabled="disabled || loading" class="workflow-select-trigger" :class="{ 'workflow-select-trigger--static-colors': noColorHover }" @click="toggle" @keydown="onKeydown" @blur="!searchable && close()">
      <span class="truncate" :class="hasSelection ? '' : 'text-slate-400'">{{ displayLabel }}</span>
      <span v-if="loading" class="workflow-select-spinner" aria-hidden="true"></span>
      <span v-else class="material-icons text-lg text-slate-400 transition-transform" :class="open && 'rotate-180'">expand_more</span>
    </button>
    <Teleport :to="teleportTo || 'body'">
      <Transition name="workflow-select-fade">
        <div v-if="open" :id="menuId" ref="panel" class="workflow-select-panel" :class="{ 'workflow-select-grouped': hasGroups, 'workflow-select-panel--static-colors': noColorHover }" :style="panelStyle">
          <div v-if="hasGroups" role="tablist" :aria-label="ariaLabel" class="workflow-select-tabs">
            <button v-for="(group, index) in optionGroups" :id="tabId(index)" :key="group.label" type="button" role="tab"
              :aria-controls="groupPanelId" :aria-selected="index === activeGroupIndex" :tabindex="index === activeGroupIndex ? 0 : -1"
              @click="selectGroup(index)" @keydown="onTabKeydown">
              {{ group.label }}
            </button>
          </div>
          <div :id="hasGroups ? groupPanelId : undefined" :role="hasGroups ? 'tabpanel' : undefined"
            :aria-labelledby="hasGroups ? tabId(activeGroupIndex) : undefined" :class="hasGroups ? 'workflow-select-tabpanel' : 'workflow-select-content'">
            <div v-if="searchable" class="workflow-select-search">
              <input ref="searchInput" v-model="keyword" type="search" role="combobox" autocomplete="off" aria-autocomplete="list"
                :placeholder="currentSearchPlaceholder" :aria-label="currentSearchPlaceholder" aria-expanded="true" :aria-controls="listId"
                :aria-activedescendant="active >= 0 ? optionId(active) : undefined" @keydown="onSearchKeydown" />
            </div>
            <div :id="listId" ref="list" role="listbox" :aria-label="activeGroup?.label ?? ariaLabel" :aria-required="hasGroups && required ? true : undefined"
              class="workflow-select-options" @pointerdown.prevent>
              <div v-if="loading" class="workflow-select-message"><span class="workflow-select-spinner"></span>{{ loadingText }}</div>
              <div v-else-if="!visibleOptions.length" class="workflow-select-message" role="status">{{ activeGroup?.emptyText ?? emptyText }}</div>
              <button v-for="(option, index) in visibleOptions" v-else :id="optionId(index)" :key="option.value" type="button" role="option" tabindex="-1"
                :aria-selected="String(option.value) === String(modelValue)" :aria-disabled="option.disabled || undefined" :disabled="option.disabled"
                class="workflow-select-option" :class="optionClass(option, index)" @mouseenter="!noColorHover && !option.disabled && (active = index)" @click="choose(option)">
                <span class="truncate">{{ option.label }}</span><span v-if="String(option.value) === String(modelValue)" class="material-icons text-base">check</span>
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<script setup>
import { translateUi as uiText } from '../i18n'

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
const props = defineProps({ id: String, required: Boolean, modelValue: { type: [String, Number, null], default: null }, options: { type: Array, default: () => [] }, optionGroups: { type: Array, default: () => [] }, placeholder: { type: String, default: () => uiText("Pilih opsi") }, ariaLabel: { type: String, default: () => uiText("Pilih opsi") }, disabled: Boolean, loading: Boolean, loadingText: { type: String, default: () => uiText("Memuat opsi...") }, emptyText: { type: String, default: () => uiText("Tidak ada opsi tersedia") }, searchable: Boolean, searchPlaceholder: String, teleportTo: [String, Object], noColorHover: Boolean })
const emit = defineEmits(['update:modelValue'])
const anchor = ref(null), trigger = ref(null), panel = ref(null), open = ref(false), active = ref(-1), panelStyle = ref({})
const searchInput = ref(null)
const list = ref(null)
const keyword = ref('')
const activeGroupIndex = ref(0)
const listId = `workflow-select-${Math.random().toString(36).slice(2)}`
const menuId = `${listId}-menu`
const groupPanelId = `${listId}-tabpanel`
const tabId = index => `${listId}-tab-${index}`
const hasGroups = computed(() => props.optionGroups.length > 0)
const activeGroup = computed(() => props.optionGroups[activeGroupIndex.value])
const allOptions = computed(() => hasGroups.value ? props.optionGroups.flatMap(group => group.options) : props.options)
const selected = computed(() => allOptions.value.find(option => String(option.value) === String(props.modelValue)))
const hasSelection = computed(() => Boolean(selected.value) && (!hasGroups.value || selected.value.value !== ''))
const displayLabel = computed(() => props.loading ? props.loadingText : hasSelection.value ? selected.value.label : props.placeholder)
const currentSearchPlaceholder = computed(() => activeGroup.value?.searchPlaceholder ?? props.searchPlaceholder)
const visibleOptions = computed(() => {
  const options = activeGroup.value?.options ?? props.options
  const search = keyword.value.trim().toLocaleLowerCase()
  return search ? options.filter(option => String(option.label).toLocaleLowerCase().includes(search)) : options
})
const optionId = index => `${listId}-option-${index}`
const optionClass = (option, index) => ({ 'is-selected': String(option.value) === String(props.modelValue), 'is-active': index === active.value })
const enabled = () => visibleOptions.value.map((option, index) => option.disabled ? -1 : index).filter(index => index >= 0)
const reposition = () => {
  if (!open.value || !trigger.value) return
  const rect = trigger.value.getBoundingClientRect()
  const margin = 8, gap = 6
  const width = Math.min(rect.width, Math.max(0, window.innerWidth - margin * 2))
  const below = Math.max(0, window.innerHeight - rect.bottom - gap - margin)
  const above = Math.max(0, rect.top - gap - margin)
  const tabsHeight = hasGroups.value ? 44 : 0
  const height = Math.min(280 + tabsHeight, Math.max(1, visibleOptions.value.length) * 44 + (props.searchable ? 68 : 16) + tabsHeight)
  const upwards = below < height && above > below
  panelStyle.value = {
    position: 'fixed', left: `${Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin))}px`,
    width: `${width}px`, maxHeight: `${Math.min(height, upwards ? above : below)}px`,
    top: upwards ? 'auto' : `${rect.bottom + gap}px`,
    bottom: upwards ? `${window.innerHeight - rect.top + gap}px` : 'auto',
  }
}
const openMenu = () => {
  if (props.disabled || props.loading) return
  const selectedGroup = props.optionGroups.findIndex(group => group.options.includes(selected.value))
  activeGroupIndex.value = Math.max(0, selectedGroup)
  open.value = true
  active.value = visibleOptions.value.findIndex(option => !option.disabled && String(option.value) === String(props.modelValue))
  if (active.value < 0) active.value = enabled()[0] ?? -1
  nextTick(() => {
    reposition()
    searchInput.value?.focus({ preventScroll: true })
  })
}
const close = () => { open.value = false; active.value = -1; keyword.value = '' }
const toggle = () => open.value ? close() : openMenu()
const selectGroup = index => {
  if (activeGroupIndex.value === index) return
  activeGroupIndex.value = index
  keyword.value = ''
  if (list.value) list.value.scrollTop = 0
}
const onTabKeydown = event => {
  if (event.key === 'Escape' || (event.key === 'Tab' && event.shiftKey)) {
    event.preventDefault()
    event.stopPropagation()
    trigger.value?.focus({ preventScroll: true })
    close()
    return
  }

  const count = props.optionGroups.length
  const next = {
    ArrowLeft: (activeGroupIndex.value + count - 1) % count,
    ArrowRight: (activeGroupIndex.value + 1) % count,
    Home: 0,
    End: count - 1,
  }[event.key]
  if (next === undefined) return

  event.preventDefault()
  selectGroup(next)
  document.getElementById(tabId(next))?.focus({ preventScroll: true })
}
const choose = option => { if (!option || option.disabled || props.disabled || props.loading) return; emit('update:modelValue', option.value); close(); nextTick(() => trigger.value?.focus()) }
const move = step => { const indexes = enabled(); if (!indexes.length) return; const current = indexes.indexOf(active.value); active.value = indexes[(Math.max(0, current) + step + indexes.length) % indexes.length]; nextTick(() => document.getElementById(optionId(active.value))?.scrollIntoView({ block: 'nearest' })) }
const onKeydown = event => {
  if (event.key === 'Tab') return close()
  if (event.key === 'Escape') {
    if (open.value) { event.preventDefault(); event.stopPropagation(); close() }
    return
  }
  if (props.disabled || props.loading) return
  if (!['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter', ' '].includes(event.key)) return
  event.preventDefault()
  event.stopPropagation()
  if (!open.value) {
    openMenu()
    if (event.key === 'ArrowUp' || event.key === 'End') active.value = enabled().at(-1) ?? -1
  } else if (event.key === 'ArrowDown') move(1)
  else if (event.key === 'ArrowUp') move(-1)
  else if (event.key === 'Home') active.value = enabled()[0] ?? -1
  else if (event.key === 'End') active.value = enabled().at(-1) ?? -1
  else if (active.value >= 0) choose(visibleOptions.value[active.value])
  nextTick(() => document.getElementById(optionId(active.value))?.scrollIntoView({ block: 'nearest' }))
}
const outside = event => { if (!anchor.value?.contains(event.target) && !panel.value?.contains(event.target)) close() }
const onSearchKeydown = event => {
  if (hasGroups.value && event.key === 'Tab' && event.shiftKey) return

  if (event.key === 'Tab' || event.key === 'Escape') {
    if (event.key === 'Escape') {
      event.preventDefault()
      event.stopPropagation()
    }
    trigger.value?.focus({ preventScroll: true })
    close()
  } else if (['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
    onKeydown(event)
  }
}
const onFocusOutside = event => { if (props.searchable && open.value) outside(event) }
onMounted(() => { document.addEventListener('pointerdown', outside); window.addEventListener('resize', reposition); window.addEventListener('scroll', reposition, true) })
onBeforeUnmount(() => { document.removeEventListener('pointerdown', outside); window.removeEventListener('resize', reposition); window.removeEventListener('scroll', reposition, true) })
onMounted(() => document.addEventListener('focusin', onFocusOutside))
onBeforeUnmount(() => document.removeEventListener('focusin', onFocusOutside))
watch(visibleOptions, () => {
  if (!open.value) return
  if (props.searchable || !enabled().includes(active.value)) active.value = enabled()[0] ?? -1
  nextTick(reposition)
})
watch(() => props.disabled || props.loading, value => { if (value) close() })
</script>

<style scoped>
.workflow-select-search { position: sticky; top: -.4rem; z-index: 1; padding: .4rem .15rem; background: inherit; }
.workflow-select-search input { width: 100%; border: 1px solid #cbd5e1; border-radius: .6rem; background: transparent; padding: .5rem .65rem; font-size: .875rem; }
.workflow-select-content .workflow-select-search + .workflow-select-options .workflow-select-option { scroll-margin-top: 3.25rem; }
.dark .workflow-select-search input { border-color: #475569; }
.workflow-select-content { display: contents; background: inherit; }
.workflow-select-panel.workflow-select-grouped { display: flex; flex-direction: column; }
.workflow-select-tabs { display: flex; flex: none; gap: .25rem; border-radius: .65rem; padding: .25rem; background: #f1f5f9; }
.workflow-select-tabs button { flex: 1; border-radius: .45rem; padding: .35rem .6rem; font-size: .875rem; font-weight: 600; }
.workflow-select-tabs button[aria-selected="true"] { background: #fff; color: #0e7490; box-shadow: 0 1px 3px rgb(15 23 42/.12); }
.dark .workflow-select-tabs { background: #1e293b; }
.dark .workflow-select-tabs button[aria-selected="true"] { background: #334155; color: #cffafe; }
.workflow-select-tabpanel { display: flex; min-height: 0; flex-direction: column; background: inherit; }
.workflow-select-tabpanel .workflow-select-search { position: static; flex: none; }
.workflow-select-tabpanel .workflow-select-options { min-height: 0; overflow-y: auto; }
.workflow-select-trigger{display:flex;width:100%;min-height:2.75rem;align-items:center;justify-content:space-between;gap:.75rem;border:1px solid #cbd5e1;border-radius:.75rem;background:#fff;padding:.65rem .8rem;text-align:left;font-size:.875rem;color:#334155;transition:border-color .15s,box-shadow .15s}.workflow-select-trigger:hover:not(:disabled){border-color:#67e8f9}.workflow-select-trigger:focus-visible{border-color:#0891b2;outline:none;box-shadow:0 0 0 3px rgb(6 182 212/.18)}.workflow-select-trigger:disabled{cursor:not-allowed;opacity:.55}.workflow-select-panel{z-index:2147483002;overflow:auto;border:1px solid #bae6fd;border-radius:.85rem;background:#fff;padding:.4rem;box-shadow:0 18px 45px rgb(15 23 42/.18)}.workflow-select-option{display:flex;width:100%;align-items:center;justify-content:space-between;gap:.75rem;border-radius:.6rem;padding:.65rem .75rem;text-align:left;font-size:.85rem;color:#475569}.workflow-select-option:hover,.workflow-select-option.is-active{background:#ecfeff;color:#0e7490}.workflow-select-option.is-selected{background:#cffafe;color:#155e75;font-weight:700}.workflow-select-option:disabled{cursor:not-allowed;color:#cbd5e1}.workflow-select-message{display:flex;align-items:center;justify-content:center;gap:.5rem;padding:1rem;color:#94a3b8;font-size:.8rem}.workflow-select-spinner{height:1rem;width:1rem;border:2px solid #cbd5e1;border-top-color:#0891b2;border-radius:999px;animation:workflow-spin .8s linear infinite}.dark .workflow-select-trigger,.dark .workflow-select-panel{border-color:#475569;background:#0f172a;color:#e2e8f0}.dark .workflow-select-option{color:#cbd5e1}.dark .workflow-select-option:hover,.dark .workflow-select-option.is-active{background:rgb(8 145 178/.15);color:#a5f3fc}.dark .workflow-select-option.is-selected{background:rgb(6 182 212/.2);color:#cffafe}@keyframes workflow-spin{to{transform:rotate(360deg)}}.workflow-select-fade-enter-active,.workflow-select-fade-leave-active{transition:opacity .12s ease,transform .12s ease}.workflow-select-fade-enter-from,.workflow-select-fade-leave-to{opacity:0;transform:translateY(-3px)}
.workflow-select-trigger--static-colors:hover:not(:disabled, :focus-visible) { border-color: #cbd5e1; }
.dark .workflow-select-trigger--static-colors:hover:not(:disabled, :focus-visible) { border-color: #475569; }
.workflow-select-panel--static-colors { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
.dark .workflow-select-panel--static-colors { scrollbar-color: #64748b transparent; }
.workflow-select-panel--static-colors .workflow-select-option:hover:not(.is-active, .is-selected) { background: transparent; color: #475569; }
.dark .workflow-select-panel--static-colors .workflow-select-option:hover:not(.is-active, .is-selected) { color: #cbd5e1; }
</style>
