<?php

namespace App\Support;

use Illuminate\Http\Request;

final class BackgroundPoll
{
    public const TICKET_PAGES = [
        'tickets.create', 'tickets.on-progress', 'tickets.report', 'tickets.report.deleted',
        'tickets.report.detail.view', 'tickets.show', 'tickets.edit',
    ];

    public static function matches(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if (self::isTicketStream($request)) {
            return true;
        }

        if ($request->header('X-Background-Poll') !== '1') {
            return false;
        }

        return $request->routeIs('notifications.index', 'tickets.collaboration', 'settings.audit', 'tickets.updates')
            || ($request->hasHeader('X-Inertia-Partial-Data') && $request->routeIs(...self::TICKET_PAGES));
    }

    public static function isTicketStream(Request $request): bool
    {
        return $request->routeIs('tickets.updates')
            && in_array('text/event-stream', $request->getAcceptableContentTypes(), true);
    }
}
