<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WhatsappNumberStatus;
use App\Models\WhatsappNumber;
use App\Services\EvolutionClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reconfigura o webhook de entrada (`messages.upsert`) de todas as instâncias
 * WhatsApp conectadas na Evolution API.
 */
class ConfigureWhatsappWebhookCommand extends Command
{
    protected $signature = 'whatsapp:configure-webhook';

    protected $description = 'Reconfigura o webhook de entrada dos números WhatsApp conectados na Evolution API';

    public function handle(EvolutionClient $client): int
    {
        $url = config('whatsapp.webhook_url');

        if (! is_string($url) || $url === '') {
            $this->error('WHATSAPP_WEBHOOK_URL não configurada.');

            return self::FAILURE;
        }

        $token = config('whatsapp.webhook_token');
        $successes = 0;
        $failures = 0;

        $numbers = WhatsappNumber::query()
            ->where('status', WhatsappNumberStatus::Connected->value)
            ->get();

        /** @var WhatsappNumber $number */
        foreach ($numbers as $number) {
            try {
                $client->setWebhook(
                    $number->instance_name,
                    $url,
                    ['messages.upsert'],
                    true,
                    ['X-Webhook-Token' => is_string($token) ? $token : ''],
                );

                $successes++;
            } catch (Throwable $exception) {
                $failures++;

                report($exception);

                $this->error("Falha ao configurar o webhook do número {$number->label} ({$number->instance_name}).");
            }
        }

        $this->info("Webhooks configurados: {$successes} sucesso(s), {$failures} falha(s).");

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
