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

    /*
     * South Africa's 12 official languages (home language of a learner).
     * English and isiZulu are the launch UI languages; the others follow.
     */
    'languages' => [
        'en' => 'English', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans',
        'nso' => 'Sepedi', 'st' => 'Sesotho', 'tn' => 'Setswana', 'ss' => 'siSwati',
        've' => 'Tshivenda', 'ts' => 'Xitsonga', 'nr' => 'isiNdebele', 'sasl' => 'South African Sign Language',
    ],

    /** UI languages available now. */
    'ui_locales' => ['en', 'zu'],

    /*
     * Check that PayFast payment notices come from PayFast's own servers
     * (DNS lookup of their ITN hosts). Turned off in automated tests only.
     */
    'payfast_verify_source' => (bool) env('LUMORA_PAYFAST_VERIFY_SOURCE', true),

    /*
     * AI prices in USD per token (USD per 1M tokens / 1,000,000), as
     * [input, output] per model; editable in HQ from Sprint 5. Used to
     * record the cost of every AI call (ai_usage.cost_micro_usd).
     */
    'ai_prices' => [
        'default' => [3.0, 15.0],
        'claude-sonnet-5-5' => [3.0, 15.0],
        'claude-haiku-5-5' => [1.0, 5.0],
        'gpt-6.1-terra' => [1.0, 5.0],
        'gpt-6.1-sol' => [2.0, 10.0],
        'gemini-3.8-flash' => [1.5, 7.5],
    ],

    'hq_admin' => [
        'email' => env('LUMORA_HQ_ADMIN_EMAIL'),
        'password' => env('LUMORA_HQ_ADMIN_PASSWORD'),
    ],

    // The nine provinces (Sprint 10D, School Hub).
    'provinces' => [
        'EC' => 'Eastern Cape', 'FS' => 'Free State', 'GP' => 'Gauteng', 'KZN' => 'KwaZulu-Natal', 'LP' => 'Limpopo',
        'MP' => 'Mpumalanga', 'NC' => 'Northern Cape', 'NW' => 'North West', 'WC' => 'Western Cape',
    ],
];
