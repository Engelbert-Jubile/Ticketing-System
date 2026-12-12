<template>
  <WorkItemProgress
    header-icon="pending_actions"
    :heading="$t('Tickets - In Progress')"
    :subtitle="$t('Daftar ticket yang sedang diproses.')"
    :empty-message="$t('Tidak ada ticket yang sedang diproses.')"
    :report-url="route('tickets.report')"
    :report-label="$t('Semua Ticket')"
    :items="tickets"
    :busy="refreshing"
    @refresh="refresh"
  >
    <template #actions="{ item: ticket }">
      <div v-if="ticket.status_actions?.length" class="w-44">
        <WorkflowSelect
          :options="ticket.status_actions.map(action => ({ value: action.url, label: action.label }))"
          :aria-label="$t('Update Status') + ' · ' + ticket.title"
          :placeholder="$t('Pilih status…')" :disabled="updatingStatus !== null || refreshing"
          @update:model-value="url => changeStatus(url, ticket)"
        />
      </div>
    </template>
  </WorkItemProgress>
</template>

<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import WorkItemProgress from '@/Components/WorkItemProgress.vue';
import WorkflowSelect from '@/Components/WorkflowSelect.vue';

const props = defineProps({
  tickets: { type: Array, default: () => [] },
});

const refreshing = ref(false);
const updatingStatus = ref(null);

function refresh() {
  refreshing.value = true;
  router.get(route('tickets.on-progress'), {}, {
    only: ['tickets'],
    preserveScroll: true,
    replace: true,
    onFinish: () => {
      refreshing.value = false;
    },
  });
}

function changeStatus(url, ticket) {
  const action = ticket.status_actions?.find(action => action.url === url);
  if (updatingStatus.value !== null || !action) return;
  if (action.value === 'confirmation') {
    router.visit(ticket.links.edit);
    return;
  }
  updatingStatus.value = ticket.id;
  router.patch(url, {}, {
    preserveScroll: true,
    onSuccess: () => refresh(),
    onFinish: () => { updatingStatus.value = null; },
  });
}
</script>
