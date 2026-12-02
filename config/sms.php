<?php

// SMS OTP provider credentials. Read through config() so they still work after `php artisan config:cache`
// (env() returns null outside config files once the config is cached).
return [
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN', env('TWILIO_TOKEN')),
        'from' => env('VALID_TWILLO_NUMBER', env('TWILIO_FROM')),
        // 1 = SMS, anything else = WhatsApp.
        'type' => env('TWILLO_TYPE', '1'),
    ],

    'fast2sms' => [
        'key' => env('AUTH_KEY', env('FAST2SMS_API_KEY')),
        'route' => env('ROUTE', 'q'),
        'sender_id' => env('SENDER_ID', ''),
        'language' => env('LANGUAGE', 'english'),
        'entity_id' => env('ENTITY_ID', ''),
    ],

    'nexmo' => [
        'key' => env('NEXMO_KEY'),
        'secret' => env('NEXMO_SECRET'),
        'sender_id' => env('NEXMO_SENDER_ID'),
    ],
];
