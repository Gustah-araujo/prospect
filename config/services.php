<?php

return [

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL'),
        'sender_name' => env('BREVO_SENDER_NAME', env('APP_NAME', 'Fin')),
    ],

    'scraper' => [
        'base_url' => env('SCRAPER_BASE_URL', 'http://gmaps.localhost'),
        'timeout' => (int) env('SCRAPER_TIMEOUT', 30),

        // Opt-in: URL de conexão usada quando base_url tem um host que não
        // resolve para o nginx de dentro do container PHP (*.localhost -> 127.0.0.1).
        // O Host header de base_url é preservado para o nginx rotear pelo server_name.
        'resolve_url' => env('SCRAPER_RESOLVE_URL') ?: null,
    ],

    // Evolution API (WhatsApp): usada na seção de configurações para criar a
    // instância do usuário, gerar o QR code e consultar o estado de conexão.
    'evolution' => [
        // URL pública (na stack Jarvis: http://evolution.localhost, servida pelo nginx)
        'base_url' => env('EVOLUTION_API_URL', 'http://evolution.localhost'),
        'timeout' => (int) env('EVOLUTION_TIMEOUT', 30),
        'api_key' => env('EVOLUTION_API_KEY'),

        // Opt-in: URL de conexão usada quando base_url tem um host que não
        // resolve para o nginx de dentro do container PHP (*.localhost -> 127.0.0.1).
        // O Host header de base_url é mantido; deixe vazio para conectar direto.
        'resolve_url' => env('EVOLUTION_RESOLVE_URL') ?: null,

        // Fake determinístico para E2E (espelha AI_ONBOARDING_FAKE): nunca
        // chama a Evolution real — responde com QR/estado em memória.
        'fake' => env('EVOLUTION_FAKE', false),
    ],

    'nominatim' => [
        'url' => env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('NOMINATIM_USER_AGENT', 'Prospect/1.0 (lead prospecting agent)'),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 15),
    ],

    // Lead enrichment research: Tavily for web search, Jina Reader for pages.
    'tavily' => [
        'api_key' => env('TAVILY_API_KEY'),
        'base_url' => env('TAVILY_BASE_URL', 'https://api.tavily.com'),
        'timeout' => (int) env('TAVILY_TIMEOUT', 20),
    ],

    'jina' => [
        'reader_url' => env('JINA_READER_URL', 'https://r.jina.ai'),
        'api_key' => env('JINA_API_KEY') ?: null,
        'timeout' => (int) env('JINA_TIMEOUT', 30),
        'max_tokens' => (int) env('JINA_MAX_TOKENS', 8000),
    ],

    // Niche lookups for the enrichment agent: public Apify Actors (Instagram
    // profile, Meta Ad Library) called synchronously over the REST API.
    'apify' => [
        'api_key' => env('APIFY_API_KEY'),
        'base_url' => env('APIFY_BASE_URL', 'https://api.apify.com'),
        'timeout' => (int) env('APIFY_TIMEOUT', 180),
        'cache_minutes' => (int) env('APIFY_CACHE_MINUTES', 1440),
        'max_total_charge_usd' => (float) env('APIFY_MAX_TOTAL_CHARGE_USD', 0.25),
    ],

];
