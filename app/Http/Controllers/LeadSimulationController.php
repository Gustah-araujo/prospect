<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendLeadSimulationMessageRequest;
use App\Http\Requests\StoreLeadSimulationRequest;
use App\Http\Resources\LeadSimulationResource;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\LeadSimulation;
use App\Models\User;
use App\Services\LeadSimulationExportService;
use App\Services\LeadSimulationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Testing-only multi-conversation lead simulator. Implicit UUID binding loads
 * the model and the explicit owner scope turns foreign UUIDs into a plain 404;
 * the policy remains as defense in depth.
 */
class LeadSimulationController extends Controller
{
    public function __construct(
        private readonly LeadSimulationService $service,
        private readonly LeadSimulationExportService $exportService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->owner($request);
        $this->authorize('viewAny', LeadSimulation::class);

        $simulation = $user->leadSimulations()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $this->renderSimulation($user, $simulation);
    }

    public function show(Request $request, LeadSimulation $simulation): Response
    {
        $user = $this->owned($request, $simulation);
        $this->authorize('view', $simulation);

        return $this->renderSimulation($user, $simulation);
    }

    public function store(StoreLeadSimulationRequest $request): RedirectResponse
    {
        $user = $this->owner($request);
        $this->authorize('create', LeadSimulation::class);

        /** @var array{niche?: string|null} $validated */
        $validated = $request->validated();
        $niche = $validated['niche'] ?? null;
        $simulation = $this->service->createFor($user, $niche);

        $this->service->beginPending($simulation);
        ProcessAgentChatTurn::dispatch($user, '', 'simulation-persona', $simulation, $simulation->nicho);

        return redirect()->route('testing.lead-sim.show', $simulation);
    }

    public function export(Request $request): BinaryFileResponse|RedirectResponse
    {
        $user = $this->owner($request);
        $this->authorize('viewAny', LeadSimulation::class);

        if (! $user->leadSimulations()->exists()) {
            return redirect()->route('testing.lead-sim.index')
                ->with('error', 'Nenhuma conversa para exportar.');
        }

        $archive = $this->exportService->buildZipFor($user);

        return response()->download($archive['path'], $archive['name'])->deleteFileAfterSend(true);
    }

    public function destroy(Request $request, LeadSimulation $simulation): RedirectResponse
    {
        $this->owned($request, $simulation);
        $this->authorize('delete', $simulation);
        $this->service->deleteFor($simulation);

        return redirect()->route('testing.lead-sim.index');
    }

    public function message(
        SendLeadSimulationMessageRequest $request,
        LeadSimulation $simulation,
    ): RedirectResponse {
        $user = $this->owned($request, $simulation);
        $this->authorize('update', $simulation);

        /** @var array{message: string} $validated */
        $validated = $request->validated();

        $this->service->beginPending($simulation);
        ProcessAgentChatTurn::dispatch($user, $validated['message'], 'simulation', $simulation);

        return redirect()->route('testing.lead-sim.show', $simulation);
    }

    private function renderSimulation(User $user, ?LeadSimulation $simulation): Response
    {
        return Inertia::render('Testing/LeadSimulator', [
            'simulations' => $this->service->listFor($user),
            'simulation' => $simulation === null ? null : new LeadSimulationResource($simulation),
            'messages' => $simulation === null ? [] : $this->service->messagesFor($simulation),
            'chatPending' => $simulation === null ? false : $this->service->pendingFor($simulation),
            'signals' => $simulation === null ? [] : $this->service->signalsFor($simulation),
            'skills' => $simulation === null ? [] : $this->service->skillsFor($simulation),
            'nicheOptions' => $this->service->nicheOptionsFor($user),
        ]);
    }

    /** Scope a bound simulation to the authenticated owner without leaking existence. */
    private function owned(Request $request, LeadSimulation $simulation): User
    {
        $user = $this->owner($request);

        if ($simulation->user_id !== $user->id) {
            abort(404);
        }

        return $user;
    }

    /** The `auth` middleware guarantees an authenticated user on these routes. */
    private function owner(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(404);
        }

        return $user;
    }
}
