<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The pending window shared by BOTH agent chats (onboarding and
 * adjustment): while `chat_pending_since` is set, exactly one turn is
 * queued or running for the user — a second POST is refused until the
 * job answers, whichever chat it comes from.
 *
 * The window is opened right before the dispatch and closed by the
 * job's `finally` (success or failure). A worker that died mid-turn
 * is cleaned by the render-side stale window (pendingForRender): a
 * lost worker never locks the user out of their own chat.
 */
class ChatPendingService
{
    /** A window older than this is stale: the worker died mid-turn. */
    public const STALE_AFTER_MINUTES = 5;

    /**
     * Open the window for one dispatched turn: refuses (422) while a
     * turn is already in flight, then stamps the flag on the shared
     * config row. Pending onboarding users have no row yet — the
     * window creates the (empty) one.
     */
    public static function begin(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $config = AgentConfig::query()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($config !== null && $config->chat_pending_since !== null) {
                throw ValidationException::withMessages([
                    'message' => 'Aguarde o agente responder.',
                ]);
            }

            AgentConfig::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['chat_pending_since' => now()],
            );
        });
    }

    /**
     * Close the window (the job's `finally`): success or failure, the
     * next turn may be dispatched.
     */
    public static function clear(User $user): void
    {
        AgentConfig::query()->where('user_id', $user->id)->update(['chat_pending_since' => null]);
    }

    /**
     * The `chat_pending` the chat pages render — with the render-side
     * self-heal: a window older than the stale limit belongs to a
     * dead worker, so it is cleared on the spot and the chat renders
     * as idle.
     */
    public static function pendingForRender(User $user): bool
    {
        $since = AgentConfig::query()->where('user_id', $user->id)->first()?->chat_pending_since;

        if ($since === null) {
            return false;
        }

        if ($since->lt(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            self::clear($user);

            return false;
        }

        return true;
    }
}
