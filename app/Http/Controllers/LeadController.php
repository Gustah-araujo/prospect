<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MoveLeadRequest;
use App\Http\Resources\OpportunityResource;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\LeadCycleService;
use App\Services\LeadEnrichmentService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Leads board controller (LEAD-02/03/04). `index` returns the user's
 * pre-qualification leads as a FLAT list ordered by lead status + position
 * (design decision — the Leads/Index page groups by status client-side);
 * `transition` is the Kanban drag action and only redirects (the page keeps
 * state client-side), with the promotion to the funnel handled inside
 * LeadCycleService::transition.
 *
 * `markPotential`/`unmarkPotential` (LEAD-04) act on QUALIFIED funnel cards
 * and redirect back to the funnel with a flash toast (board props re-render
 * carries the flag + notification).
 *
 * Ownership strategy: same as OpportunityController — models are resolved
 * THROUGH the owner's relation (`findOwnedLead`), so a cross-user UUID is
 * simply not found — the request never reaches a foreign model and the
 * response is a 404 with no existence leak. Policies stay registered as a
 * defense-in-depth check (auto-discovered `App\Policies\OpportunityPolicy`).
 *
 * Terminal-status rejection happens inside LeadCycleService::transition as
 * a ValidationException, rendered as 422 with a pt-BR message on the
 * `cycle_status` field — the same error shape the frontend already handles.
 */
class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $leads = Opportunity::query()
            ->forLeadsBoard($this->owner($request))
            ->with('latestEnrichmentRun')
            ->get();

        return Inertia::render('Leads/Index', [
            'leads' => OpportunityResource::collection($leads),
        ]);
    }

    public function transition(MoveLeadRequest $request): RedirectResponse
    {
        $lead = $this->findOwnedLead($request);

        $this->authorize('update', $lead);

        LeadCycleService::transition($lead, $request->cycleStatus(), $request->position());

        // No toast/flash on purpose — board mutation pattern (mirrors
        // opportunities.move: the page keeps its state client-side).
        return redirect()->route('leads.index');
    }

    /**
     * Enfileira um enriquecimento para ESTE lead (botão "Enriquecer" do
     * card). Com o slot livre a run já inicia; com outra run ativo fica
     * `pending`. Lead que não está mais frio (ou já está na fila) é
     * recusado com toast de erro.
     */
    public function enrich(Request $request): RedirectResponse
    {
        $lead = $this->findOwnedLead($request);

        $this->authorize('update', $lead);

        $service = app(LeadEnrichmentService::class);
        $run = $service->enqueueFor($lead);

        if ($run === null) {
            Toast::error('Este lead não pode mais ser enriquecido.');

            return redirect()->route('leads.index');
        }

        $service->dispatchNext();

        Toast::success('Enriquecimento disparado!');

        return redirect()->route('leads.index');
    }

    public function markPotential(Request $request): RedirectResponse
    {
        $lead = $this->findOwnedLead($request);

        $this->authorize('update', $lead);

        LeadCycleService::markPotential($lead);

        Toast::success('Lead marcado como Potencial!');

        return redirect()->route('funnel.index');
    }

    public function unmarkPotential(Request $request): RedirectResponse
    {
        $lead = $this->findOwnedLead($request);

        $this->authorize('update', $lead);

        LeadCycleService::unmarkPotential($lead);

        Toast::success('Lead desmarcado de Potencial!');

        return redirect()->route('funnel.index');
    }

    /**
     * Resolve the lead scoped to the current user; a UUID owned by another
     * user (or an invalid one) becomes a plain 404.
     */
    private function findOwnedLead(Request $request): Opportunity
    {
        $lead = $this->owner($request)->opportunities()
            ->whereKey((string) $request->route('opportunity'))
            ->first();

        if ($lead === null) {
            abort(404);
        }

        return $lead;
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
