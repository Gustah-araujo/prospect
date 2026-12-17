<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WhatsappIntegration;
use App\Enums\WhatsappNumberStatus;
use App\Models\User;
use App\Models\WhatsappNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Setup dos números WhatsApp do usuário: cria a instância na Evolution,
 * espelha o estado da conexão e expõe o QR code. Sem envio de mensagens
 * (isso é a Fase 3, depois).
 */
class WhatsappNumberService
{
    /**
     * Cria o número local e a instância correspondente na Evolution. O
     * instance name é globalmente único (`prospect-{user}-{uuid}`) porque a
     * Evolution é compartilhada entre todos os usuários.
     *
     * A criação da instância roda dentro da transação: se a Evolution falhar,
     * o registro local não fica órfão. O webhook é best-effort — falha de
     * comunicação não desfaz o número (reconfigurável pelo comando
     * `whatsapp:configure-webhook`).
     */
    public static function create(User $user, string $label): WhatsappNumber
    {
        return DB::transaction(function () use ($user, $label): WhatsappNumber {
            /** @var WhatsappNumber $number */
            $number = $user->whatsappNumbers()->create([
                'label' => $label,
                'instance_name' => 'prospect-'.$user->id.'-'.(string) Str::uuid(),
                'integration' => WhatsappIntegration::Baileys,
                'status' => WhatsappNumberStatus::Connecting,
            ]);

            app(EvolutionClient::class)->createInstance(
                $number->instance_name,
                $number->integration->evolutionValue(),
            );

            self::configureWebhook($number);

            return $number;
        });
    }

    /**
     * Configura o webhook de entrada (`messages.upsert`) na instância recém-
     * criada. Sem `WHATSAPP_WEBHOOK_URL` não há nada a configurar; qualquer
     * falha é reportada sem desfazer o número.
     */
    private static function configureWebhook(WhatsappNumber $number): void
    {
        $url = config('whatsapp.webhook_url');
        $token = config('whatsapp.webhook_token');

        if (! is_string($url) || $url === '') {
            Log::warning('Webhook do WhatsApp não configurado (WHATSAPP_WEBHOOK_URL vazio); número criado sem webhook.', [
                'instance' => $number->instance_name,
            ]);

            return;
        }

        try {
            app(EvolutionClient::class)->setWebhook(
                $number->instance_name,
                $url,
                ['MESSAGES_UPSERT'],
                true,
                ['X-Webhook-Token' => is_string($token) ? $token : ''],
            );
        } catch (Throwable $exception) {
            report($exception);

            Log::warning('Falha ao configurar o webhook do WhatsApp na Evolution.', [
                'instance' => $number->instance_name,
                'erro' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Atualiza o número com o estado atual da instância na Evolution.
     * Descobre o número remoto quando a conexão abre.
     */
    public static function syncStatus(WhatsappNumber $number): WhatsappNumber
    {
        $client = app(EvolutionClient::class);
        $state = $client->connectionState($number->instance_name);

        switch ($state) {
            case 'open':
                // Só consulta os detalhes quando o número ainda não é
                // conhecido — evita uma chamada extra em todo sync.
                $remote = $number->remote_number;

                if ($remote === null) {
                    $info = $client->fetchInstance($number->instance_name);
                    $remote = is_array($info) ? ($info['number'] ?? null) : null;
                }

                $number->forceFill([
                    'status' => WhatsappNumberStatus::Connected,
                    'remote_number' => $remote,
                    'connected_at' => $number->connected_at ?? now(),
                ])->save();
                break;
            case 'connecting':
                $number->forceFill(['status' => WhatsappNumberStatus::Connecting])->save();
                break;
            case 'close':
                $number->forceFill(['status' => WhatsappNumberStatus::Disconnected])->save();
                break;
            default:
                $number->forceFill(['status' => WhatsappNumberStatus::Error])->save();
                break;
        }

        return $number->refresh();
    }

    /**
     * Props da seção de WhatsApp na tela de configurações: os números do
     * usuário (com o estado sincronizado) e o QR code do primeiro número
     * pendente. Falhas de comunicação com a Evolution nunca quebram a tela.
     *
     * @return array{numbers: Collection<int, WhatsappNumber>, qr: array{number_id: string, label: string, base64: string}|null}
     */
    public static function propsFor(User $user): array
    {
        $client = app(EvolutionClient::class);

        foreach ($user->whatsappNumbers as $number) {
            try {
                self::syncStatus($number);
            } catch (EvolutionException $exception) {
                Log::warning('Evolution indisponível ao sincronizar número WhatsApp', [
                    'instance' => $number->instance_name,
                    'erro' => $exception->getMessage(),
                ]);
            }
        }

        $numbers = $user->whatsappNumbers()->latest()->get();

        $pending = $numbers->first(fn (WhatsappNumber $number): bool => ! $number->status->isConnected());

        $qr = null;

        if ($pending !== null) {
            try {
                $base64 = $client->qrCode($pending->instance_name);

                if ($base64 !== null) {
                    $qr = [
                        'number_id' => (string) $pending->id,
                        'label' => $pending->label,
                        'base64' => $base64,
                    ];
                }
            } catch (EvolutionException $exception) {
                Log::warning('Evolution indisponível ao gerar QR code', [
                    'instance' => $pending->instance_name,
                    'erro' => $exception->getMessage(),
                ]);
            }
        }

        return ['numbers' => $numbers, 'qr' => $qr];
    }

    /**
     * Desconecta e remove a instância na Evolution; o registro local é
     * removido mesmo se a Evolution estiver indisponível (best-effort).
     */
    public static function disconnect(WhatsappNumber $number): void
    {
        try {
            $client = app(EvolutionClient::class);
            $client->logoutInstance($number->instance_name);
            $client->deleteInstance($number->instance_name);
        } catch (EvolutionException $exception) {
            Log::warning('Evolution indisponível ao remover número WhatsApp', [
                'instance' => $number->instance_name,
                'erro' => $exception->getMessage(),
            ]);
        }

        $number->delete();
    }
}
