<?php

namespace App\Http\Controllers\Api\Worker;

use App\Http\Controllers\Controller;
use App\Support\NotificationText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Paginated notifications with the unread count.
     */
    public function index(Request $request): JsonResponse
    {
        // In the karigar's language (the app saves it with PATCH /me/locale).
        $locale = $request->user()->locale;

        $notifications = $request->user()->notifications()
            ->latest()
            ->paginate(20)
            ->through(fn ($n) => [
                'id' => $n->id,
                'type' => $n->data['type'] ?? null,
                ...NotificationText::render($n->data, $locale),
                // Opens the application (and its hire offer) from the row.
                'application_id' => $n->data['application_id'] ?? null,
                // What a tap opens: the AI call, the job or the chat. The apps
                // already read these from a push; without them a screening
                // row opened the job instead of the call.
                'screening_call_id' => $n->data['screening_call_id'] ?? null,
                'job_listing_id' => $n->data['job_listing_id'] ?? null,
                'conversation_id' => $n->data['conversation_id'] ?? null,
                'url' => $n->data['url'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'created_ago' => $n->created_at?->diffForHumans(),
            ]);

        return response()->json([
            'notifications' => $notifications,
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Mark one notification as read.
     */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->where('id', $id)->first()?->markAsRead();

        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['unread' => 0]);
    }
}
