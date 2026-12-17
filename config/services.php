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

    // ── Web Push (PWA) ────────────────────────────────────────────────────────
    // Le chiavi VAPID si generano UNA SOLA VOLTA con:
    //   php artisan kommunity:generate-vapid-keys
    // Poi vanno incollate in .env e queste righe le leggono.
    'webpush' => [
        'public_key'  => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject'     => env('VAPID_SUBJECT', 'mailto:info@kommunity.it'),
    ],

    // ── Cloudflare Turnstile (anti-spam form pubblici) ─────────────────────
    // Facoltativo: se le chiavi sono vuote il widget non compare e restano
    // attivi honeypot, tempo minimo di compilazione e limite di invii.
    'turnstile' => [
        'site_key'   => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    // ── Videochiamate One-to-One: stanza Jitsi generata in automatico ───────
    'jitsi' => [
        'domain' => env('JITSI_DOMAIN', 'meet.jit.si'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_PROFILE_MODEL', 'gemini-2.5-flash'),
        'timeout' => (int) env('OPENAI_PROFILE_TIMEOUT', 30),
    ],

];
