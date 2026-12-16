<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Normalização mínima de números de telefone para o WhatsApp (Evolution/Baileys).
 * Sem dependências: tudo opera sobre a string de dígitos.
 */
class PhoneNumber
{
    /**
     * Somente os dígitos do número (remove formatação, DDI com `+` e o sufixo
     * de JID `@s.whatsapp.net`); null quando não sobra nenhum dígito.
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone ?? '');

        return ($digits === null || $digits === '') ? null : $digits;
    }

    /**
     * JID do WhatsApp (`{dígitos}@s.whatsapp.net`).
     *
     * @throws InvalidArgumentException quando o número não contém dígitos
     */
    public static function toJid(string $phone): string
    {
        $digits = self::normalize($phone);

        if ($digits === null) {
            throw new InvalidArgumentException('O telefone informado não contém dígitos.');
        }

        return $digits.'@s.whatsapp.net';
    }

    /**
     * Compara dois números pelos últimos 10 dígitos (tolerante a DDI/DDD e à
     * formatação). False quando qualquer um deles está vazio.
     */
    public static function matches(?string $a, ?string $b): bool
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        if ($a === null || $b === null) {
            return false;
        }

        return substr($a, -10) === substr($b, -10);
    }
}
