<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadSignal: string
{
    case Interesse = 'interesse';
    case Qualificado = 'qualificado';
    case NaoInteressado = 'nao_interessado';
}
