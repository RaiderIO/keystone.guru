<?php

return [

    'mailgun' => [
        'domain'   => env('MAILGUN_DOMAIN'),
        'secret'   => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme'   => 'https',
    ],

    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],

    'stripe' => [
        'model'  => App\Models\User::class,
        'key'    => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_SIGNIN_CLIENT_ID'),
        'client_secret' => env('GOOGLE_SIGNIN_CLIENT_SECRET'),
        'redirect'      => '/login/google/callback',
    ],

    'url_threat_check' => [
        'enabled' => env('URL_THREAT_CHECK_ENABLED', true),
    ],

    'battlenet' => [
        'client_id'     => env('BATTLE_NET_SIGNIN_CLIENT_ID'),
        'client_secret' => env('BATTLE_NET_SIGNIN_CLIENT_SECRET'),
        'redirect'      => env('APP_URL') . '/login/battlenet/callback',
        // Linking an account to read its characters; registered at Blizzard next to the login callback
        'link_redirect' => sprintf('%s/profile/battlenet/callback', rtrim((string)env('APP_URL'), '/')),
    ],

    'discord' => [
        'client_id'     => env('DISCORD_SIGNIN_CLIENT_ID'),
        'client_secret' => env('DISCORD_SIGNIN_CLIENT_SECRET'),
        'redirect'      => env('APP_URL') . '/login/discord/callback',
    ],

];
