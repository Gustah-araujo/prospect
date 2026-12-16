<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Canal de integração com a Evolution API. Hoje só o fluxo de QR code
 * (Baileys) é criado pela aplicação; a Cloud API da Meta usa outro setup
 * (credenciais de negócios, sem QR) e entra depois.
 */
enum WhatsappIntegration: string
{
    case Baileys = 'baileys';
    case Cloud = 'cloud';

    /**
     * Valor esperado pelo campo `integration` da Evolution API.
     */
    public function evolutionValue(): string
    {
        return match ($this) {
            self::Baileys => 'WHATSAPP-BAILEYS',
            self::Cloud => 'WHATSAPP-BUSINESS',
        };
    }

    /**
     * pt-BR label para a UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Baileys => 'Baileys (QR code)',
            self::Cloud => 'WhatsApp Cloud API',
        };
    }
}
