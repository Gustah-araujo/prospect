<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreWhatsappNumberRequest;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\EvolutionException;
use App\Services\WhatsappNumberService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Setup dos números WhatsApp (seção da tela de configurações): cria a
 * instância na Evolution e remove o número. A leitura do QR code fica na
 * própria tela de configurações (o `edit` entrega o QR do número pendente).
 *
 * Fora do gate `agent.config` de propósito: conectar um número é setup,
 * não uma ação do agente — e a tela de configurações já é o caminho de
 * destrave do gate.
 *
 * Ownership (mesma estratégia do ContactController): o número é resolvido
 * pela relação do dono, então um UUID de outro usuário vira 404.
 */
class WhatsappNumberController extends Controller
{
    public function store(StoreWhatsappNumberRequest $request): RedirectResponse
    {
        /** @var array{label: string} $validated */
        $validated = $request->validated();

        try {
            WhatsappNumberService::create($this->owner($request), $validated['label']);

            Toast::success('Número adicionado! Escaneie o QR code para conectar.');
        } catch (EvolutionException $exception) {
            Toast::error('Não foi possível criar a instância na Evolution: '.$exception->getMessage());
        }

        return redirect()->route('agent-config.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        WhatsappNumberService::disconnect($this->findOwnedNumber($request));

        Toast::success('Número removido.');

        return redirect()->route('agent-config.edit');
    }

    /**
     * Resolve o número escopado ao usuário atual; um UUID de outro usuário
     * (ou inválido) vira 404.
     */
    private function findOwnedNumber(Request $request): WhatsappNumber
    {
        $number = $this->owner($request)->whatsappNumbers()
            ->whereKey((string) $request->route('number'))
            ->first();

        if ($number === null) {
            abort(404);
        }

        return $number;
    }

    /**
     * O `auth` middleware garante um usuário autenticado nestas rotas.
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
