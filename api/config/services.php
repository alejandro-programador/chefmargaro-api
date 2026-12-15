<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'rayoflow' => [
        'order_status_url' => env('RAYOFLOW_ORDER_STATUS_URL', 'https://rayoflow.app/api/platform/chef/order-status'),
        'delivery_approved_url' => env(
            'RAYOFLOW_WEBHOOK_URL',
            'https://rayoflow.app/api/platform/chef/delivery-approved'
        ),
        'order_sync_url' => env('RAYOFLOW_ORDER_SYNC_URL', 'https://rayoflow.app/api/platform/chef/order-sync'),
        'admin_url' => env('ADMIN_PANEL_URL', 'https://theadmin.chefmargaro.com'),
        'secret' => env('RAYOFLOW_ORDER_STATUS_SECRET') ?: env('RAYOFLOW_DELIVERY_SECRET'),
        'company_email' => env('RAYOFLOW_COMPANY_EMAIL', 'user@chefmargaro.com'),
    ],

    /*
    | Misma RTDB que theweb (notifyNewPayment) y theadmin (/payments).
    | auth_token solo si las reglas de Firebase lo exigen.
    */
    'firebase' => [
        'enabled' => filter_var(env('FIREBASE_RTDB_ENABLED', true), FILTER_VALIDATE_BOOL),
        'database_url' => env(
            'FIREBASE_DATABASE_URL',
            'https://chef-margaro-e-c-default-rtdb.firebaseio.com'
        ),
        'auth_token' => env('FIREBASE_DATABASE_AUTH'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
