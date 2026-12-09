<template>
  <Head :title="$t(token ? 'Password baru' : 'Pulihkan akun')" />
  <div class="welcome-auth-heading">
    <h1 id="welcome-title">{{ $t(token ? 'Buat password baru' : 'Pulihkan akun') }}</h1>
    <p class="welcome-intro">
      {{ $t(token ? 'Tautan hanya dapat digunakan sekali.' : 'Masukkan email akun untuk menerima tautan pemulihan.') }}
    </p>
  </div>

  <div v-if="page.props.flash?.success" role="status" class="welcome-notice mb-5">
    <i class="ri-checkbox-circle-line text-emerald-700" aria-hidden="true"></i>
    <p>{{ page.props.flash.success }}</p>
  </div>

  <form class="space-y-4" @submit.prevent="submit">
    <div class="space-y-1">
      <label for="recovery-email" class="block text-sm font-semibold text-slate-700">{{ $t('Email') }}</label>
      <div class="relative">
        <i class="ri-mail-line pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-600" aria-hidden="true"></i>
        <input
          id="recovery-email"
          v-model="form.email"
          type="email"
          autocomplete="email"
          required
          :aria-invalid="Boolean(form.errors.email)"
          :aria-describedby="form.errors.email ? 'recovery-error-email' : undefined"
          class="welcome-field pl-10"
        />
      </div>
    </div>

    <template v-if="token">
      <div class="space-y-1">
        <label for="recovery-password" class="block text-sm font-semibold text-slate-700">{{ $t('Password baru') }}</label>
        <input
          id="recovery-password"
          v-model="form.password"
          type="password"
          autocomplete="new-password"
          required
          :aria-invalid="Boolean(form.errors.password)"
          :aria-describedby="form.errors.password ? 'recovery-error-password' : undefined"
          class="welcome-field px-3"
        />
      </div>
      <div class="space-y-1">
        <label for="recovery-confirmation" class="block text-sm font-semibold text-slate-700">{{ $t('Ulangi password') }}</label>
        <input
          id="recovery-confirmation"
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          required
          class="welcome-field px-3"
        />
      </div>
    </template>

    <p v-for="(message, field) in form.errors" :id="'recovery-error-' + field" :key="field" role="alert" class="text-sm text-rose-600">
      {{ message }}
    </p>

    <button
      type="submit"
      class="welcome-action welcome-action--primary w-full"
      :disabled="form.processing"
      :aria-busy="form.processing"
    >
      {{ $t(form.processing ? 'Memproses…' : token ? 'Simpan password' : 'Kirim tautan') }}
      <i :class="token ? 'ri-lock-2-line' : 'ri-mail-send-line'" aria-hidden="true"></i>
    </button>
  </form>

  <div class="welcome-auth-links">
    <a :href="resolveRoute('login')" class="welcome-auth-link">
      <i class="ri-arrow-left-line" aria-hidden="true"></i> {{ $t('Kembali ke login') }}
    </a>
  </div>
</template>

<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3'
import MinimalAuthLayout from '@/Layouts/MinimalAuthLayout.vue'
import resolveRoute from '@/utils/resolveRoute'
defineOptions({ layout: MinimalAuthLayout })
const props = defineProps({ token: String, email: String })
const page = usePage()
const form = useForm({ email: props.email || '', token: props.token, password: '', password_confirmation: '' })
const submit = () => form.post(resolveRoute(props.token ? 'password.update' : 'password.email'), { onSuccess: () => form.reset('password', 'password_confirmation') })
</script>
