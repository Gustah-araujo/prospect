<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Models\User;
use App\Services\ContactService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resource-style controller without create/show/edit views: contact forms are
 * Dialogs on the Index page (TD2), so only index/store/update/destroy exist.
 *
 * Ownership strategy (CNT-03.3): models are resolved THROUGH the owner's
 * relation (`findOwnedContact`), so a cross-user UUID is simply not found —
 * the request never reaches a foreign model and the response is a 404 with
 * no existence leak. Policies stay registered as a defense-in-depth check
 * (auto-discovered via the `App\Policies\ContactPolicy` convention).
 */
class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $contacts = $this->owner($request)->contacts()
            ->when($search !== '', function ($query) use ($search) {
                // LOWER() nos dois lados: case-insensitive em MySQL/MariaDB e
                // em PostgreSQL (cujo LIKE é case-sensitive por padrão).
                $like = '%'.mb_strtolower($search).'%';

                $query->where(
                    fn ($scope) => $scope
                        ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                );
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Contacts/Index', [
            'contacts' => ContactResource::collection($contacts),
            'search' => $search,
        ]);
    }

    public function store(StoreContactRequest $request): RedirectResponse
    {
        ContactService::create($this->owner($request), $request->validated());

        Toast::success('Contato criado!');

        return redirect()->route('contacts.index');
    }

    public function update(UpdateContactRequest $request): RedirectResponse
    {
        $contact = $this->findOwnedContact($request);

        $this->authorize('update', $contact);

        ContactService::update($contact, $request->validated());

        Toast::success('Contato atualizado!');

        return redirect()->route('contacts.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $contact = $this->findOwnedContact($request);

        $this->authorize('delete', $contact);

        ContactService::delete($contact);

        Toast::success('Contato excluído!');

        return redirect()->route('contacts.index');
    }

    /**
     * Resolve the contact scoped to the current user; a UUID owned by
     * another user (or an invalid one) becomes a plain 404.
     */
    private function findOwnedContact(Request $request): Contact
    {
        $contact = $this->owner($request)->contacts()
            ->whereKey((string) $request->route('contact'))
            ->first();

        if ($contact === null) {
            abort(404);
        }

        return $contact;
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
