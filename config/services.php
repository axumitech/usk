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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    // Notifications push web relayées par Whasend (https://whasend.net/docs#push).
    // La clé API reste côté serveur ; seule la clé publique VAPID est transmise au navigateur.
    'whasend' => [
        'url' => env('WHASEND_URL', 'https://whasend.net/api/v1'),
        'key' => env('WHASEND_API_KEY'),
        'push_enabled' => (bool) env('WHASEND_PUSH_ENABLED', false),
        // Facultatif : sans valeur, la clé est lue une fois via GET /push/public-key puis mise en cache.
        'vapid_public_key' => env('WHASEND_VAPID_PUBLIC_KEY'),
        'timeout' => (int) env('WHASEND_TIMEOUT', 10),
    ],

];
