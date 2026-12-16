<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Estado local de um número WhatsApp, espelhado do estado da instância na
 * Evolution API (`open` → connected, `connecting` → connecting, `close` →
 * disconnected).
 */
enum WhatsappNumberStatus: string
{
    case Pending = 'pending';
    case Connecting = 'connecting';
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Error = 'error';

    public function isConnected(): bool
    {
        return $this === self::Connected;
    }

    /**
     * pt-BR label para a UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Connecting => 'Conectando',
            self::Connected => 'Conectado',
            self::Disconnected => 'Desconectado',
            self::Error => 'Erro',
        };
    }

    /**
     * Variante do Badge do shadcn para cada estado.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Connected => 'default',
            self::Connecting => 'secondary',
            self::Pending, self::Disconnected => 'outline',
            self::Error => 'destructive',
        };
    }
}
