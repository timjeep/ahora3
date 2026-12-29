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

    'google' => [
        'unrestrictedkey' => env('GOOGLE_UNRESTRICTEDKEY'),
        'mapkey' => env('GOOGLE_MAPKEY'),
        'mapid' => env('GOOGLE_MAPID'),
        'mapstyleid' => env('GOOGLE_MAP_STYLEID'),
        'recaptcha_secretkey' => env('GOOGLE_RECAPTCHA_SECRET_KEY'),
        'recaptcha_sitekey' => env('GOOGLE_RECAPTCHA_SITE_KEY'),
        'analytics' => env('GOOGLE_ANALYTICS'),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        // Multiple client IDs for different platforms (Web, Android Release, Android Debug)
        'allowed_client_ids' => array_filter([
            env('GOOGLE_CLIENT_ID'), // Web client ID
            env('GOOGLE_ANDROID_CLIENT_ID_RELEASE'), // Android Release
            env('GOOGLE_ANDROID_CLIENT_ID_DEBUG'), // Android Debug
            env('GOOGLE_IOS_CLIENT_ID'), // iOS
        ]),
    ],
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        // Multiple audiences are supported (e.g. web Services ID + native iOS bundle ID).
        'allowed_client_ids' => array_filter([
            env('APPLE_CLIENT_ID'),
            env('APPLE_IOS_CLIENT_ID'),
        ]),
        'client_secret' => env('APPLE_CLIENT_SECRET'),
        'key_id' => env('APPLE_KEY_ID'), // Required. Key ID from Keys in Apple Developer.
        'team_id' => env('APPLE_TEAM_ID'), // Required. App ID Prefix from Identifier in Apple Developer.
        'private_key' => env('APPLE_PRIVATE_KEY'), // Required. Must be absolute path, e.g. /var/www/cert/AuthKey_XYZ.p8
        'passphrase' => env('APPLE_PASSPHRASE'), // Optional. Set if your private key have a passphrase.
        'signer' => env('APPLE_SIGNER'), // Optional. Signer used for Configuration::forSymmetricSigner(). Default: \Lcobucci\JWT\Signer\Ecdsa\Sha256
        'redirect' => env('APPLE_REDIRECT_URI'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT_URI'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret_snapshot' => env('STRIPE_WEBHOOK_SECRET_SNAPSHOT'),
        'webhook_secret_thin' => env('STRIPE_WEBHOOK_SECRET_THIN'),
        'currencies' => env('STRIPE_CURRENCIES', ['USD', 'CAD']),
    ],

    'aws' => [
        'bedrock' => [
            'enabled' => filter_var(env('AWS_BEDROCK_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'region' => env('AWS_BEDROCK_REGION', env('AWS_DEFAULT_REGION', 'ca-central-1')),
            /*
             * Bedrock model or inference profile id, e.g. Nova Lite (must match your region — see AWS Bedrock docs):
             * ca.amazon.nova-lite-v1:0, us.amazon.nova-lite-v1:0, or anthropic.claude-3-haiku-20240307-v1:0
             */
            'model_id' => env('AWS_BEDROCK_MODEL_ID', 'ca.amazon.nova-lite-v1:0'),
        ],
    ],

];
