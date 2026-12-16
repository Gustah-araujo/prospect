<?php

// Orquestração do WhatsApp (Fase 3): envio pela Evolution API e webhook de entrada.
// Chaves vazias no .env significam "não configurado"/"ilimitado" — nunca zero.
return [
    'phone_override' => env('WHATSAPP_PHONE_OVERRIDE') ?: null,
    'webhook_url' => env('WHATSAPP_WEBHOOK_URL') ?: null,
    'webhook_token' => env('WHATSAPP_WEBHOOK_TOKEN'),
    'reply_delay_seconds' => (int) env('WHATSAPP_REPLY_DELAY', 0),
    'max_turns' => env('WHATSAPP_MAX_TURNS') ?: null,   // null = ilimitado (fase 1)
    'daily_cap' => env('WHATSAPP_DAILY_CAP') ?: null,   // null = ilimitado (fase 1)
    'fake' => env('AI_WHATSAPP_FAKE', false),
];
