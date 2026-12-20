<template>
  <Head :title="status + ' · ' + title" />
  <main class="mx-auto mt-[min(12vh,5rem)] w-[calc(100%-2rem)] max-w-xl rounded-3xl border border-slate-200 bg-white p-6 shadow-lg dark:border-slate-700 dark:bg-slate-900 sm:p-9">
    <span class="material-icons text-3xl text-indigo-600 dark:text-indigo-300" aria-hidden="true">{{ icon }}</span>
    <p class="mt-3 text-sm font-semibold text-indigo-700 dark:text-indigo-300">HTTP {{ status }}</p>
    <h1 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ title }}</h1>
    <p class="mt-3 text-slate-700 dark:text-slate-200">{{ message }}</p>
    <p v-if="requestId" class="mt-3 text-sm text-slate-600 dark:text-slate-300">
      {{ requestIdLabel }}
      <code class="mt-1 block break-all">{{ requestId }}</code>
    </p>
    <div class="mt-6 flex flex-wrap gap-3">
      <a :href="actionUrl" class="rounded-xl bg-indigo-700 px-4 py-2 font-semibold text-white">{{ actionLabel }}</a>
      <a v-if="retryUrl" :href="retryUrl" class="rounded-xl border border-slate-300 px-4 py-2 font-semibold dark:border-slate-600">{{ retryLabel }}</a>
    </div>
  </main>
</template>

<script setup>
import { Head } from '@inertiajs/vue3'

defineOptions({ layout: page => page })
defineProps({
  status: Number,
  title: String,
  message: String,
  icon: String,
  requestId: String,
  requestIdLabel: String,
  actionUrl: String,
  actionLabel: String,
  retryUrl: String,
  retryLabel: String,
})
</script>
