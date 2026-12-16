<?php

return [
    'version' => env('LUMORA_VERSION', '0.1.0'),

    /*
     * First HQ administrator, created by the seeder when both values are set.
     * Set them once on a new server, run the seeder, then remove them.
     */
    /*
     * Reject passwords found in public breaches (k-anonymity range query to
     * Have I Been Pwned; only the first five characters of a SHA-1 hash leave
     * the server). Turned off in automated tests.
     */
    'check_breached_passwords' => (bool) env('LUMORA_CHECK_BREACHED_PASSWORDS', true),

    'hq_admin' => [
        'email' => env('LUMORA_HQ_ADMIN_EMAIL'),
        'password' => env('LUMORA_HQ_ADMIN_PASSWORD'),
    ],
];
