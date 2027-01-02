<template>
  <WorkItemReport kind="ticket" in-progress :items="items" :status-options="statusOptions"
    :filters="filters" :filter-status-options="filterStatusOptions"
    :priority-options="priorityOptions" :min-deadline="minDeadline" />
</template>

<script setup>
import WorkItemReport from '../WorkItemReport.vue'

defineProps({
  items: { type: Object, required: true },
  statusOptions: { type: Array, required: true },
  filters: { type: Object, required: true },
  filterStatusOptions: { type: Array, required: true },
  priorityOptions: { type: Array, required: true },
  minDeadline: String,
})
</script>
