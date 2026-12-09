<template>
  <Head>
    <link head-key="remixicon" rel="stylesheet" href="/fonts/remixicon/remixicon.css" />
  </Head>

  <div class="welcome-page">
    <header class="welcome-header">
      <a class="welcome-brand" :href="resolveRoute('welcome')">
        <BrandLogo />
      </a>
      <p>{{ page.props.branding.tagline }}</p>
    </header>

    <main class="welcome-main" aria-labelledby="welcome-title">
      <div class="welcome-panel welcome-panel--auth">
        <div class="welcome-auth-form">
          <slot />
        </div>

        <ul class="welcome-modules" role="list">
          <li v-for="module in modules" :key="module.title" class="welcome-module">
            <i :class="module.icon" aria-hidden="true"></i>
            <div>
              <span>{{ $t(module.title) }}</span>
              <p>{{ $t(module.description) }}</p>
            </div>
          </li>
        </ul>
      </div>
    </main>

    <footer class="welcome-footer">
      <p>
        &copy; 2026
        <a href="https://kftd.co.id/" target="_blank" rel="noopener">Kimia Farma Trading &amp; Distribution</a>.
        {{ $t('All rights reserved.') }}
      </p>
      <p>Made by IT KFTD</p>
    </footer>
  </div>
</template>

<script setup>
import { Head, usePage } from '@inertiajs/vue3'
import BrandLogo from '../Components/BrandLogo.vue'
import resolveRoute from '../utils/resolveRoute'
import '../../css/welcome.css'

const page = usePage()
const modules = [
  { title: 'Ticket', icon: 'ri-ticket-2-line', description: 'Track requests and follow-ups.' },
  { title: 'Task', icon: 'ri-task-line', description: 'Assign work and track deadlines.' },
  { title: 'Project', icon: 'ri-folder-3-line', description: 'Plan projects and monitor progress.' },
]
</script>

