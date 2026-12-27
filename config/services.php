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

    'cloudflare_security' => [
        'zone' => env('CLOUDFLARE_ZONE_ID'),
        'token' => env('CLOUDFLARE_ANALYTICS_TOKEN'),
    ],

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

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    // Envoi de SMS (code de réinitialisation du mot de passe).
    // brevo : envoi réel, avec les crédits SMS du compte Brevo qui envoie déjà les e-mails.
    // log : le SMS est seulement écrit dans le journal (développement, jamais en production).
    // Vide : aucun SMS, le choix « par SMS » n'est pas proposé.
    'sms' => [
        'driver' => env('SMS_DRIVER'),
        'sender' => env('SMS_SENDER', 'Prokejem'),
        'brevo_key' => env('BREVO_API_KEY'),
    ],

];
