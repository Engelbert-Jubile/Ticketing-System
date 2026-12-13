<?php

namespace App\Support;

use App\Services\SettingsService;
use Carbon\Carbon;

final class PortalNotices
{
    public static function announcement(bool $public = false): array
    {
        try {
            $general = app(SettingsService::class)->getGroup('general');
            $audience = $general['announcement_audience'] ?? 'all';
            $timezone = $general['timezone'] ?? config('app.timezone');
            $start = $general['announcement_starts_at'] ?? null;
            $end = $general['announcement_ends_at'] ?? null;
            $now = now($timezone);
            if (empty($general['announcement_enabled']) || ($audience !== 'all' && $audience !== ($public ? 'public' : 'portal'))
                || ($start && $now->lt(Carbon::parse($start, $timezone)->startOfDay()))
                || ($end && $now->gt(Carbon::parse($end, $timezone)->endOfDay()))) {
                return ['enabled' => false];
            }

            return [
                'enabled' => true, 'title' => $general['announcement_title'] ?? null,
                'body' => $general['announcement_body'] ?? null,
                'start_at' => $start, 'end_at' => $end,
                'level' => $general['announcement_level'] ?? 'info',
                'dismissible' => $general['announcement_dismissible'] ?? true,
            ];
        } catch (\Throwable) {
            return ['enabled' => false];
        }
    }

    public static function maintenance(): array
    {
        try {
            $general = app(SettingsService::class)->getGroup('general');
            $timezone = $general['timezone'] ?? config('app.timezone');
            $estimate = $general['maintenance_expected_at'] ?? null;

            return [
                'enabled' => config('features.maintenance_controls', true) && (bool) ($general['maintenance_enabled'] ?? false),
                'message' => $general['maintenance_message'] ?? null,
                'estimate' => $estimate ? Carbon::parse($estimate, $timezone)->toIso8601String() : null,
                'games' => $general['maintenance_games_enabled'] ?? true,
            ];
        } catch (\Throwable) {
            return ['enabled' => false];
        }
    }
}
