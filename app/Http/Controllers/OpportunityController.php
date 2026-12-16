<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MoveOpportunityRequest;
use App\Http\Requests\StoreOpportunityRequest;
use App\Http\Requests\UpdateOpportunityRequest;
use App\Http\Resources\ContactResource;
use App\Http\Resources\OpportunityResource;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\OpportunityService;
use App\Services\WhatsappContactService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Board-style controller. `index` returns the user's opportunities as a FLAT
 * list ordered by stage + position (design decision — the Funnel/Index page
 * groups by stage client-side); `move` is an extra action for the Kanban drag
 * and only redirects (the page keeps state client-side).
 *
 * Ownership strategy: same as ContactController — models are resolved THROUGH
 * the owner's relation (`findOwnedOpportunity`), so a cross-user UUID is
 * simply not found — the request never reaches a foreign model and the
 * response is a 404 with no existence leak. Policies stay registered as a
 * defense-in-depth check (auto-discovered `App\Policies\OpportunityPolicy`).
 *
 * Terminal-stage rejection happens inside OpportunityService::moveTo as a
 * ValidationException, rendered as 422 with a pt-BR message on the `stage`
 * field — the same error shape the frontend already handles.
 */
class OpportunityController extends Controller
{
    public function index(Request $request): Response
    {
        $opportunities = Opportunity::query()
            ->forBoard($this->owner($request))
            // Decision reason/dossier for the card details dialog on the
            // qualified cards that live here after promotion.
            ->with('latestEnrichmentRun')
            ->get();

        return Inertia::render('Funnel/Index', [
            'opportunities' => OpportunityResource::collection($opportunities),
            // T16 deviation (accepted): the opportunity combobox needs the
            // user's full contact list on the funnel page — there is no
            // contacts endpoint the SPA could call here, so the board page
            // ships it as an extra prop (ContactResource, name-ordered).
            'contacts' => ContactResource::collection(
                $this->owner($request)->contacts()->orderBy('name')->get(),
            ),
        ]);
    }

    public function store(StoreOpportunityRequest $request): RedirectResponse
    {
        OpportunityService::create($this->owner($request), $request->validated());

        Toast::success('Oportunidade criada!');

        return redirect()->route('funnel.index');
    }

    public function contact(Request $request): RedirectResponse
    {
        $opportunity = $this->findOwnedOpportunity($request);

        $this->authorize('update', $opportunity);

        try {
            app(WhatsappContactService::class)->start($opportunity);
        } catch (ValidationException $exception) {
            Toast::error($exception->getMessage());

            return redirect()->route('funnel.index');
        }

        Toast::success('Contato iniciado! O agente vai entrar em contato pelo WhatsApp.');

        return redirect()->route('funnel.index');
    }

    public function move(MoveOpportunityRequest $request): RedirectResponse
    {
        $opportunity = $this->findOwnedOpportunity($request);

        $this->authorize('update', $opportunity);

        OpportunityService::moveTo($opportunity, $request->stage(), $request->position());

        return redirect()->route('funnel.index');
    }

    public function update(UpdateOpportunityRequest $request): RedirectResponse
    {
        $opportunity = $this->findOwnedOpportunity($request);

        $this->authorize('update', $opportunity);

        OpportunityService::update($opportunity, $request->validated());

        Toast::success('Oportunidade atualizada!');

        return redirect()->route('funnel.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $opportunity = $this->findOwnedOpportunity($request);

        $this->authorize('delete', $opportunity);

        OpportunityService::delete($opportunity);

        Toast::success('Oportunidade excluída!');

        return redirect()->route('funnel.index');
    }

    /**
     * Resolve the opportunity scoped to the current user; a UUID owned by
     * another user (or an invalid one) becomes a plain 404.
     */
    private function findOwnedOpportunity(Request $request): Opportunity
    {
        $opportunity = $this->owner($request)->opportunities()
            ->whereKey((string) $request->route('opportunity'))
            ->first();

        if ($opportunity === null) {
            abort(404);
        }

        return $opportunity;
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
