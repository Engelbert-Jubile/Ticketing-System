<template>
  <span class="tabular-nums">
    <span class="sr-only">{{ format(value) }}</span>
    <span aria-hidden="true">{{ format(value * progress) }}</span>
  </span>
</template>

<script setup>
defineProps({
  value: { type: Number, required: true },
  progress: { type: Number, default: 1 },
  format: { type: Function, required: true },
})
</script>
