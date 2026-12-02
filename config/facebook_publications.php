<?php

return [
    // Secrets belong only to the server environment, never to database settings.
    'page_id' => env('FACEBOOK_PAGE_ID', ''),
    'page_token' => env('FACEBOOK_PAGE_ACCESS_TOKEN', ''),
    'version' => env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
    'allow_live' => env('FACEBOOK_ALLOW_LIVE_PUBLISHING', false),
];
