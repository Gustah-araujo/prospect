<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\WhatsappWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public Evolution webhook (WA-03): no auth, no session, no CSRF (excluded in
 * bootstrap/app.php). Access is the shared `X-Webhook-Token` header, checked
 * fail-closed — an unconfigured token answers 404 (as if the route did not
 * exist) and a mismatched one answers 401. The payload is handled by the
 * webhook service; the turn itself is queued.
 */
class WebhookController extends Controller
{
    public function evolution(Request $request): JsonResponse
    {
        $expected = config('whatsapp.webhook_token');

        if (! is_string($expected) || $expected === '') {
            abort(404);
        }

        if (! hash_equals($expected, (string) $request->header('X-Webhook-Token'))) {
            abort(401);
        }

        app(WhatsappWebhookService::class)->handle($request->all());

        return response()->json(['status' => 'ok']);
    }
}
