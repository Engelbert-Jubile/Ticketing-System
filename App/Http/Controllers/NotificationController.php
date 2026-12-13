<?php

namespace App\Http\Controllers;

use App\Support\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['notifications' => NotificationFeed::for($request->user())]);
    }

    protected function notificationResponse(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notifications' => NotificationFeed::for($request->user()),
            ]);
        }

        return back();
    }

    protected function userNotificationQuery(Request $request, string $id)
    {
        return NotificationFeed::query($request->user())->whereKey($id);
    }

    public function read(Request $request, string $locale, string $id): RedirectResponse
    {
        $notification = $this->userNotificationQuery($request, $id)->firstOrFail();
        $notification->markAsRead();
        $url = NotificationFeed::items(collect([$notification]))->first()['url'];

        return $url ? redirect()->to($url) : back();
    }

    public function mark(Request $request, string $locale, string $id): RedirectResponse|JsonResponse
    {
        $this->userNotificationQuery($request, $id)->firstOrFail()->markAsRead();

        return $this->notificationResponse($request);
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $readAt = now();
        $count = NotificationFeed::query($request->user())->unread()->update(['read_at' => $readAt]);
        if ($count > 0) {
            app(\App\Services\PortalAudit::class)->change($request, 'notifications', 'Mark all as read', ['unread_count' => $count], ['updated_count' => $count, 'read_at' => $readAt->toIso8601String()]);
        }

        return $this->notificationResponse($request);
    }

    public function destroy(Request $request, string $locale, string $id): RedirectResponse|JsonResponse
    {
        $this->userNotificationQuery($request, $id)->firstOrFail()->delete();

        return $this->notificationResponse($request);
    }
}
