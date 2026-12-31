<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailVerificationCodes;
use App\Support\SecurityPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VerifyEmailController extends Controller
{
    public function __construct(private EmailVerificationCodes $codes) {}

    public function notice(Request $request, string $locale): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail() || SecurityPolicy::skipsDummyOtp($request->user())) {
            return redirect()->to(portalEntryUrl($locale));
        }

        return Inertia::render('Auth/VerifyEmail', [
            'verifyUrl' => route('verification.code', ['locale' => $locale], false),
            'resendUrl' => route('verification.send', ['locale' => $locale], false),
            'expiresInMinutes' => EmailVerificationCodes::EXPIRES_IN_MINUTES,
        ]);
    }

    public function verify(Request $request, string $locale): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail() || SecurityPolicy::skipsDummyOtp($user)) {
            return redirect()->to(portalEntryUrl($locale));
        }

        $code = $request->post('otp');
        $redirect = redirect()->route('verification.notice', ['locale' => $locale]);
        if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code)) {
            return $redirect->withErrors(['otp' => __('Enter a six-digit verification code.')]);
        }

        if (! $this->codes->verify($user, $code)) {
            return $redirect->withErrors(['otp' => __('This code is incorrect, expired, or has reached its attempt limit.')]);
        }

        return redirect()->to(portalEntryUrl($locale, ['verified' => 1]));
    }

    public function resend(Request $request, string $locale): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail() || SecurityPolicy::skipsDummyOtp($user)) {
            return redirect()->to(portalEntryUrl($locale));
        }

        $redirect = redirect()->route('verification.notice', ['locale' => $locale]);
        try {
            if ($this->codes->send($user)) {
                return $redirect->with('status', 'verification-code-sent');
            }
        } catch (\Throwable) {
            return $redirect->withErrors(['resend' => __('Could not send the verification code. Request another code to try again.')]);
        }

        return $redirect->withErrors(['resend' => __('Please wait before requesting another verification code.')]);
    }

    public function legacy(Request $request, string $locale): RedirectResponse
    {
        return redirect()->route($request->user() ? 'verification.notice' : 'login', ['locale' => $locale]);
    }
}
