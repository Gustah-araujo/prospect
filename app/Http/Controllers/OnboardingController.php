<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendOnboardingMessageRequest;
use App\Models\User;
use App\Services\OnboardingService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Onboarding chat (ONB-01): pulável by design — NOT gated by
 * `agent.config` and reachable with any config state, including a
 * completed one (the page then doubles as the ONB-03 redo surface).
 * Ownership is implicit (the conversation and the config are keyed by
 * user_id), so there is no route model binding to scope.
 */
class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingService $service) {}

    public function show(Request $request): Response
    {
        $user = $this->owner($request);

        return Inertia::render('Onboarding/Index', [
            'messages' => $this->service->messagesFor($user),
            'onboarding_conversation_id' => $user->agentConfig?->onboarding_conversation_id,
        ]);
    }

    /**
     * One chat turn. The route is throttled (see routes/web.php) and a
     * provider failure degrades to a flash error + redirect: with no
     * validation error Inertia keeps the typed message in the form, so
     * the user retries the same turn without losing what they wrote
     * (ONB-01.5). The catch is user-friendly, never silent — the
     * failure is reported before the degradation.
     */
    public function message(SendOnboardingMessageRequest $request): RedirectResponse
    {
        /** @var array{message: string} $validated */
        $validated = $request->validated();

        try {
            $this->service->chatTurn($this->owner($request), $validated['message']);
        } catch (Throwable $e) {
            // A provider failure (402, timeout, …) must reach the log —
            // the toast only keeps the user-facing side quiet.
            report($e);

            Toast::error('O agente não respondeu. Tente novamente.');
        }

        return redirect()->route('onboarding.show');
    }

    /**
     * ONB-03 (refazer): drop only the conversation pointer — the next
     * turn starts a fresh transcript while the learned identity stays
     * until the redo overwrites it.
     */
    public function restart(Request $request): RedirectResponse
    {
        $this->service->restart($this->owner($request));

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
