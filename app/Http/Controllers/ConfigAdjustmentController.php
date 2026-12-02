<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendAdjustmentMessageRequest;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\ChatPendingService;
use App\Services\ConfigAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Conversational config adjustment (CONF-04): a chat that tweaks the
 * learned agent identity one request at a time. Guarded to complete
 * configs — adjusting what does not exist yet makes no sense, pending
 * users are sent back to the onboarding chat. Ownership is implicit
 * (the conversation and the config are keyed by user_id), so there is
 * no route model binding to scope.
 *
 * The mutation endpoints are thin on purpose: open the pending window
 * (shared with the onboarding chat — one turn per user), queue the
 * turn, redirect back fast — zero model calls in the request. The
 * reply arrives through the page polling (the job closes the window
 * in its `finally`); a failure surfaces the same way.
 */
class ConfigAdjustmentController extends Controller
{
    public function __construct(private readonly ConfigAdjustmentService $service) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->owner($request);

        if (! AgentConfigService::isComplete($user)) {
            return redirect()->route('onboarding.show');
        }

        return Inertia::render('Config/Adjust', [
            'messages' => $this->service->messagesFor($user),
            'chat_pending' => ChatPendingService::pendingForRender($user),
            'adjustment_conversation_id' => $user->agentConfig?->adjustment_conversation_id,
        ]);
    }

    /**
     * The empty-state CTA: opens the conversation with the fixed start
     * message (see ConfigAdjustmentService::START_MESSAGE). A
     * conversation that already exists makes the click a no-op — the
     * guard runs BEFORE the window opens, so a stale tab re-clicking
     * neither 422s nor queues a second opening turn.
     */
    public function start(Request $request): RedirectResponse
    {
        $user = $this->owner($request);

        if (! AgentConfigService::isComplete($user)) {
            return redirect()->route('onboarding.show');
        }

        // Fresh query (not the relation — see the services): the id may
        // have been written by the turn that just ran.
        $conversationId = AgentConfig::query()->where('user_id', $user->id)->value('adjustment_conversation_id');

        if (is_string($conversationId)) {
            return redirect()->route('config-adjust.show');
        }

        return $this->dispatchTurn($user, ConfigAdjustmentService::START_MESSAGE);
    }

    /**
     * One chat turn, queued. Both chat endpoints are throttled (see
     * routes/web.php) and share the pending window with the onboarding
     * chat: a turn in flight answers 422 "Aguarde o agente responder."
     * instead of piling a second model call behind the first.
     */
    public function message(SendAdjustmentMessageRequest $request): RedirectResponse
    {
        /** @var array{message: string} $validated */
        $validated = $request->validated();
        $user = $this->owner($request);

        if (! AgentConfigService::isComplete($user)) {
            return redirect()->route('onboarding.show');
        }

        return $this->dispatchTurn($user, $validated['message']);
    }

    /**
     * The whole request side of a chat turn: open (or refuse) the
     * pending window, queue the LLM work, redirect back fast. The
     * reply lands through the polling — the job runs the turn and
     * closes the window in its `finally`.
     */
    private function dispatchTurn(User $user, string $message): RedirectResponse
    {
        ChatPendingService::begin($user);

        ProcessAgentChatTurn::dispatch($user, $message, 'adjustment');

        return redirect()->route('config-adjust.show');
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
