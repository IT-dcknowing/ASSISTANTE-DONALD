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

    /*
    | Paiements mobiles et notifications push : renseignés de préférence depuis
    | l'espace super administrateur (chiffrés en base), le .env reste un repli.
    */
    'orange_money' => [
        'client_id' => env('ORANGE_MONEY_CLIENT_ID'),
        'client_secret' => env('ORANGE_MONEY_CLIENT_SECRET'),
        'cle_marchand' => env('ORANGE_MONEY_CLE_MARCHAND'),
    ],

    'mtn_momo' => [
        'cle_abonnement' => env('MTN_MOMO_CLE_ABONNEMENT'),
        'utilisateur_api' => env('MTN_MOMO_UTILISATEUR_API'),
        'cle_api' => env('MTN_MOMO_CLE_API'),
        'environnement' => env('MTN_MOMO_ENVIRONNEMENT', 'sandbox'),
    ],

    'wave' => [
        'cle_api' => env('WAVE_CLE_API'),
        'secret_webhook' => env('WAVE_SECRET_WEBHOOK'),
    ],

    'infobip' => [
        'url_base' => env('INFOBIP_URL_BASE'),
        'cle_api' => env('INFOBIP_CLE_API'),
        'expediteur' => env('INFOBIP_EXPEDITEUR'),
        // Numéro WhatsApp enregistré chez Infobip (secours quand Infobip tient le fil).
        'whatsapp_expediteur' => env('INFOBIP_WHATSAPP_EXPEDITEUR') ?: '22574529052',
    ],

    'fcm' => [
        'projet_id' => env('FCM_PROJET_ID'),
        'compte_service' => env('FCM_COMPTE_SERVICE'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
