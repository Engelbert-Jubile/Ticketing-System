<template>
  <div>
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <span class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ label || $t('Deskripsi') }}</span>
      <span v-if="maxLength" class="text-xs tabular-nums"
        :class="overLimit ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">
        {{ $t(':count / :max karakter', countLabel) }}
      </span>
    </div>
    <p v-if="hint" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ hint }}</p>
    <div class="mt-2 overflow-hidden rounded-2xl border border-slate-200/80 dark:border-slate-700/60">
      <RichTextQuill v-model="description" :aria-label="label || $t('Deskripsi')" inline-images :count-characters="Boolean(maxLength)"
        @character-count="characterCount = $event" @image-processing="$emit('image-processing', $event)" />
    </div>
    <p v-if="overLimit || error" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert">
      {{ overLimit ? $t('Deskripsi maksimal :max karakter.', { max: countLabel.max }) : error }}
    </p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { uiLocale } from '../i18n'
import RichTextQuill from './RichTextQuill.vue'

const props = defineProps({
  label: String,
  hint: String,
  maxLength: Number,
  error: String,
})
const description = defineModel({ type: String, default: '' })
const emit = defineEmits(['image-processing', 'limit-change'])
const characterCount = ref(0)
const overLimit = computed(() => Boolean(props.maxLength && characterCount.value > props.maxLength))
const countLabel = computed(() => {
  const format = new Intl.NumberFormat(uiLocale.value)
  return { count: format.format(characterCount.value), max: format.format(props.maxLength) }
})
watch(overLimit, value => emit('limit-change', value), { immediate: true })
</script>
