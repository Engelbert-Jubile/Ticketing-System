<template>
  <fieldset ref="list" class="min-w-0">
    <legend class="mb-2 text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $t('Checklist pekerjaan') }}</legend>
    <ol v-if="steps.length" class="space-y-2">
      <li v-for="(step, index) in steps" :key="step.id || index" class="grid grid-cols-[1.75rem_minmax(0,1fr)_2.25rem] items-start gap-2">
        <span class="grid size-7 place-items-center self-center rounded-full bg-teal-50 text-xs font-semibold text-teal-800 dark:bg-teal-950 dark:text-teal-200" aria-hidden="true">{{ index + 1 }}</span>
        <div>
          <input v-model="step.title" type="text" maxlength="200"
            :aria-label="$t('Langkah :number', { number: index + 1 })" :placeholder="index === 0 ? $t('Contoh: Periksa data sumber') : $t('Tulis langkah berikutnya')"
            :aria-invalid="Boolean(errors[`steps.${index}.title`])"
            class="w-full rounded-lg border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500 dark:border-slate-600 dark:bg-slate-900"
            @keydown.enter.prevent="addAfter(index)" />
          <p v-if="errors[`steps.${index}.title`]" role="alert" class="mt-1 text-xs text-rose-700 dark:text-rose-300">{{ errors[`steps.${index}.title`] }}</p>
        </div>
        <button type="button" :aria-label="$t('Hapus langkah :number', { number: index + 1 })"
          class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-rose-50 hover:text-rose-700 focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:bg-rose-950 dark:hover:text-rose-300"
          @click="removeStep(index)">
          <span class="material-icons !text-[18px]" aria-hidden="true">close</span>
        </button>
      </li>
    </ol>
    <button type="button" class="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-semibold text-teal-800 hover:bg-teal-50 focus-visible:ring-2 focus-visible:ring-teal-600 disabled:opacity-50 dark:text-teal-200 dark:hover:bg-teal-950"
      :disabled="steps.length >= 50" @click="addAfter(steps.length - 1)">
      <span class="material-icons !text-[18px]" aria-hidden="true">add</span>{{ $t('Tambah langkah') }}
    </button>
    <p v-if="errors.steps" role="alert" class="mt-1 text-xs text-rose-700 dark:text-rose-300">{{ errors.steps }}</p>
  </fieldset>
</template>

<script setup>
import { nextTick, ref } from 'vue'

defineProps({ errors: { type: Object, default: () => ({}) } })
const steps = defineModel({ type: Array, required: true })
const list = ref(null)

function focusStep(index) {
  nextTick(() => list.value?.querySelectorAll('input').item(index)?.focus())
}

function addAfter(index) {
  if (steps.value.length >= 50) return
  if (steps.value[index] && !steps.value[index].title.trim()) {
    focusStep(index)
    return
  }
  const next = [...steps.value]
  next.splice(index + 1, 0, { title: '' })
  steps.value = next
  focusStep(index + 1)
}

function removeStep(index) {
  steps.value = steps.value.filter((_, position) => position !== index)
  if (steps.value.length) focusStep(Math.min(index, steps.value.length - 1))
  else nextTick(() => list.value?.querySelector('button')?.focus())
}
</script>
