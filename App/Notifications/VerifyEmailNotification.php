<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification
{
    public function __construct(public readonly string $code, private readonly int $expiresInMinutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your :app email verification code', ['app' => config('app.name')]))
            ->greeting(__('Hello!'))
            ->line(__('Enter this six-digit code on the email verification page.'))
            ->line($this->code)
            ->line(__('This code expires in :minutes minutes. If you did not create an account, you can ignore this email.', [
                'minutes' => $this->expiresInMinutes,
            ]));
    }
}
