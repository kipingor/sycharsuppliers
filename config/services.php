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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'mailersend' => [
        'api_key' => env('MAILERSEND_API_KEY'),
    ],

    // Unread mail for staff. ZOHO_DOMAIN is the part after "mail." when signed in, e.g. zoho.com or zoho.eu.
    'zoho' => [
        'client_id' => env('ZOHO_CLIENT_ID'),
        'client_secret' => env('ZOHO_CLIENT_SECRET'),
        'domain' => env('ZOHO_DOMAIN', 'zoho.com'),
    ],

    'mpesa' => [
        'consumer_key' => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'passkey' => env('MPESA_PASSKEY'),
        'environment' => env('MPESA_ENVIRONMENT', 'sandbox'),
        'shortcode' => env('MPESA_SHORTCODE'),
        'callback_url' => env('MPESA_CALLBACK_URL', rtrim(env('APP_URL', 'https://sycharsuppliers.com'), '/').'/api/webhooks/mpesa'),
    ],

    // Pay links on bills: M-Pesa, Airtel Money, cards and bank transfer.
    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
    ],

    // SMS. Also needs "Enable SMS notifications" in System Settings.
    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME', 'sandbox'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'sender_id' => env('AFRICASTALKING_SENDER_ID'),
    ],

    // WhatsApp Cloud API. Both templates need a document header and approval by Meta.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'version' => env('WHATSAPP_API_VERSION', 'v26.0'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        'templates' => [
            'bills' => env('WHATSAPP_BILL_TEMPLATE', 'water_bill'),
            'statements' => env('WHATSAPP_STATEMENT_TEMPLATE', 'account_statement'),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
