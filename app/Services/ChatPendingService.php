<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pending window for queued agent turns. Onboarding and config adjustment
 * share the default `chat` channel. While the window is set, exactly one turn
 * is queued or running there — a second POST is refused until the job answers.
 * Lead simulations own their independent per-conversation windows instead.
 *
 * The window is opened right before the dispatch and closed by the job's
 * `finally` (success or failure). A worker that died mid-turn is cleaned by
 * the render-side stale window (pendingForRender): a lost worker never locks
 * the user out of their own chat.
 */
class ChatPendingService
{
    /** A window older than this is stale: the worker died mid-turn. */
    public const STALE_AFTER_MINUTES = 5;

    public const CHANNEL_CHAT = 'chat';

    /**
     * Open the window for one dispatched turn: refuses (422) while a turn is
     * already in flight on this channel, then stamps its flag on the shared
     * config row. Pending onboarding users have no row yet — the default
     * channel creates the (empty) one.
     *
     * @param  'chat'  $channel
     */
    public static function begin(User $user, string $channel = self::CHANNEL_CHAT): void
    {
        $column = self::columnFor($channel);

        DB::transaction(function () use ($user, $channel, $column): void {
            $config = AgentConfig::query()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($config !== null && self::pendingSince($config, $channel) !== null) {
                throw ValidationException::withMessages([
                    'message' => 'Aguarde o agente responder.',
                ]);
            }

            AgentConfig::query()->updateOrCreate(
                ['user_id' => $user->id],
                [$column => now()],
            );
        });
    }

    /**
     * Close the channel window (the job's `finally`): success or failure, the
     * next turn on that channel may be dispatched.
     *
     * @param  'chat'  $channel
     */
    public static function clear(User $user, string $channel = self::CHANNEL_CHAT): void
    {
        AgentConfig::query()->where('user_id', $user->id)->update([
            self::columnFor($channel) => null,
        ]);
    }

    /**
     * The pending state a chat page renders — with the render-side self-heal:
     * a window older than the stale limit belongs to a dead worker, so it is
     * cleared on the spot and the channel renders as idle.
     *
     * @param  'chat'  $channel
     */
    public static function pendingForRender(User $user, string $channel = self::CHANNEL_CHAT): bool
    {
        self::columnFor($channel);

        $config = AgentConfig::query()->where('user_id', $user->id)->first();
        $since = $config === null ? null : self::pendingSince($config, $channel);

        if ($since === null) {
            return false;
        }

        if ($since->lt(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            self::clear($user, $channel);

            return false;
        }

        return true;
    }

    private static function pendingSince(AgentConfig $config, string $channel): ?Carbon
    {
        return match ($channel) {
            self::CHANNEL_CHAT => $config->chat_pending_since,
            default => throw new InvalidArgumentException("Unknown chat pending channel [{$channel}]."),
        };
    }

    private static function columnFor(string $channel): string
    {
        return match ($channel) {
            self::CHANNEL_CHAT => 'chat_pending_since',
            default => throw new InvalidArgumentException("Unknown chat pending channel [{$channel}]."),
        };
    }
}
