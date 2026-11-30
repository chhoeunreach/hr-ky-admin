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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        // Default destination for employee alerts, error digests and server
        // health status.
        'chat_id' => env('TELEGRAM_CHAT_ID', env('TELEGRAM_DEFAULT_CHAT_ID')),
        // Dedicated chat that receives the scheduled database archives.
        'backup_chat_id' => env('TELEGRAM_BACKUP_CHAT_ID'),
        // Human label used in the Telegram backup caption (hrms / product / services...).
        'backup_label' => env('TELEGRAM_BACKUP_LABEL', 'hrms'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

];
