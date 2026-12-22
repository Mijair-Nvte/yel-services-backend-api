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

    'ghl' => [
        'inbound_webhook_url' => env('GHL_INBOUND_WEBHOOK_URL'),
        'inbound_webhook_referrals_investor_url' => env('GHL_INBOUND_WEBHOOK_REFERRALS_INVESTOR_URL'),
        'token' => env('GHL_API_TOKEN'),
        // GoHighLevel lo envía en el encabezado X-Webhook-Secret al cambiar un estatus.
        'status_webhook_secret' => env('GHL_STATUS_WEBHOOK_SECRET'),
        'location_id' => env('GHL_LOCATION_ID'),
    ],
    'openai' => [
        // Modelo del chatbot de la app móvil (Créalo)
        'academy_chatbot_model' => env('ACADEMY_CHATBOT_MODEL', 'gpt-4o-mini'),
    ],

    'ffprobe' => [
        // Ruta de ffprobe (FFmpeg). En el VPS suele bastar "ffprobe"; en Windows, la ruta al .exe
        'path' => env('FFPROBE_PATH', 'ffprobe'),
        'timeout' => (int) env('FFPROBE_TIMEOUT', 120),
    ],

    'revenuecat' => [
        // Secret key (sk_...) de RevenueCat → API Keys. NUNCA va en la app.
        'secret_key' => env('REVENUECAT_SECRET_KEY'),
    ],

    // Cuenta demo para revisión de App Store / Google Play (OTP fijo, sin correo)
    'app_review' => [
        'email' => env('APP_REVIEW_EMAIL'),
        'otp' => env('APP_REVIEW_OTP'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

];
