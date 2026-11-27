<?php

return [
    // LinkedIn: een eigen app op developer.linkedin.com met de producten "Share on LinkedIn" en
    // "Sign In with LinkedIn using OpenID Connect". Redirect-URL in die app: <APP_URL>/linkedin/terug
    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        // Versie van de LinkedIn API (jjjjmm). Leeg: twee maanden geleden, die bestaat altijd nog.
        'versie' => env('LINKEDIN_VERSIE'),
        // Dagen voor het verlopen van de koppeling (na 60 dagen) waarop het dashboard waarschuwt
        'waarschuw_dagen' => (int) env('LINKEDIN_WAARSCHUW_DAGEN', 7),
    ],

    // Meta: je Facebookpagina en het Instagram-account dat eraan gekoppeld is. De sleutel is die van
    // een systeemgebruiker in je eigen bedrijfsportfolio bij Meta. Staat alleen in .env.
    'meta' => [
        'token' => env('META_TOKEN'),
        'page_id' => env('META_PAGE_ID'),
        'versie' => env('META_GRAPH_VERSIE', 'v23.0'),
    ],

    // Hash (sha256) van de sleutel in de link die een geplande taak op de server elke 10 minuten
    // opent: /cron/<sleutel>. Maak hem met: php artisan cron:sleutel
    'cron_sleutel_hash' => env('CRON_SLEUTEL_HASH'),

    // Sleutel waarmee Claude op je pc posts en beelden aanlevert. Staat alleen in .env.
    // Maak hem met: php artisan api:sleutel
    'api_token' => env('MARKETING_API_TOKEN'),
];
