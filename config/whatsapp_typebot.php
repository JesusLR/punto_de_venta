<?php
return [
    'webhook_secret' => env('OPENWA_WEBHOOK_SECRET', ''),
    'api_token' => env('TYPEBOT_API_TOKEN', ''),
    'max_message_age_seconds' => 300,
];
