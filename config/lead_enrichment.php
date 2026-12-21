<?php

// Empty string means "not configured" (the .env.example ships it blank),
// which must not be read as a zero daily cap.
$dailyCap = env('LEAD_ENRICHMENT_DAILY_CAP');

return [
    /*
    |--------------------------------------------------------------------------
    | Enriquecimento de leads
    |--------------------------------------------------------------------------
    |
    | Orquestração do agente de enriquecimento: fila de runs com um slot
    | global por vez (a pendente mais antiga inicia quando o slot libera).
    | `daily_cap_per_user` é opcional (null desliga); quando definido,
    | limita quantos enriquecimentos cada usuário pode disparar por dia.
    | `max_attempts` controla os retries e `stale_minutes` desconsidera uma
    | run travada há mais tempo que o timeout do job.
    |
    */

    'daily_cap_per_user' => ($dailyCap === null || $dailyCap === '') ? null : (int) $dailyCap,

    'max_attempts' => (int) env('LEAD_ENRICHMENT_MAX_ATTEMPTS', 3),

    'stale_minutes' => (int) env('LEAD_ENRICHMENT_STALE_MINUTES', 6),

    // Hard ceiling on Apify lookups (Instagram, Meta Ad Library) per lead, so a
    // single enrichment never spends more than a handful of niche queries.
    'max_apify_queries_per_lead' => (int) env('LEAD_ENRICHMENT_MAX_APIFY_QUERIES', 2),
];
