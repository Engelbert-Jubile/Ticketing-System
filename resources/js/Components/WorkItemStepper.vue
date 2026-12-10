<template>
  <nav :aria-label="$t('Langkah formulir')">
    <ol class="mx-auto flex max-w-3xl flex-wrap justify-center gap-2 sm:gap-4">
      <li v-for="(step, index) in steps" :key="step.key" class="flex flex-1 basis-24 sm:basis-0">
        <button type="button" :aria-current="index === current ? 'step' : undefined" :disabled="disabled"
          class="group flex w-full flex-col items-center gap-2 rounded-xl px-2 py-2 text-center text-xs font-semibold text-slate-600 transition hover:bg-slate-200/70 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-slate-300 dark:hover:bg-slate-800"
          @click="$emit('select', index)">
          <span class="flex size-8 items-center justify-center rounded-full text-sm"
            :class="index <= current ? 'bg-teal-700 text-white dark:bg-teal-400 dark:text-slate-900' : 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'">
            {{ index + 1 }}
          </span>
          <span>{{ $t(step.label) }}</span>
        </button>
      </li>
    </ol>
  </nav>
</template>

<script setup>
defineProps({
  steps: { type: Array, required: true },
  current: { type: Number, required: true },
  disabled: Boolean,
})
defineEmits(['select'])
</script>
