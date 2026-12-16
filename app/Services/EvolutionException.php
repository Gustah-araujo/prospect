<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Erro de comunicação com a Evolution API (HTTP não-2xx, resposta inválida
 * ou falha de conexão). A mensagem já é segura para o usuário final.
 */
class EvolutionException extends RuntimeException {}
