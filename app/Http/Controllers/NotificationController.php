<?php

namespace App\Http\Controllers;

use App\Support\NotificationText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $locale = app()->getLocale();

        $notifications = $request->user()->notifications()
            ->latest()
            ->paginate(20)
            ->through(fn ($n) => [
                'id' => $n->id,
                'data' => $n->data,
                // The same bold first line and text the app shows, in the
                // page's language.
                ...NotificationText::render($n->data, $locale),
                'read_at' => $n->read_at,
                // Carbon has no Hinglish: English "2 hours ago" reads right there.
                'created_at' => $n->created_at?->locale($locale === 'hinglish' ? 'en' : $locale)->diffForHumans(),
            ]);

        // Not "notifications": that is the shared prop with the bell's
        // unread count, and the page's list replaced it, so the badge
        // vanished on this page (QA 4 Dec 2026).
        return Inertia::render('notifications/Index', [
            'alerts' => $notifications,
        ]);
    }

    public function markRead(Request $request, string $id): RedirectResponse
    {
        $request->user()->notifications()->where('id', $id)->first()?->markAsRead();

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('toast', ['type' => 'success', 'message' => __('All notifications marked as read.')]);
    }
}
