<template>
  <nav :aria-label="$t('Langkah formulir')">
    <ol class="mx-auto flex max-w-3xl justify-center">
      <li v-for="(step, index) in steps" :key="step.key" class="relative flex min-w-0 flex-1">
        <button type="button" :aria-current="index === current ? 'step' : undefined" :disabled="disabled"
          class="group flex w-full flex-col items-center gap-2 rounded-xl px-1 py-2 text-center text-xs font-semibold text-slate-600 focus-visible:outline-none dark:text-slate-300 sm:px-2"
          @click="$emit('select', index)">
          <span class="flex size-8 items-center justify-center rounded-full text-sm transition-shadow group-hover:ring-2 group-hover:ring-teal-600/40 group-focus-visible:ring-2 group-focus-visible:ring-teal-600 group-focus-visible:ring-offset-2 group-disabled:ring-0 dark:group-focus-visible:ring-teal-300 dark:group-focus-visible:ring-offset-slate-900"
            :class="index <= current ? 'bg-teal-700 text-white dark:bg-teal-400 dark:text-slate-900' : 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'">
            {{ index + 1 }}
          </span>
          <span class="w-full break-words">{{ $t(step.label) }}</span>
        </button>
        <span v-if="index < steps.length - 1" aria-hidden="true"
          class="pointer-events-none absolute left-full top-6 z-10 h-0.5 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-slate-300 dark:bg-slate-600 sm:w-7" />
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
