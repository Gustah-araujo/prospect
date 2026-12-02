<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendAdjustmentMessageRequest;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\ConfigAdjustmentService;
use App\Support\Toast;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Conversational config adjustment (CONF-04): a chat that tweaks the
 * learned agent identity one request at a time. Guarded to complete
 * configs — adjusting what does not exist yet makes no sense, pending
 * users are sent back to the onboarding chat. Ownership is implicit
 * (the conversation and the config are keyed by user_id), so there is
 * no route model binding to scope.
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
            'adjustment_conversation_id' => $user->agentConfig?->adjustment_conversation_id,
        ]);
    }

    /**
     * The empty-state CTA: opens the conversation with the fixed start
     * message (see ConfigAdjustmentService::START_MESSAGE). A double
     * start is a no-op — the guard lives in the service.
     */
    public function start(Request $request): RedirectResponse
    {
        return $this->turn($request, fn (User $user) => $this->service->start($user));
    }

    /**
     * One chat turn. Both chat endpoints are throttled (see
     * routes/web.php) and share the failure path: a provider failure
     * degrades to a flash error + redirect, and with no validation
     * error Inertia keeps the typed message in the form, so the user
     * retries the same turn without losing what they wrote.
     */
    public function message(SendAdjustmentMessageRequest $request): RedirectResponse
    {
        /** @var array{message: string} $validated */
        $validated = $request->validated();

        return $this->turn($request, fn (User $user) => $this->service->chatTurn($user, $validated['message']));
    }

    /**
     * Run one chat turn with the guard and the failure path both chat
     * endpoints share: an incomplete config never reaches the service,
     * and the provider failure is reported first — the catch is
     * user-friendly, never silent, so a 402 from the provider cannot go
     * invisible — with only the user-facing side degrading to the
     * flash error + redirect.
     *
     * @param  Closure(User): mixed  $action
     */
    private function turn(Request $request, Closure $action): RedirectResponse
    {
        $user = $this->owner($request);

        if (! AgentConfigService::isComplete($user)) {
            return redirect()->route('onboarding.show');
        }

        try {
            $action($user);
        } catch (Throwable $e) {
            report($e);

            Toast::error('O agente não respondeu. Tente novamente.');
        }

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
