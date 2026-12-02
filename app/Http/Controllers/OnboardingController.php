<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendOnboardingMessageRequest;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\ChatPendingService;
use App\Services\OnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Onboarding chat (ONB-01): pulável by design — NOT gated by
 * `agent.config` and reachable with any config state, including a
 * completed one. Ownership is implicit (the conversation and the config
 * are keyed by user_id), so there is no route model binding to scope.
 *
 * The mutation endpoints are thin on purpose: open the pending window,
 * queue the turn, redirect back fast — zero model calls in the
 * request. The reply arrives through the page polling (the job closes
 * the window in its `finally`); a failure surfaces the same way.
 */
class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingService $service) {}

    public function show(Request $request): Response
    {
        $user = $this->owner($request);

        return Inertia::render('Onboarding/Index', [
            'messages' => $this->service->messagesFor($user),
            'chat_pending' => ChatPendingService::pendingForRender($user),
            'onboarding_conversation_id' => $user->agentConfig?->onboarding_conversation_id,
        ]);
    }

    /**
     * The empty-state CTA: opens the conversation with the fixed start
     * message (see OnboardingService::START_MESSAGE). A conversation
     * that already exists makes the click a no-op — the guard runs
     * BEFORE the window opens, so a stale tab re-clicking neither
     * 422s nor queues a second opening turn.
     */
    public function start(Request $request): RedirectResponse
    {
        $user = $this->owner($request);

        // Fresh query (not the relation — see the services): the id may
        // have been written by the turn that just ran.
        $conversationId = AgentConfig::query()->where('user_id', $user->id)->value('onboarding_conversation_id');

        if (is_string($conversationId)) {
            return redirect()->route('onboarding.show');
        }

        return $this->dispatchTurn($user, OnboardingService::START_MESSAGE);
    }

    /**
     * One chat turn, queued. Both chat endpoints are throttled (see
     * routes/web.php) and share the pending window: a turn in flight
     * answers 422 "Aguarde o agente responder." instead of piling a
     * second model call behind the first.
     */
    public function message(SendOnboardingMessageRequest $request): RedirectResponse
    {
        /** @var array{message: string} $validated */
        $validated = $request->validated();

        return $this->dispatchTurn($this->owner($request), $validated['message']);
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

        ProcessAgentChatTurn::dispatch($user, $message, 'onboarding');

        return redirect()->route('onboarding.show');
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
