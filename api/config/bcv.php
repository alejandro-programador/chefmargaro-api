<?php

return [

    /*
    |--------------------------------------------------------------------------
    | BCV scraping
    |--------------------------------------------------------------------------
    |
    | Obtiene USD/EUR desde https://www.bcv.org.ve/
    |
    */

    'url' => env('BCV_URL', 'https://www.bcv.org.ve/'),

    'timeout' => (int) env('BCV_TIMEOUT', 10),

    'verify_ssl' => env('BCV_VERIFY_SSL', false),

    // Respaldo cuando el servidor no puede leer bcv.org.ve: tasa oficial del BCV por API pública.
    'fallback_url' => env('BCV_FALLBACK_URL', 'https://ve.dolarapi.com/v1'),

    'fallback_timeout' => (int) env('BCV_FALLBACK_TIMEOUT', 10),

    'cache_ttl' => (int) env('BCV_CACHE_TTL', 3600),

    'user_agent' => env(
        'BCV_USER_AGENT',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
    ),

];
