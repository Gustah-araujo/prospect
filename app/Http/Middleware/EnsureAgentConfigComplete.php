<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AgentConfigService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only gate (CONF-03): until the agent identity config is complete,
 * business mutations are blocked with 403. Read routes stay open — the
 * frontend uses the shared `agent_config.complete` prop to guide the user
 * to the configuration flow instead.
 */
class EnsureAgentConfigComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! AgentConfigService::isComplete($user)) {
            abort(403, 'Configure o agente para liberar as ações do sistema.');
        }

        return $next($request);
    }
}
