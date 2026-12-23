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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'foursquare' => [
        'api_key' => env('FOURSQUARE_API_KEY'),
    ],

    'brevo' => [
        'login_email' => env('BREVO_LOGIN_EMAIL', env('MAIL_USERNAME')),
        'smtp_key' => env('BREVO_SMTP_KEY', env('MAIL_PASSWORD')),
        'webhook_secret' => env('BREVO_WEBHOOK_SECRET'),
        'inbound_domain' => env('BREVO_INBOUND_DOMAIN', 'inbound.example.com'),
    ],

    'osm' => [
        'endpoints' => array_values(array_filter(array_map(
            'trim',
            explode(',', env('OVERPASS_ENDPOINTS', implode(',', [
                'https://maps.vk.com/osm/tools/overpass/api/interpreter',
                'https://ovp.dresel.systems/api/interpreter',
                'https://overpass-api.de/api/interpreter',
                'https://overpass.private.coffee/api/interpreter',
            ]))),
        ))),
    ],

];
