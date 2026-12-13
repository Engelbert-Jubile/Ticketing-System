<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;

class SettingsMail
{
    private const MAILER = 'portal-settings';

    public function __construct(private SettingsService $settings) {}

    public function configure(): ?string
    {
        $values = $this->settings->getGroup('notifications');
        if (empty($values['smtp_host'])) {
            return null;
        }
        $security = $values['smtp_encryption'] ?? 'tls';
        $address = $values['smtp_from_address'] ?? config('mail.from.address');
        $name = $values['smtp_from_name'] ?? config('mail.from.name');
        $connection = [
            'transport' => 'smtp', 'host' => $values['smtp_host'], 'port' => $values['smtp_port'] ?? 587,
            'username' => $values['smtp_username'] ?? null,
            'password' => $this->settings->getRaw('notifications', 'smtp_password'),
            'scheme' => $security === 'ssl' ? 'smtps' : 'smtp',
            'auto_tls' => $security === 'tls', 'require_tls' => $security === 'tls', 'timeout' => 10,
            'from' => ['address' => $address, 'name' => $name],
        ];
        $key = 'mail.mailers.'.self::MAILER;
        if (config($key) !== $connection) {
            config([$key => $connection]);
            Mail::purge(self::MAILER);
        }

        return self::MAILER;
    }
}
