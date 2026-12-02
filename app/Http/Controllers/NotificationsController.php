<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * In-app notifications controller (LEAD-04): the bell page and its
 * mark-read actions.
 *
 * Ownership strategy: notifications are resolved THROUGH the current
 * user's relation — a UUID owned by another user is simply not found and
 * the response is a plain 404 with no existence leak. No route model
 * binding on purpose: the `{notification}` param is a UUID from the
 * `notifications` table (morph-keyed, not a first-class app model), so
 * the ID is resolved manually via `$user->notifications()`.
 *
 * These routes are deliberately OUTSIDE the `agent.config` read-only
 * gate: reading notifications is not a business write, and the spec keeps
 * the bell usable while the config is pending.
 */
class NotificationsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->owner($request);

        // Unread first (newest first) — what the badge counts — followed
        // by the ten most recent read ones for context.
        $unread = $user->unreadNotifications()->latest()->get();
        $read = $user->readNotifications()->latest()->limit(10)->get();

        return Inertia::render('Notifications/Index', [
            'unread' => NotificationResource::collection($unread),
            'read' => NotificationResource::collection($read),
        ]);
    }

    public function markRead(Request $request): RedirectResponse
    {
        $notification = $this->owner($request)->notifications()
            ->whereKey((string) $request->route('notification'))
            ->first();

        if ($notification === null) {
            abort(404);
        }

        $notification->markAsRead();

        Toast::success('Notificação marcada como lida!');

        return redirect()->route('notifications.index');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $this->owner($request)->unreadNotifications()->update(['read_at' => now()]);

        Toast::success('Todas as notificações foram lidas!');

        return redirect()->route('notifications.index');
    }

    /**
     * The `auth` middleware guarantees an authenticated user on these routes.
     */
    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        return $user;
    }
}
