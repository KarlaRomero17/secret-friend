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

    'mobile' => [
        // Deep link Android de la app para restablecer la contraseña.
        'password_reset_deep_link' => env('MOBILE_PASSWORD_RESET_DEEP_LINK', 'amigosecreto://app/reset-password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Canal de entrega de asignaciones
    |--------------------------------------------------------------------------
    |
    | ASSIGNMENT_CHANNEL elige el driver: "sms" (pasarela Android propia,
    | ver docs/sms-android-gateway.md) o "whatsapp" (Meta Cloud API).
    | La simulación se controla dentro de cada driver con su propia
    | variable *_MODE; por defecto todo queda en simulación.
    |
    */

    'assignment' => [
        'channel' => env('ASSIGNMENT_CHANNEL', 'sms'),
    ],

    'sms_gateway' => [
        'mode' => env('SMS_GATEWAY_MODE', 'simulation'),
        'url' => env('SMS_GATEWAY_URL'),
        'token' => env('SMS_GATEWAY_TOKEN'),
        'timeout_seconds' => (int) env('SMS_GATEWAY_TIMEOUT_SECONDS', 30),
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

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Business Cloud API (Meta)
    |--------------------------------------------------------------------------
    |
    | Por defecto el modo es "simulation": no se realiza ninguna llamada
    | a Meta y las notificaciones quedan marcadas como Simulated.
    | Para envíos reales se usa mode=live con credenciales solo en .env.
    |
    */

    'whatsapp' => [
        'mode' => env('WHATSAPP_MODE', 'simulation'),
        'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION', 'v27.0'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'template_name' => env('WHATSAPP_TEMPLATE_NAME'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'es'),
    ],

];
