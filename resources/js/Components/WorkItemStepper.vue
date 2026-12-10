<template>
  <nav :aria-label="$t('Langkah formulir')">
    <ol class="mx-auto flex max-w-3xl justify-center">
      <li v-for="(step, index) in steps" :key="step.key" class="relative flex min-w-0 flex-1">
        <button type="button" :aria-current="index === current ? 'step' : undefined" :disabled="disabled"
          class="flex w-full flex-col items-center gap-2 rounded-xl px-1 py-2 text-center text-xs font-semibold text-slate-600 transition hover:bg-slate-200/70 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-slate-300 dark:hover:bg-slate-800 sm:px-2"
          @click="$emit('select', index)">
          <span class="flex size-8 items-center justify-center rounded-full text-sm"
            :class="index <= current ? 'bg-teal-700 text-white dark:bg-teal-400 dark:text-slate-900' : 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'">
            {{ index + 1 }}
          </span>
          <span class="w-full break-words">{{ $t(step.label) }}</span>
        </button>
        <span v-if="index < steps.length - 1" aria-hidden="true"
          class="pointer-events-none absolute left-full top-6 z-10 h-0.5 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full bg-slate-300 dark:bg-slate-600 sm:w-7" />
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
