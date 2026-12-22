<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment gateways
    |--------------------------------------------------------------------------
    |
    | `default` picks the gateway for new payments: AlajePay outside production, Paystack in
    | production unless PAYMENT_GATEWAY says otherwise. Existing transactions always use the
    | gateway stored on them. Secrets come from the environment only, never from the database.
    |
    */

    'payment' => [
        'default' => env('PAYMENT_GATEWAY', env('APP_ENV') === 'production' ? 'paystack' : 'alajepay'),

        'callback_url' => env('PAYMENT_CALLBACK_URL'),

        'gateways' => [
            'alajepay' => [
                'url' => env('ALAJEPAY_URL', 'https://api.alaje.clocksurewise.com/api/v1'),
                'secret_key' => env('ALAJEPAY_SECRET_KEY'),
                'webhook_secret' => env('ALAJEPAY_WEBHOOK_SECRET'),
            ],

            'paystack' => [
                'url' => env('PAYSTACK_URL', 'https://api.paystack.co'),
                'secret_key' => env('PAYSTACK_SECRET_KEY'),
            ],

            'flutterwave' => [
                'url' => env('FLUTTERWAVE_URL', 'https://api.flutterwave.com/v3'),
                'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
                'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_HASH'),
            ],
        ],
    ],

];
