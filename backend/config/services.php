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

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        // Dossier racine des photos d'articles ; chaque vendeur a son sous-dossier
        'items_folder' => env('CLOUDINARY_ITEMS_FOLDER', 'flipit/items'),
    ],

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        // Page ou lien profond vers lequel Paystack renvoie l'acheteur après paiement (optionnel)
        'callback_url' => env('PAYSTACK_CALLBACK_URL'),
    ],

    /*
    | FeexPay (Mobile Money : MTN, Orange, Moov, Wave). Clé API, identifiant de boutique et secret de webhook :
    | uniquement dans l'environnement (jamais dans le dépôt). webhook_secret_previous sert pendant le
    | renouvellement du secret : les deux sont acceptés.
    */
    'feexpay' => [
        'api_key' => trim((string) env('FEEXPAY_API_KEY')),
        'shop_id' => trim((string) env('FEEXPAY_SHOP_ID')),
        'base_url' => env('FEEXPAY_BASE_URL', 'https://api-v2.feexpay.me'),
        // Page vers laquelle Wave et Orange renvoient l'acheteur (par défaut : /payment/return de l'API)
        'return_url' => env('FEEXPAY_RETURN_URL'),
        'webhook_secret' => trim((string) env('FEEXPAY_WEBHOOK_SECRET')),
        'webhook_secret_previous' => trim((string) env('FEEXPAY_WEBHOOK_SECRET_PREVIOUS')),
        // Tolérance sur l'horodatage du webhook (anti-rejeu), en secondes
        'webhook_tolerance' => (int) env('FEEXPAY_WEBHOOK_TOLERANCE', 300),
    ],

];
