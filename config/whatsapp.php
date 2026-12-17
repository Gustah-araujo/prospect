<?php

// Orquestração do WhatsApp (Fase 3): envio pela Evolution API e webhook de entrada.
// Chaves vazias no .env significam "não configurado"/"ilimitado" — nunca zero.
return [
    'phone_override' => env('WHATSAPP_PHONE_OVERRIDE') ?: null,
    'webhook_url' => env('WHATSAPP_WEBHOOK_URL') ?: null,
    'webhook_token' => env('WHATSAPP_WEBHOOK_TOKEN'),

    // Humanização do envio: delay de fila (antes do job de entrega) + delay de
    // digitação (a Evolution mostra "composing" durante esse tempo antes de
    // enviar). Ambos com jitter para não parecer robótico.
    'send_delay_min_seconds' => (int) env('WHATSAPP_SEND_DELAY_MIN_SECONDS', 1),
    'send_delay_max_seconds' => (int) env('WHATSAPP_SEND_DELAY_MAX_SECONDS', 3),
    'typing_min_seconds' => (int) env('WHATSAPP_TYPING_MIN_SECONDS', 2),
    'typing_max_seconds' => (int) env('WHATSAPP_TYPING_MAX_SECONDS', 8),
    'typing_chars_per_second' => (int) env('WHATSAPP_TYPING_CHARS_PER_SECOND', 30),

    'max_turns' => env('WHATSAPP_MAX_TURNS') ?: null,   // null = ilimitado (fase 1)
    'daily_cap' => env('WHATSAPP_DAILY_CAP') ?: null,   // null = ilimitado (fase 1)
    'fake' => env('AI_WHATSAPP_FAKE', false),
];
