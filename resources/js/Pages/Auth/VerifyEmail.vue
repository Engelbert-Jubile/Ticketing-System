<template>
  <Head :title="$t('Verify your email')" />

  <div class="mx-auto w-full max-w-sm">
    <div class="welcome-auth-heading text-center">
      <div class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-2xl bg-indigo-50 text-indigo-700 ring-1 ring-indigo-100">
        <i class="ri-mail-check-line text-2xl" aria-hidden="true"></i>
      </div>
      <h1 id="welcome-title">{{ $t('Verify your email') }}</h1>
      <p class="welcome-intro mt-2">{{ $t('Enter the six-digit code from your email.') }}</p>
      <p v-if="email" class="mt-1 break-all text-sm font-semibold text-slate-700">{{ email }}</p>
    </div>

    <form class="space-y-3" @submit.prevent="verify">
      <label for="verification-otp" class="block text-sm font-semibold text-slate-700">{{ $t('Verification code') }}</label>
      <input
        id="verification-otp"
        :value="form.otp"
        class="welcome-field otp-field w-full"
        name="otp"
        type="text"
        inputmode="numeric"
        autocomplete="one-time-code"
        pattern="[0-9]{6}"
        placeholder="000000"
        required
        :aria-invalid="Boolean(form.errors.otp)"
        :aria-describedby="form.errors.otp ? 'verification-otp-error' : 'verification-otp-hint'"
        @input="updateCode"
      />
      <p v-if="form.errors.otp" id="verification-otp-error" role="alert" class="text-sm font-medium text-rose-700">
        {{ form.errors.otp }}
      </p>
      <p id="verification-otp-hint" class="text-xs text-slate-600">
        {{ $t('The code is valid for :minutes minutes.', { minutes: expiresInMinutes }) }}
      </p>
      <button
        type="submit"
        data-action-feedback
        class="welcome-action welcome-action--primary w-full justify-center disabled:opacity-60"
        :disabled="form.otp.length !== 6 || busy"
        :aria-busy="form.processing"
      >
        {{ $t('Verify and continue') }}
      </button>
    </form>

    <div class="mt-5 space-y-3 text-center">
      <p v-if="page.props.status === 'verification-code-sent'" role="status" class="text-sm font-medium text-emerald-700">
        {{ $t('Verification code sent. Check your inbox or spam folder.') }}
      </p>
      <p v-if="message" role="alert" class="text-sm font-medium text-rose-700">{{ message }}</p>
      <form @submit.prevent="resend">
        <button type="submit" :disabled="busy" class="text-sm font-semibold text-indigo-700 underline-offset-4 hover:underline disabled:opacity-60">
          {{ resendForm.processing ? $t('Sending…') : $t('Resend code') }}
        </button>
      </form>
      <form class="border-t border-slate-200 pt-3" @submit.prevent="logoutForm.post(resolveRoute('logout'))">
        <button type="submit" :disabled="busy" class="text-sm font-medium text-slate-600 hover:underline disabled:opacity-60">
          {{ $t('Logout') }}
        </button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MinimalAuthLayout from '../../Layouts/MinimalAuthLayout.vue';
import resolveRoute from '../../utils/resolveRoute';

defineOptions({ layout: MinimalAuthLayout });

const props = defineProps({
  verifyUrl: { type: String, required: true },
  resendUrl: { type: String, required: true },
  expiresInMinutes: { type: Number, required: true },
});

const page = usePage();
const form = useForm({ otp: '' });
const resendForm = useForm({});
const logoutForm = useForm({});
const email = computed(() => page.props.auth?.user?.email ?? '');
const busy = computed(() => form.processing || resendForm.processing || logoutForm.processing);
const message = computed(() => resendForm.errors.resend || page.props.flash?.error);

function updateCode(event) {
  form.otp = event.target.value.replace(/[^0-9]/g, '').slice(0, 6);
  event.target.value = form.otp;
  form.clearErrors('otp');
}

function verify() {
  if (busy.value || form.otp.length !== 6) return;
  form.post(props.verifyUrl, {
    preserveScroll: true,
    onError: () => form.reset(),
  });
}

function resend() {
  if (busy.value) return;
  resendForm.post(props.resendUrl, {
    preserveScroll: true,
    onSuccess: () => form.resetAndClearErrors(),
  });
}
</script>

<style scoped>
.otp-field {
  padding-inline: 1rem;
  font-size: 1.5rem;
  font-variant-numeric: tabular-nums;
  font-weight: 650;
  letter-spacing: .45em;
  text-align: center;
  text-indent: .45em;
}

.otp-field::placeholder {
  color: #94a3b8;
}
</style>
