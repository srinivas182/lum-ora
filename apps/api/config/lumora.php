<?php

return [
    'version' => env('LUMORA_VERSION', '0.1.0'),

    /*
     * First HQ administrator, created by the seeder when both values are set.
     * Set them once on a new server, run the seeder, then remove them.
     */
    'hq_admin' => [
        'email' => env('LUMORA_HQ_ADMIN_EMAIL'),
        'password' => env('LUMORA_HQ_ADMIN_PASSWORD'),
    ],
];
