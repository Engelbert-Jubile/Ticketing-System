<template>
  <WorkItemCreateForm v-bind="$props" />
</template>

<script setup>
import WorkItemCreateForm from '@/Components/WorkItemCreateForm.vue'

defineOptions({ inheritAttrs: false })
defineProps(['defaults', 'priorityOptions', 'descriptionMaxLength', 'userOptions', 'meta'])
</script>
