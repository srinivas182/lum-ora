<?php

/*
| Cross-origin requests from the learner web app (Expo web build on its own
| domain). The app uses bearer tokens, not cookies, so credentials are off.
| List the learner app origins in LUMORA_CORS_ORIGINS (comma separated).
*/
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('LUMORA_CORS_ORIGINS', 'http://localhost:8081'))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Lumora-Client', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 3600,
    'supports_credentials' => false,
];
