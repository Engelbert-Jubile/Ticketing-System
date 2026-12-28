<div class="space-y-5">
    <p class="text-sm text-slate-600 dark:text-slate-300">
        {{ __('Enter the six-digit code from your email.') }}
        <strong class="break-all">{{ auth()->user()->email }}</strong>
    </p>

    @if (session('status') === 'verification-code-sent')
        <p role="status" class="text-sm text-emerald-700">{{ __('Verification code sent. Check your inbox or spam folder.') }}</p>
    @endif
    @if (session('error'))
        <p role="alert" class="text-sm text-rose-700">{{ session('error') }}</p>
    @endif

    <form method="POST" action="{{ route('verification.code') }}" class="space-y-3">
        @csrf
        <label for="verification-otp" class="block text-sm font-semibold">{{ __('Verification code') }}</label>
        <input id="verification-otp" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code"
               required pattern="[0-9]{6}" maxlength="6" placeholder="000000"
               class="w-full rounded-xl border-slate-300 text-center text-xl font-semibold tracking-widest">
        @error('otp')
            <p role="alert" class="text-sm text-rose-700">{{ $message }}</p>
        @enderror
        <x-primary-button>{{ __('Verify and continue') }}</x-primary-button>
    </form>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit" class="text-sm font-semibold text-indigo-700 hover:underline">{{ __('Resend code') }}</button>
        @error('resend')
            <p role="alert" class="mt-2 text-sm text-rose-700">{{ $message }}</p>
        @enderror
    </form>
</div>
