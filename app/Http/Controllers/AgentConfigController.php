<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAgentConfigRequest;
use App\Http\Resources\AgentConfigResource;
use App\Http\Resources\WhatsappNumberResource;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\WhatsappNumberService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings screen for the agent identity (CONF-01). Deliberately NOT
 * gated by `agent.config`: a pending user must be able to open the page
 * and save — it is the manual unlock path for the CONF-03 read-only
 * gate. Ownership is implicit (the config row is keyed by user_id), so
 * there is no route model binding to scope.
 */
class AgentConfigController extends Controller
{
    public function edit(Request $request): Response
    {
        // Pending users have no row yet — an empty resource renders the
        // form blank instead of throwing on a null model.
        $config = $this->owner($request)->agentConfig ?? new AgentConfig;

        // Seção WhatsApp (setup): números do usuário + QR code do pendente.
        $whatsapp = WhatsappNumberService::propsFor($this->owner($request));

        return Inertia::render('Settings/Agent', [
            'config' => AgentConfigResource::make($config),
            'whatsapp_numbers' => WhatsappNumberResource::collection($whatsapp['numbers']),
            'whatsapp_qr' => $whatsapp['qr'],
        ]);
    }

    public function update(UpdateAgentConfigRequest $request): RedirectResponse
    {
        // Sets `config_completed_at` on first save; monotonic afterwards.
        AgentConfigService::updateManually($this->owner($request), $request->validated());

        Toast::success('Configurações salvas!');

        return redirect()->route('agent-config.edit');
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
