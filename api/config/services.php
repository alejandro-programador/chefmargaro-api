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
        'secret' => env('RAYOFLOW_ORDER_STATUS_SECRET') ?: env('RAYOFLOW_DELIVERY_SECRET'),
        'company_email' => env('RAYOFLOW_COMPANY_EMAIL', 'user@chefmargaro.com'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
