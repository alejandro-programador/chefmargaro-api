<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Public web base URL (XAMPP / subdirectory)
    |--------------------------------------------------------------------------
    |
    | URL used for absolute links to files under public/storage (e.g. combo
    | images). When the API lives under /api but static files are served from
    | the project root (e.g. http://localhost/chefmargaro/...), set this to that
    | root. Falls back to APP_URL when unset.
    |
    */

    'public_url' => env('APP_PUBLIC_URL', 'https://chefmargaro.com'),

    // Dirección de la tienda: de aquí salen los enlaces de seguimiento que ve el cliente.
    'frontend_url' => env('FRONTEND_URL', 'https://chefmargaro.com'),

    // Sedes que reciben pedidos (App\Support\BranchAvailability). Vacío = todas.
    'enabled_branches' => env('ENABLED_BRANCHES'),

    /*
    |--------------------------------------------------------------------------
    | XAMPP storage URL path
    |--------------------------------------------------------------------------
    |
    | When true, public file URLs use /storage/app/public/... (Apache serving the
    | project root). On standard Laravel hosting (storage:link), leave false.
    |
    */

    'storage_xampp_path' => env('APP_STORAGE_XAMPP_PATH', false),

    /*
    |--------------------------------------------------------------------------
    | API base URL (JSON endpoints)
    |--------------------------------------------------------------------------
    |
    | Used when building links that call the API from static pages (e.g. webapp
    | payment-status.html served via XAMPP while Laravel runs on :8000).
    |
    */

    'api_url' => env('APP_API_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/v1'),

    /*
    |--------------------------------------------------------------------------
    | Payment status page path
    |--------------------------------------------------------------------------
    |
    | Relative path appended to APP_PUBLIC_URL when generating the public
    | payment status URL returned by the API.
    |
    */

    'payment_status_page_path' => env('PAYMENT_STATUS_PAGE_PATH', '/estado-pago'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    // Hora en que se calcula el horario de pedidos de cada sede.
    'business_timezone' => env('BUSINESS_TIMEZONE', 'America/Caracas'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
