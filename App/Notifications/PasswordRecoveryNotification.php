<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Translation\HasLocalePreference;

class PasswordRecoveryNotification extends ResetPassword
{
    public function __construct(string $token, private string $resetLocale)
    {
        parent::__construct($token);
    }

    protected function resetUrl($notifiable)
    {
        $locale = $notifiable instanceof HasLocalePreference ? $notifiable->preferredLocale() : $this->resetLocale;

        return route('password.reset', ['locale' => $locale, 'token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
    }
}
