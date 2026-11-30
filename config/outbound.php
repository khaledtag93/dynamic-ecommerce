<?php

return [
    // Live delivery requires explicit, separately reviewed production configuration.
    'live_email' => env('OUTBOUND_LIVE_EMAIL_ENABLED', false),
    'live_whatsapp' => env('OUTBOUND_LIVE_WHATSAPP_ENABLED', false),

    // Separate QAS sandbox credentials; never reuse production MAIL_* secrets.
    'qas_mailtrap' => [
        'enabled' => env('QAS_MAILTRAP_ENABLED', false),
        'username' => env('QAS_MAILTRAP_USERNAME'),
        'password' => env('QAS_MAILTRAP_PASSWORD'),
        'recipients' => env('QAS_MAILTRAP_RECIPIENTS'),
    ],
];
