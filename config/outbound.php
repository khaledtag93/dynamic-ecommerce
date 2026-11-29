<?php

return [
    // Live delivery requires explicit, separately reviewed production configuration.
    'live_email' => env('OUTBOUND_LIVE_EMAIL_ENABLED', false),
    'live_whatsapp' => env('OUTBOUND_LIVE_WHATSAPP_ENABLED', false),
];
