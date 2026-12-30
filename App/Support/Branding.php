<?php

namespace App\Support;

use App\Services\SettingsService;
use Illuminate\Support\Facades\Storage;

final class Branding
{
    public const NAME = 'TICKME!';

    public const TAGLINE = 'Ticketing, Integration & Collaboration – KFTD Project Management Ecosystem';

    public const TITLE = self::NAME.' - '.self::TAGLINE;

    public const LOGO = 'branding/tickme-horizontal.png';

    public const LOGO_JPEG = 'branding/tickme-horizontal.jpg';

    public const EMAIL_LOGO_CID = 'tickme-logo@branding';

    public const STACKED_LOGO = 'branding/tickme-stacked.png';

    public static function normalizeName(mixed $name): string
    {
        return match (strtolower(trim((string) $name))) {
            '', 'tickora', 'tickora - ticket management system', 'tactic',
            'tactic - ticket integrated center', 'task & ticket integrated center',
            'tactic - task & ticket integrated center', 'tickme!' => self::NAME,
            default => trim((string) $name),
        };
    }

    public static function shared(): array
    {
        return [
            'name' => self::name(),
            'tagline' => self::TAGLINE,
            'title' => self::name().' - '.self::TAGLINE,
            'logo' => self::logoUrl(),
            'stacked_logo' => self::logoUrl(stacked: true),
            'custom_logo' => self::customLogoUrl() !== null,
        ];
    }

    public static function logoUrl(bool $stacked = false): string
    {
        if ($custom = self::customLogoUrl()) {
            return $custom;
        }
        $path = $stacked ? self::STACKED_LOGO : self::LOGO;

        return asset($path).'?v='.filemtime(public_path($path));
    }

    public static function name(): string
    {
        try {
            return self::normalizeName(app(SettingsService::class)->get('general', 'app_name', config('app.name')));
        } catch (\Throwable) {
            return self::normalizeName(config('app.name'));
        }
    }

    public static function storedLogo(): ?string
    {
        try {
            $path = app(SettingsService::class)->get('general', 'app_logo_path');

            return is_string($path) && preg_match('~^settings/[a-z0-9_-]+\.(?:png|jpe?g|webp|gif)$~iD', $path)
                && Storage::disk('public')->exists($path) ? $path : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function customLogoUrl(): ?string
    {
        $path = self::storedLogo();

        return $path ? route('branding.logo', ['version' => basename($path)], false) : null;
    }

    public static function printLogoDataUri(string $pngPath = self::LOGO): string
    {
        $supportsPng = function_exists('imagecreatefrompng');
        $path = $supportsPng ? $pngPath : self::LOGO_JPEG;
        $mime = $supportsPng ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents(public_path($path)));
    }
}
